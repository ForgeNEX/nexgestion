-- Gestión Documental · esquema MySQL/MariaDB completo.
-- Todas las tablas son idempotentes y el módulo también las auto-crea en
-- runtime desde `views/_helpers.php` si faltan, por eso aquí no hay foreign
-- keys (evitan problemas en upgrades en caliente con datos existentes).

CREATE TABLE IF NOT EXISTS mod_gestdoc_expedientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    code VARCHAR(64) NULL,
    titulo VARCHAR(255) NOT NULL,
    operacion_tipo VARCHAR(32) NOT NULL,
    operation_size VARCHAR(32) NULL,
    estado VARCHAR(32) NOT NULL DEFAULT 'ACTIVO',
    current_phase VARCHAR(64) NULL,
    asunto_ubicacion VARCHAR(255) NULL,
    asunto_localidad VARCHAR(120) NULL,
    asunto_ref VARCHAR(120) NULL,
    asunto_valor DECIMAL(14,2) NULL,
    commission_percent DECIMAL(6,3) NULL,
    commission_fixed DECIMAL(14,2) NULL,
    commission_invoiced TINYINT(1) NOT NULL DEFAULT 0,
    commission_paid TINYINT(1) NOT NULL DEFAULT 0,
    anticipo_amount DECIMAL(14,2) NULL,
    anticipo_deadline DATE NULL,
    formalizacion_responsable VARCHAR(255) NULL,
    formalizacion_lugar VARCHAR(255) NULL,
    formalizacion_fecha DATE NULL,
    valuation_estimated DECIMAL(14,2) NULL,
    valuation_notes TEXT NULL,
    exclusivity_start DATE NULL,
    exclusivity_end DATE NULL,
    exclusivity_months INT UNSIGNED NULL,
    notas TEXT NULL,
    responsable_comercial_user_id INT UNSIGNED NULL,
    responsable_firmas_user_id INT UNSIGNED NULL,
    responsable_marketing_user_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_gestdoc_client (client_id),
    KEY idx_gestdoc_phase (current_phase),
    KEY idx_gestdoc_estado (estado),
    KEY idx_gestdoc_op (operacion_tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_phase_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    from_phase VARCHAR(64) NULL,
    to_phase VARCHAR(64) NOT NULL,
    decision VARCHAR(32) NULL,
    notas TEXT NULL,
    changed_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gestdoc_hist_exp (expediente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_phases (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operacion_tipo VARCHAR(32) NOT NULL,
    slug VARCHAR(64) NOT NULL,
    label VARCHAR(120) NOT NULL,
    color VARCHAR(32) NOT NULL DEFAULT 'blue',
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    is_final TINYINT(1) NOT NULL DEFAULT 0,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_phase_op_slug (operacion_tipo, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_custom_flows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(64) NOT NULL,
    label VARCHAR(120) NOT NULL,
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_custom_flow_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operacion_tipo VARCHAR(32) NOT NULL,
    phase VARCHAR(64) NOT NULL DEFAULT 'APERTURA',
    item_key VARCHAR(120) NOT NULL,
    item_label VARCHAR(255) NOT NULL,
    orden INT UNSIGNED NOT NULL DEFAULT 100,
    obligatorio TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_gestdoc_tpl_key (operacion_tipo, phase, item_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_expediente_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    phase VARCHAR(64) NOT NULL DEFAULT 'APERTURA',
    item_key VARCHAR(120) NOT NULL,
    item_label VARCHAR(255) NOT NULL,
    obligatorio TINYINT(1) NOT NULL DEFAULT 1,
    orden INT UNSIGNED NOT NULL DEFAULT 100,
    estado_item VARCHAR(32) NOT NULL DEFAULT 'pendiente',
    vencimiento_at DATE NULL,
    observaciones TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_gestdoc_item_exp (expediente_id),
    KEY idx_gestdoc_item_phase (phase)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_item_media_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_item_id INT UNSIGNED NOT NULL,
    media_id INT UNSIGNED NOT NULL,
    linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gestdoc_link (expediente_item_id, media_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_visitas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    visit_date DATE NOT NULL,
    visitor_name VARCHAR(255) NOT NULL,
    visitor_phone VARCHAR(64) NULL,
    feedback TEXT NULL,
    interest_level VARCHAR(16) NOT NULL DEFAULT 'MID',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gestdoc_visita_exp (expediente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_firmas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    document_name VARCHAR(255) NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'PENDIENTE',
    signing_order VARCHAR(16) NOT NULL DEFAULT 'PARALLEL',
    signers_json TEXT NULL,
    expires_at DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gestdoc_firma_exp (expediente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_notas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    autor_user_id INT UNSIGNED NULL,
    tipo VARCHAR(32) NOT NULL DEFAULT 'nota',
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gestdoc_nota_exp (expediente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(120) NOT NULL,
    valor TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gestdoc_setting (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_sections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(64) NOT NULL,
    label VARCHAR(120) NOT NULL,
    icon VARCHAR(64) NULL,
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    descripcion VARCHAR(255) NULL,
    UNIQUE KEY uq_gestdoc_section_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_custom_fields (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seccion VARCHAR(64) NOT NULL DEFAULT 'expediente',
    field_key VARCHAR(120) NOT NULL,
    field_label VARCHAR(255) NOT NULL,
    field_type VARCHAR(32) NOT NULL DEFAULT 'text',
    opciones TEXT NULL,
    requerido TINYINT(1) NOT NULL DEFAULT 0,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_gestdoc_cf (seccion, field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gestdoc_custom_values (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    custom_field_id INT UNSIGNED NOT NULL,
    valor TEXT NULL,
    UNIQUE KEY uq_gestdoc_cv (expediente_id, custom_field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mod_gestdoc_settings (clave, valor) VALUES
    ('default_view','kanban'),
    ('tabs_visible','["dashboard","checklist","resumen","visitas","firmas","documentos","colaboradores","galeria","alertas","timeline","vinculados","financiero","notificaciones","historial"]'),
    ('panel_tabs_visible','["expedientes","busqueda","actividad"]'),
    ('confetti_on_close','1'),
    ('enter_to_next_field','1');

INSERT IGNORE INTO mod_gestdoc_sections (slug, label, icon, orden, visible, is_system, descripcion) VALUES
    ('datos','Datos del asunto','folder-open',10,1,1,'Sección base · no ocultable'),
    ('cliente','Cliente','user',20,1,1,'Datos del titular'),
    ('responsables','Responsables','users',30,1,1,'Comercial, firmas, marketing'),
    ('participantes','Participantes','user-plus',40,1,1,'Coparticipantes'),
    ('honorarios','Honorarios','calculator',50,1,1,'Comisiones y honorarios'),
    ('valoracion','Valoración estimada','trending-up',60,1,1,'Estimación de importe'),
    ('anticipo','Anticipo y formalización','pen-square',70,1,1,'Importe de anticipo, formalización'),
    ('exclusividad','Exclusividad','shield',80,1,0,'Periodo en exclusiva'),
    ('notas','Notas','sticky-note',90,1,0,'Observaciones libres');

INSERT IGNORE INTO mod_gestdoc_phases (operacion_tipo, slug, label, color, orden, is_final, is_system) VALUES
    ('GENERAL','APERTURA','Apertura','blue',10,0,1),
    ('GENERAL','EN_CURSO','En curso','amber',20,0,1),
    ('GENERAL','REVISION','Revisión','violet',30,0,1),
    ('GENERAL','CERRADO','Cerrado','emerald',40,1,1);

INSERT IGNORE INTO mod_gestdoc_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES
    ('GENERAL','APERTURA','identificacion_cliente','Documento identificativo del cliente',10,1),
    ('GENERAL','APERTURA','contrato_firmado','Contrato/acuerdo firmado',20,1),
    ('GENERAL','EN_CURSO','documentacion_soporte','Documentación de soporte',10,0),
    ('GENERAL','REVISION','validacion_interna','Validación interna',10,1),
    ('GENERAL','CERRADO','documento_cierre','Documento de cierre / factura final',10,1);
