<?php
/**
 * BLOQUE B08 · SERVICIOS DE ADMINISTRACIÓN
 * Qué hace: validaciones y operaciones transaccionales del panel de administración.
 * Funciones: administradoresActivos(), editarUsuarioAdmin(), resetearUsuarioAdmin(),
 *            validarDatosProductoAdmin(), validarConfigTienda(), guardarConfigTienda().
 */
declare(strict_types=1);

require_once __DIR__ . '/config_sistema.php';
require_once __DIR__ . '/password_reset.php';

/** Cuenta administradores activos, excluyendo opcionalmente un id. */
function administradoresActivos(PDO $conn, ?int $excluir = null): int
{
    $sql = "SELECT COUNT(*) FROM usuario WHERE rol = 'ADMIN' AND activo = TRUE";
    $params = [];
    if ($excluir !== null) {
        $sql .= ' AND id <> :id';
        $params[':id'] = $excluir;
    }
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Edita nombre, rol y estado de un usuario con bloqueo sobre administradores.
 *
 * Si el administrador se edita a sí mismo, sincroniza su session_version actual.
 */
function editarUsuarioAdmin(PDO $conn, int $adminId, int $id, string $nombre, string $rol, bool $activo): void
{
    $nombre = trim($nombre);
    if ($id < 1 || mb_strlen($nombre) < 3 || mb_strlen($nombre) > 150) {
        throw new ReglaNegocioException('El nombre debe tener entre 3 y 150 caracteres.');
    }
    if (!in_array($rol, [ROL_CLIENTE, ROL_ENCARGADO, ROL_ADMIN], true)) {
        throw new ReglaNegocioException('Rol no válido.');
    }
    if ($id === $adminId && (!$activo || $rol !== ROL_ADMIN)) {
        throw new ReglaNegocioException('No puedes quitarte el rol de administrador ni desactivar tu propia cuenta.');
    }

    $conn->beginTransaction();
    try {
        // Bloqueamos administradores activos en orden determinista para impedir deadlocks.
        $conn->query("SELECT id FROM usuario WHERE rol = 'ADMIN' AND activo = TRUE ORDER BY id FOR UPDATE")->fetchAll();

        $stmt = $conn->prepare('SELECT rol, activo FROM usuario WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $anterior = $stmt->fetch();
        if ($anterior === false) {
            throw new ReglaNegocioException('El usuario no existe.');
        }

        if ($anterior['rol'] === ROL_ADMIN && ($rol !== ROL_ADMIN || !$activo) && administradoresActivos($conn, $id) === 0) {
            throw new ReglaNegocioException('Debe quedar al menos un administrador activo.');
        }

        $stmt = $conn->prepare(
            'UPDATE usuario
             SET nombre = :nombre, rol = :rol, activo = :activo,
                 session_version = session_version + 1
             WHERE id = :id
             RETURNING session_version'
        );
        $stmt->execute([
            ':nombre' => $nombre,
            ':rol'    => $rol,
            ':activo' => boolSql($activo),
            ':id'     => $id,
        ]);
        $nuevaVersion = (int) $stmt->fetchColumn();

        if ($id === $adminId) {
            $_SESSION['auth_session_version'] = $nuevaVersion;
        }

        registrarAuditoria($conn, $adminId, 'USUARIO_EDITADO', 'usuario', $id, [
            'rol_anterior' => $anterior['rol'],
            'rol_nuevo'    => $rol,
            'activo'       => $activo,
        ]);
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - editar usuario admin: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo actualizar el usuario.');
    }
}

/**
 * Restablece el acceso de un usuario generando contraseña temporal (mostrada una vez al admin)
 * y enviando al usuario un enlace seguro de restablecimiento (nunca la contraseña por correo).
 *
 * @return array{correo:string,temporal:string}
 */
function resetearUsuarioAdmin(PDO $conn, int $adminId, int $id): array
{
    if ($id === $adminId) {
        throw new ReglaNegocioException('Para cambiar tu propia contraseña usa "Cambiar mi contraseña" en Configuración.');
    }
    $stmt = $conn->prepare('SELECT nombre, correo, activo FROM usuario WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $cuenta = $stmt->fetch();
    if ($cuenta === false) {
        throw new ReglaNegocioException('El usuario no existe.');
    }
    if (!esVerdadero($cuenta['activo'])) {
        throw new ReglaNegocioException('No se puede resetear la contraseña de un usuario inactivo.');
    }

    $temporal = generarPasswordTemporal(12);
    $stmt = $conn->prepare(
        'UPDATE usuario
         SET password_hash = :hash, debe_cambiar_password = TRUE,
             session_version = session_version + 1
         WHERE id = :id'
    );
    $stmt->execute([':hash' => password_hash($temporal, PASSWORD_DEFAULT), ':id' => $id]);
    registrarAuditoria($conn, $adminId, 'PASSWORD_RESET_ADMIN', 'usuario', $id);

    $correo = (string) $cuenta['correo'];
    $token = crearTokenRecuperacion($conn, $id, $correo, false);
    $enlace = $token !== null ? url('restablecer.php?token=' . urlencode($token)) : url('recuperar.php');
    $html = plantillaCorreo(
        'Tu acceso fue restablecido',
        '<p>Hola, <strong>' . htmlspecialchars((string) $cuenta['nombre'], ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
        . '<p>Un administrador restableció tu acceso y cerró tus sesiones activas. '
        . 'Por seguridad nunca enviamos contraseñas por correo: usa el siguiente enlace de un solo uso (válido por 60 minutos) para definir tu nueva contraseña, o ingresa con la clave temporal entregada directamente por el administrador.</p>',
        $enlace,
        'Definir nueva contraseña'
    );
    enviarCorreo($correo, 'Restablecimiento de acceso — CoffeeAndtea', $html);

    return ['correo' => $correo, 'temporal' => $temporal];
}

/**
 * Valida todos los datos del formulario de producto antes de tocar archivos o BD.
 *
 * @param array<string, mixed> $datos
 * @return array<string, mixed>
 */
function validarDatosProductoAdmin(PDO $conn, array $datos): array
{
    $id = (int) ($datos['id'] ?? 0);
    $nombre = trim((string) ($datos['nombre'] ?? ''));
    $descripcion = trim((string) ($datos['descripcion'] ?? ''));
    $precio = filter_var(str_replace(',', '.', (string) ($datos['precio'] ?? '')), FILTER_VALIDATE_FLOAT);
    $stock = filter_var($datos['stock_actual'] ?? null, FILTER_VALIDATE_INT);
    $stockMinimo = filter_var($datos['stock_minimo'] ?? null, FILTER_VALIDATE_INT);
    $categoriaId = filter_var($datos['categoria_id'] ?? null, FILTER_VALIDATE_INT);
    $tiempo = trim((string) ($datos['tiempo_preparacion_min'] ?? ''));

    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) {
        throw new ReglaNegocioException('El nombre del producto debe tener entre 2 y 150 caracteres.');
    }
    if (mb_strlen($descripcion) > 1000) {
        throw new ReglaNegocioException('La descripción no puede superar 1000 caracteres.');
    }
    if ($precio === false || $precio <= 0) {
        throw new ReglaNegocioException('El precio debe ser mayor que cero.');
    }
    if ($stock === false || $stock < 0) {
        throw new ReglaNegocioException('El stock debe ser un entero mayor o igual a cero.');
    }
    if ($stockMinimo === false || $stockMinimo < 0) {
        throw new ReglaNegocioException('El stock mínimo debe ser un entero mayor o igual a cero.');
    }
    if ($categoriaId === false || $categoriaId < 1) {
        throw new ReglaNegocioException('Selecciona una categoría.');
    }

    $tiempoValor = null;
    if ($tiempo !== '') {
        $tiempoInt = filter_var($tiempo, FILTER_VALIDATE_INT);
        if ($tiempoInt === false || $tiempoInt < 1 || $tiempoInt > 240) {
            throw new ReglaNegocioException('El tiempo de preparación debe estar entre 1 y 240 minutos.');
        }
        $tiempoValor = $tiempoInt;
    }

    $stmt = $conn->prepare('SELECT 1 FROM categoria WHERE id = :id AND activo = TRUE');
    $stmt->execute([':id' => $categoriaId]);
    if ($stmt->fetchColumn() === false) {
        throw new ReglaNegocioException('La categoría seleccionada no existe o está inactiva.');
    }

    return [
        'id'                     => $id,
        'nombre'                 => $nombre,
        'descripcion'            => $descripcion,
        'precio'                 => (float) $precio,
        'stock'                  => (int) $stock,
        'stock_minimo'           => (int) $stockMinimo,
        'categoria_id'           => (int) $categoriaId,
        'tiempo_preparacion_min' => $tiempoValor,
        'activo'                 => !empty($datos['activo']),
        'destacado'              => !empty($datos['destacado']),
        'quitar_imagen'          => !empty($datos['quitar_imagen']),
    ];
}

/**
 * Valida y normaliza los parámetros del formulario de configuración de la tienda.
 *
 * @param array<string, mixed> $datos
 * @return array<string, string>
 */
function validarConfigTienda(array $datos): array
{
    $limpio = [];

    if (array_key_exists('nombre_tienda', $datos)) {
        $valor = trim((string) $datos['nombre_tienda']);
        if (mb_strlen($valor) < 2 || mb_strlen($valor) > 100) {
            throw new ReglaNegocioException('El nombre de la tienda debe tener entre 2 y 100 caracteres.');
        }
        $limpio['nombre_tienda'] = $valor;
    }

    $enteros = [
        'tiempo_estimado_pedidos_min'      => [1, 240, 'El tiempo de respaldo debe estar entre 1 y 240 minutos.'],
        'capacidad_preparacion_simultanea' => [1, 10, 'La capacidad simultánea debe estar entre 1 y 10.'],
        'buffer_preparacion_porcentaje'    => [0, 100, 'El buffer de seguridad debe estar entre 0 y 100 %.'],
    ];
    foreach ($enteros as $clave => [$min, $max, $mensaje]) {
        if (array_key_exists($clave, $datos)) {
            $valor = filter_var(trim((string) $datos[$clave]), FILTER_VALIDATE_INT);
            if ($valor === false || $valor < $min || $valor > $max) {
                throw new ReglaNegocioException($mensaje);
            }
            $limpio[$clave] = (string) $valor;
        }
    }

    if (array_key_exists('direccion_tienda', $datos)) {
        $valor = trim((string) $datos['direccion_tienda']);
        if (mb_strlen($valor) > 255) {
            throw new ReglaNegocioException('La dirección no puede superar 255 caracteres.');
        }
        $limpio['direccion_tienda'] = $valor;
    }

    if (array_key_exists('telefono_tienda', $datos)) {
        $valor = trim((string) $datos['telefono_tienda']);
        if (!telefonoValido($valor)) {
            throw new ReglaNegocioException('El teléfono de la tienda no es válido.');
        }
        $limpio['telefono_tienda'] = $valor;
    }

    if (array_key_exists('correo_contacto', $datos)) {
        $valor = mb_strtolower(trim((string) $datos['correo_contacto']), 'UTF-8');
        if ($valor !== '' && (!filter_var($valor, FILTER_VALIDATE_EMAIL) || mb_strlen($valor) > 150)) {
            throw new ReglaNegocioException('El correo de contacto no es válido.');
        }
        $limpio['correo_contacto'] = $valor;
    }

    if (array_key_exists('horario_tienda', $datos)) {
        $valor = trim((string) $datos['horario_tienda']);
        if (mb_strlen($valor) > 150) {
            throw new ReglaNegocioException('El horario no puede superar 150 caracteres.');
        }
        $limpio['horario_tienda'] = $valor;
    }

    if (array_key_exists('moneda', $datos)) {
        $valor = strtoupper(trim((string) $datos['moneda']));
        if ($valor === '' || mb_strlen($valor) > 10) {
            throw new ReglaNegocioException('La moneda configurada no es válida.');
        }
        $limpio['moneda'] = $valor;
    }

    if (array_key_exists('video_presentacion_url', $datos)) {
        $valor = trim((string) $datos['video_presentacion_url']);
        if ($valor !== '' && normalizarUrlVideo($valor) === null) {
            throw new ReglaNegocioException('El enlace del video debe ser de YouTube o Google Drive.');
        }
        $limpio['video_presentacion_url'] = $valor;
    }

    return $limpio;
}

/** Valida y persiste la configuración de la tienda de forma atómica. */
function guardarConfigTienda(PDO $conn, array $datos, bool $paginaAbierta, int $adminId): void
{
    $limpio = validarConfigTienda($datos);
    $abierta = $paginaAbierta ? 'true' : 'false';

    $conn->beginTransaction();
    try {
        foreach ($limpio as $clave => $valor) {
            guardarConfigSistema($conn, $clave, $valor);
        }
        guardarConfigSistema($conn, 'pagina_abierta', $abierta);
        registrarAuditoria($conn, $adminId, 'CONFIG_ACTUALIZADA', 'config_sistema', null, [
            'pagina_abierta' => $abierta,
        ]);
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof ReglaNegocioException) {
            throw $e;
        }
        error_log('CoffeeAndtea - guardar configuración: ' . $e->getMessage());
        throw new ReglaNegocioException('No se pudo guardar la configuración.');
    }
}
