# Changelog

Todos los cambios relevantes del proyecto **CoffeeAndtea** se documentan en este archivo.

## [1.1.0] - 2026-12-09

### Seguridad y arquitectura
- Se reforzó `Content-Security-Policy` estricta (`script-src 'self'; style-src 'self'`) eliminando estilos, scripts y manejadores inline de todas las vistas.
- Se movió el cierre de sesión (`logout.php`) a `POST` con token CSRF y se endurecieron `urlBase()`, `urlVolver()`, descarga de anexos (`APP_ANEXOS_PUBLICOS`), escape de fórmulas CSV y validación SMTP (CRLF estricto).
- Se implementó verificación por correo (`public/verificar-cuenta.php`) para impedir la apropiación de historial de pedidos de invitado al registrar una cuenta.
- Se modularizó la lógica de negocio extrayendo `config_sistema.php`, `carrito.php`, `caja.php`, `stock.php` y `admin_servicio.php`, y se aisló `registrarAuditoria()` con `SAVEPOINT`.
- Se añadió la migración `db/migraciones/006_integridad_seguridad_indices.sql` (sincronizada con `db/schema.sql` y `anexos/script_bd.sql`) con tabla `verificacion_correo`, restricciones de integridad e índices de rendimiento.

### Interfaz y experiencia
- Las tarjetas de productos en la tienda (`public/index.php`) y la vista previa en administración (`public/admin.php`) muestran la imagen completa sin recorte (`object-fit: contain`) sobre la fotografía original difuminada (`object-fit: cover` + `blur`) dentro del marco `3:2`.
- Se muestran explícitamente las unidades de medida (`unidades_medida`) en el catálogo (`public/index.php`), carrito (`public/carrito.php`, `app/php/lib/carrito.php`) y checkout (`public/checkout.php`) para evitar ambigüedad en stock y presentaciones (ej. `bolsas (250g)`, `tazas`, `vasos`, `paquetes (x3)`).
- Se agregó la fotografía `public/media/productos/taza-ceramica.jpg` y se actualizó `db/asignar-imagenes.sql` para cubrir todos los productos del catálogo.
- Se depuraron más de 850 líneas de CSS heredado no utilizado en `public/css/app.css`.

### Estructura de raíz, documentación y buenas prácticas
- Se agregó `index.php` en la raíz del proyecto como punto de entrada seguro hacia `public/index.php` sin romper rutas ni cadenas de conexión.
- Se agregaron `.htaccess` de defensa en profundidad en la raíz, `SECURITY.md`, `CHANGELOG.md`, `public/robots.txt` y flujo de integración continua en `.github/workflows/ci.yml`.
- Se actualizaron `Diagrama_MER_CoffeeAndTea_v1.4.drawio` (15 tablas, 19 FK, 28 índices), los 4 anexos Word (`MER v1.4`, `SRS v1.4`, `PAC v1.3`, `Log v1.3`), los manuales Markdown/Word `v1.1`, las 25 capturas reales y `ESTANDAR.md` / `.editorconfig` (alineados a PostgreSQL 18 + PDO + flujo `main`).
- Se eliminaron archivos redundantes o duplicados (`docs/img/`, `ENTREGA_VERSION_FINAL.md`, `docs/LEEME.txt` y carpeta vacía `qa/datos/`) y se endurecieron `qa/scripts/preparar-bd.ps1` (bloqueo contra bases no `_qa`/`_test`) y `scripts/iniciar.bat` (detección automática de PHP 8.x).

### Pruebas
- Cobertura ampliada a **34 pruebas PHP** (unitarias, integración e integridad documental) y **39 pruebas E2E Playwright** (escritorio, móvil 320 px, móvil 390 px, imágenes y CSP estricta).

## [1.0.0] - 2026-11-25

### Inicial
- Versión consolidada en PHP 8.3 y PostgreSQL 18 con tienda pública, carrito, checkout, gestión de pedidos/caja/stock, administración, reportes CSV, manuales y suite de pruebas QA/E2E.
