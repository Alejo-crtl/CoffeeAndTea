<?php
/**
 * BLOQUE B09 · REPORTES
 * Qué hace: ejecuta procedimientos de reportes con refcursor, valida fechas
 *          de calendario y neutraliza fórmulas en exportaciones CSV.
 * Funciones: consultarProcedimiento(), validarFechaIso(), escaparCeldaCsv().
 * Páginas: reportes.php.
 */
declare(strict_types=1);

/** Valida una fecha YYYY-MM-DD real de calendario o devuelve el valor por defecto. */
function validarFechaIso(string $fecha, string $porDefecto): string
{
    $fecha = trim($fecha);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
        return $porDefecto;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    if ($dt === false || $dt->format('Y-m-d') !== $fecha) {
        return $porDefecto;
    }
    return $fecha;
}

/** Neutraliza celdas que podrían interpretarse como fórmulas en Excel/Calc. */
function escaparCeldaCsv(mixed $valor): string
{
    $texto = (string) $valor;
    if ($texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $texto;
    }
    return $texto;
}

/**
 * Ejecuta un procedimiento que abre un refcursor y devuelve sus filas.
 *
 * @param array<int, int|string|bool> $parametros
 * @return array<int, array<string, mixed>>
 */
function consultarProcedimiento(PDO $conn, string $procedimiento, array $parametros = []): array
{
    if (preg_match('/^[a-z_][a-z0-9_]*$/i', $procedimiento) !== 1) {
        throw new InvalidArgumentException('Nombre de procedimiento no válido.');
    }

    $cursor = 'cur_' . bin2hex(random_bytes(6));
    $marcas = implode(', ', array_fill(0, count($parametros), '?'));
    $sql = 'CALL ' . $procedimiento . '('
        . ($parametros === [] ? '' : $marcas . ', ')
        . "'" . $cursor . "')";

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare($sql);
        $indice = 1;
        foreach ($parametros as $valor) {
            $tipo = is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($indice++, is_bool($valor) ? ($valor ? 'true' : 'false') : $valor, $tipo);
        }
        $stmt->execute();
        $stmt->closeCursor();

        $filas = $conn->query('FETCH ALL IN "' . $cursor . '"')->fetchAll();
        $conn->commit();
        return $filas;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}
