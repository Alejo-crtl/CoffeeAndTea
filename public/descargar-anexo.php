<?php
/**
 * BLOQUE B10 · DOCUMENTACIÓN, ANEXOS Y VIDEO
 * Qué hace: sirve un anexo permitido con cabeceras de descarga.
 * Relacionados: app/php/lib/anexos.php.
 * Seguridad: solo descarga archivos del catálogo.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/php/lib/config.php';
require_once __DIR__ . '/../app/php/lib/anexos.php';

if (!anexosPublicosActivos()) {
    require_once __DIR__ . '/../app/php/lib/bootstrap.php';
    requerirRol(ROL_ENCARGADO, ROL_ADMIN);
}

$id = (string) ($_GET['id'] ?? '');
$anexos = listaAnexos();

if (!isset($anexos[$id])) {
    http_response_code(404);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Anexo no encontrado.');
}

$anexo = $anexos[$id];
$ruta = APP_ROOT . '/anexos/' . $anexo['archivo'];

if (!is_file($ruta) || !is_readable($ruta)) {
    http_response_code(404);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('El archivo no está disponible.');
}

header('Content-Type: ' . $anexo['mime']);
header('Content-Disposition: attachment; filename="' . $anexo['archivo'] . '"');
header('Content-Length: ' . (string) filesize($ruta));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($ruta);
