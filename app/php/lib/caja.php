<?php
/**
 * BLOQUE B05 · CAJA
 * Qué hace: apertura, cierre, resumen y movimientos de caja con bloqueo transaccional y auditoría.
 * Funciones: cajaAbierta(), abrirCaja(), resumenCaja(), registrarMovimientoCaja(),
 *            registrarMovimientoCajaManual(), cerrarCaja().
 */
declare(strict_types=1);

/** Devuelve la sesión de caja abierta, opcionalmente bloqueándola dentro de una transacción. */
function cajaAbierta(PDO $conn, bool $bloquear = false): ?array
{
    $sql = "SELECT cs.*, u.nombre AS abierto_por_nombre
            FROM caja_sesion cs
            INNER JOIN usuario u ON u.id = cs.abierto_por
            WHERE cs.estado = 'ABIERTA'
            ORDER BY cs.id DESC LIMIT 1"
        . ($bloquear ? ' FOR UPDATE OF cs' : '');
    $stmt = $conn->query($sql);
    $fila = $stmt->fetch();
    return $fila === false ? null : $fila;
}

/** Abre una caja con base inicial. */
function abrirCaja(PDO $conn, int $usuarioId, float $baseInicial): int
{
    if ($baseInicial < 0) {
        throw new ReglaNegocioException('La base inicial no puede ser negativa.');
    }

    $conn->beginTransaction();
    try {
        if (cajaAbierta($conn, true) !== null) {
            throw new ReglaNegocioException('Ya hay una caja abierta. Ciérrala antes de abrir otra.');
        }

        $stmt = $conn->prepare(
            'INSERT INTO caja_sesion (abierto_por, base_inicial, estado)
             VALUES (:usuario_id, :base, \'ABIERTA\') RETURNING id'
        );
        $stmt->execute([
            ':usuario_id' => $usuarioId,
            ':base'       => number_format($baseInicial, 2, '.', ''),
        ]);
        $id = (int) $stmt->fetchColumn();
        registrarAuditoria($conn, $usuarioId, 'CAJA_ABIERTA', 'caja_sesion', $id, ['base_inicial' => $baseInicial]);
        $conn->commit();
        return $id;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - abrir caja: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo abrir la caja. Verifica que no haya otra abierta.');
    }
}

/** Totales de una sesión de caja. */
function resumenCaja(PDO $conn, int $sesionId): array
{
    $stmt = $conn->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN tipo = 'INGRESO' THEN monto ELSE 0 END), 0) AS ingresos,
            COALESCE(SUM(CASE WHEN tipo = 'EGRESO' THEN monto ELSE 0 END), 0) AS egresos,
            COUNT(*) AS movimientos
         FROM movimiento_caja WHERE caja_sesion_id = :id"
    );
    $stmt->execute([':id' => $sesionId]);
    $fila = $stmt->fetch() ?: ['ingresos' => 0, 'egresos' => 0, 'movimientos' => 0];

    $stmt = $conn->prepare('SELECT base_inicial, estado, efectivo_contado, diferencia FROM caja_sesion WHERE id = :id');
    $stmt->execute([':id' => $sesionId]);
    $sesion = $stmt->fetch() ?: ['base_inicial' => 0, 'estado' => 'CERRADA', 'efectivo_contado' => null, 'diferencia' => null];

    $esperado = (float) $sesion['base_inicial'] + (float) $fila['ingresos'] - (float) $fila['egresos'];

    return [
        'base'        => (float) $sesion['base_inicial'],
        'ingresos'    => (float) $fila['ingresos'],
        'egresos'     => (float) $fila['egresos'],
        'esperado'    => round($esperado, 2),
        'contado'     => $sesion['efectivo_contado'] !== null ? (float) $sesion['efectivo_contado'] : null,
        'diferencia'  => $sesion['diferencia'] !== null ? (float) $sesion['diferencia'] : null,
        'movimientos' => (int) $fila['movimientos'],
        'estado'      => (string) $sesion['estado'],
    ];
}

/** Registra un movimiento de caja (pensado para usarse dentro de una transacción activa). */
function registrarMovimientoCaja(
    PDO $conn,
    int $sesionId,
    string $tipo,
    float $monto,
    string $concepto,
    int $usuarioId,
    ?string $relatedType = null,
    ?int $relatedId = null
): int {
    $tipo = strtoupper(trim($tipo));
    $concepto = trim($concepto);
    if (!in_array($tipo, ['INGRESO', 'EGRESO'], true)) {
        throw new ReglaNegocioException('Tipo de movimiento de caja no válido.');
    }
    if ($monto <= 0) {
        throw new ReglaNegocioException('El monto debe ser mayor que cero.');
    }
    if (mb_strlen($concepto) < 3) {
        throw new ReglaNegocioException('Escribe un concepto para el movimiento (mínimo 3 caracteres).');
    }

    $stmt = $conn->prepare(
        'INSERT INTO movimiento_caja (caja_sesion_id, tipo, monto, concepto, related_type, related_id, creado_por)
         VALUES (:sesion, :tipo, :monto, :concepto, :related_type, :related_id, :usuario_id)
         RETURNING id'
    );
    $stmt->execute([
        ':sesion'       => $sesionId,
        ':tipo'         => $tipo,
        ':monto'        => number_format($monto, 2, '.', ''),
        ':concepto'     => mb_substr($concepto, 0, 255),
        ':related_type' => $relatedType,
        ':related_id'   => $relatedId,
        ':usuario_id'   => $usuarioId,
    ]);
    return (int) $stmt->fetchColumn();
}

/** Registra un movimiento manual de caja con bloqueo transaccional y auditoría. */
function registrarMovimientoCajaManual(
    PDO $conn,
    string $tipo,
    float $monto,
    string $concepto,
    int $usuarioId
): int {
    $tipo = strtoupper(trim($tipo));
    $concepto = trim($concepto);
    if (!in_array($tipo, ['INGRESO', 'EGRESO'], true)) {
        throw new ReglaNegocioException('Tipo de movimiento de caja no válido.');
    }
    if ($monto <= 0) {
        throw new ReglaNegocioException('El monto debe ser mayor que cero.');
    }
    if (mb_strlen($concepto) < 3) {
        throw new ReglaNegocioException('Escribe un concepto para el movimiento (mínimo 3 caracteres).');
    }

    $conn->beginTransaction();
    try {
        $sesion = cajaAbierta($conn, true);
        if ($sesion === null) {
            throw new ReglaNegocioException('No hay una caja abierta.');
        }

        $movId = registrarMovimientoCaja($conn, (int) $sesion['id'], $tipo, $monto, $concepto, $usuarioId);
        registrarAuditoria($conn, $usuarioId, 'CAJA_MOVIMIENTO', 'movimiento_caja', $movId, [
            'caja_sesion_id' => (int) $sesion['id'],
            'tipo'           => $tipo,
            'monto'          => round($monto, 2),
            'concepto'       => mb_substr($concepto, 0, 255),
        ]);
        $conn->commit();
        return $movId;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - movimiento manual de caja: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo registrar el movimiento de caja.');
    }
}

/** Cierra la caja y calcula la diferencia contra el efectivo contado. */
function cerrarCaja(PDO $conn, int $sesionId, int $usuarioId, float $contado): array
{
    if ($contado < 0) {
        throw new ReglaNegocioException('El efectivo contado no puede ser negativo.');
    }
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM caja_sesion WHERE id = :id AND estado = 'ABIERTA' FOR UPDATE");
        $stmt->execute([':id' => $sesionId]);
        $sesion = $stmt->fetch();
        if ($sesion === false) {
            throw new ReglaNegocioException('La caja no está abierta o ya fue cerrada.');
        }

        $resumen = resumenCaja($conn, $sesionId);
        $diferencia = round($contado - $resumen['esperado'], 2);

        $stmt = $conn->prepare(
            "UPDATE caja_sesion
             SET efectivo_contado = :contado, diferencia = :diferencia,
                 cerrado_por = :usuario_id, fecha_cierre = CURRENT_TIMESTAMP, estado = 'CERRADA'
             WHERE id = :id"
        );
        $stmt->execute([
            ':contado'    => number_format($contado, 2, '.', ''),
            ':diferencia' => number_format($diferencia, 2, '.', ''),
            ':usuario_id' => $usuarioId,
            ':id'         => $sesionId,
        ]);

        registrarAuditoria($conn, $usuarioId, 'CAJA_CERRADA', 'caja_sesion', $sesionId, [
            'esperado'   => $resumen['esperado'],
            'contado'    => $contado,
            'diferencia' => $diferencia,
        ]);
        $conn->commit();

        return ['esperado' => $resumen['esperado'], 'contado' => $contado, 'diferencia' => $diferencia];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - cerrar caja: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo cerrar la caja.');
    }
}
