# Estándar de codificación - CoffeeAndTea

Reglas básicas que vamos a seguir en el equipo para mantener el código ordenado y parejo en el repositorio.

## 1. Formato del código
- Usamos PHP, MySQL, HTML, CSS y JavaScript.
- Todos los archivos van en UTF-8 y con saltos de línea LF (esto ya queda configurado en `.editorconfig`).
- Indentación con espacios (sin tabulaciones):
  - 4 espacios para archivos `.php` y `.sql`.
  - 2 espacios para `.html`, `.css`, `.js`, `.json` y `.yml`.

## 2. Nombres de archivos y código
- Archivos y carpetas en minúsculas, sin tildes ni espacios, usando guion bajo o guion medio (por ejemplo: `conexion_db.php`, `gestion_pedidos.php`).
- Clases en PHP con la primera letra de cada palabra en mayúscula (`ProductoController`, `PedidoModel`).
- Variables y funciones en camelCase (`$totalVenta`, `obtenerProductos()`).
- Constantes todo en mayúsculas (`DB_HOST`, `IVA`).
- Tablas y columnas de la base de datos en minúsculas con guion bajo (`usuarios`, `detalle_pedidos`, `fecha_creacion`).

## 3. Reglas en PHP y seguridad
- En archivos que solo tienen PHP, abrir con `<?php` y no poner la etiqueta de cierre `?>` al final.
- Usar siempre consultas preparadas en PDO o mysqli para evitar inyección SQL.
- No subir contraseñas, tokens ni datos de conexión; todo eso va en el archivo `.env` local que ya ignora `.gitignore`.
- Comentar solo cuando una parte de la lógica sea larga o necesite explicación.

## 4. Ramas y commits
- Todo trabajo nuevo sale de la rama `develop` y vuelve a `develop` por medio de un Pull Request revisado por otro compañero.
- Nombres de ramas según lo que se haga: `feature/nombre`, `fix/error`, `docs/archivo` o `chore/tarea`.
- Mensajes de commit cortos y claros usando prefijos: `feat:`, `fix:`, `docs:`, `chore:` o `ci:`.