-- huerta_erp · Administración (RRHH, nóminas, documentos, evaluaciones). Maestro de personas: hue_trabajadores.
-- Paridad estricta con admin.install.mysql.sql. Sin punto y coma dentro de literales.

-- Datos laborales ampliados 1:1 con hue_trabajadores (DNI, contrato, prueba, nacimiento, línea para no técnicos)
CREATE TABLE IF NOT EXISTS hue_rrhh_fichas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    dni TEXT,
    num_ss TEXT,
    fecha_nacimiento TEXT,
    puesto TEXT,
    linea TEXT,
    tipo_contrato TEXT NOT NULL DEFAULT 'indefinido',
    jornada TEXT NOT NULL DEFAULT 'completa',
    fecha_fin_contrato TEXT,
    fecha_fin_prueba TEXT,
    fecha_baja TEXT,
    motivo_baja TEXT,
    notas TEXT,
    updated_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (trabajador_id)
);
CREATE INDEX IF NOT EXISTS ix_hue_rrhh_fichas_dni ON hue_rrhh_fichas (dni);

-- Nóminas mensuales (fuente de COSTE REAL de personal para la rentabilidad). Importes en céntimos.
CREATE TABLE IF NOT EXISTS hue_nominas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    periodo TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'mensual',
    bruto_cents INTEGER NOT NULL DEFAULT 0,
    ss_trabajador_cents INTEGER NOT NULL DEFAULT 0,
    irpf_cents INTEGER NOT NULL DEFAULT 0,
    neto_cents INTEGER NOT NULL DEFAULT 0,
    ss_empresa_cents INTEGER NOT NULL DEFAULT 0,
    otros_costes_cents INTEGER NOT NULL DEFAULT 0,
    coste_empresa_cents INTEGER NOT NULL DEFAULT 0,
    horas_extra REAL NOT NULL DEFAULT 0,
    horas_extra_cents INTEGER NOT NULL DEFAULT 0,
    dietas_cents INTEGER NOT NULL DEFAULT 0,
    pdf_ruta TEXT,
    pdf_nombre TEXT,
    origen TEXT NOT NULL DEFAULT 'manual',
    notas TEXT,
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (trabajador_id, periodo, tipo)
);
CREATE INDEX IF NOT EXISTS ix_hue_nominas_periodo ON hue_nominas (periodo);

-- Documentos del trabajador (contrato, nómina, DNI, certificado, PRL, otros) con caducidad
CREATE TABLE IF NOT EXISTS hue_rrhh_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    fichero TEXT,
    mime TEXT,
    size_bytes INTEGER NOT NULL DEFAULT 0,
    periodo TEXT,
    fecha_caducidad TEXT,
    notas TEXT,
    subido_por INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_hue_rrhh_docs_trab ON hue_rrhh_documentos (trabajador_id, tipo);
CREATE INDEX IF NOT EXISTS ix_hue_rrhh_docs_cad ON hue_rrhh_documentos (fecha_caducidad);

-- Evaluaciones de desempeño + objetivos
CREATE TABLE IF NOT EXISTS hue_evaluaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    trabajador_id INTEGER NOT NULL,
    evaluador_user_id INTEGER,
    evaluador_nombre TEXT,
    fecha TEXT NOT NULL,
    periodo TEXT NOT NULL,
    puntuacion INTEGER NOT NULL DEFAULT 5,
    comentarios TEXT,
    plan_mejora TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_hue_evaluaciones_trab ON hue_evaluaciones (trabajador_id, fecha);

CREATE TABLE IF NOT EXISTS hue_evaluacion_objetivos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evaluacion_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'parcial',
    orden INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS ix_hue_eval_obj_eval ON hue_evaluacion_objetivos (evaluacion_id);
