# Política de seguridad — CoffeeAndtea

## Arquitectura y exposición web

- El *document root* recomendado en producción y desarrollo es la carpeta `public/`.
- El archivo `index.php` en la raíz del proyecto actúa únicamente como punto de entrada de compatibilidad que redirige hacia `public/index.php` cuando el servidor apunta a la raíz (por ejemplo `http://localhost/CoffeeAndtea/`).
- El archivo `.htaccess` en la raíz aplica defensa en profundidad en Apache bloqueando el acceso HTTP a archivos ocultos (`.env`, `.git`), extensiones sensibles y carpetas internas (`app/`, `db/`, `storage/`, `bin/`, `tests/`, `tools/`, `scripts/`, `qa/`, `anexos/`).

## Controles implementados

- **Consultas parametrizadas**: todo acceso a PostgreSQL usa PDO con sentencias preparadas (`ATTR_EMULATE_PREPARES => false`).
- **Autenticación y sesiones**: contraseñas con Argon2id/bcrypt, política de complejidad, regeneración de sesión al autenticar, cierre de sesiones por `session_version`, bloqueo progresivo por cuenta e IP y cookies `HttpOnly` + `SameSite=Lax` (+ `Secure` y HSTS cuando `APP_COOKIE_SECURE=true`).
- **Protección contra CSRF y XSS**: tokens CSRF en todos los formularios `POST` (incluido cierre de sesión), escape HTML sistemático (`h()`) y cabecera `Content-Security-Policy` estricta (`script-src 'self'; style-src 'self'`, sin scripts ni estilos inline).
- **Integridad de cuentas y pedidos**: verificación por correo al registrar un correo con historial previo de invitado (`public/verificar-cuenta.php`), aislamiento de pedidos invitados vs. cuentas registradas y tokens públicos para seguimiento.
- **Carga segura de imágenes**: validación de tamaño (máx. 2 MB), MIME real con `finfo`, límites de dimensiones antes de decodificar y re-codificación controlada con GD.
- **Privacidad y secretos**: `.env`, logs de `storage/` y respaldos quedan excluidos del control de versiones en `.gitignore`. Nunca se publican credenciales reales ni contraseñas en claro por correo.

## Reporte de vulnerabilidades

Si detectas una vulnerabilidad de seguridad:

1. **No** abras un *issue* público ni compartas credenciales, tokens o pasos de explotación en comentarios públicos.
2. Notifica de forma privada a los mantenedores del repositorio (`@Alejo-crtl`, `@kevinZP-ai`) indicando el archivo o ruta afectada, los pasos para reproducirla y el impacto estimado.
3. Incluye si es posible la versión de PHP, PostgreSQL y el entorno (Laragon/Apache/servidor integrado) donde se observó el problema.
