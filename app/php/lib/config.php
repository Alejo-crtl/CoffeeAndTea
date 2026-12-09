<?php
/**
 * BLOQUE B01 · NÚCLEO
 * Qué hace: carga .env, resuelve URLs base y configuración del entorno.
 * Funciones: env(), envBool(), cargarEntorno(), urlBase(), url(), zonaHorariaApp().
 * Páginas: todas (se carga desde bootstrap.php).
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__, 3));
}

/** Lee una variable de entorno con valor por defecto. */
function env(string $clave, ?string $porDefecto = null): ?string
{
    $valor = $_ENV[$clave] ?? $_SERVER[$clave] ?? getenv($clave);
    if ($valor === false || $valor === null || $valor === '') {
        return $porDefecto;
    }
    return (string) $valor;
}

/** Interpreta un valor booleano del entorno. */
function envBool(string $clave, bool $porDefecto = false): bool
{
    $valor = env($clave);
    if ($valor === null) {
        return $porDefecto;
    }
    return in_array(strtolower(trim($valor)), ['1', 'true', 'si', 'sí', 'yes', 'on'], true);
}

/**
 * Carga el .env una sola vez.
 *
 * Formato admitido: CLAVE=valor, comentarios con # y valores entre comillas.
 */
function cargarEntorno(string $ruta): void
{
    static $cargado = false;
    if ($cargado || !is_file($ruta) || !is_readable($ruta)) {
        return;
    }
    $cargado = true;

    $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lineas === false) {
        return;
    }

    foreach ($lineas as $linea) {
        $linea = trim($linea);
        if ($linea === '' || str_starts_with($linea, '#')) {
            continue;
        }
        $posicion = strpos($linea, '=');
        if ($posicion === false) {
            continue;
        }
        $clave = trim(substr($linea, 0, $posicion));
        $valor = trim(substr($linea, $posicion + 1));

        if ($clave === '' || !preg_match('/^[A-Z0-9_]+$/i', $clave)) {
            continue;
        }
        if (strlen($valor) >= 2) {
            $primero = $valor[0];
            $ultimo = $valor[strlen($valor) - 1];
            if (($primero === '"' && $ultimo === '"') || ($primero === "'" && $ultimo === "'")) {
                $valor = substr($valor, 1, -1);
                if ($primero === '"') {
                    $valor = stripcslashes($valor);
                }
            }
        }

        $yaDefinida = array_key_exists($clave, $_ENV)
            || array_key_exists($clave, $_SERVER)
            || getenv($clave) !== false;
        if ($yaDefinida) {
            continue;
        }

        $_ENV[$clave] = $valor;
        putenv($clave . '=' . $valor);
        $_SERVER[$clave] = $valor;
    }
}

cargarEntorno(APP_ROOT . '/.env');

/** URL base pública del sitio (nunca confía en un Host header arbitrario). */
function urlBase(): string
{
    $configurada = env('APP_BASE_URL');
    if ($configurada !== null && trim($configurada) !== '') {
        return rtrim(trim($configurada), '/') . '/';
    }

    $confiarProxy = envBool('APP_CONFIAR_PROXY', false);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($confiarProxy && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    $host = 'localhost';
    $permitidosRaw = (string) env('APP_ALLOWED_HOSTS', '');
    $permitidos = array_values(array_filter(array_map(
        static fn(string $h): string => strtolower(trim($h)),
        explode(',', $permitidosRaw)
    )));
    $hostCabecera = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($permitidos !== [] && in_array($hostCabecera, $permitidos, true)) {
        $host = $hostCabecera;
    } else {
        $serverName = trim((string) ($_SERVER['SERVER_NAME'] ?? ''));
        $serverPort = (string) ($_SERVER['SERVER_PORT'] ?? '');
        if ($serverName !== '' && preg_match('/^(?:\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)$/', $serverName) === 1) {
            $host = $serverName;
            if ($serverPort !== '' && ctype_digit($serverPort)
                && !(($https && $serverPort === '443') || (!$https && $serverPort === '80'))) {
                $host .= ':' . $serverPort;
            }
        }
    }

    $directorio = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $directorio = rtrim($directorio, '/') . '/';
    return ($https ? 'https://' : 'http://') . $host . ($directorio === '//' ? '/' : $directorio);
}

/** URL absoluta a partir de una ruta relativa del proyecto. */
function url(string $ruta = ''): string
{
    return urlBase() . ltrim($ruta, '/');
}

/** Zona horaria configurada. */
function zonaHorariaApp(): string
{
    $zona = env('APP_TIMEZONE', 'America/Bogota') ?? 'America/Bogota';
    return in_array($zona, timezone_identifiers_list(), true) ? $zona : 'America/Bogota';
}

/** Indica si la aplicación está en producción. */
function esProduccion(): bool
{
    return strtolower((string) env('APP_ENV', 'production')) === 'production';
}

/** Indica si se muestran errores detallados. */
function depuracionActiva(): bool
{
    return envBool('APP_DEBUG', false) && !esProduccion();
}

/** Indica si los anexos técnicos son descargables sin autenticación. */
function anexosPublicosActivos(): bool
{
    return envBool('APP_ANEXOS_PUBLICOS', !esProduccion());
}
