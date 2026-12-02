-- Módulo: Inventario v1.0.0 — MySQL/MariaDB
-- Idempotente: usa CREATE TABLE IF NOT EXISTS + INSERT IGNORE + ADD COLUMN IF NOT EXISTS

-- ── Ampliar prov_pedidos para integración de facturas ─────────────────────────
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_ref    VARCHAR(100) NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_id     INT          NULL;
ALTER TABLE prov_pedidos ADD COLUMN IF NOT EXISTS factura_estado ENUM('sin_factura','factura_pendiente','factura_recibida','conciliada') NOT NULL DEFAULT 'sin_factura';

-- ── Ubicaciones de almacén ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_ubicaciones (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre      VARCHAR(150) NOT NULL,
    descripcion TEXT         DEFAULT NULL,
    activo      TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    INDEX idx_inv_ubic_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO inv_ubicaciones (id, nombre, descripcion, activo) VALUES (1, 'Almacén principal', NULL, 1);

-- ── Stock actual por producto ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_stock (
    id                    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    producto_id           INT UNSIGNED  NOT NULL,
    stock_actual          DECIMAL(12,3) NOT NULL DEFAULT 0,
    stock_minimo          DECIMAL(12,3) NOT NULL DEFAULT 0,
    stock_maximo          DECIMAL(12,3) DEFAULT NULL,
    ubicacion_id          INT UNSIGNED  DEFAULT NULL,
    proveedor_habitual_id INT UNSIGNED  DEFAULT NULL,
    updated_at            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inv_stock_prod (producto_id),
    INDEX idx_inv_stock_ubic (ubicacion_id),
    INDEX idx_inv_stock_prov (proveedor_habitual_id),
    CONSTRAINT fk_inv_stock_prod FOREIGN KEY (producto_id)           REFERENCES prov_productos(id)    ON DELETE CASCADE,
    CONSTRAINT fk_inv_stock_ubic FOREIGN KEY (ubicacion_id)          REFERENCES inv_ubicaciones(id)   ON DELETE SET NULL,
    CONSTRAINT fk_inv_stock_prov FOREIGN KEY (proveedor_habitual_id) REFERENCES prov_proveedores(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Movimientos de inventario (INMUTABLE: solo INSERT) ────────────────────────
CREATE TABLE IF NOT EXISTS inv_movimientos (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    producto_id      INT UNSIGNED  NOT NULL,
    tipo             ENUM('entrada','salida','ajuste') NOT NULL,
    cantidad         DECIMAL(12,3) NOT NULL,
    stock_resultante DECIMAL(12,3) NOT NULL,
    motivo           VARCHAR(100)  DEFAULT NULL,
    pedido_id        INT UNSIGNED  DEFAULT NULL,
    proveedor_id     INT UNSIGNED  DEFAULT NULL,
    sesion_escaneo   VARCHAR(64)   DEFAULT NULL,
    notas            TEXT          DEFAULT NULL,
    user_id          INT UNSIGNED  DEFAULT NULL,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_inv_mov_prod   (producto_id),
    INDEX idx_inv_mov_tipo   (tipo),
    INDEX idx_inv_mov_pedido (pedido_id),
    INDEX idx_inv_mov_sesion (sesion_escaneo),
    INDEX idx_inv_mov_fecha  (created_at),
    CONSTRAINT fk_inv_mov_prod FOREIGN KEY (producto_id) REFERENCES prov_productos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Alertas de stock ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_alertas (
    id                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    producto_id          INT UNSIGNED  NOT NULL,
    tipo                 ENUM('bajo_minimo','agotado') NOT NULL,
    stock_en_alerta      DECIMAL(12,3) NOT NULL,
    notificacion_enviada TINYINT(1)    NOT NULL DEFAULT 0,
    pedido_borrador_id   INT UNSIGNED  DEFAULT NULL,
    resuelta             TINYINT(1)    NOT NULL DEFAULT 0,
    created_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_inv_alerta_prod (producto_id),
    INDEX idx_inv_alerta_tipo (tipo),
    INDEX idx_inv_alerta_res  (resuelta),
    CONSTRAINT fk_inv_alerta_prod FOREIGN KEY (producto_id) REFERENCES prov_productos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Sugerencias de compra generadas por IA ───────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_ai_sugerencias (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id            INT UNSIGNED NOT NULL,
    parametros_json    TEXT         DEFAULT NULL,
    resultado_json     TEXT         DEFAULT NULL,
    pedido_generado_id INT UNSIGNED DEFAULT NULL,
    estado             ENUM('pendiente','ejecutada','descartada') NOT NULL DEFAULT 'pendiente',
    generada_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_inv_ai_user   (user_id),
    INDEX idx_inv_ai_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Configuración global del módulo ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inv_module_settings (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave      VARCHAR(100) NOT NULL,
    valor      TEXT         DEFAULT NULL,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inv_ms_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO inv_module_settings (clave, valor) VALUES
    ('vista_por_defecto',     'tabla'),
    ('registros_por_pagina',  '25'),
    ('email_alertas',         NULL),
    ('notificacion_interna',  '1'),
    ('email_activo',          '0'),
    ('crear_borrador_pedido', '0');
