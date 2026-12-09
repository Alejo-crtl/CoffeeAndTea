<?php
/**
 * BLOQUE B01 · CONFIGURACIÓN DEL SISTEMA
 * Qué hace: lectura y escritura de parámetros persistentes en config_sistema.
 * Funciones: configSistema(), guardarConfigSistema().
 */
declare(strict_types=1);

/** Lee un valor de configuración del sistema. */
function configSistema(PDO $conn, string $clave, ?string $porDefecto = null): ?string
{
    try {
        $stmt = $conn->prepare('SELECT valor FROM config_sistema WHERE clave = :clave LIMIT 1');
        $stmt->execute([':clave' => $clave]);
        $valor = $stmt->fetchColumn();
        return $valor === false ? $porDefecto : (string) $valor;
    } catch (Throwable $e) {
        error_log('CoffeeAndtea - configuración: ' . $e->getMessage());
        return $porDefecto;
    }
}

/** Guarda o actualiza un valor de configuración. */
function guardarConfigSistema(PDO $conn, string $clave, string $valor, ?string $descripcion = null): void
{
    $stmt = $conn->prepare(
        'INSERT INTO config_sistema (clave, valor, descripcion)
         VALUES (:clave, :valor, :descripcion)
         ON CONFLICT (clave) DO UPDATE SET valor = EXCLUDED.valor,
             descripcion = COALESCE(EXCLUDED.descripcion, config_sistema.descripcion)'
    );
    $stmt->execute([':clave' => $clave, ':valor' => $valor, ':descripcion' => $descripcion]);
}
