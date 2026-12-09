<?php
/**
 * BLOQUE B02 · AUTENTICACIÓN Y CUENTAS
 * Qué hace: cierra la sesión mediante POST + CSRF, registra auditoría y redirige.
 * Relacionados: auth.php, plantilla.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/php/lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir(url('index.php'));
}

exigirCsrf();

$usuario = usuarioActual();
if ($usuario !== null) {
    registrarAuditoria($conn, (int) $usuario['id'], 'LOGOUT', 'usuario', (int) $usuario['id']);
}

reiniciarSesionLimpia();
flash('info', 'Cerraste sesión correctamente.');

redirigir(url('index.php'));
