@echo off
rem ============================================================
rem  CoffeeAndtea - Servidor local de respaldo (sin Laragon)
rem  Sirve SOLO la carpeta public/, que es el docroot.
rem  Acceso: http://localhost:8000/
rem  Deten el servidor con Ctrl+C y cierra esta ventana.
rem ============================================================
setlocal
set "RAIZ=%~dp0.."

if not defined PHP (
    where php >nul 2>&1
    if not errorlevel 1 (
        set "PHP=php"
    ) else (
        for /d %%D in ("C:\laragon\bin\php\php-8.*") do (
            if exist "%%~fD\php.exe" set "PHP=%%~fD\php.exe"
        )
    )
)

if not defined PHP (
    echo No se encontro PHP 8.x en PATH ni en C:\laragon\bin\php\.
    echo Instala PHP 8.3+, agregalo al PATH o define la variable PHP con la ruta a php.exe.
    pause
    exit /b 1
)

if /I "%PHP%"=="php" goto :php_listo
if not exist "%PHP%" (
    echo No se encontro PHP en: %PHP%
    pause
    exit /b 1
)
:php_listo

if not exist "%RAIZ%\public\index.php" (
    echo No se encontro public\index.php en: %RAIZ%
    pause
    exit /b 1
)

if not exist "%RAIZ%\.env" (
    echo AVISO: no existe .env. Copia .env.example a .env y configura la base.
    echo.
)

cd /d "%RAIZ%"
echo Servidor CoffeeAndtea: http://localhost:8000/
echo Abre esa URL en el navegador.
echo Presiona Ctrl+C para detenerlo.
echo.
"%PHP%" -S localhost:8000 -t public

endlocal
