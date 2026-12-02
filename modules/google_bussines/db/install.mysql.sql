-- GOOGLE BUSINESS · esquema MySQL (generado desde install.sqlite.sql)
-- Reglas aplicadas: AUTOINCREMENT->AUTO_INCREMENT, TEXT+DEFAULT->VARCHAR(191),
-- columnas en UNIQUE/INDEX -> VARCHAR(191), índices dentro del CREATE TABLE.

CREATE TABLE IF NOT EXISTS gb_cuentas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre TEXT NOT NULL,
    metodo VARCHAR(191) NOT NULL DEFAULT 'manual',
    google_email TEXT,
    cliente_id INTEGER,
    grupo_ubicaciones TEXT,
    estado VARCHAR(191) NOT NULL DEFAULT 'manual',
    token_expira TEXT,
    ultimo_sync TEXT,
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    deleted_at TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_sync_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cuenta_id INTEGER NOT NULL,
    fecha VARCHAR(191),
    tipo VARCHAR(191) NOT NULL DEFAULT 'sync',
    resultado VARCHAR(191) NOT NULL DEFAULT 'ok',
    detalle TEXT,
    KEY idx_gb_sync_cuenta (cuenta_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_listings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cuenta_id INTEGER NOT NULL,
    cliente_id INTEGER,
    nombre TEXT NOT NULL,
    direccion TEXT,
    telefono TEXT,
    categoria_principal TEXT,
    categorias_secundarias TEXT,
    web TEXT,
    descripcion TEXT,
    atributos TEXT,
    zona_servicio TEXT,
    verificado INTEGER NOT NULL DEFAULT 0,
    estado VARCHAR(191) NOT NULL DEFAULT 'activa',
    completitud INTEGER NOT NULL DEFAULT 0,
    tono_marca VARCHAR(191) NOT NULL DEFAULT 'cercano',
    idioma_respuesta VARCHAR(191) NOT NULL DEFAULT 'es',
    modo_ia VARCHAR(191) NOT NULL DEFAULT 'aprobar',
    created_at TEXT,
    updated_at TEXT,
    deleted_at TEXT,
    KEY idx_gb_listings_cuenta (cuenta_id),
    KEY idx_gb_listings_cliente (cliente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_historial (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    tipo VARCHAR(191) NOT NULL DEFAULT 'campo',
    campo TEXT,
    valor_anterior TEXT,
    valor_nuevo TEXT,
    usuario TEXT,
    created_at VARCHAR(191),
    KEY idx_gb_historial_listing (listing_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_horarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    dia INTEGER NOT NULL,
    cerrado INTEGER NOT NULL DEFAULT 0,
    apertura1 TEXT,
    cierre1 TEXT,
    apertura2 TEXT,
    cierre2 TEXT,
    UNIQUE (listing_id, dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_horarios_especiales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    fecha VARCHAR(191) NOT NULL,
    nombre TEXT,
    cerrado INTEGER NOT NULL DEFAULT 0,
    apertura TEXT,
    cierre TEXT,
    confirmado INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    UNIQUE (listing_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    tipo VARCHAR(191) NOT NULL DEFAULT 'novedad',
    titulo TEXT NOT NULL,
    texto TEXT,
    imagen_path TEXT,
    boton VARCHAR(191) NOT NULL DEFAULT 'ninguno',
    boton_url TEXT,
    fecha_inicio TEXT,
    fecha_fin TEXT,
    fecha_programada VARCHAR(191),
    fecha_publicado TEXT,
    estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
    error_msg TEXT,
    origen_ia INTEGER NOT NULL DEFAULT 0,
    grupo_uuid TEXT,
    created_at TEXT,
    updated_at TEXT,
    KEY idx_gb_posts_listing (listing_id, estado),
    KEY idx_gb_posts_prog (fecha_programada)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_fotos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    categoria VARCHAR(191) NOT NULL DEFAULT 'interior',
    path TEXT NOT NULL,
    filename TEXT,
    mime TEXT,
    size INTEGER,
    estado VARCHAR(191) NOT NULL DEFAULT 'subida',
    fecha_programada TEXT,
    fecha_subida TEXT,
    origen VARCHAR(191) NOT NULL DEFAULT 'manual',
    sugerida_por TEXT,
    created_at TEXT,
    KEY idx_gb_fotos_listing (listing_id, categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    autor TEXT,
    rating INTEGER NOT NULL DEFAULT 5,
    texto TEXT,
    fecha TEXT,
    respondida INTEGER NOT NULL DEFAULT 0,
    respuesta TEXT,
    fecha_respuesta TEXT,
    origen_respuesta TEXT,
    ticket_id INTEGER,
    created_at TEXT,
    KEY idx_gb_reviews_listing (listing_id, respondida)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_preguntas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    autor TEXT,
    pregunta TEXT NOT NULL,
    fecha TEXT,
    respuesta TEXT,
    fecha_respuesta TEXT,
    origen_respuesta TEXT,
    es_faq INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    KEY idx_gb_preguntas_listing (listing_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_keywords (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    keyword VARCHAR(191) NOT NULL,
    volumen INTEGER,
    tendencia VARCHAR(191) NOT NULL DEFAULT 'estable',
    dificultad INTEGER,
    viral INTEGER NOT NULL DEFAULT 0,
    es_gap INTEGER NOT NULL DEFAULT 0,
    estacional INTEGER NOT NULL DEFAULT 0,
    posicion INTEGER,
    posicion_anterior INTEGER,
    origen VARCHAR(191) NOT NULL DEFAULT 'manual',
    activo INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (listing_id, keyword)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_rankings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    keyword_id INTEGER NOT NULL,
    fecha VARCHAR(191) NOT NULL,
    posicion INTEGER,
    UNIQUE (keyword_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_competidores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    categoria_principal TEXT,
    rating REAL,
    num_reviews INTEGER,
    posts_mes INTEGER,
    completitud INTEGER,
    distancia_km REAL,
    keywords TEXT,
    atributos TEXT,
    detectado_auto INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    updated_at TEXT,
    KEY idx_gb_comp_listing (listing_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_competidor_historial (
    id INT AUTO_INCREMENT PRIMARY KEY,
    competidor_id INTEGER NOT NULL,
    fecha VARCHAR(191) NOT NULL,
    rating REAL,
    num_reviews INTEGER,
    posts_mes INTEGER,
    completitud INTEGER,
    UNIQUE (competidor_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_radar_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL UNIQUE,
    frecuencia VARCHAR(191) NOT NULL DEFAULT 'semanal',
    radio_km REAL NOT NULL DEFAULT 5,
    zona TEXT,
    fuentes TEXT,
    max_competidores INTEGER NOT NULL DEFAULT 8,
    ultimo_analisis TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_radar_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    fecha VARCHAR(191),
    fuente TEXT,
    resumen TEXT,
    num_alertas INTEGER NOT NULL DEFAULT 0,
    num_recomendaciones INTEGER NOT NULL DEFAULT 0,
    KEY idx_gb_radar_runs (listing_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_alertas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    tipo VARCHAR(191) NOT NULL DEFAULT 'sistema',
    titulo TEXT NOT NULL,
    detalle TEXT,
    prioridad VARCHAR(191) NOT NULL DEFAULT 'media',
    leida INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    KEY idx_gb_alertas_listing (listing_id, leida)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_recomendaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    tipo VARCHAR(191) NOT NULL DEFAULT 'keyword',
    titulo TEXT NOT NULL,
    detalle TEXT,
    prioridad INTEGER NOT NULL DEFAULT 2,
    puntuacion INTEGER,
    keyword_id INTEGER,
    estado VARCHAR(191) NOT NULL DEFAULT 'nueva',
    created_at TEXT,
    updated_at TEXT,
    KEY idx_gb_recos_listing (listing_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_tareas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER,
    cuenta_id INTEGER,
    titulo TEXT NOT NULL,
    detalle TEXT,
    origen VARCHAR(191) NOT NULL DEFAULT 'manual',
    estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
    fecha_aplicada TEXT,
    created_at TEXT,
    KEY idx_gb_tareas_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gb_metricas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INTEGER NOT NULL,
    fecha VARCHAR(191) NOT NULL,
    vistas INTEGER NOT NULL DEFAULT 0,
    clicks_web INTEGER NOT NULL DEFAULT 0,
    llamadas INTEGER NOT NULL DEFAULT 0,
    rutas INTEGER NOT NULL DEFAULT 0,
    UNIQUE (listing_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
