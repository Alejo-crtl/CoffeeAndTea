# Entrega final — CoffeeAndtea

Rama: `main`  
Repositorio: `Alejo-crtl/CoffeeAndTea`

Esta rama contiene la versión final en PHP 8.3 y PostgreSQL 18, con
documentación, anexos y pruebas.

## Contenido

- `index.php` y `.htaccess`: punto de entrada seguro en raíz y defensa en profundidad para Apache.
- `public/`: tienda, gestión, administración, reportes, verificación de cuenta, manuales, anexos y `robots.txt`.
- `app/php/`: lógica modular de autenticación, pedidos, carrito, pagos, caja, stock, correo y auditoría.
- `anexos/`: PAC v1.3, SRS v1.4, MER v1.4, diagrama Draw.io v1.4, script de base de datos y log de errores v1.3.
- `bin/crear-admin.php`: alta del administrador inicial.
- `db/`: esquema (15 tablas, 19 FK, 28 índices), datos demo y migraciones `001` a `006`.
- `docs/`: manual de usuario y manual técnico, en Markdown y Word, más guías de instalación.
- `qa/`: plan, casos, riesgos, RBAC e informe de resultados.
- `tests/`: pruebas unitarias, integración y E2E.
- `.github/workflows/ci.yml`, `SECURITY.md`, `CHANGELOG.md`, `ESTANDAR.md` y `.editorconfig`.

## Resultados

- Casos QA: **55/55**.
- Pruebas PHP: **33/33** (unitarias e integración en PostgreSQL real).
- Pruebas E2E: **39/39** (escritorio, móvil 320 px, móvil 390 px, imágenes con fondo difuminado y CSP estricta).
- Contraste WCAG 2.1 AA: **12/12 pares conformes**.
- Migración: 6 categorías, 11 clientes, 15 productos, 12 pedidos y 22 detalles.
- Migraciones aplicadas: `001` a `006` (datos, reembolso, tiempos, bloqueo, reportes e integridad/seguridad/índices).

## Instalación rápida

```powershell
Copy-Item .env.example .env
# Editar .env con la base PostgreSQL

psql -U postgres -h 127.0.0.1 -d postgres -c "CREATE DATABASE CoffeeAndTea;"
psql -U postgres -h 127.0.0.1 -d CoffeeAndTea -v ON_ERROR_STOP=1 -f db/schema.sql
php bin/crear-admin.php --nombre="Administrador" --correo="admin@tudominio.com"
php -S localhost:8000 -t public
```

## Pruebas

```powershell
$env:DB_NAME='coffeeandtea_qa'
$env:DB_USER='postgres'
$env:DB_PASS='tu_clave'
php tests/run.php

npm install
npx playwright install chromium
npx playwright test
```

## Nota para el administrador

La versión final está consolidada en `main`. Las correcciones documentales y de
presentación se gestionan en PRs separados sobre `main`.
La rama reemplaza la aplicación anterior y deja la versión final en la raíz.
