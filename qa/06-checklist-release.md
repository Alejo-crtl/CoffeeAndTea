# Checklist de release — CoffeeAndtea

Marcar cada punto antes de publicar o entregar una versión.

## Código y configuración

- [ ] `php -l` sin errores en todos los archivos PHP (incluido `index.php` raíz).
- [ ] `php tests/run.php` (`34/34`), `npx playwright test` (`39/39`) y `python tools/contraste.py` (`12/12`) en verde.
- [ ] Flujo de integración continua `.github/workflows/ci.yml` en verde en GitHub Actions.
- [ ] Sin credenciales en el código; revisar `grep` de contraseñas.
- [ ] `.env` creado fuera de la entrega y con permisos restrictivos.
- [ ] `APP_ENV=production`, `APP_DEBUG=false` y `APP_ANEXOS_PUBLICOS=false` en producción.
- [ ] `APP_COOKIE_SECURE=true` con HTTPS (habilita HSTS).
- [ ] `APP_BASE_URL` apunta a la URL real.
- [ ] Zona horaria `America/Bogota`.

## Base de datos

- [ ] `db/schema.sql` ejecuta sin errores en base vacía y coincide SHA-256 con `anexos/script_bd.sql`.
- [ ] `db/seed-demo.sql` es solo para demo/QA y no se carga en producción.
- [ ] Migraciones `001` a `006` (incluida `verificacion_correo`) probadas en copia y conciliadas con el origen.
- [ ] Respaldo de la base original antes de migrar.
- [ ] Índices y restricciones presentes (28 índices: caja única, pago confirmado único, correos case-insensitive, stock ≥ 0).
- [ ] Secuencias ajustadas tras migrar (`setval`).

## Seguridad

- [ ] RBAC verificado para visitante, CLIENTE, ENCARGADO y ADMIN.
- [ ] CSRF activo en todos los POST (incluido `logout.php`).
- [ ] `Content-Security-Policy` estricta activa (`script-src 'self'; style-src 'self'`, sin inline JS/CSS).
- [ ] Sesiones expiran por inactividad y por cambio de contraseña (`session_version`).
- [ ] Recuperación de contraseña y verificación de correo (`verificar-cuenta.php`) con tokens hasheados de un solo uso.
- [ ] Sin listado de directorios ni acceso a `app/`, `db/` o `storage/` desde el navegador (`.htaccess` en raíz y `public/`).
- [ ] HTTPS y cabeceras de seguridad activas.
- [ ] Datos personales y logs no incluidos en la entrega.

## Operación

- [ ] Caja abre, cobra, registra egresos y cierra con diferencia calculada.
- [ ] Pago con tarjeta registra referencia sin tocar caja.
- [ ] Stock consistente después de pagar y cancelar.
- [ ] Correo de prueba recibido (Mailpit en desarrollo o Gmail en producción).
- [ ] Reportes y CSV muestran cifras correctas.
- [ ] Las imágenes de producto cargan y `media/productos` no ejecuta scripts.
- [ ] El video de presentación está configurado o muestra “Video próximamente”.
- [ ] Manual y ayuda actualizados.

## Entrega

- [ ] Sin `.env`, `vendor/`, `node_modules/`, logs ni evidencias con datos reales.
- [ ] `README.md` raíz con instalación y credenciales de demo.
- [ ] `qa/07-informe-resultados.md` actualizado.
- [ ] Contraseña temporal del administrador entregada por canal seguro.
- [ ] Copia de respaldo de la base y del proyecto.
