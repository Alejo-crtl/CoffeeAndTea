# Estándar de codificación — CoffeeAndtea

Reglas que sigue el equipo para mantener el código coherente, seguro y verificable en el repositorio.

## 1. Stack y formato del código
- Stack oficial: **PHP 8.3**, **PostgreSQL 18** (vía **PDO**), **HTML5**, **CSS3** y **JavaScript** estándar.
- Todos los archivos usan codificación **UTF-8**, saltos de línea **LF** y salto de línea final (configurado en `.editorconfig`).
- Indentación con espacios (sin tabulaciones):
  - **4 espacios** para `.php`, `.sql`, `.css`, `.js` y `.json` (estilo **PSR-12** en PHP, validado con `phpcs.xml`).
  - **2 espacios** para `.yml` y `.yaml`.

## 2. Nombres de archivos, código y base de datos
- Archivos y carpetas en minúsculas, sin tildes ni espacios, usando guion bajo o guion medio (por ejemplo: `admin_servicio.php`, `verificar-cuenta.php`, `panel_pedido.php`).
- Clases y excepciones en PHP en `PascalCase` (`ReglaNegocioException`, `SeguridadYConfigTest`).
- Variables y funciones en `camelCase` (`$totalVenta`, `confirmarPago()`, `urlBase()`).
- Constantes en `MAYUSCULAS_CON_GUION_BAJO` (`APP_ROOT`, `ROL_ADMIN`, `IMAGEN_PRODUCTO_MAX_BYTES`).
- Tablas y columnas en PostgreSQL en minúsculas con guion bajo (`usuario`, `pedido`, `detallepedido`, `verificacion_correo`, `fecha_creacion`).

## 3. Reglas en PHP, frontend y seguridad
- Todo archivo PHP puro abre con `<?php`, declara `declare(strict_types=1);` y omite la etiqueta de cierre `?>`.
- Todo acceso a PostgreSQL usa **PDO con consultas preparadas** (`ATTR_EMULATE_PREPARES => false`); nunca concatenar entradas de usuario en SQL.
- **CSP estricta**: no usar scripts inline, manejadores `on*=` ni atributos `style="..."`; toda interacción vive en `public/js/tienda.js` y todo estilo en `public/css/app.css`.
- Toda acción que modifique estado (incluido cierre de sesión) se ejecuta por `POST` con token CSRF (`campoCsrf()` / `exigirCsrf()`).
- No subir credenciales, tokens, `.env`, logs de `storage/` ni respaldos `.sql`/`.dump` (cubiertos por `.gitignore`).
- Si se modifica `db/schema.sql`, se debe crear la migración correspondiente en `db/migraciones/` y mantener sincronizado `anexos/script_bd.sql` (verificado automáticamente por `SeguridadYConfigTest`).

## 4. Ramas, commits y Pull Requests
- La rama principal protegida es **`main`**. Todo cambio entra mediante **Pull Request** desde una rama corta creada a partir de `main` y con el flujo CI (`.github/workflows/ci.yml`) en verde.
- Convención de ramas: `feat/nombre`, `fix/nombre`, `docs/nombre`, `chore/nombre` o `refactor/nombre`.
- Mensajes de commit cortos y claros con prefijos convencionales: `feat:`, `fix:`, `docs:`, `chore:`, `refactor:`, `test:` o `ci:`.
- Eliminar ramas fusionadas después de aprobar e integrar el Pull Request.
