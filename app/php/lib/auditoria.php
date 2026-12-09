<?php
/**
 * BLOQUE B01 · NÚCLEO
 * Qué hace: registra acciones sensibles en la tabla auditoria.
 * Funciones: ipCliente(), registrarAuditoria().
 * Tablas: auditoria.
 * Páginas: login, gestión, administración y operaciones de pedidos.
 */
declare(strict_types=1);

/** IP del cliente, respetando proxies de confianza solo si están configurados. */
function ipCliente(): ?string
{
    $confiarProxy = envBool('APP_CONFIAR_PROXY', false);
    if ($confiarProxy) {
        $reenviada = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if (is_string($reenviada) && $reenviada !== '') {
            $primera = trim(explode(',', $reenviada)[0]);
            if (filter_var($primera, FILTER_VALIDATE_IP)) {
                return $primera;
            }
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

/**
 * Inserta una fila de auditoría. Nunca interrumpe la operación principal.
 */
function registrarAuditoria(
    PDO $conn,
    ?int $usuarioId,
    string $accion,
    string $tabla,
    ?int $registroId = null,
    array $detalles = []
): void {
    $enTransaccion = $conn->inTransaction();
    $savepoint = 'sp_auditoria_' . bin2hex(random_bytes(4));

    try {
        if ($enTransaccion) {
            $conn->exec('SAVEPOINT ' . $savepoint);
        }

        $json = empty($detalles)
            ? null
            : json_encode($detalles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $ip = ipCliente();

        $stmt = $conn->prepare(
            'INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, detalles, ip)
             VALUES (:usuario_id, :accion, :tabla, :registro_id, CAST(:detalles AS JSONB), :ip)'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, $usuarioId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':accion', mb_substr($accion, 0, 50), PDO::PARAM_STR);
        $stmt->bindValue(':tabla', mb_substr($tabla, 0, 50), PDO::PARAM_STR);
        $stmt->bindValue(':registro_id', $registroId, $registroId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':detalles', $json, $json === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':ip', $ip, $ip === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();

        if ($enTransaccion) {
            $conn->exec('RELEASE SAVEPOINT ' . $savepoint);
        }
    } catch (Throwable $e) {
        if ($enTransaccion && $conn->inTransaction()) {
            try {
                $conn->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $conn->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (Throwable) {
                // Si la transacción ya fue abortada externamente, solo registramos.
            }
        }
        error_log('CoffeeAndtea - no se pudo auditar: ' . $e->getMessage());
    }
}
