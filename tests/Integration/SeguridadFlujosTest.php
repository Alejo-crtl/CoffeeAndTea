<?php
/**
 * BLOQUE B12 · PRUEBAS Y QA
 * Qué hace: pruebas de integración de seguridad y correcciones críticas
 *          (sesión, apropiación de cliente, reset, caja manual y auditoría).
 */
declare(strict_types=1);

final class SeguridadFlujosTest extends CasoBase
{
    public function testIniciarSesionPreservaDestinoYCarritoSoloParaCliente(): void
    {
        $sesionPrevia = $_SESSION;
        try {
            $_SESSION = [
                'url_destino' => '/checkout.php',
                'carrito'     => [1 => 2],
            ];
            iniciarSesionUsuario([
                'id'              => 999,
                'rol'             => ROL_CLIENTE,
                'session_version' => 1,
            ]);
            $this->assertSame('/checkout.php', $_SESSION['url_destino'] ?? null, 'Debe preservar url_destino tras login.');
            $this->assertSame([1 => 2], $_SESSION['carrito'] ?? [], 'Debe preservar el carrito para rol CLIENTE.');

            $_SESSION = [
                'url_destino' => '/gestion.php',
                'carrito'     => [1 => 2],
            ];
            iniciarSesionUsuario([
                'id'              => 998,
                'rol'             => ROL_ADMIN,
                'session_version' => 1,
            ]);
            $this->assertSame('/gestion.php', $_SESSION['url_destino'] ?? null);
            $this->assertNull($_SESSION['carrito'] ?? null, 'El rol ADMIN no debe heredar carrito.');
        } finally {
            $_SESSION = $sesionPrevia;
        }
    }

    public function testCheckoutAnonimoNoSobreescribeNiAsociaClienteRegistrado(): void
    {
        global $conn;

        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $correo = "reg.{$sufijo}@example.com";
        $prodId = (int) $conn->query('SELECT id FROM producto WHERE activo = TRUE AND stock_actual >= 2 ORDER BY id LIMIT 1')->fetchColumn();
        $this->assertGreaterThan(0, $prodId);

        $usuarioId = 0;
        try {
            $usuarioId = registrarCuentaCliente($conn, [
                'nombre'         => 'Cliente Original ' . $sufijo,
                'correo'         => $correo,
                'telefono'       => '3001112233',
                'password'       => 'Segura123!',
                'password2'      => 'Segura123!',
                'consentimiento' => true,
            ]);

            $_SESSION['carrito'] = [$prodId => 1];
            $rechazado = false;
            try {
                crearPedido($conn, [
                    'nombre'             => 'Atacante Anónimo',
                    'correo'             => $correo,
                    'telefono'           => '3999999999',
                    'observaciones'      => '',
                    'consentimiento'     => true,
                    'acepta_cancelacion' => true,
                ], null);
            } catch (ValidacionException $e) {
                $rechazado = true;
            }
            $this->assertTrue($rechazado, 'El checkout anónimo no debe poder usar el correo de una cuenta registrada.');

            $stmt = $conn->prepare('SELECT nombre, telefono FROM cliente WHERE lower(correo) = :correo');
            $stmt->execute([':correo' => $correo]);
            $cliente = $stmt->fetch();
            $this->assertSame('Cliente Original ' . $sufijo, $cliente['nombre']);
            $this->assertSame('3001112233', $cliente['telefono']);
        } finally {
            $_SESSION['carrito'] = [];
            $conn->prepare('DELETE FROM pedido_historial_estado WHERE pedido_id IN (SELECT id FROM pedido WHERE cliente_id IN (SELECT id FROM cliente WHERE correo = :correo))')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM detallepedido WHERE id_pedido IN (SELECT id FROM pedido WHERE cliente_id IN (SELECT id FROM cliente WHERE correo = :correo))')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM pedido WHERE cliente_id IN (SELECT id FROM cliente WHERE correo = :correo)')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM cliente WHERE correo = :correo')->execute([':correo' => $correo]);
            if ($usuarioId > 0) {
                $conn->prepare('DELETE FROM auditoria WHERE usuario_id = :id OR (tabla = \'usuario\' AND registro_id = :id)')->execute([':id' => $usuarioId]);
                $conn->prepare('DELETE FROM usuario WHERE id = :id')->execute([':id' => $usuarioId]);
            }
        }
    }

    public function testRegistroConCorreoDeInvitadoConPedidosExigeVerificacionAntesDeReclamar(): void
    {
        global $conn;

        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $correo = "invitado.{$sufijo}@example.com";
        $prodId = (int) $conn->query('SELECT id FROM producto WHERE activo = TRUE AND stock_actual >= 2 ORDER BY id LIMIT 1')->fetchColumn();
        $pedidoId = 0;
        $usuarioId = 0;

        try {
            $_SESSION['carrito'] = [$prodId => 1];
            $pedido = crearPedido($conn, [
                'nombre'             => 'Invitado Real ' . $sufijo,
                'correo'             => $correo,
                'telefono'           => '3112223344',
                'observaciones'      => '',
                'consentimiento'     => true,
                'acepta_cancelacion' => true,
            ], null);
            $pedidoId = (int) $pedido['id'];

            $requirioVerificacion = false;
            try {
                $usuarioId = registrarCuentaCliente($conn, [
                    'nombre'         => 'Intento Sin Verificar',
                    'correo'         => $correo,
                    'telefono'       => '3998887777',
                    'password'       => 'Segura123!',
                    'password2'      => 'Segura123!',
                    'consentimiento' => true,
                ]);
            } catch (ReglaNegocioException $e) {
                $requirioVerificacion = true;
            }

            // Ningún registro sin verificación debe vincular el cliente histórico ni sobrescribir sus datos.
            $stmt = $conn->prepare('SELECT usuario_id, nombre, telefono FROM cliente WHERE lower(correo) = :correo');
            $stmt->execute([':correo' => $correo]);
            $cliente = $stmt->fetch();
            $this->assertNull($cliente['usuario_id'], 'El cliente invitado con historial no debe vincularse sin verificar correo.');
            $this->assertSame('Invitado Real ' . $sufijo, $cliente['nombre']);
            $this->assertSame('3112223344', $cliente['telefono']);
            $this->assertTrue($requirioVerificacion || $usuarioId > 0);

            // El intento no verificado NO debe crear un usuario inactivo que bloquee al invitado real.
            $stmtUsr = $conn->prepare('SELECT COUNT(*) FROM usuario WHERE lower(correo) = :correo');
            $stmtUsr->execute([':correo' => $correo]);
            $this->assertSame(0, (int) $stmtUsr->fetchColumn(), 'Un registro sin verificar no debe insertar usuario ni bloquear al invitado.');

            // El invitado real aún debe poder hacer otro pedido como invitado.
            $_SESSION['carrito'] = [$prodId => 1];
            $segundoPedido = crearPedido($conn, [
                'nombre'             => 'Invitado Real ' . $sufijo,
                'correo'             => $correo,
                'telefono'           => '3112223344',
                'observaciones'      => 'Segundo pedido invitado',
                'consentimiento'     => true,
                'acepta_cancelacion' => true,
            ], null);
            $this->assertGreaterThan(0, (int) $segundoPedido['id']);
            // Limpiar segundo pedido también.
            $pid2 = (int) $segundoPedido['id'];
            $conn->prepare("DELETE FROM auditoria WHERE tabla = 'pedido' AND registro_id = :id")->execute([':id' => $pid2]);
            $conn->prepare('DELETE FROM pedido_historial_estado WHERE pedido_id = :id')->execute([':id' => $pid2]);
            $conn->prepare('DELETE FROM detallepedido WHERE id_pedido = :id')->execute([':id' => $pid2]);
            $conn->prepare('DELETE FROM pedido WHERE id = :id')->execute([':id' => $pid2]);
        } finally {
            $_SESSION['carrito'] = [];
            if ($pedidoId > 0) {
                $conn->prepare("DELETE FROM auditoria WHERE tabla = 'pedido' AND registro_id = :id")->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM pedido_historial_estado WHERE pedido_id = :id')->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM detallepedido WHERE id_pedido = :id')->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM pedido WHERE id = :id')->execute([':id' => $pedidoId]);
            }
            $conn->prepare('DELETE FROM verificacion_correo WHERE lower(correo) = :correo')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM cliente WHERE correo = :correo')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM usuario WHERE correo = :correo')->execute([':correo' => $correo]);
        }
    }

    public function testBuscarResetValidoIgnoraUsuarioInactivoYLimitaReenvios(): void
    {
        global $conn;

        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $correo = "reset.{$sufijo}@example.com";
        $usuarioId = 0;

        try {
            $stmt = $conn->prepare(
                "INSERT INTO usuario (nombre, correo, password_hash, rol, activo)
                 VALUES (:nombre, :correo, :hash, 'CLIENTE', TRUE) RETURNING id"
            );
            $stmt->execute([
                ':nombre' => 'Usuario Reset ' . $sufijo,
                ':correo' => $correo,
                ':hash'   => password_hash('Inicial123!', PASSWORD_DEFAULT),
            ]);
            $usuarioId = (int) $stmt->fetchColumn();

            // Primera solicitud crea 1 token; segunda inmediata debe respetar cooldown.
            solicitarRecuperacion($conn, $correo);
            solicitarRecuperacion($conn, $correo);

            $stmt = $conn->prepare('SELECT COUNT(*) FROM password_reset WHERE usuario_id = :id');
            $stmt->execute([':id' => $usuarioId]);
            $this->assertSame(1, (int) $stmt->fetchColumn(), 'solicitarRecuperacion() debe limitar solicitudes seguidas.');

            // Token válido para usuario inactivo debe devolverse como null.
            $token = bin2hex(random_bytes(32));
            $conn->prepare(
                "INSERT INTO password_reset (usuario_id, token_hash, expira_en)
                 VALUES (:id, :hash, CURRENT_TIMESTAMP + INTERVAL '30 minutes')"
            )->execute([':id' => $usuarioId, ':hash' => hash('sha256', $token)]);
            $conn->prepare('UPDATE usuario SET activo = FALSE WHERE id = :id')->execute([':id' => $usuarioId]);

            $this->assertNull(buscarResetValido($conn, $token), 'buscarResetValido() no debe aceptar usuarios inactivos.');
        } finally {
            if ($usuarioId > 0) {
                $conn->prepare('DELETE FROM auditoria WHERE usuario_id = :id')->execute([':id' => $usuarioId]);
                $conn->prepare('DELETE FROM password_reset WHERE usuario_id = :id')->execute([':id' => $usuarioId]);
                $conn->prepare('DELETE FROM usuario WHERE id = :id')->execute([':id' => $usuarioId]);
            }
        }
    }

    public function testMovimientoCajaManualValidaConceptoYRegistraAuditoria(): void
    {
        global $conn;
        $this->assertTrue(function_exists('registrarMovimientoCajaManual'), 'Falta función registrarMovimientoCajaManual()');

        $usuarioId = (int) $conn->query("SELECT id FROM usuario WHERE rol = 'ADMIN' AND activo = TRUE ORDER BY id LIMIT 1")->fetchColumn();
        $caja = cajaAbierta($conn);
        $this->assertNotNull($caja, 'Se requiere una caja abierta en coffeeandtea_qa.');

        $rechazoVacio = false;
        try {
            registrarMovimientoCajaManual($conn, 'INGRESO', 1000.0, '   ', $usuarioId);
        } catch (ReglaNegocioException $e) {
            $rechazoVacio = true;
        }
        $this->assertTrue($rechazoVacio, 'Debe rechazar concepto vacío en movimiento manual.');

        $movId = 0;
        try {
            $movId = registrarMovimientoCajaManual($conn, 'INGRESO', 1000.0, 'Prueba QA auditoría caja', $usuarioId);
            $stmt = $conn->prepare("SELECT COUNT(*) FROM auditoria WHERE accion = 'CAJA_MOVIMIENTO' AND tabla = 'movimiento_caja' AND registro_id = :id");
            $stmt->execute([':id' => $movId]);
            $this->assertSame(1, (int) $stmt->fetchColumn(), 'El movimiento manual de caja debe quedar auditado.');
        } finally {
            if ($movId > 0) {
                $conn->prepare("DELETE FROM auditoria WHERE tabla = 'movimiento_caja' AND registro_id = :id")->execute([':id' => $movId]);
                $conn->prepare('DELETE FROM movimiento_caja WHERE id = :id')->execute([':id' => $movId]);
            }
        }
    }

    public function testConfirmarVerificacionCuentaActivaYVinculaHistorialInvitado(): void
    {
        global $conn;

        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $correo = "verif.{$sufijo}@example.com";
        $prodId = (int) $conn->query('SELECT id FROM producto WHERE activo = TRUE AND stock_actual >= 2 ORDER BY id LIMIT 1')->fetchColumn();
        $pedidoId = 0;

        try {
            $_SESSION['carrito'] = [$prodId => 1];
            $pedido = crearPedido($conn, [
                'nombre'             => 'Invitado Verif ' . $sufijo,
                'correo'             => $correo,
                'telefono'           => '3109998877',
                'observaciones'      => '',
                'consentimiento'     => true,
                'acepta_cancelacion' => true,
            ], null);
            $pedidoId = (int) $pedido['id'];

            $lanzoPendiente = false;
            try {
                registrarCuentaCliente($conn, [
                    'nombre'         => 'Invitado Confirmado ' . $sufijo,
                    'correo'         => $correo,
                    'telefono'       => '3109998877',
                    'password'       => 'Segura123!',
                    'password2'      => 'Segura123!',
                    'consentimiento' => true,
                ]);
            } catch (VerificacionPendienteException $e) {
                $lanzoPendiente = true;
            }
            $this->assertTrue($lanzoPendiente, 'Debe emitir VerificacionPendienteException.');

            // Reemplazamos el token hash por uno conocido para probar la confirmación.
            $tokenPrueba = bin2hex(random_bytes(32));
            $conn->prepare('UPDATE verificacion_correo SET token_hash = :hash WHERE lower(correo) = :correo')
                ->execute([':hash' => hash('sha256', $tokenPrueba), ':correo' => $correo]);

            $activadoId = confirmarVerificacionCuenta($conn, $tokenPrueba);
            $this->assertGreaterThan(0, $activadoId);

            $activo = $conn->query("SELECT activo FROM usuario WHERE id = {$activadoId}")->fetchColumn();
            $this->assertTrue(esVerdadero($activo), 'El usuario debe crearse activo tras verificar.');

            $clienteUid = (int) $conn->query("SELECT usuario_id FROM cliente WHERE correo = " . $conn->quote($correo))->fetchColumn();
            $this->assertSame($activadoId, $clienteUid, 'El cliente invitado debe vincularse tras verificar el correo.');
        } finally {
            $_SESSION['carrito'] = [];
            if ($pedidoId > 0) {
                $conn->prepare("DELETE FROM auditoria WHERE tabla = 'pedido' AND registro_id = :id")->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM pedido_historial_estado WHERE pedido_id = :id')->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM detallepedido WHERE id_pedido = :id')->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM pedido WHERE id = :id')->execute([':id' => $pedidoId]);
            }
            $conn->prepare('DELETE FROM cliente WHERE correo = :correo')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM auditoria WHERE usuario_id IN (SELECT id FROM usuario WHERE correo = :correo)')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM verificacion_correo WHERE lower(correo) = :correo')->execute([':correo' => $correo]);
            $conn->prepare('DELETE FROM usuario WHERE correo = :correo')->execute([':correo' => $correo]);
        }
    }

    public function testRegistrarAuditoriaConSavepointNoAbortaTransaccionPadre(): void
    {
        global $conn;

        $conn->beginTransaction();
        try {
            // Forzamos error de FK en usuario_id inexistente dentro de auditoria.
            registrarAuditoria($conn, 999999999, 'PRUEBA_SAVEPOINT', 'sistema', null, ['ok' => true]);
            // La transacción padre debe seguir operable sin SQLSTATE 25P02.
            $uno = (int) $conn->query('SELECT 1')->fetchColumn();
            $this->assertSame(1, $uno);
            $conn->rollBack();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            $this->fail('La transacción padre se abortó tras error en registrarAuditoria(): ' . $e->getMessage());
        }
    }

    public function testResetearUsuarioAdminNoEnviaPasswordEnClaroEnCorreo(): void
    {
        global $conn;
        require_once APP_ROOT . '/app/php/lib/admin_servicio.php';

        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $correo = "adminreset.{$sufijo}@example.com";
        $adminId = (int) $conn->query("SELECT id FROM usuario WHERE rol = 'ADMIN' AND activo = TRUE ORDER BY id LIMIT 1")->fetchColumn();
        $usuarioId = 0;

        try {
            $stmt = $conn->prepare(
                "INSERT INTO usuario (nombre, correo, password_hash, rol, activo)
                 VALUES (:nombre, :correo, :hash, 'CLIENTE', TRUE) RETURNING id"
            );
            $stmt->execute([
                ':nombre' => 'Cliente Reset Admin',
                ':correo' => $correo,
                ':hash'   => password_hash('Inicial123!', PASSWORD_DEFAULT),
            ]);
            $usuarioId = (int) $stmt->fetchColumn();

            $logPath = APP_ROOT . '/storage/mail.log';
            $tamAntes = is_file($logPath) ? filesize($logPath) : 0;

            $res = resetearUsuarioAdmin($conn, $adminId, $usuarioId);
            $this->assertSame($correo, $res['correo']);
            $this->assertCount(0, validarPassword($res['temporal']));

            $logNuevo = is_file($logPath) ? (string) file_get_contents($logPath, false, null, (int) $tamAntes) : '';
            $this->assertStringContainsString('restablecer.php?token=', $logNuevo);
            $this->assertFalse(
                str_contains($logNuevo, $res['temporal']),
                'El correo de reset administrativo no debe incluir la contraseña temporal en texto plano.'
            );
        } finally {
            if ($usuarioId > 0) {
                $conn->prepare('DELETE FROM auditoria WHERE usuario_id = :id OR (tabla = \'usuario\' AND registro_id = :id)')->execute([':id' => $usuarioId]);
                $conn->prepare('DELETE FROM password_reset WHERE usuario_id = :id')->execute([':id' => $usuarioId]);
                $conn->prepare('DELETE FROM usuario WHERE id = :id')->execute([':id' => $usuarioId]);
            }
        }
    }

    public function testCrearPedidoAutenticadoUsaCorreoDeCuentaYVinculaClientePropio(): void
    {
        global $conn;

        $sufijo = strtolower(bin2hex(random_bytes(4)));
        $correo = "autenticado.{$sufijo}@example.com";
        $prodId = (int) $conn->query('SELECT id FROM producto WHERE activo = TRUE AND stock_actual >= 2 ORDER BY id LIMIT 1')->fetchColumn();
        $usuarioId = 0;
        $pedidoId = 0;

        try {
            // Usuario CLIENTE existente sin fila cliente vinculada todavía, y con cliente invitado del mismo correo.
            $stmt = $conn->prepare(
                "INSERT INTO usuario (nombre, correo, password_hash, rol, activo)
                 VALUES (:nombre, :correo, :hash, 'CLIENTE', TRUE) RETURNING id"
            );
            $stmt->execute([
                ':nombre' => 'Cliente Demovido ' . $sufijo,
                ':correo' => $correo,
                ':hash'   => password_hash('Segura123!', PASSWORD_DEFAULT),
            ]);
            $usuarioId = (int) $stmt->fetchColumn();

            $conn->prepare(
                'INSERT INTO cliente (nombre, correo, telefono, consentimiento, activo, usuario_id)
                 VALUES (:nombre, :correo, NULL, TRUE, TRUE, NULL)'
            )->execute([':nombre' => 'Previo', ':correo' => $correo]);

            $_SESSION['carrito'] = [$prodId => 1];
            // Incluso si alguien intenta pasar otro correo en $datos, crearPedido debe usar el de la cuenta autenticada.
            $resultado = crearPedido($conn, [
                'nombre'             => 'Cliente Demovido ' . $sufijo,
                'correo'             => 'otro.suplantado@example.com',
                'telefono'           => '3150001122',
                'observaciones'      => '',
                'consentimiento'     => true,
                'acepta_cancelacion' => true,
            ], $usuarioId);
            $pedidoId = (int) $resultado['id'];

            $pedidosCuenta = pedidosDeUsuario($conn, $usuarioId);
            $this->assertCount(1, $pedidosCuenta, 'El pedido autenticado debe aparecer en el historial de la cuenta.');
            $this->assertSame($pedidoId, (int) $pedidosCuenta[0]['id']);

            $stmtCli = $conn->prepare('SELECT correo FROM cliente WHERE usuario_id = :uid');
            $stmtCli->execute([':uid' => $usuarioId]);
            $this->assertSame($correo, (string) $stmtCli->fetchColumn(), 'Debe asociar el correo de la cuenta, no el suplantado.');
        } finally {
            $_SESSION['carrito'] = [];
            if ($pedidoId > 0) {
                $conn->prepare("DELETE FROM auditoria WHERE tabla = 'pedido' AND registro_id = :id")->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM pedido_historial_estado WHERE pedido_id = :id')->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM detallepedido WHERE id_pedido = :id')->execute([':id' => $pedidoId]);
                $conn->prepare('DELETE FROM pedido WHERE id = :id')->execute([':id' => $pedidoId]);
            }
            $conn->prepare('DELETE FROM cliente WHERE correo IN (:c1, :c2)')->execute([':c1' => $correo, ':c2' => 'otro.suplantado@example.com']);
            if ($usuarioId > 0) {
                $conn->prepare('DELETE FROM auditoria WHERE usuario_id = :id')->execute([':id' => $usuarioId]);
                $conn->prepare('DELETE FROM usuario WHERE id = :id')->execute([':id' => $usuarioId]);
            }
        }
    }
}
