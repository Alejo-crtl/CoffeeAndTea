<?php
/**
 * BLOQUE B12 · PRUEBAS Y QA
 * Qué hace: pruebas unitarias de seguridad, precedencia de entorno,
 *          validación CSV/fechas, SMTP y reglas de configuración.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/php/lib/reportes.php';
require_once dirname(__DIR__, 2) . '/app/php/lib/correo.php';

final class SeguridadYConfigTest extends CasoBase
{
    public function testEnvDelSistemaTienePrecedenciaSobreArchivoDotEnvConGpcs(): void
    {
        $script = <<<'PHP'
<?php
require 'app/php/lib/config.php';
echo env('APP_BASE_URL', '');
PHP;
        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $entorno = getenv();
        if (!is_array($entorno)) {
            $entorno = [];
        }
        $entorno['APP_BASE_URL'] = 'http://127.0.0.1:9999/';
        $comando = [PHP_BINARY, '-d', 'variables_order=GPCS'];
        $proceso = proc_open($comando, $descriptor, $pipes, APP_ROOT, $entorno);
        $this->assertTrue(is_resource($proceso), 'No se pudo lanzar subproceso PHP.');

        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $salida = trim((string) stream_get_contents($pipes[1]));
        $err = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigo = proc_close($proceso);

        $this->assertSame(0, $codigo, 'Subproceso falló: ' . $err);
        $this->assertSame('http://127.0.0.1:9999/', $salida);
    }

    public function testUrlVolverRechazaRedireccionesExternasYControlChars(): void
    {
        $postPrevio = $_POST;
        $getPrevio = $_GET;
        try {
            $_GET = [];
            foreach (['//evil.com', '/\\evil.com', "https://evil.com", "/ok\r\nX-Injected: 1", "/ok\nbarra"] as $malo) {
                $_POST = ['volver' => $malo];
                $this->assertSame('/carrito.php', urlVolver('/carrito.php'), "Debió rechazar: {$malo}");
            }
            $_POST = ['volver' => '/index.php?categoria=2#menu'];
            $this->assertSame('/index.php?categoria=2#menu', urlVolver('/carrito.php'));
        } finally {
            $_POST = $postPrevio;
            $_GET = $getPrevio;
        }
    }

    public function testEscaparCeldaCsvNeutralizaFormulas(): void
    {
        $this->assertTrue(function_exists('escaparCeldaCsv'), 'Falta función escaparCeldaCsv()');
        $this->assertSame("'=CMD|' /C calc'!A0", escaparCeldaCsv("=CMD|' /C calc'!A0"));
        $this->assertSame("'+1+1", escaparCeldaCsv('+1+1'));
        $this->assertSame("'-2+3", escaparCeldaCsv('-2+3'));
        $this->assertSame("'@SUM(A1:A2)", escaparCeldaCsv('@SUM(A1:A2)'));
        $this->assertSame("'\t=1", escaparCeldaCsv("\t=1"));
        $this->assertSame("'\r=1", escaparCeldaCsv("\r=1"));
        $this->assertSame('Juan Pérez', escaparCeldaCsv('Juan Pérez'));
        $this->assertSame('12500,00', escaparCeldaCsv('12500,00'));
    }

    public function testValidarFechaIsoRechazaFechasInexistentes(): void
    {
        $this->assertTrue(function_exists('validarFechaIso'), 'Falta función validarFechaIso()');
        $this->assertSame('2026-02-28', validarFechaIso('2026-02-28', '2026-12-09'));
        $this->assertSame('2024-02-29', validarFechaIso('2024-02-29', '2026-12-09'));
        $this->assertSame('2026-12-09', validarFechaIso('2026-02-31', '2026-12-09'));
        $this->assertSame('2026-12-09', validarFechaIso('2026-13-01', '2026-12-09'));
        $this->assertSame('2026-12-09', validarFechaIso('invalida', '2026-12-09'));
    }

    public function testConsultarProcedimientoRechazaNombreInvalido(): void
    {
        global $conn;
        $lanzo = false;
        try {
            consultarProcedimiento($conn, 'sp_reporte_ventas_diarias(); DROP TABLE pedido; --', []);
        } catch (InvalidArgumentException $e) {
            $lanzo = true;
        }
        $this->assertTrue($lanzo, 'consultarProcedimiento() debe rechazar nombres que no sean identificadores SQL válidos.');
    }

    public function testMensajeSmtpUsaCrlfEstrictoYRechazaInyeccionCabeceras(): void
    {
        $this->assertTrue(function_exists('construirMensajeSmtp'), 'Falta función construirMensajeSmtp()');
        $mensaje = construirMensajeSmtp(
            'noreply@coffeeandtea.local',
            'CoffeeAndtea',
            'cliente@example.com',
            'Prueba CRLF',
            '<p>Hola</p>',
            'Hola'
        );
        // No debe contener LF suelto sin CR precedente.
        $sinCrlf = str_replace("\r\n", '', $mensaje);
        $this->assertFalse(str_contains($sinCrlf, "\n"), 'El mensaje SMTP contiene LF sueltos en lugar de CRLF.');
        $this->assertStringContainsString("MIME-Version: 1.0\r\n", $mensaje);

        $rechazo = false;
        try {
            construirMensajeSmtp(
                "remitente@example.com\r\nBcc: atacante@example.com",
                'CoffeeAndtea',
                'cliente@example.com',
                'Asunto',
                '<p>Hola</p>'
            );
        } catch (InvalidArgumentException $e) {
            $rechazo = true;
        }
        $this->assertTrue($rechazo, 'Debe rechazarse un remitente con inyección CRLF.');
    }

    public function testValidarConfigTiendaRechazaValoresInvalidos(): void
    {
        $ruta = APP_ROOT . '/app/php/lib/admin_servicio.php';
        $this->assertTrue(is_file($ruta), 'Falta app/php/lib/admin_servicio.php');
        require_once $ruta;

        $falloTiempo = false;
        try {
            validarConfigTienda(['tiempo_estimado_pedidos_min' => '-5']);
        } catch (ReglaNegocioException $e) {
            $falloTiempo = true;
        }
        $this->assertTrue($falloTiempo, 'Debe rechazar tiempo_estimado_pedidos_min negativo.');

        $falloCapacidad = false;
        try {
            validarConfigTienda(['capacidad_preparacion_simultanea' => '99']);
        } catch (ReglaNegocioException $e) {
            $falloCapacidad = true;
        }
        $this->assertTrue($falloCapacidad, 'Debe rechazar capacidad_preparacion_simultanea fuera de 1..10.');

        $falloCorreo = false;
        try {
            validarConfigTienda(['correo_contacto' => 'no-es-correo']);
        } catch (ReglaNegocioException $e) {
            $falloCorreo = true;
        }
        $this->assertTrue($falloCorreo, 'Debe rechazar correo_contacto inválido.');

        $limpio = validarConfigTienda([
            'nombre_tienda'                    => 'CoffeeAndtea',
            'tiempo_estimado_pedidos_min'      => '15',
            'capacidad_preparacion_simultanea' => '3',
            'buffer_preparacion_porcentaje'    => '10',
            'correo_contacto'                  => 'hola@coffeeandtea.local',
        ]);
        $this->assertSame('15', $limpio['tiempo_estimado_pedidos_min']);
        $this->assertSame('3', $limpio['capacidad_preparacion_simultanea']);
    }

    public function testUrlBaseNoConfiaEnHostHeaderArbitrarioSinAppBaseUrl(): void
    {
        $script = <<<'PHP'
<?php
$_ENV['APP_BASE_URL'] = '';
$_SERVER['APP_BASE_URL'] = '';
putenv('APP_BASE_URL=');
$_SERVER['HTTP_HOST'] = 'evil.example';
$_SERVER['SERVER_NAME'] = 'coffeeandtea.local';
$_SERVER['SCRIPT_NAME'] = '/index.php';
require 'app/php/lib/config.php';
echo urlBase();
PHP;
        $descriptor = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $entorno = getenv();
        if (!is_array($entorno)) {
            $entorno = [];
        }
        unset($entorno['APP_BASE_URL']);
        $proceso = proc_open([PHP_BINARY, '-d', 'variables_order=GPCS'], $descriptor, $pipes, APP_ROOT, $entorno);
        $this->assertTrue(is_resource($proceso));
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $salida = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proceso);

        $this->assertFalse(str_contains($salida, 'evil.example'), 'urlBase() no debe usar un HTTP_HOST arbitrario: ' . $salida);
    }

    public function testEntradaRaizRedirigeAPublicSinInyeccionCabeceras(): void
    {
        $this->assertTrue(is_file(APP_ROOT . '/index.php'), 'Debe existir index.php en la raíz.');
        $this->assertTrue(is_file(APP_ROOT . '/.htaccess'), 'Debe existir .htaccess protector en la raíz.');

        $script = <<<'PHP'
<?php
$_SERVER['SCRIPT_NAME'] = '/CoffeeAndtea/index.php';
$_SERVER['QUERY_STRING'] = "categoria=2\r\nX-Injected: 1";
require 'index.php';
PHP;
        $descriptor = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proceso = proc_open([PHP_BINARY], $descriptor, $pipes, APP_ROOT);
        $this->assertTrue(is_resource($proceso));
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $salida = (string) stream_get_contents($pipes[1]);
        $err = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigo = proc_close($proceso);

        $this->assertSame(0, $codigo, 'index.php raíz falló: ' . $err);
        $this->assertStringContainsString('href="/CoffeeAndtea/public/index.php?categoria=2', $salida);
        $this->assertFalse(str_contains($salida, "\r") || str_contains($salida, "\n"), 'El destino no debe contener saltos de línea.');
    }

    public function testIntegridadDocumentacionYEsquema(): void
    {
        require_once APP_ROOT . '/app/php/lib/anexos.php';

        $hashSchema = hash_file('sha256', APP_ROOT . '/db/schema.sql');
        $hashAnexo = hash_file('sha256', APP_ROOT . '/anexos/script_bd.sql');
        $this->assertSame($hashSchema, $hashAnexo, 'db/schema.sql y anexos/script_bd.sql deben estar sincronizados.');

        foreach (listaAnexos() as $clave => $anexo) {
            $ruta = APP_ROOT . '/anexos/' . $anexo['archivo'];
            $this->assertTrue(is_file($ruta), "Falta el archivo de anexo '{$clave}': {$anexo['archivo']}");
        }

        $sesionPrevia = $_SESSION;
        try {
            $_SESSION = [];
            $manualUsuario = manualActual();
            $this->assertTrue(is_file(APP_ROOT . '/docs/' . $manualUsuario['archivo']));
            $this->assertTrue(is_file(APP_ROOT . '/docs/word/' . $manualUsuario['descarga_docx']));

            $_SESSION['usuario'] = ['id' => 1, 'rol' => 'ADMIN', 'nombre' => 'Test', 'correo' => 'a@b.c'];
            $manualTecnico = manualActual();
            $this->assertTrue(is_file(APP_ROOT . '/docs/' . $manualTecnico['archivo']));
            $this->assertTrue(is_file(APP_ROOT . '/docs/word/' . $manualTecnico['descarga_docx']));
        } finally {
            $_SESSION = $sesionPrevia;
        }
    }
}
