<?php
/**
 * BLOQUE B01 · NÚCLEO
 * Punto de entrada en la raíz del proyecto.
 *
 * En producción y Laragon el document root recomendado es public/.
 * Si el servidor apunta a la raíz del proyecto (por ejemplo http://localhost/CoffeeAndtea/),
 * este archivo redirige de forma segura hacia public/index.php preservando los parámetros
 * de consulta sin romper rutas relativas ni exponer directorios internos.
 */
declare(strict_types=1);

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store');
}

if (!is_file(__DIR__ . '/public/index.php')) {
    http_response_code(500);
    echo 'No se encontró el punto de entrada público de la aplicación.';
    exit(1);
}

$scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
$scriptDir = preg_replace('/[\x00-\x1F\x7F]/', '', $scriptDir) ?? '';
$base = rtrim($scriptDir, '/');
if ($base !== '' && $base[0] !== '/') {
    $base = '/' . ltrim($base, '/');
}

$query = str_replace(["\r", "\n"], '', trim((string) ($_SERVER['QUERY_STRING'] ?? '')));
$destino = $base . '/public/index.php' . ($query !== '' ? '?' . $query : '');

if (!headers_sent()) {
    header('Location: ' . $destino, true, 302);
}

$destinoHtml = htmlspecialchars($destino, ENT_QUOTES, 'UTF-8');
echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>CoffeeAndtea</title></head>'
    . '<body><p>Redirigiendo a <a href="' . $destinoHtml . '">CoffeeAndtea</a>…</p></body></html>';
