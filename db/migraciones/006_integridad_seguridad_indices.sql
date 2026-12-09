-- ============================================================
-- BLOQUE B11 · BASE DE DATOS
-- 006 · Integridad, seguridad, verificación de correo e índices
--
-- Cambios:
--   1. Tabla verificacion_correo (almacena registros pendientes sin crear
--      usuario prematuro, evitando bloqueo de correos invitados).
--   2. Índices únicos funcionales insensibles a mayúsculas en
--      usuario(lower(correo)), cliente(lower(correo)) y categoria(lower(nombre)).
--   3. Elimina índice redundante idx_usuario_correo.
--   4. Índice único parcial en pago(pedido_id) WHERE estado = 'CONFIRMADO'.
--   5. Índice funcional + filtros de fecha sargables en reportes.
-- ============================================================

BEGIN;

CREATE TABLE IF NOT EXISTS verificacion_correo (
    id SERIAL PRIMARY KEY,
    correo VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    telefono VARCHAR(30),
    expira_en TIMESTAMP WITH TIME ZONE NOT NULL,
    usado_en TIMESTAMP WITH TIME ZONE,
    creado_en TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Compatibilidad si la tabla existía de una iteración previa de esta migración.
ALTER TABLE verificacion_correo ADD COLUMN IF NOT EXISTS correo VARCHAR(150);
ALTER TABLE verificacion_correo ADD COLUMN IF NOT EXISTS password_hash VARCHAR(255);
ALTER TABLE verificacion_correo DROP COLUMN IF EXISTS usuario_id;

CREATE INDEX IF NOT EXISTS idx_verificacion_correo_lookup
    ON verificacion_correo(token_hash) WHERE usado_en IS NULL;
CREATE INDEX IF NOT EXISTS idx_verificacion_correo_email
    ON verificacion_correo(lower(correo)) WHERE usado_en IS NULL;

DROP INDEX IF EXISTS idx_usuario_correo;
CREATE UNIQUE INDEX IF NOT EXISTS ux_usuario_correo_lower ON usuario (lower(correo));
CREATE UNIQUE INDEX IF NOT EXISTS ux_cliente_correo_lower ON cliente (lower(correo));
CREATE UNIQUE INDEX IF NOT EXISTS ux_categoria_nombre_lower ON categoria (lower(nombre));
CREATE UNIQUE INDEX IF NOT EXISTS ux_pago_pedido_confirmado ON pago (pedido_id) WHERE estado = 'CONFIRMADO';
CREATE INDEX IF NOT EXISTS idx_pedido_fecha_reporte
    ON pedido (COALESCE(fecha_pago, fecha_creacion))
    WHERE estado IN ('PAGADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO');

CREATE OR REPLACE PROCEDURE sp_reporte_ventas_diarias(
    p_desde DATE,
    p_hasta DATE,
    cursor_name refcursor
)
LANGUAGE plpgsql AS $$
BEGIN
    OPEN cursor_name FOR
        SELECT
            p.id AS pedido_id,
            p.codigo,
            c.nombre AS cliente,
            p.total,
            p.metodo_pago,
            COALESCE(p.fecha_pago, p.fecha_creacion) AS fecha
        FROM pedido p
        JOIN cliente c ON c.id = p.cliente_id
        WHERE p.estado IN ('PAGADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO')
          AND COALESCE(p.fecha_pago, p.fecha_creacion) >= p_desde::timestamp
          AND COALESCE(p.fecha_pago, p.fecha_creacion) < (p_hasta + 1)::timestamp
        ORDER BY COALESCE(p.fecha_pago, p.fecha_creacion) DESC;
END;
$$;

CREATE OR REPLACE PROCEDURE sp_reporte_top_productos(
    p_desde DATE,
    p_hasta DATE,
    p_limite INTEGER,
    cursor_name refcursor
)
LANGUAGE plpgsql AS $$
BEGIN
    OPEN cursor_name FOR
        SELECT
            pr.nombre AS producto,
            c.nombre AS categoria,
            SUM(d.cantidad) AS unidades,
            SUM(d.cantidad * d.precio_unitario) AS ingresos
        FROM detallepedido d
        JOIN producto pr ON pr.id = d.id_producto
        JOIN categoria c ON c.id = pr.categoria_id
        JOIN pedido p ON p.id = d.id_pedido
        WHERE p.estado IN ('PAGADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO')
          AND COALESCE(p.fecha_pago, p.fecha_creacion) >= p_desde::timestamp
          AND COALESCE(p.fecha_pago, p.fecha_creacion) < (p_hasta + 1)::timestamp
        GROUP BY pr.id, pr.nombre, c.nombre
        ORDER BY unidades DESC, ingresos DESC
        LIMIT GREATEST(p_limite, 1);
END;
$$;

CREATE OR REPLACE PROCEDURE sp_reporte_clientes_vip(
    p_desde DATE,
    p_hasta DATE,
    p_limite INTEGER,
    cursor_name refcursor
)
LANGUAGE plpgsql AS $$
BEGIN
    OPEN cursor_name FOR
        SELECT
            c.nombre AS cliente,
            c.correo,
            COUNT(p.id) AS pedidos,
            SUM(p.total) AS total
        FROM cliente c
        JOIN pedido p ON p.cliente_id = c.id
        WHERE p.estado IN ('PAGADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO')
          AND COALESCE(p.fecha_pago, p.fecha_creacion) >= p_desde::timestamp
          AND COALESCE(p.fecha_pago, p.fecha_creacion) < (p_hasta + 1)::timestamp
        GROUP BY c.id, c.nombre, c.correo
        ORDER BY total DESC, pedidos DESC
        LIMIT GREATEST(p_limite, 1);
END;
$$;

CREATE OR REPLACE PROCEDURE sp_reporte_ingresos_categoria(
    p_desde DATE,
    p_hasta DATE,
    cursor_name refcursor
)
LANGUAGE plpgsql AS $$
BEGIN
    OPEN cursor_name FOR
        SELECT
            c.nombre AS categoria,
            SUM(d.cantidad) AS unidades,
            SUM(d.cantidad * d.precio_unitario) AS ingresos
        FROM detallepedido d
        JOIN producto pr ON pr.id = d.id_producto
        JOIN categoria c ON c.id = pr.categoria_id
        JOIN pedido p ON p.id = d.id_pedido
        WHERE p.estado IN ('PAGADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO')
          AND COALESCE(p.fecha_pago, p.fecha_creacion) >= p_desde::timestamp
          AND COALESCE(p.fecha_pago, p.fecha_creacion) < (p_hasta + 1)::timestamp
        GROUP BY c.id, c.nombre
        ORDER BY ingresos DESC;
END;
$$;

COMMIT;
