<?php
/**
 * BLOQUE B02 · AUTENTICACIÓN Y CUENTAS
 * Qué hace: registro y actualización del cliente vinculado a un usuario.
 * Funciones: registrarCuentaCliente(), clienteDeUsuario(), actualizarPerfilCliente().
 * Tablas: usuario, cliente.
 * Páginas: registro.php, cuenta.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/correo.php';

/** Devuelve el cliente vinculado a una cuenta. */
function clienteDeUsuario(PDO $conn, int $usuarioId): ?array
{
    $stmt = $conn->prepare('SELECT * FROM cliente WHERE usuario_id = :id LIMIT 1');
    $stmt->execute([':id' => $usuarioId]);
    $fila = $stmt->fetch();
    return $fila === false ? null : $fila;
}

/**
 * Crea una cuenta CLIENTE y la vincula con el registro de cliente.
 *
 * @param array{nombre:string,correo:string,telefono:string,password:string,password2:string,consentimiento:bool} $datos
 */
function registrarCuentaCliente(PDO $conn, array $datos): int
{
    $nombre = trim($datos['nombre'] ?? '');
    $correo = mb_strtolower(trim($datos['correo'] ?? ''), 'UTF-8');
    $telefono = trim($datos['telefono'] ?? '');
    $password = (string) ($datos['password'] ?? '');
    $password2 = (string) ($datos['password2'] ?? '');
    $consentimiento = !empty($datos['consentimiento']);

    $errores = [];
    $campos = [];
    if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 150) {
        $mensaje = 'Escribe tu nombre completo.';
        $errores[] = $mensaje;
        $campos['nombre'] = $mensaje;
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
        $mensaje = 'Escribe un correo electrónico válido.';
        $errores[] = $mensaje;
        $campos['correo'] = $mensaje;
    }
    if (!telefonoValido($telefono)) {
        $mensaje = 'Escribe un teléfono válido (solo números, espacios, +, - y paréntesis).';
        $errores[] = $mensaje;
        $campos['telefono'] = $mensaje;
    }
    foreach (validarPassword($password) as $mensaje) {
        $errores[] = $mensaje;
        $campos['password'] = $mensaje;
    }
    if ($password !== $password2) {
        $mensaje = 'Las contraseñas no coinciden.';
        $errores[] = $mensaje;
        $campos['password2'] = $mensaje;
    }
    if (!$consentimiento) {
        $mensaje = 'Debes autorizar el tratamiento de tus datos.';
        $errores[] = $mensaje;
        $campos['consentimiento'] = $mensaje;
    }
    if ($errores !== []) {
        throw new ValidacionException(implode(' ', $errores), $campos);
    }

    $stmt = $conn->prepare('SELECT id FROM usuario WHERE lower(correo) = :correo LIMIT 1');
    $stmt->execute([':correo' => $correo]);
    if ($stmt->fetchColumn() !== false) {
        throw new ValidacionException(
            'Ya existe una cuenta con ese correo. Inicia sesión o recupera tu contraseña.',
            ['correo' => 'Ya existe una cuenta con ese correo.']
        );
    }

    $requiereVerificacion = false;
    $enviarCorreoVerificacion = false;
    $tokenVerificacion = '';
    $usuarioId = 0;
    $hashPassword = password_hash($password, PASSWORD_DEFAULT);

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare('SELECT id, usuario_id FROM cliente WHERE lower(correo) = :correo FOR UPDATE');
        $stmt->execute([':correo' => $correo]);
        $cliente = $stmt->fetch();

        $tieneHistorialInvitado = false;
        if ($cliente !== false) {
            if ($cliente['usuario_id'] !== null) {
                throw new ReglaNegocioException('Ese correo ya está vinculado a otra cuenta.');
            }
            $stmtPed = $conn->prepare('SELECT 1 FROM pedido WHERE cliente_id = :id LIMIT 1');
            $stmtPed->execute([':id' => (int) $cliente['id']]);
            $tieneHistorialInvitado = $stmtPed->fetchColumn() !== false;
        }

        if ($tieneHistorialInvitado) {
            // No creamos el usuario hasta confirmar la titularidad del correo (evita bloqueo DoS del invitado).
            $requiereVerificacion = true;
            $stmtReciente = $conn->prepare(
                "SELECT COUNT(*) FROM verificacion_correo
                 WHERE lower(correo) = :correo
                   AND creado_en > CURRENT_TIMESTAMP - INTERVAL '60 seconds'"
            );
            $stmtReciente->execute([':correo' => $correo]);
            if ((int) $stmtReciente->fetchColumn() === 0) {
                $conn->prepare('UPDATE verificacion_correo SET usado_en = CURRENT_TIMESTAMP WHERE lower(correo) = :correo AND usado_en IS NULL')
                    ->execute([':correo' => $correo]);

                $tokenVerificacion = bin2hex(random_bytes(32));
                $stmt = $conn->prepare(
                    "INSERT INTO verificacion_correo (correo, password_hash, token_hash, nombre, telefono, expira_en)
                     VALUES (:correo, :hash, :token_hash, :nombre, :telefono, CURRENT_TIMESTAMP + INTERVAL '60 minutes')"
                );
                $stmt->execute([
                    ':correo'     => $correo,
                    ':hash'       => $hashPassword,
                    ':token_hash' => hash('sha256', $tokenVerificacion),
                    ':nombre'     => $nombre,
                    ':telefono'   => $telefono !== '' ? $telefono : null,
                ]);
                $enviarCorreoVerificacion = true;
                registrarAuditoria($conn, null, 'CUENTA_PENDIENTE_VERIFICACION', 'cliente', (int) $cliente['id'], [
                    'correo' => $correo,
                ]);
            }
        } else {
            $stmt = $conn->prepare(
                'INSERT INTO usuario (nombre, correo, password_hash, rol, activo)
                 VALUES (:nombre, :correo, :hash, \'CLIENTE\', TRUE)
                 RETURNING id'
            );
            $stmt->execute([
                ':nombre' => $nombre,
                ':correo' => $correo,
                ':hash'   => $hashPassword,
            ]);
            $usuarioId = (int) $stmt->fetchColumn();

            if ($cliente === false) {
                $stmt = $conn->prepare(
                    'INSERT INTO cliente (nombre, correo, telefono, consentimiento, activo, usuario_id, reclamado_en)
                     VALUES (:nombre, :correo, :telefono, TRUE, TRUE, :usuario_id, CURRENT_TIMESTAMP)'
                );
                $stmt->execute([
                    ':nombre'     => $nombre,
                    ':correo'     => $correo,
                    ':telefono'   => $telefono !== '' ? $telefono : null,
                    ':usuario_id' => $usuarioId,
                ]);
            } else {
                $stmt = $conn->prepare(
                    'UPDATE cliente
                     SET usuario_id = :usuario_id, reclamado_en = CURRENT_TIMESTAMP,
                         nombre = :nombre, telefono = :telefono
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':usuario_id' => $usuarioId,
                    ':nombre'     => $nombre,
                    ':telefono'   => $telefono !== '' ? $telefono : null,
                    ':id'         => (int) $cliente['id'],
                ]);
            }
            registrarAuditoria($conn, $usuarioId, 'CUENTA_CREADA', 'usuario', $usuarioId, ['correo' => $correo]);
        }

        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - registro: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo crear la cuenta. Inténtalo de nuevo.');
    }

    if ($requiereVerificacion) {
        if ($enviarCorreoVerificacion) {
            $enlace = url('verificar-cuenta.php?token=' . urlencode($tokenVerificacion));
            $html = plantillaCorreo(
                'Confirma tu correo electrónico',
                '<p>Hola, <strong>' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
                . '<p>Encontramos pedidos previos realizados como invitado con este correo. '
                . 'Por seguridad, confirma que eres el titular para activar tu cuenta y vincular tu historial.</p>'
                . '<p>El enlace vence en 60 minutos y solo puede usarse una vez.</p>',
                $enlace,
                'Confirmar mi cuenta'
            );
            enviarCorreo($correo, 'Confirma tu cuenta de CoffeeAndtea', $html);
        }
        throw new VerificacionPendienteException(
            'Este correo ya tiene pedidos como invitado. Enviamos un enlace de confirmación a tu correo para activar tu cuenta y proteger tu historial.'
        );
    }

    $html = plantillaCorreo(
        'Tu cuenta está lista',
        '<p>Hola, <strong>' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
        . '<p>Tu cuenta de CoffeeAndtea se creó correctamente. Ya puedes consultar tus pedidos y repetir tus favoritos.</p>'
        . '<p>Recuerda: el pago se realiza en el mostrador al recoger.</p>',
        url('login.php'),
        'Ingresar a mi cuenta'
    );
    enviarCorreo($correo, 'Bienvenido a CoffeeAndtea', $html);

    return $usuarioId;
}

/** Confirma un token de verificación, crea el usuario activo y vincula el cliente histórico. */
function confirmarVerificacionCuenta(PDO $conn, string $token): int
{
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        throw new ReglaNegocioException('El enlace de verificación no es válido o ya venció.');
    }

    $hash = hash('sha256', $token);
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare(
            "SELECT id, correo, password_hash, nombre, telefono
             FROM verificacion_correo
             WHERE token_hash = :hash
               AND usado_en IS NULL
               AND expira_en > CURRENT_TIMESTAMP
             ORDER BY id DESC LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([':hash' => $hash]);
        $fila = $stmt->fetch();
        if ($fila === false) {
            throw new ReglaNegocioException('El enlace de verificación no es válido o ya venció.');
        }

        $correo = mb_strtolower((string) $fila['correo'], 'UTF-8');
        $stmt = $conn->prepare('UPDATE verificacion_correo SET usado_en = CURRENT_TIMESTAMP WHERE id = :id AND usado_en IS NULL');
        $stmt->execute([':id' => (int) $fila['id']]);
        if ($stmt->rowCount() !== 1) {
            throw new ReglaNegocioException('Este enlace de verificación ya fue utilizado.');
        }

        $stmtUsr = $conn->prepare('SELECT id FROM usuario WHERE lower(correo) = :correo LIMIT 1');
        $stmtUsr->execute([':correo' => $correo]);
        if ($stmtUsr->fetchColumn() !== false) {
            throw new ReglaNegocioException('Ya existe una cuenta registrada con este correo.');
        }

        $stmt = $conn->prepare(
            "INSERT INTO usuario (nombre, correo, password_hash, rol, activo)
             VALUES (:nombre, :correo, :hash, 'CLIENTE', TRUE)
             RETURNING id"
        );
        $stmt->execute([
            ':nombre' => (string) $fila['nombre'],
            ':correo' => $correo,
            ':hash'   => (string) $fila['password_hash'],
        ]);
        $usuarioId = (int) $stmt->fetchColumn();

        $stmt = $conn->prepare('SELECT id, usuario_id FROM cliente WHERE lower(correo) = :correo FOR UPDATE');
        $stmt->execute([':correo' => $correo]);
        $cliente = $stmt->fetch();
        if ($cliente !== false && $cliente['usuario_id'] === null) {
            $stmt = $conn->prepare(
                'UPDATE cliente
                 SET usuario_id = :uid, reclamado_en = CURRENT_TIMESTAMP,
                     nombre = :nombre, telefono = COALESCE(:telefono, telefono), consentimiento = TRUE
                 WHERE id = :id'
            );
            $stmt->execute([
                ':uid'      => $usuarioId,
                ':nombre'   => (string) $fila['nombre'],
                ':telefono' => $fila['telefono'] !== null && $fila['telefono'] !== '' ? (string) $fila['telefono'] : null,
                ':id'       => (int) $cliente['id'],
            ]);
        } elseif ($cliente === false) {
            $stmt = $conn->prepare(
                'INSERT INTO cliente (nombre, correo, telefono, consentimiento, activo, usuario_id, reclamado_en)
                 VALUES (:nombre, :correo, :telefono, TRUE, TRUE, :uid, CURRENT_TIMESTAMP)'
            );
            $stmt->execute([
                ':nombre'   => (string) $fila['nombre'],
                ':correo'   => $correo,
                ':telefono' => $fila['telefono'] !== null && $fila['telefono'] !== '' ? (string) $fila['telefono'] : null,
                ':uid'      => $usuarioId,
            ]);
        }

        registrarAuditoria($conn, $usuarioId, 'CUENTA_VERIFICADA', 'usuario', $usuarioId, [
            'correo' => $correo,
        ]);
        $conn->commit();
        return $usuarioId;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - verificar cuenta: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo confirmar tu cuenta. Inténtalo de nuevo.');
    }
}

/** Actualiza nombre y teléfono del cliente y su cuenta. */
function actualizarPerfilCliente(PDO $conn, int $usuarioId, string $nombre, string $telefono): void
{
    $nombre = trim($nombre);
    $telefono = trim($telefono);
    if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 150) {
        throw new ReglaNegocioException('Escribe tu nombre completo.');
    }
    if (!telefonoValido($telefono)) {
        throw new ReglaNegocioException('Escribe un teléfono válido (solo números, espacios, +, - y paréntesis).');
    }

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare('UPDATE usuario SET nombre = :nombre WHERE id = :id');
        $stmt->execute([':nombre' => $nombre, ':id' => $usuarioId]);

        $stmt = $conn->prepare(
            'UPDATE cliente SET nombre = :nombre, telefono = :telefono WHERE usuario_id = :usuario_id'
        );
        $stmt->execute([
            ':nombre'     => $nombre,
            ':telefono'   => $telefono !== '' ? $telefono : null,
            ':usuario_id' => $usuarioId,
        ]);

        registrarAuditoria($conn, $usuarioId, 'PERFIL_ACTUALIZADO', 'usuario', $usuarioId);
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - perfil: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo actualizar tu perfil.');
    }
}
