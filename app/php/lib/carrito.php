<?php
/**
 * BLOQUE B04 · CARRITO
 * Qué hace: manejo del carrito de compras almacenado en sesión y validación de stock.
 * Funciones: carritoCrudo(), carritoGuardar(), carritoAgregar(), carritoFijar(),
 *            carritoEliminar(), carritoVaciar(), carritoDetallado().
 */
declare(strict_types=1);

/** Devuelve el carrito de la sesión como [id => cantidad]. */
function carritoCrudo(): array
{
    $carrito = $_SESSION['carrito'] ?? [];
    if (!is_array($carrito)) {
        return [];
    }
    $limpio = [];
    foreach ($carrito as $id => $cantidad) {
        $id = (int) $id;
        $cantidad = (int) $cantidad;
        if ($id > 0 && $cantidad > 0) {
            $limpio[$id] = min($cantidad, 99);
        }
    }
    return $limpio;
}

/** Guarda el carrito en sesión. */
function carritoGuardar(array $carrito): void
{
    $_SESSION['carrito'] = $carrito;
}

/** Agrega unidades de un producto validando que exista y esté activo. */
function carritoAgregar(PDO $conn, int $productoId, int $cantidad): void
{
    if ($productoId < 1 || $cantidad < 1) {
        throw new ReglaNegocioException('Cantidad no válida.');
    }
    $stmt = $conn->prepare('SELECT stock_actual FROM producto WHERE id = :id AND activo = TRUE LIMIT 1');
    $stmt->execute([':id' => $productoId]);
    $stock = $stmt->fetchColumn();
    if ($stock === false) {
        throw new ReglaNegocioException('El producto ya no está disponible.');
    }

    $carrito = carritoCrudo();
    $nueva = ($carrito[$productoId] ?? 0) + $cantidad;
    if ($nueva > (int) $stock) {
        throw new ReglaNegocioException('No hay suficientes unidades disponibles de ese producto.');
    }
    $carrito[$productoId] = min($nueva, 99);
    carritoGuardar($carrito);
}

/** Fija la cantidad de un producto; 0 lo elimina. */
function carritoFijar(PDO $conn, int $productoId, int $cantidad): void
{
    $carrito = carritoCrudo();
    if ($cantidad <= 0) {
        unset($carrito[$productoId]);
        carritoGuardar($carrito);
        return;
    }
    $stmt = $conn->prepare('SELECT stock_actual FROM producto WHERE id = :id AND activo = TRUE LIMIT 1');
    $stmt->execute([':id' => $productoId]);
    $stock = $stmt->fetchColumn();
    if ($stock === false) {
        throw new ReglaNegocioException('El producto ya no está disponible.');
    }
    if ($cantidad > (int) $stock) {
        throw new ReglaNegocioException('No hay suficientes unidades disponibles de ese producto.');
    }
    $carrito[$productoId] = min($cantidad, 99);
    carritoGuardar($carrito);
}

/** Elimina un producto del carrito. */
function carritoEliminar(int $productoId): void
{
    $carrito = carritoCrudo();
    unset($carrito[$productoId]);
    carritoGuardar($carrito);
}

/** Vacía el carrito. */
function carritoVaciar(): void
{
    unset($_SESSION['carrito']);
}

/**
 * Devuelve las líneas del carrito con datos actuales del producto.
 *
 * @return array{items:array<int,array<string,mixed>>,subtotal:float,unidades:int,ajustes:array<int,string>}
 */
function carritoDetallado(PDO $conn): array
{
    $carrito = carritoCrudo();
    if (empty($carrito)) {
        return ['items' => [], 'subtotal' => 0.0, 'unidades' => 0, 'ajustes' => []];
    }

    $ids = array_keys($carrito);
    $marcadores = [];
    $parametros = [];
    foreach ($ids as $i => $id) {
        $marcadores[] = ':p' . $i;
        $parametros[':p' . $i] = $id;
    }

    $sql = 'SELECT p.id, p.nombre, p.descripcion, p.precio, p.stock_actual, p.tiempo_preparacion_min,
                   p.unidades_medida, c.nombre AS categoria
            FROM producto p
            INNER JOIN categoria c ON c.id = p.categoria_id
            WHERE p.id IN (' . implode(',', $marcadores) . ') AND p.activo = TRUE AND c.activo = TRUE
            ORDER BY c.nombre, p.nombre';
    $stmt = $conn->prepare($sql);
    $stmt->execute($parametros);
    $productos = $stmt->fetchAll();

    $items = [];
    $subtotal = 0.0;
    $unidades = 0;
    $ajustes = [];
    $encontrados = [];

    foreach ($productos as $producto) {
        $id = (int) $producto['id'];
        $encontrados[$id] = true;
        $cantidad = (int) ($carrito[$id] ?? 0);
        $stock = (int) $producto['stock_actual'];
        if ($stock < 1) {
            $ajustes[] = $producto['nombre'] . ' se agotó y se retiró del carrito.';
            unset($carrito[$id]);
            continue;
        }
        if ($cantidad > $stock) {
            $ajustes[] = 'Solo quedan ' . $stock . ' unidades de ' . $producto['nombre'] . '.';
            $cantidad = $stock;
            $carrito[$id] = $cantidad;
        }
        $precio = (float) $producto['precio'];
        $linea = [
            'producto_id'        => $id,
            'nombre'             => (string) $producto['nombre'],
            'descripcion'        => (string) ($producto['descripcion'] ?? ''),
            'categoria'          => (string) $producto['categoria'],
            'unidades_medida'    => trim((string) ($producto['unidades_medida'] ?? 'unidades')) ?: 'unidades',
            'precio'             => $precio,
            'cantidad'           => $cantidad,
            'stock'              => $stock,
            'subtotal'           => round($precio * $cantidad, 2),
            'tiempo_preparacion' => $producto['tiempo_preparacion_min'] !== null
                ? (int) $producto['tiempo_preparacion_min']
                : null,
        ];
        $items[] = $linea;
        $subtotal += $linea['subtotal'];
        $unidades += $cantidad;
    }

    foreach ($carrito as $id => $cantidad) {
        if (!isset($encontrados[$id])) {
            unset($carrito[$id]);
            $ajustes[] = 'Un producto ya no está disponible y se retiró del carrito.';
        }
    }
    carritoGuardar($carrito);

    return [
        'items'    => $items,
        'subtotal' => round($subtotal, 2),
        'unidades' => $unidades,
        'ajustes'  => $ajustes,
    ];
}
