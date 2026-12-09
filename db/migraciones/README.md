# Migraciones — CoffeeAndtea

## 001_migracion_inicial.sql

Migra los datos históricos de la base anterior `CoffeeAndTea` a la estructura
nueva. No crea usuarios ni contraseñas: los clientes históricos quedan sin
cuenta y el administrador se crea con `bin/crear-admin.php`.

### Qué migra

| Origen | Destino | Notas |
|---|---:|---|
| `categoria` | 6 | Se conservan IDs, nombre, descripción y estado. |
| `cliente` | 11 | Quedan sin `usuario_id` hasta que reclamen su cuenta. |
| `producto` | 15 | Se conservan precio, stock y categoría; se completan valores por defecto. |
| `pedido` | 12 | `ABIERTO → PENDIENTE`, `PAGADO → PAGADO`, `CANCELADO → CANCELADO`. |
| `detallepedido` | 22 | El precio unitario se congela con el precio actual del producto. |

- Los pedidos migrados llevan `canal = 'MOSTRADOR'`, código `CAF-000001` en
  adelante y un token público aleatorio.
- Los pedidos `PAGADO` usan la antigua `fecha_cierre` como `fecha_pago`.
- Los pedidos `CANCELADO` conservan la fecha y un motivo genérico.
- El origen no guardaba pagos, caja ni método de pago; por eso no se inventan
  registros en `pago`, `movimiento_caja` ni `movimiento_stock`.
- Se registra un evento `MIGRACION_DATOS` en `auditoria`.

### Requisitos

1. La base destino debe estar vacía y tener cargado `db/schema.sql`
   (la tabla `config_sistema` puede tener sus valores iniciales).
2. El usuario de PostgreSQL debe poder crear la extensión `dblink`.
3. La base original **no se modifica**: la migración solo lee de ella.

### Ejecución

```powershell
$env:PGPASSWORD='tu_clave'

# 1. Crear la base destino desde cero
createdb -U postgres -h 127.0.0.1 coffeeandtea_migracion
psql -U postgres -h 127.0.0.1 -d coffeeandtea_migracion -v ON_ERROR_STOP=1 -f db\schema.sql

# 2. Cadena de conexión al origen (no se guarda en archivos)
$env:ORIGEN_DSN='host=127.0.0.1 port=5432 dbname=CoffeeAndTea user=postgres password=tu_clave'

# 3. Ejecutar la migración
psql -U postgres -h 127.0.0.1 -d coffeeandtea_migracion -v ON_ERROR_STOP=1 `
     -f db\migraciones\001_migracion_inicial.sql
```

Si cualquier validación falla, la transacción se revierte por completo.

### Verificación

```sql
SELECT 'categorias' AS tabla, count(*) FROM categoria
UNION ALL SELECT 'clientes', count(*) FROM cliente
UNION ALL SELECT 'productos', count(*) FROM producto
UNION ALL SELECT 'pedidos', count(*) FROM pedido
UNION ALL SELECT 'detalles', count(*) FROM detallepedido;

-- Debe devolver 0 filas: ningún total quedó descuadrado.
SELECT p.id, p.total, SUM(d.cantidad * d.precio_unitario) AS calculado
FROM pedido p
JOIN detallepedido d ON d.id_pedido = p.id
GROUP BY p.id, p.total
HAVING p.total <> SUM(d.cantidad * d.precio_unitario);

-- Estados migrados
SELECT estado, count(*) FROM pedido GROUP BY estado ORDER BY estado;
```

Resultado esperado: 6 / 11 / 15 / 12 / 22, cero descuadres y estados
`PENDIENTE` (2), `PAGADO` (9) y `CANCELADO` (1).

### Después de migrar

1. Ejecutar `php bin/crear-admin.php` para crear el administrador.
2. Configurar la tienda en `admin.php?tab=configuracion`.
3. Abrir la caja con la base inicial real.

Si la base ya estaba migrada antes de agregar las imágenes, ejecuta
`db/asignar-imagenes.sql` para asignar las fotos disponibles a los productos
existentes. Los productos sin foto conservan el espacio reservado.
4. Verificar el correo con `admin.php?tab=configuracion` antes de publicar.

---

## 002_reembolso_parcial.sql

Actualización para bases existentes creadas antes de la política de reembolso
parcial. Agrega `pago.monto_reembolsado` y completa los reembolsos históricos
con el monto total del pago.

```powershell
psql -U postgres -h 127.0.0.1 -d CoffeeAndTea `
  -v ON_ERROR_STOP=1 -f db\migraciones\002_reembolso_parcial.sql
```

Las instalaciones nuevas ya incluyen la columna en `db/schema.sql` y no
necesitan ejecutar este archivo.

---

## 003_tiempo_estimado.sql

Actualización para bases existentes que aún no tienen los parámetros del tiempo
estimado por producto. Agrega:

- `capacidad_preparacion_simultanea` (por defecto `2`).
- `buffer_preparacion_porcentaje` (por defecto `15`).

```powershell
psql -U postgres -h 127.0.0.1 -d CoffeeAndTea `
  -v ON_ERROR_STOP=1 -f db\migraciones\003_tiempo_estimado.sql
```

Las instalaciones nuevas ya incluyen estas claves en `db/schema.sql`.



## 004_bloqueo_login.sql

Agrega `usuario.intentos_fallidos` y `usuario.bloqueado_hasta`. El bloqueo de
acceso deja de vivir en la sesión: ahora se aplica por cuenta y sobrevive a
borrar la cookie o cambiar de navegador.

- Tras 8 fallos consecutivos, la cuenta queda bloqueada 10 minutos.
- Un acceso correcto limpia el contador y el bloqueo.

## 005_reportes_parametrizados.sql

Reemplaza los cinco procedimientos `sp_reporte_*` por versiones con parámetros:

| Procedimiento | Parámetros |
|---|---|
| `sp_reporte_ventas_diarias` | `desde`, `hasta`, cursor |
| `sp_reporte_top_productos` | `desde`, `hasta`, `limite`, cursor |
| `sp_reporte_clientes_vip` | `desde`, `hasta`, `limite`, cursor |
| `sp_reporte_bajo_stock` | `solo_bajo`, cursor |
| `sp_reporte_ingresos_categoria` | `desde`, `hasta`, cursor |

La página de reportes los ejecuta con `app/php/lib/reportes.php`
(`consultarProcedimiento`), así que dejan de ser código muerto.

---

## 006_integridad_seguridad_indices.sql

Endurece la integridad de datos, la seguridad de registro y el rendimiento de
consultas de reportes (idempotente para bases existentes):

- Crea la tabla `verificacion_correo` para confirmar la titularidad de un correo
  con pedidos previos de invitado antes de crear la cuenta y vincular el historial
  (`public/verificar-cuenta.php`).
- Agrega `cliente.reclamado_en` y restricciones `CHECK (nombre <> '')` en
  `cliente` y `producto`.
- Crea índices únicos insensibles a mayúsculas (`ux_usuario_correo_lower`,
  `ux_cliente_correo_lower`, `ux_categoria_nombre_lower`).
- Crea el índice único parcial `ux_pago_pedido_confirmado` para impedir doble
  pago `CONFIRMADO` sobre el mismo pedido.
- Agrega índices de búsqueda para verificación de correo
  (`idx_verificacion_correo_lookup`, `idx_verificacion_correo_email`) y para el
  rango de fechas de reportes (`idx_pedido_fecha_reporte`), elevando el esquema
  a **15 tablas, 19 relaciones FK y 28 índices**.

```powershell
psql -U postgres -h 127.0.0.1 -d CoffeeAndTea `
  -v ON_ERROR_STOP=1 -f db\migraciones\006_integridad_seguridad_indices.sql
```

Las instalaciones nuevas ya incluyen todos estos objetos en `db/schema.sql` y
`anexos/script_bd.sql`.
