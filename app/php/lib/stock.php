<?php
/**
 * BLOQUE B07 · STOCK
 * Qué hace: ajuste manual de inventario con movimiento de stock y auditoría.
 * Funciones: ajustarStockManual().
 */
declare(strict_types=1);

/** Ajusta el stock de un producto, registra movimiento AJUSTE y audita el cambio. */
function ajustarStockManual(PDO $conn, int $productoId, int $nuevoStock, int $usuarioId): string
{
    if ($productoId < 1 || $nuevoStock < 0) {
        throw new ReglaNegocioException('Indica un stock válido (entero mayor o igual a cero).');
    }

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare('SELECT nombre, stock_actual FROM producto WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $productoId]);
        $producto = $stmt->fetch();
        if ($producto === false) {
            throw new ReglaNegocioException('El producto no existe.');
        }

        $anterior = (int) $producto['stock_actual'];
        if ($nuevoStock === $anterior) {
            throw new ReglaNegocioException('El stock no cambió.');
        }

        $stmt = $conn->prepare('UPDATE producto SET stock_actual = :stock WHERE id = :id');
        $stmt->execute([':stock' => $nuevoStock, ':id' => $productoId]);

        $stmt = $conn->prepare(
            'INSERT INTO movimiento_stock (producto_id, tipo, cantidad, referencia, creado_por)
             VALUES (:producto_id, \'AJUSTE\', :cantidad, :referencia, :usuario_id)'
        );
        $stmt->execute([
            ':producto_id' => $productoId,
            ':cantidad'    => abs($nuevoStock - $anterior),
            ':referencia'  => 'Ajuste manual: ' . $anterior . ' -> ' . $nuevoStock,
            ':usuario_id'  => $usuarioId,
        ]);

        registrarAuditoria($conn, $usuarioId, 'STOCK_AJUSTADO', 'producto', $productoId, [
            'anterior' => $anterior,
            'nuevo'    => $nuevoStock,
        ]);
        $conn->commit();
        return (string) $producto['nombre'];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - ajustar stock: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo actualizar el stock del producto.');
    }
}
