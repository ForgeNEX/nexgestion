CREATE TABLE IF NOT EXISTS mod_gestdoc_expedientes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    code TEXT NULL,
    titulo TEXT NOT NULL DEFAULT 'Expediente',
    operacion_tipo TEXT NOT NULL DEFAULT 'GENERAL',
    operation_size TEXT NOT NULL DEFAULT 'INDIVIDUAL',
    estado TEXT NOT NULL DEFAULT 'ACTIVO',
    current_phase TEXT NOT NULL DEFAULT 'APERTURA',
    asunto_ubicacion TEXT NULL,
    asunto_localidad TEXT NULL,
    asunto_ref TEXT NULL,
    asunto_valor REAL NULL,
    commission_percent REAL NULL,
    commission_fixed REAL NULL,
    commission_invoiced INTEGER NOT NULL DEFAULT 0,
    commission_paid INTEGER NOT NULL DEFAULT 0,
    anticipo_amount REAL NULL,
    anticipo_deadline TEXT NULL,
    formalizacion_responsable TEXT NULL,
    formalizacion_lugar TEXT NULL,
    formalizacion_fecha TEXT NULL,
    valuation_estimated REAL NULL,
    valuation_notes TEXT NULL,
    exclusivity_start TEXT NULL,
    exclusivity_end TEXT NULL,
    exclusivity_months INTEGER NULL,
    notas TEXT NULL,
    responsable_comercial_user_id INTEGER NULL,
    responsable_firmas_user_id INTEGER NULL,
    responsable_marketing_user_id INTEGER NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gestdoc_client ON mod_gestdoc_expedientes(client_id);
CREATE INDEX IF NOT EXISTS idx_gestdoc_phase  ON mod_gestdoc_expedientes(current_phase);
CREATE INDEX IF NOT EXISTS idx_gestdoc_estado ON mod_gestdoc_expedientes(estado);
CREATE INDEX IF NOT EXISTS idx_gestdoc_op     ON mod_gestdoc_expedientes(operacion_tipo);

CREATE TABLE IF NOT EXISTS mod_gestdoc_phase_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL,
    from_phase TEXT NULL,
    to_phase TEXT NOT NULL,
    decision TEXT NULL,
    notas TEXT NULL,
    changed_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expediente_id) REFERENCES mod_gestdoc_expedientes(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_gestdoc_hist_exp ON mod_gestdoc_phase_history(expediente_id);

CREATE TABLE IF NOT EXISTS mod_gestdoc_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operacion_tipo TEXT NOT NULL,
    phase TEXT NOT NULL DEFAULT 'APERTURA',
    item_key TEXT NOT NULL,
    item_label TEXT NOT NULL,
    orden INTEGER NOT NULL DEFAULT 100,
    obligatorio INTEGER NOT NULL DEFAULT 1
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_gestdoc_tpl_key ON mod_gestdoc_templates(operacion_tipo, phase, item_key);

CREATE TABLE IF NOT EXISTS mod_gestdoc_expediente_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL,
    phase TEXT NOT NULL DEFAULT 'APERTURA',
    item_key TEXT NOT NULL,
    item_label TEXT NOT NULL,
    obligatorio INTEGER NOT NULL DEFAULT 1,
    orden INTEGER NOT NULL DEFAULT 100,
    estado_item TEXT NOT NULL DEFAULT 'pendiente',
    vencimiento_at TEXT NULL,
    observaciones TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expediente_id) REFERENCES mod_gestdoc_expedientes(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_gestdoc_item_exp   ON mod_gestdoc_expediente_items(expediente_id);
CREATE INDEX IF NOT EXISTS idx_gestdoc_item_phase ON mod_gestdoc_expediente_items(phase);

CREATE TABLE IF NOT EXISTS mod_gestdoc_item_media_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_item_id INTEGER NOT NULL,
    media_id INTEGER NOT NULL,
    linked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (expediente_item_id, media_id),
    FOREIGN KEY (expediente_item_id) REFERENCES mod_gestdoc_expediente_items(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_visitas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL,
    visit_date TEXT NOT NULL,
    visitor_name TEXT NOT NULL,
    visitor_phone TEXT NULL,
    feedback TEXT NULL,
    interest_level TEXT NOT NULL DEFAULT 'MID',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expediente_id) REFERENCES mod_gestdoc_expedientes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_firmas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL,
    document_name TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'PENDIENTE',
    signing_order TEXT NOT NULL DEFAULT 'PARALLEL',
    signers_json TEXT NULL,
    expires_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expediente_id) REFERENCES mod_gestdoc_expedientes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_notas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL,
    autor_user_id INTEGER NULL,
    tipo TEXT NOT NULL DEFAULT 'nota',
    body TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expediente_id) REFERENCES mod_gestdoc_expedientes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave TEXT NOT NULL UNIQUE,
    valor TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    icon TEXT NULL,
    orden INTEGER NOT NULL DEFAULT 0,
    visible INTEGER NOT NULL DEFAULT 1,
    is_system INTEGER NOT NULL DEFAULT 0,
    descripcion TEXT NULL
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_custom_fields (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    seccion TEXT NOT NULL DEFAULT 'expediente',
    field_key TEXT NOT NULL,
    field_label TEXT NOT NULL,
    field_type TEXT NOT NULL DEFAULT 'text',
    opciones TEXT NULL,
    requerido INTEGER NOT NULL DEFAULT 0,
    visible INTEGER NOT NULL DEFAULT 1,
    orden INTEGER NOT NULL DEFAULT 0,
    UNIQUE(seccion, field_key)
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_custom_values (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expediente_id INTEGER NOT NULL,
    custom_field_id INTEGER NOT NULL,
    valor TEXT NULL,
    UNIQUE(expediente_id, custom_field_id),
    FOREIGN KEY (expediente_id) REFERENCES mod_gestdoc_expedientes(id) ON DELETE CASCADE,
    FOREIGN KEY (custom_field_id) REFERENCES mod_gestdoc_custom_fields(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_phases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    operacion_tipo TEXT NOT NULL DEFAULT 'GENERAL',
    slug TEXT NOT NULL,
    label TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'blue',
    orden INTEGER NOT NULL DEFAULT 0,
    is_final INTEGER NOT NULL DEFAULT 0,
    is_system INTEGER NOT NULL DEFAULT 0,
    visible INTEGER NOT NULL DEFAULT 1,
    UNIQUE(operacion_tipo, slug)
);

CREATE TABLE IF NOT EXISTS mod_gestdoc_custom_flows (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    orden INTEGER NOT NULL DEFAULT 0,
    visible INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO mod_gestdoc_settings (clave, valor) VALUES
    ('default_view','kanban'),
    ('tabs_visible','["dashboard","checklist","resumen","visitas","firmas","documentos","colaboradores","galeria","alertas","timeline","vinculados","financiero","notificaciones","historial"]'),
    ('panel_tabs_visible','["expedientes","busqueda","actividad"]'),
    ('confetti_on_close','1'),
    ('enter_to_next_field','1');

INSERT OR IGNORE INTO mod_gestdoc_sections (slug, label, icon, orden, visible, is_system, descripcion) VALUES
    ('datos','Datos del asunto','folder-open',10,1,1,'Sección base · no ocultable'),
    ('cliente','Cliente','user',20,1,1,'Datos del titular'),
    ('responsables','Responsables','users',30,1,1,'Comercial, firmas, marketing'),
    ('participantes','Participantes','user-plus',40,1,1,'Coparticipantes'),
    ('honorarios','Honorarios','calculator',50,1,1,'Comisiones y honorarios'),
    ('valoracion','Valoración estimada','trending-up',60,1,1,'Estimación de importe'),
    ('anticipo','Anticipo y formalización','pen-square',70,1,1,'Importe de anticipo, formalización'),
    ('exclusividad','Exclusividad','shield',80,1,0,'Periodo en exclusiva'),
    ('notas','Notas','sticky-note',90,1,0,'Observaciones libres');

INSERT OR IGNORE INTO mod_gestdoc_phases (operacion_tipo, slug, label, color, orden, is_final, is_system) VALUES
    ('GENERAL','APERTURA','Apertura','blue',10,0,1),
    ('GENERAL','EN_CURSO','En curso','amber',20,0,1),
    ('GENERAL','REVISION','Revisión','violet',30,0,1),
    ('GENERAL','CERRADO','Cerrado','emerald',40,1,1);

INSERT OR IGNORE INTO mod_gestdoc_templates (operacion_tipo, phase, item_key, item_label, orden, obligatorio) VALUES
    ('GENERAL','APERTURA','identificacion_cliente','Documento identificativo del cliente',10,1),
    ('GENERAL','APERTURA','contrato_firmado','Contrato/acuerdo firmado',20,1),
    ('GENERAL','EN_CURSO','documentacion_soporte','Documentación de soporte',10,0),
    ('GENERAL','REVISION','validacion_interna','Validación interna',10,1),
    ('GENERAL','CERRADO','documento_cierre','Documento de cierre / factura final',10,1);
