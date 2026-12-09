<?php
/**
 * BLOQUE B02 · AUTENTICACIÓN Y CUENTAS
 * Qué hace: confirma la titularidad del correo y activa una cuenta pendiente.
 * Relacionados: cuenta.php, registro.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/php/lib/bootstrap.php';
require_once __DIR__ . '/../app/php/lib/cuenta.php';

if (estaAutenticado()) {
    redirigir(inicioPorRol());
}

$token = trim((string) ($_GET['token'] ?? ''));
$error = null;

if ($token === '') {
    $error = 'Enlace de verificación incompleto.';
} else {
    try {
        confirmarVerificacionCuenta($conn, $token);
        flash('exito', 'Tu correo fue verificado y tu cuenta quedó activa. Ya puedes ingresar.');
        redirigir(url('login.php'));
    } catch (ReglaNegocioException $e) {
        http_response_code(410);
        $error = $e->getMessage();
    }
}

cabeceraHtml('Verificar cuenta | CoffeeAndtea', 'login', false);
?>

<section class="auth-layout">
    <div class="auth-panel">
        <p class="eyebrow">Verificación de cuenta</p>
        <h1>No se pudo confirmar tu cuenta</h1>
        <div class="alerta-error" role="alert"><?= h((string) $error) ?></div>
        <a class="btn btn-primario btn-bloque" href="<?= h(url('login.php')) ?>">Ir a ingresar</a>
        <a class="btn btn-fantasma btn-bloque" href="<?= h(url('index.php')) ?>">Volver a la tienda</a>
    </div>
</section>

<?php pieHtml(); ?>
