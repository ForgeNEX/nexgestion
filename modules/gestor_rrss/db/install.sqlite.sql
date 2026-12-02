-- gestor_rrss · esquema SQLite (preview). Fuente de verdad del modelo de datos.
-- Idempotente: CREATE TABLE IF NOT EXISTS. Prefijo gr_.

CREATE TABLE IF NOT EXISTS gr_marcas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    nombre VARCHAR(191) NOT NULL,
    logo_url TEXT,
    icono_url TEXT,
    color_primario VARCHAR(20) NOT NULL DEFAULT '#4f46e5',
    color_secundario VARCHAR(20) NOT NULL DEFAULT '#0ea5e9',
    sector VARCHAR(120),
    descripcion TEXT,
    tono VARCHAR(30) NOT NULL DEFAULT 'cercano',
    idioma VARCHAR(10) NOT NULL DEFAULT 'es',
    web VARCHAR(255),
    contacto VARCHAR(255),
    audiencia TEXT,
    zona VARCHAR(191),
    hashtags_json TEXT,
    keywords_json TEXT,
    notas TEXT,
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    api_brand_id VARCHAR(120),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_marcas_client ON gr_marcas(client_id);

CREATE TABLE IF NOT EXISTS gr_asignaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    marca_id INTEGER NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, marca_id)
);

CREATE TABLE IF NOT EXISTS gr_cuentas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    plataforma VARCHAR(30) NOT NULL,
    api_account_id VARCHAR(120),
    nombre_cuenta VARCHAR(191),
    handle VARCHAR(120),
    avatar_url TEXT,
    estado VARCHAR(20) NOT NULL DEFAULT 'conectada',
    capacidades_json TEXT,
    destino_json TEXT,
    followers INTEGER NOT NULL DEFAULT 0,
    connected_at TIMESTAMP,
    expires_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_cuentas_marca ON gr_cuentas(marca_id);

CREATE TABLE IF NOT EXISTS gr_invitaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    plataformas_json TEXT,
    token VARCHAR(64) NOT NULL UNIQUE,
    email VARCHAR(191),
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at TIMESTAMP,
    expires_at TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_invitaciones_marca ON gr_invitaciones(marca_id);

CREATE TABLE IF NOT EXISTS gr_posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    texto TEXT,
    link VARCHAR(500),
    ubicacion VARCHAR(191),
    tipo VARCHAR(20) NOT NULL DEFAULT 'imagen',
    media_json TEXT,
    hashtags_json TEXT,
    menciones_json TEXT,
    estado VARCHAR(30) NOT NULL DEFAULT 'borrador',
    origen VARCHAR(20) NOT NULL DEFAULT 'manual',
    scheduled_at TIMESTAMP,
    published_at TIMESTAMP,
    aprobacion_token VARCHAR(64),
    aprobacion_comentario TEXT,
    created_by INTEGER,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_posts_marca ON gr_posts(marca_id);
CREATE INDEX IF NOT EXISTS idx_gr_posts_estado ON gr_posts(estado);
CREATE INDEX IF NOT EXISTS idx_gr_posts_sched ON gr_posts(scheduled_at);

CREATE TABLE IF NOT EXISTS gr_post_destinos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL,
    cuenta_id INTEGER NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    texto_adaptado TEXT,
    api_result_id VARCHAR(120),
    error TEXT,
    published_at TIMESTAMP,
    validacion_json TEXT,
    UNIQUE (post_id, cuenta_id)
);
CREATE INDEX IF NOT EXISTS idx_gr_pdest_post ON gr_post_destinos(post_id);

CREATE TABLE IF NOT EXISTS gr_interacciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    cuenta_id INTEGER,
    plataforma VARCHAR(30) NOT NULL,
    tipo VARCHAR(20) NOT NULL,
    api_id VARCHAR(120),
    post_id INTEGER,
    autor VARCHAR(191),
    autor_avatar TEXT,
    texto TEXT,
    hilo_json TEXT,
    rating INTEGER,
    sentimiento VARCHAR(20) NOT NULL DEFAULT 'neutro',
    estado VARCHAR(20) NOT NULL DEFAULT 'nueva',
    oculto INTEGER NOT NULL DEFAULT 0,
    likeado INTEGER NOT NULL DEFAULT 0,
    respuesta TEXT,
    respondido_por INTEGER,
    respondido_at TIMESTAMP,
    ticket_id INTEGER,
    lead_id INTEGER,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_inter_marca ON gr_interacciones(marca_id);
CREATE INDEX IF NOT EXISTS idx_gr_inter_estado ON gr_interacciones(estado);

CREATE TABLE IF NOT EXISTS gr_competidores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    nombre VARCHAR(191) NOT NULL,
    plataforma VARCHAR(30) NOT NULL,
    handle VARCHAR(120),
    url VARCHAR(500),
    activo INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_comp_marca ON gr_competidores(marca_id);

CREATE TABLE IF NOT EXISTS gr_comp_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    competidor_id INTEGER NOT NULL,
    fecha DATE NOT NULL,
    followers INTEGER NOT NULL DEFAULT 0,
    posts_semana INTEGER NOT NULL DEFAULT 0,
    engagement_rate REAL NOT NULL DEFAULT 0,
    formatos_json TEXT,
    hashtags_json TEXT,
    top_post_json TEXT,
    UNIQUE (competidor_id, fecha)
);

CREATE TABLE IF NOT EXISTS gr_tendencias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'hashtag',
    nombre VARCHAR(191) NOT NULL,
    plataforma VARCHAR(30),
    tendencia VARCHAR(20) NOT NULL DEFAULT 'estable',
    viral INTEGER NOT NULL DEFAULT 0,
    volumen INTEGER NOT NULL DEFAULT 0,
    relevancia INTEGER NOT NULL DEFAULT 50,
    fecha DATE,
    fuente VARCHAR(60),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_tend_marca ON gr_tendencias(marca_id);

CREATE TABLE IF NOT EXISTS gr_oportunidades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    descripcion TEXT,
    tipo VARCHAR(30),
    origen VARCHAR(20) NOT NULL DEFAULT 'tendencia',
    prioridad VARCHAR(10) NOT NULL DEFAULT 'media',
    estado VARCHAR(20) NOT NULL DEFAULT 'nueva',
    post_id INTEGER,
    payload_json TEXT,
    fecha DATE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_opp_marca ON gr_oportunidades(marca_id);

CREATE TABLE IF NOT EXISTS gr_webhooks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER,
    nombre VARCHAR(191) NOT NULL,
    url VARCHAR(500) NOT NULL,
    eventos_json TEXT,
    secreto VARCHAR(120),
    activo INTEGER NOT NULL DEFAULT 1,
    last_status INTEGER,
    last_fired_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gr_webhook_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    webhook_id INTEGER NOT NULL,
    evento VARCHAR(60) NOT NULL,
    payload_json TEXT,
    http_status INTEGER,
    intentos INTEGER NOT NULL DEFAULT 1,
    ok INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_whlog_wh ON gr_webhook_log(webhook_id);

CREATE TABLE IF NOT EXISTS gr_eventos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER,
    cuenta_id INTEGER,
    tipo VARCHAR(60) NOT NULL,
    entidad VARCHAR(40),
    entidad_id INTEGER,
    detalle TEXT,
    payload_json TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_eventos_marca ON gr_eventos(marca_id);
CREATE INDEX IF NOT EXISTS idx_gr_eventos_tipo ON gr_eventos(tipo);

CREATE TABLE IF NOT EXISTS gr_reglas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    marca_id INTEGER NOT NULL,
    nombre VARCHAR(191) NOT NULL,
    disparador VARCHAR(40) NOT NULL,
    condiciones_json TEXT,
    accion VARCHAR(40) NOT NULL,
    params_json TEXT,
    activa INTEGER NOT NULL DEFAULT 1,
    last_run_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_gr_reglas_marca ON gr_reglas(marca_id);

CREATE TABLE IF NOT EXISTS gr_metricas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL,
    fecha DATE NOT NULL,
    followers INTEGER NOT NULL DEFAULT 0,
    alcance INTEGER NOT NULL DEFAULT 0,
    impresiones INTEGER NOT NULL DEFAULT 0,
    engagement INTEGER NOT NULL DEFAULT 0,
    clics INTEGER NOT NULL DEFAULT 0,
    publicaciones INTEGER NOT NULL DEFAULT 0,
    UNIQUE (cuenta_id, fecha)
);

CREATE TABLE IF NOT EXISTS gr_formatos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    plataforma VARCHAR(30) NOT NULL UNIQUE,
    specs_json TEXT,
    updated_at TIMESTAMP
);

CREATE TABLE IF NOT EXISTS gr_ajustes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    clave VARCHAR(120) NOT NULL UNIQUE,
    valor TEXT,
    updated_at TIMESTAMP
);
