-- gestor_rrss · esquema MySQL (produccion). Generado desde install.sqlite.sql.
-- Reglas: INT AUTO_INCREMENT, KEY dentro del CREATE, sin DEFAULT en TEXT.

CREATE TABLE IF NOT EXISTS gr_marcas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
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
    updated_at TIMESTAMP,
    KEY idx_gr_marcas_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_asignaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    marca_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_cuentas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    plataforma VARCHAR(30) NOT NULL,
    api_account_id VARCHAR(120),
    nombre_cuenta VARCHAR(191),
    handle VARCHAR(120),
    avatar_url TEXT,
    estado VARCHAR(20) NOT NULL DEFAULT 'conectada',
    capacidades_json TEXT,
    destino_json TEXT,
    followers INT NOT NULL DEFAULT 0,
    connected_at TIMESTAMP,
    expires_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_cuentas_marca (marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_invitaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    plataformas_json TEXT,
    token VARCHAR(64) NOT NULL UNIQUE,
    email VARCHAR(191),
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at TIMESTAMP,
    expires_at TIMESTAMP,
    KEY idx_gr_invitaciones_marca (marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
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
    created_by INT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP,
    KEY idx_gr_posts_marca (marca_id),
    KEY idx_gr_posts_estado (estado),
    KEY idx_gr_posts_sched (scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_post_destinos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    cuenta_id INT NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    texto_adaptado TEXT,
    api_result_id VARCHAR(120),
    error TEXT,
    published_at TIMESTAMP,
    validacion_json TEXT,
    UNIQUE (post_id, cuenta_id),
    KEY idx_gr_pdest_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_interacciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    cuenta_id INT,
    plataforma VARCHAR(30) NOT NULL,
    tipo VARCHAR(20) NOT NULL,
    api_id VARCHAR(120),
    post_id INT,
    autor VARCHAR(191),
    autor_avatar TEXT,
    texto TEXT,
    hilo_json TEXT,
    rating INT,
    sentimiento VARCHAR(20) NOT NULL DEFAULT 'neutro',
    estado VARCHAR(20) NOT NULL DEFAULT 'nueva',
    oculto INT NOT NULL DEFAULT 0,
    likeado INT NOT NULL DEFAULT 0,
    respuesta TEXT,
    respondido_por INT,
    respondido_at TIMESTAMP,
    ticket_id INT,
    lead_id INT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_inter_marca (marca_id),
    KEY idx_gr_inter_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_competidores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    nombre VARCHAR(191) NOT NULL,
    plataforma VARCHAR(30) NOT NULL,
    handle VARCHAR(120),
    url VARCHAR(500),
    activo INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_comp_marca (marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_comp_snapshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    competidor_id INT NOT NULL,
    fecha DATE NOT NULL,
    followers INT NOT NULL DEFAULT 0,
    posts_semana INT NOT NULL DEFAULT 0,
    engagement_rate DOUBLE NOT NULL DEFAULT 0,
    formatos_json TEXT,
    hashtags_json TEXT,
    top_post_json TEXT,
    UNIQUE (competidor_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_tendencias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'hashtag',
    nombre VARCHAR(191) NOT NULL,
    plataforma VARCHAR(30),
    tendencia VARCHAR(20) NOT NULL DEFAULT 'estable',
    viral INT NOT NULL DEFAULT 0,
    volumen INT NOT NULL DEFAULT 0,
    relevancia INT NOT NULL DEFAULT 50,
    fecha DATE,
    fuente VARCHAR(60),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_tend_marca (marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_oportunidades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    descripcion TEXT,
    tipo VARCHAR(30),
    origen VARCHAR(20) NOT NULL DEFAULT 'tendencia',
    prioridad VARCHAR(10) NOT NULL DEFAULT 'media',
    estado VARCHAR(20) NOT NULL DEFAULT 'nueva',
    post_id INT,
    payload_json TEXT,
    fecha DATE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_opp_marca (marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_webhooks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT,
    nombre VARCHAR(191) NOT NULL,
    url VARCHAR(500) NOT NULL,
    eventos_json TEXT,
    secreto VARCHAR(120),
    activo INT NOT NULL DEFAULT 1,
    last_status INT,
    last_fired_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_webhook_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    webhook_id INT NOT NULL,
    evento VARCHAR(60) NOT NULL,
    payload_json TEXT,
    http_status INT,
    intentos INT NOT NULL DEFAULT 1,
    ok INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_whlog_wh (webhook_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_eventos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT,
    cuenta_id INT,
    tipo VARCHAR(60) NOT NULL,
    entidad VARCHAR(40),
    entidad_id INT,
    detalle TEXT,
    payload_json TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_eventos_marca (marca_id),
    KEY idx_gr_eventos_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_reglas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    marca_id INT NOT NULL,
    nombre VARCHAR(191) NOT NULL,
    disparador VARCHAR(40) NOT NULL,
    condiciones_json TEXT,
    accion VARCHAR(40) NOT NULL,
    params_json TEXT,
    activa INT NOT NULL DEFAULT 1,
    last_run_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_reglas_marca (marca_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_metricas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cuenta_id INT NOT NULL,
    fecha DATE NOT NULL,
    followers INT NOT NULL DEFAULT 0,
    alcance INT NOT NULL DEFAULT 0,
    impresiones INT NOT NULL DEFAULT 0,
    engagement INT NOT NULL DEFAULT 0,
    clics INT NOT NULL DEFAULT 0,
    publicaciones INT NOT NULL DEFAULT 0,
    UNIQUE (cuenta_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_formatos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plataforma VARCHAR(30) NOT NULL UNIQUE,
    specs_json TEXT,
    updated_at TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gr_ajustes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(120) NOT NULL UNIQUE,
    valor TEXT,
    updated_at TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
