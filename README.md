# CoffeeAndtea

Sistema web de tienda y gestión para una cafetería. Permite **pedir en línea
para recoger en tienda**, cobrar en el mostrador y administrar pedidos, caja,
stock, usuarios y reportes.

**Stack:** PHP 8.3 · PostgreSQL 18 · HTML/CSS/JS  
**Estado:** Finalizado — 2026

**Autores:**
- Kevin Santiago Vega Pérez ([@kevinZP-ai](https://github.com/kevinZP-ai))
- Beimar Alejandro Rocha Suarez ([@Alejo-crtl](https://github.com/Alejo-crtl))
- Juan José Narvaez Gonzalez ([@uanjosenarvaezgonzalez9](https://github.com/uanjosenarvaezgonzalez9-ai))

![Tienda CoffeeAndtea](public/media/capturas/tienda.jpg)

> **Solo recogida.** No hay domicilios. El pago se realiza en el mostrador en
> efectivo o con tarjeta; el datáfono es externo y el sistema solo guarda la
> referencia de la transacción.

## Contenido

- [Funcionalidades](#1-funcionalidades)
- [Capturas](#capturas)
- [Estructura del proyecto](#2-estructura-del-proyecto)
- [Requisitos](#3-requisitos)
- [Instalación rápida](#4-instalación-rápida)
- [Migración](#5-migración-desde-la-base-anterior)
- [Roles y permisos](#6-roles-y-permisos)
- [Reglas de negocio](#7-reglas-de-negocio)
- [Correo](#8-correo)
- [Seguridad](#9-seguridad)
- [Pruebas](#10-pruebas)
- [Resultados](#resultados)
- [Despliegue](#11-despliegue)
- [Contenido de la entrega](#12-contenido-de-la-entrega)
- [Credenciales de demostración](#13-credenciales-de-demostración)
- [Documentación](#14-documentación)
- [Licencia](#licencia)

---

## 1. Funcionalidades

### Tienda pública
- Catálogo por categorías con imagen, precio, stock y tiempo estimado de preparación.
- Carrito con validación de existencias.
- Checkout como visitante o cliente registrado.
- Confirmación con código de pedido, token público, estado y tiempo estimado.
- Consulta posterior del pedido con **código + token**.
- Historial de pedidos recientes para invitados, guardado en el navegador.
- Registro, inicio de sesión y recuperación de contraseña por correo.
- Video de presentación del proyecto desde YouTube o Google Drive, con página propia.

### Gestión interna (`ENCARGADO` y `ADMIN`)
- Lista de pedidos con filtros y detalle.
- Cobro en efectivo (con cambio y movimiento de caja) o tarjeta (con referencia).
- Flujo de estados: `PENDIENTE → PAGADO → EN_PREPARACION → LISTO → ENTREGADO`.
- Cancelaciones con motivo, responsable, reembolso y devolución de stock.
- Apertura y cierre de caja con efectivo contado y diferencia auditada.
- Ajuste manual de stock con movimiento y auditoría.

### Administración (`ADMIN`)
- Usuarios y roles (`CLIENTE`, `ENCARGADO`, `ADMIN`).
- Contraseñas temporales con cambio obligatorio y cierre de sesiones.
- Productos, categorías, imágenes de producto y configuración de la tienda.
- Reportes de ventas, productos, clientes, stock e ingresos por categoría.
- Exportación CSV y consulta de auditoría.

### Video de presentación
- Página pública `video.php`, enlazada desde el pie como **Video**.
- Acepta enlaces de YouTube o Google Drive y los muestra embebidos.
- El enlace se configura en **Administración → Configuración**.
- Si no hay enlace, muestra **"Video próximamente"**.
- También se puede definir con `APP_VIDEO_URL` en `.env` como respaldo.

---

## Capturas

| Tienda | Administración |
|---|---|
| ![Catálogo de productos](public/media/capturas/tienda.jpg) | ![Panel de administración](public/media/capturas/admin-productos.jpg) |

![Video de presentación](public/media/capturas/video.jpg)

---

## 2. Estructura del proyecto

```text
CoffeeAndTea/
├─ index.php                Punto de entrada raíz (redirige de forma segura a public/index.php)
├─ .htaccess                Defensa en profundidad en raíz (bloquea carpetas internas en Apache)
├─ public/                  Document root recomendado (solo esto se publica en producción)
│  ├─ index.php             Tienda pública
│  ├─ carrito.php           Carrito
│  ├─ checkout.php          Confirmación del pedido
│  ├─ pedido.php            Estado público por código + token
│  ├─ login.php, registro.php, verificar-cuenta.php, recuperar.php, restablecer.php
│  ├─ cuenta.php            Historial del cliente
│  ├─ gestion.php           Pedidos, caja y stock
│  ├─ admin.php             Usuarios, productos, configuración y auditoría
│  ├─ reportes.php          Reportes y CSV
│  ├─ manual.php            Manual del rol (usuario o técnico)
│  ├─ video.php             Video de presentación del proyecto
│  ├─ robots.txt            Directivas de rastreo para rutas internas
│  ├─ css/, js/, media/     Estilos, scripts e imágenes
│  └─ ...
├─ .github/workflows/ci.yml Integración continua (lint, PostgreSQL, pruebas PHP y contraste)
├─ anexos/                  PAC, SRS, MER, script BD y log de errores
├─ app/php/
│  ├─ lib/                  Configuración, conexión, auth, pedidos, caja, stock, correo, etc.
│  ├─ vistas/               Plantillas y componentes
├─ bin/crear-admin.php      Alta del administrador inicial por CLI
├─ db/
│  ├─ schema.sql            Esquema completo + triggers + procedimientos
│  ├─ seed-demo.sql         Datos demo/QA (no usar en producción)
│  ├─ asignar-imagenes.sql  Asigna fotos a productos existentes
│  └─ migraciones/          Migraciones 001 a 006
├─ docs/                    Manuales (md y Word) y guía de Laragon
├─ tools/                   Capturas, diagramas, contraste y generación de los manuales
├─ qa/                      Plan, casos, matriz RBAC e informe
├─ tests/                   Unitarias, integración y E2E
├─ scripts/iniciar.bat      Servidor local de respaldo
├─ storage/                 Logs (se crea en ejecución; no se entrega)
├─ .editorconfig            Reglas de formato del repositorio
├─ .env.example             Plantilla de configuración
├─ CHANGELOG.md             Historial de cambios
├─ ESTANDAR.md              Estándar de codificación del equipo
├─ SECURITY.md              Política de seguridad y despliegue
├─ composer.json
├─ phpunit.xml
├─ package.json
└─ playwright.config.js
```

### 2.1 Mapa de bloques del backend

La documentación principal vive en la cabecera de cada archivo PHP. Este mapa
sirve como índice para estudiarlo.

| Bloque | Nombre | Archivos principales |
|---|---|---|
| B01 | Núcleo | `bootstrap.php`, `config.php`, `conectarBD.php`, `auditoria.php`, `correo.php` |
| B02 | Autenticación y cuentas | `auth.php`, `password_reset.php`, `cuenta.php` |
| B03 | Catálogo | `imagenes.php`, `public/index.php` |
| B04 | Carrito y pedidos | `pedidos.php`, `pedidos_invitado.php`, `carrito.php`, `checkout.php`, `pedido.php` |
| B05 | Caja y pagos | `pedidos.php` (caja/pagos), `public/gestion.php` |
| B06 | Cancelaciones y estados | `pedidos.php` (cancelaciones/estados), `public/gestion.php` |
| B07 | Stock | `pedidos.php` (movimientos), `public/gestion.php`, `public/admin.php` |
| B08 | Administración | `public/admin.php` |
| B09 | Reportes | `public/reportes.php` |
| B10 | Documentación, anexos y video | `anexos.php`, `manual*.php`, `video.php` |
| B11 | Base de datos | `db/schema.sql`, `seed-demo.sql`, `asignar-imagenes.sql`, migraciones |
| B12 | Pruebas y QA | `tests/`, `qa/` |
| B13 | Frontend | `public/css/app.css`, `public/js/tienda.js`, `vistas/plantilla.php` |

Orden recomendado para estudiar el backend:

```text
B01 Núcleo → B02 Autenticación → B03 Catálogo → B04 Pedidos →
B05 Caja y pagos → B06 Cancelaciones → B07 Stock → B08 Administración →
B09 Reportes → B10 Documentación y video → B11 Base de datos →
B12 Pruebas y QA → B13 Frontend
```

---

## 3. Requisitos

| Componente | Versión / detalle |
|---|---|
| PHP | 8.3 o superior |
| Extensiones PHP | `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `session`, `json`, `fileinfo`, `gd` |
| PostgreSQL | 18 (funciona desde 14) |
| Servidor web | Apache/Nginx con docroot en `public/`, o `php -S` |
| Composer | Opcional, para PHPUnit/PHPStan/PHPCS |
| Node.js | Opcional, 20+ para Playwright |

---

## 4. Instalación rápida

> Los comandos de esta guía usan PowerShell/Windows y Laragon. En Linux o macOS
> usa los equivalentes de `psql` y `php -S`.

### 4.1 Configuración

```powershell
Copy-Item .env.example .env
```

Edita `.env` con los datos reales:

```ini
APP_ENV=development
APP_DEBUG=false
APP_BASE_URL=http://localhost:8000/
DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=coffeeandtea_qa
DB_USER=postgres
DB_PASS=tu_clave
MAIL_DRIVER=log
APP_VIDEO_URL=
```

> `.env` **nunca** se incluye en la entrega ni se sube a Git.

### 4.2 Base de datos

Para una instalación nueva:

```powershell
$env:PGPASSWORD='tu_clave'
& 'C:\Program Files\PostgreSQL\18\bin\psql.exe' -U postgres -h 127.0.0.1 `
  -d postgres -c "CREATE DATABASE coffeeandtea_qa;"
& 'C:\Program Files\PostgreSQL\18\bin\psql.exe' -U postgres -h 127.0.0.1 `
  -d coffeeandtea_qa -v ON_ERROR_STOP=1 -f db\schema.sql
```

Para cargar datos de demostración (solo desarrollo/QA):

```powershell
& 'C:\Program Files\PostgreSQL\18\bin\psql.exe' -U postgres -h 127.0.0.1 `
  -d coffeeandtea_qa -v ON_ERROR_STOP=1 -f db\seed-demo.sql
```

### 4.3 Administrador inicial

En producción **no** cargues `seed-demo.sql`. Crea el administrador por CLI:

```powershell
php bin\crear-admin.php --nombre="Administrador" --correo="admin@tudominio.com"
```

El script genera una contraseña temporal, la muestra una sola vez y obliga a
cambiarla al primer inicio de sesión. También registra la acción en auditoría.

### 4.4 Arrancar

```powershell
scripts\iniciar.bat
# http://localhost:8000/
```

O manualmente:

```powershell
php -S localhost:8000 -t public
```

> **Falsos positivos de antivirus:** `scripts\iniciar.bat` solo inicia el servidor
> PHP y muestra la URL; no descarga ni ejecuta nada más. Si Windows Defender lo
> marca, puedes arrancar manualmente con `php -S localhost:8000 -t public`.
> El script `qa\scripts\preparar-bd.ps1` solo recrea la base de QA.

---

## 5. Migración desde la base anterior

La migración conserva las cifras históricas: **6 categorías, 11 clientes,
15 productos, 12 pedidos y 22 detalles**.

```powershell
# 1. Crear la base destino y cargar el esquema
# 2. Definir la conexión al origen (no se guarda en archivos)
$env:ORIGEN_DSN='host=127.0.0.1 port=5432 dbname=CoffeeAndTea user=postgres password=tu_clave'

# 3. Ejecutar la migración
& 'C:\Program Files\PostgreSQL\18\bin\psql.exe' -U postgres -h 127.0.0.1 `
  -d coffeeandtea_migracion -v ON_ERROR_STOP=1 `
  -f db\migraciones\001_migracion_inicial.sql
```

La migración se ejecuta en una transacción y falla completa si los totales no
cuadran. Instrucciones y consultas de verificación en
[`db/migraciones/README.md`](db/migraciones/README.md).

> **Antes de migrar en producción:** haz un respaldo de `CoffeeAndTea` y prueba
> primero sobre una copia (`coffeeandtea_migracion`).
>
> Si actualizas una base creada antes de la política de reembolso parcial,
> ejecuta también `db/migraciones/002_reembolso_parcial.sql`.

---

## 6. Roles y permisos

| Rol | Acceso |
|---|---|
| Visitante (anónimo) | Tienda, carrito, checkout, consulta por código + token, manual y privacidad. No es un rol de base de datos. |
| `CLIENTE` | Lo anterior + su cuenta e historial. No accede a gestión ni administración. |
| `ENCARGADO` | Gestión de pedidos, cobro, caja, stock y reportes. No accede a administración ni usa carrito o cuenta de cliente. |
| `ADMIN` | Todas las funciones de gestión y administración: usuarios, productos, categorías, configuración y auditoría. No usa carrito ni cuenta de cliente. |

> Las cuentas internas (`ENCARGADO` y `ADMIN`) pueden consultar el menú, pero no
> comprar. El carrito, el checkout y "Mi cuenta" son exclusivos de visitantes y
> clientes.

Matriz completa en [`qa/08-matriz-rbac.md`](qa/08-matriz-rbac.md).

---

## 7. Reglas de negocio

1. **Stock:** se descuenta únicamente al confirmar el pago, nunca al crear el pedido.
2. **Precio histórico:** `detallepedido.precio_unitario` congela el precio; cambiar el precio actual no altera pedidos anteriores.
3. **Pago:** el método se elige al cobrar en el mostrador. El pedido web nace `PENDIENTE` sin método.
4. **Caja:** el efectivo exige una caja abierta. El cierre calcula `base + ingresos − egresos` y guarda la diferencia.
5. **Cancelación:** exige motivo; si el pedido estaba pagado, exige método de reembolso. Se devuelve el 100% antes de preparación y el 50% si ya está en preparación o listo; el stock vuelve al inventario.
6. **Estados:** no se puede cancelar un pedido `ENTREGADO` ni saltar transiciones.
7. **Último administrador:** no se puede desactivar ni degradar al último `ADMIN` activo.
8. **Tiempo estimado:** se calcula con los tiempos de cada producto, la capacidad de la cocina, un buffer del 15% y la carga de pedidos activos.

---

## 8. Correo

| Entorno | Configuración |
|---|---|
| Desarrollo con Mailpit | `MAIL_DRIVER=smtp`, `SMTP_HOST=127.0.0.1`, `SMTP_PORT=1025`, `SMTP_ENCRYPTION=none` |
| Desarrollo sin servidor | `MAIL_DRIVER=log` → escribe en `storage/mail.log` |
| Producción con Gmail | `MAIL_DRIVER=smtp`, `SMTP_HOST=smtp.gmail.com`, `SMTP_PORT=587`, `SMTP_ENCRYPTION=tls`, usuario y **contraseña de aplicación** |

La recuperación de contraseña usa un token hasheado, de un solo uso y con
vencimiento de 60 minutos. La respuesta es siempre genérica para no revelar si
el correo existe.

---

## 9. Seguridad

- Contraseñas con `password_hash()` (Argon2id/bcrypt) y verificación de correo al reclamar historial de invitado.
- Sesiones con `HttpOnly`, `SameSite=Lax`, `use_strict_mode`, regeneración de ID y cierre remoto por `session_version`.
- Token CSRF en todos los formularios POST (incluido cierre de sesión) y `Content-Security-Policy` estricta (`script-src 'self'; style-src 'self'`).
- Límite de 8 intentos fallidos por cuenta, con bloqueo de 10 minutos persistente en la base.
- RBAC en cada página y acción sensible, más defensa en profundidad en `.htaccess` de raíz y `public/`.
- Auditoría aislada (`SAVEPOINT`) de login, pagos, cancelaciones, caja, stock y cambios de usuario.
- `APP_DEBUG=false`, `APP_ENV=production` y `APP_ANEXOS_PUBLICOS=false` en producción.
- HTTPS obligatorio con `APP_COOKIE_SECURE=true` (habilita HSTS). Consulta [`SECURITY.md`](SECURITY.md).

---

## 10. Pruebas

### PHP (sin dependencias)

```powershell
$env:DB_NAME='coffeeandtea_qa'
$env:DB_USER='postgres'
$env:DB_PASS='tu_clave'
php tests\run.php
```

Cubre funciones puras y el flujo de pedido, pago con tarjeta y cancelación
sobre PostgreSQL real. Las pruebas se niegan a ejecutarse si la base no termina
en `_qa` o `_test`.

### Playwright (E2E)

```powershell
npm install
npx playwright install chromium
$env:E2E_BASE_URL='http://localhost:8000'
npx playwright test
```

Si usas otra URL, cambia `E2E_BASE_URL`.

```powershell
$env:E2E_BASE_URL='http://coffeeandtea.test'
npx playwright test
```

La suite incluye los perfiles móviles de 320 y 390 px
(`tests/e2e/responsive.spec.js`) y las verificaciones de checkout y
consentimiento (`tests/e2e/checkout.spec.js`).

### Composer (opcional)

```powershell
composer install
composer test
composer phpstan
composer phpcs
```

El pack completo de QA está en [`qa/`](qa/): plan, 55 casos, matriz de riesgos,
matriz RBAC, checklist de release e informe de resultados.

---

## Resultados

- Casos QA: **55/55 aprobados**.
- Pruebas PHP: **34/34 aprobadas** (unitarias, integración e integridad documental en PostgreSQL real).
- Pruebas E2E: **39/39 aprobadas** (escritorio, 320 px, 390 px, imágenes y CSP estricta).
- Contraste WCAG: **12/12 pares conformes**.
- Migración: 6 categorías, 11 clientes, 15 productos, 12 pedidos y 22 detalles (migraciones `001` a `006`).

El detalle está en [`qa/07-informe-resultados.md`](qa/07-informe-resultados.md).

---

## 11. Despliegue

1. Publica **solo** `public/` como document root.
2. Coloca `.env` fuera de la carpeta pública y con permisos restringidos.
3. Configura HTTPS y `APP_COOKIE_SECURE=true`.
4. Usa `APP_ENV=production` y `APP_DEBUG=false`.
5. Crea la base, carga `db/schema.sql` y migra los datos.
6. Crea el administrador con `bin/crear-admin.php`.
7. Configura el correo y prueba la recuperación de contraseña.
8. Abre la caja con la base inicial real.
9. Programa respaldos de la base y de los comprobantes.

Para acceso público temporal sin dominio se puede usar Cloudflare Tunnel o
Tailscale Funnel; la URL cambia si el túnel es temporal.

### Las imágenes no aparecen al clonar

1. Verifica que los archivos estén en el clon:

   ```powershell
   git ls-files public/media/productos
   Get-ChildItem public\media\productos
   ```

   Si faltan, actualiza el repositorio con `git pull` y confirma que estás en
   la rama `main`.

2. Abre una imagen directamente en el navegador:

   ```text
   http://tu-url/media/productos/cafe-express.jpg
   ```

   - Si responde **200**, el archivo y el document root están bien.
   - Si responde **404**, el document root debe apuntar a `public/` o faltan
     permisos de lectura.

3. Revisa la base de datos:

   ```sql
   SELECT id, nombre, imagen_url FROM producto ORDER BY id;
   ```

   Si `imagen_url` está vacío, carga `db/seed-demo.sql` en una base nueva o
   ejecuta:

   ```powershell
   psql -U postgres -h 127.0.0.1 -d coffeeandtea_qa -v ON_ERROR_STOP=1 `
        -f db\asignar-imagenes.sql
   ```

4. Revisa `.env`:

   ```ini
   APP_BASE_URL=http://localhost:8000/
   DB_NAME=coffeeandtea_qa
   ```

   `APP_BASE_URL` debe coincidir con la URL desde la que abres la tienda. Si
   dejaste `https://tu-dominio.example/`, las imágenes y los estilos apuntan a
   otro dominio.

5. En Linux, verifica permisos:

   ```bash
   chmod -R a+r public/media
   ```

Si usas la base migrada, la migración ya asigna fotos a los productos que
tienen una imagen disponible. Si migraste antes de esta versión, ejecuta
`db/asignar-imagenes.sql`.

---

## 12. Contenido de la entrega

Incluye código, esquema, migración, documentación, QA y pruebas.

**No incluye** (por seguridad y limpieza):

- `.env` ni credenciales reales.
- `vendor/` ni `node_modules/`.
- Logs de `storage/`.
- Evidencias con datos personales.
- Respaldos `.sql`, `.dump` o `.bak`.

---

## 13. Credenciales de demostración

Solo existen si se cargó `db/seed-demo.sql`. **No usarlas en producción.**

| Rol | Correo | Contraseña |
|---|---|---|
| `ADMIN` | `admin@coffeeandtea.local` | `Admin123!` |
| `ENCARGADO` | `encargado@coffeeandtea.local` | `Encargado123!` |
| `CLIENTE` | `cliente@coffeeandtea.local` | `Cliente123!` |

---

## 14. Documentación

- [`docs/manual.md`](docs/manual.md) — manual de usuario para visitantes y clientes, con capturas.
- [`docs/manual-tecnico.md`](docs/manual-tecnico.md) — manual técnico único: operación, administración, instalación, base de datos y mantenimiento.
- [`docs/word/`](docs/word) — los mismos manuales en Word, con portada, índice, numeración y capturas.
- La página **Manual** permite descargar el documento del rol en Word o Markdown.
- [`docs/README_LARAGON.md`](docs/README_LARAGON.md) — instalación con Laragon.
- [`db/migraciones/README.md`](db/migraciones/README.md) — migraciones `001` a `006`.
- [`qa/07-informe-resultados.md`](qa/07-informe-resultados.md) — resultados de QA.
- [`anexos/SRS_CoffeeAndTea_v1.4.docx`](anexos/SRS_CoffeeAndTea_v1.4.docx) — especificación de requisitos v1.4.
- [`anexos/PAC_Plan_Aseguramiento_Calidad_Coffeeandtea_v1.3.docx`](anexos/PAC_Plan_Aseguramiento_Calidad_Coffeeandtea_v1.3.docx) — plan de aseguramiento de calidad v1.3.
- [`anexos/Documentacion_MER_CoffeeAndTea_v1.4.docx`](anexos/Documentacion_MER_CoffeeAndTea_v1.4.docx) — modelo entidad-relación v1.4 (15 tablas, 28 índices).
- [`anexos/Diagrama_MER_CoffeeAndTea_v1.4.drawio`](anexos/Diagrama_MER_CoffeeAndTea_v1.4.drawio) — diagrama editable v1.4.
- [`anexos/Log_Errores_Sugerencias_Coffeeandtea_v1.3.docx`](anexos/Log_Errores_Sugerencias_Coffeeandtea_v1.3.docx) — log de errores y sugerencias v1.3.
- [`anexos/script_bd.sql`](anexos/script_bd.sql) — script de base de datos.
- [`SECURITY.md`](SECURITY.md) — política de seguridad y despliegue.
- [`CHANGELOG.md`](CHANGELOG.md) — historial de cambios.

---

## Licencia

Uso académico. Código propiedad del autor.

---

 **Año:** 2026
