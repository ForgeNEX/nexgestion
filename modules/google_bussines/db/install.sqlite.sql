-- ═══════════════════════════════════════════════════════════════════════════
-- GOOGLE BUSINESS · Gestión centralizada de fichas de Google Business Profile
-- Esquema SQLite (preview). El install.mysql.sql se genera desde este fichero
-- (recordar: TEXT con DEFAULT → VARCHAR(191) en MySQL; índices dentro del CREATE).
-- Prefijo de tablas: gb_
-- ═══════════════════════════════════════════════════════════════════════════

-- SECCIÓN 1 · Cuentas y conexiones (multi-cuenta, multi-método)
CREATE TABLE IF NOT EXISTS gb_cuentas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,                             -- nombre de la conexión
    metodo TEXT NOT NULL DEFAULT 'manual',            -- oauth | agencia | manual
    google_email TEXT,                                -- cuenta Google vinculada
    cliente_id INTEGER,                               -- cliente del CRM (clients.id)
    grupo_ubicaciones TEXT,                           -- location group (modo agencia)
    estado TEXT NOT NULL DEFAULT 'manual',            -- conectada | expirada | manual | error
    token_expira TEXT,                                -- caducidad del token (oauth/agencia)
    ultimo_sync TEXT,                                 -- última sincronización
    notas TEXT,
    created_at TEXT,
    updated_at TEXT,
    deleted_at TEXT
);

-- Log de sincronizaciones por cuenta (salud de la conexión)
CREATE TABLE IF NOT EXISTS gb_sync_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL,
    fecha TEXT,
    tipo TEXT NOT NULL DEFAULT 'sync',                -- sync | reconnect | error
    resultado TEXT NOT NULL DEFAULT 'ok',             -- ok | error
    detalle TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_sync_cuenta ON gb_sync_log (cuenta_id, fecha);

-- SECCIÓN 2 · Fichas / ubicaciones
CREATE TABLE IF NOT EXISTS gb_listings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cuenta_id INTEGER NOT NULL,                       -- gb_cuentas.id
    cliente_id INTEGER,                               -- clients.id (CRM)
    nombre TEXT NOT NULL,
    direccion TEXT,                                   -- NAP completo
    telefono TEXT,
    categoria_principal TEXT,
    categorias_secundarias TEXT,                      -- JSON array de claves
    web TEXT,
    descripcion TEXT,
    atributos TEXT,                                   -- JSON array de claves (gb_atributos())
    zona_servicio TEXT,
    verificado INTEGER NOT NULL DEFAULT 0,
    estado TEXT NOT NULL DEFAULT 'activa',            -- activa | pendiente | suspendida
    completitud INTEGER NOT NULL DEFAULT 0,           -- % cacheado (gb_completitud_calc)
    tono_marca TEXT NOT NULL DEFAULT 'cercano',       -- formal | cercano | comercial (IA)
    idioma_respuesta TEXT NOT NULL DEFAULT 'es',
    modo_ia TEXT NOT NULL DEFAULT 'aprobar',          -- aprobar | auto
    created_at TEXT,
    updated_at TEXT,
    deleted_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_listings_cuenta ON gb_listings (cuenta_id);
CREATE INDEX IF NOT EXISTS idx_gb_listings_cliente ON gb_listings (cliente_id);

-- Historial de cambios de la ficha
CREATE TABLE IF NOT EXISTS gb_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'campo',               -- campo | horario | foto | post | review | conexion | sistema
    campo TEXT,
    valor_anterior TEXT,
    valor_nuevo TEXT,
    usuario TEXT,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_historial_listing ON gb_historial (listing_id, created_at);

-- SECCIÓN 3 · Horarios
CREATE TABLE IF NOT EXISTS gb_horarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    dia INTEGER NOT NULL,                             -- 0=lunes … 6=domingo
    cerrado INTEGER NOT NULL DEFAULT 0,
    apertura1 TEXT, cierre1 TEXT,                     -- 'HH:MM'
    apertura2 TEXT, cierre2 TEXT,                     -- segunda franja opcional
    UNIQUE (listing_id, dia)
);

CREATE TABLE IF NOT EXISTS gb_horarios_especiales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,                              -- YYYY-MM-DD
    nombre TEXT,                                      -- 'Navidad', 'Puente de mayo'…
    cerrado INTEGER NOT NULL DEFAULT 0,
    apertura TEXT, cierre TEXT,
    confirmado INTEGER NOT NULL DEFAULT 1,            -- 0 = propuesto (festivo detectado)
    created_at TEXT,
    UNIQUE (listing_id, fecha)
);

-- SECCIÓN 4 · Publicaciones
CREATE TABLE IF NOT EXISTS gb_posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'novedad',             -- oferta | novedad | evento
    titulo TEXT NOT NULL,
    texto TEXT,
    imagen_path TEXT,                                 -- storage/fotos/… (o vacío)
    boton TEXT NOT NULL DEFAULT 'ninguno',            -- ninguno | llamar | reservar | mas_info | comprar
    boton_url TEXT,
    fecha_inicio TEXT,                                -- oferta/evento: rango
    fecha_fin TEXT,
    fecha_programada TEXT,                            -- programación
    fecha_publicado TEXT,
    estado TEXT NOT NULL DEFAULT 'borrador',          -- borrador | programado | publicado | error
    error_msg TEXT,
    origen_ia INTEGER NOT NULL DEFAULT 0,
    grupo_uuid TEXT,                                  -- lote multi-ficha
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_posts_listing ON gb_posts (listing_id, estado);
CREATE INDEX IF NOT EXISTS idx_gb_posts_prog ON gb_posts (fecha_programada);

-- SECCIÓN 5 · Fotos
CREATE TABLE IF NOT EXISTS gb_fotos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'interior',       -- logo | portada | interior | equipo | productos
    path TEXT NOT NULL,                               -- relativo al módulo (storage/fotos/…)
    filename TEXT,
    mime TEXT,
    size INTEGER,
    estado TEXT NOT NULL DEFAULT 'subida',            -- subida | programada | sugerida | rechazada
    fecha_programada TEXT,
    fecha_subida TEXT,
    origen TEXT NOT NULL DEFAULT 'manual',            -- manual | medios | sugerencia | ia | seed
    sugerida_por TEXT,                                -- módulo que la propuso
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_fotos_listing ON gb_fotos (listing_id, categoria);

-- SECCIÓN 6 · Reseñas y preguntas
CREATE TABLE IF NOT EXISTS gb_reviews (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    autor TEXT,
    rating INTEGER NOT NULL DEFAULT 5,                -- 1..5
    texto TEXT,
    fecha TEXT,
    respondida INTEGER NOT NULL DEFAULT 0,
    respuesta TEXT,
    fecha_respuesta TEXT,
    origen_respuesta TEXT,                            -- manual | ia | auto
    ticket_id INTEGER,                                -- ticket CRM creado (si negativa)
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_reviews_listing ON gb_reviews (listing_id, respondida);

CREATE TABLE IF NOT EXISTS gb_preguntas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    autor TEXT,                                       -- vacío si FAQ propia
    pregunta TEXT NOT NULL,
    fecha TEXT,
    respuesta TEXT,
    fecha_respuesta TEXT,
    origen_respuesta TEXT,                            -- manual | ia
    es_faq INTEGER NOT NULL DEFAULT 0,                -- 1 = FAQ publicada por el negocio
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_preguntas_listing ON gb_preguntas (listing_id);

-- SECCIÓN 7 · SEO local: keywords y rankings
CREATE TABLE IF NOT EXISTS gb_keywords (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    keyword TEXT NOT NULL,
    volumen INTEGER,                                  -- demanda estimada/mes
    tendencia TEXT NOT NULL DEFAULT 'estable',        -- subiendo | estable | bajando
    dificultad INTEGER,                               -- 0..100
    viral INTEGER NOT NULL DEFAULT 0,                 -- emergente/viral
    es_gap INTEGER NOT NULL DEFAULT 0,                -- la usa la competencia y la ficha no
    estacional INTEGER NOT NULL DEFAULT 0,
    posicion INTEGER,                                 -- posición local actual (NULL = sin datos)
    posicion_anterior INTEGER,
    origen TEXT NOT NULL DEFAULT 'manual',            -- manual | radar
    activo INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE (listing_id, keyword)
);

CREATE TABLE IF NOT EXISTS gb_rankings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    keyword_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,                              -- YYYY-MM-DD
    posicion INTEGER,
    UNIQUE (keyword_id, fecha)
);

-- SECCIONES 7 y 9 · Competidores locales
CREATE TABLE IF NOT EXISTS gb_competidores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    categoria_principal TEXT,
    rating REAL,
    num_reviews INTEGER,
    posts_mes INTEGER,                                -- frecuencia de publicación
    completitud INTEGER,
    distancia_km REAL,
    keywords TEXT,                                    -- JSON array por las que posiciona
    atributos TEXT,                                   -- JSON array
    detectado_auto INTEGER NOT NULL DEFAULT 0,        -- 1 = detectado por el radar
    activo INTEGER NOT NULL DEFAULT 1,                -- vigilar sí/no
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_comp_listing ON gb_competidores (listing_id);

-- Evolución temporal de cada competidor (snapshots del radar)
CREATE TABLE IF NOT EXISTS gb_competidor_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    competidor_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    rating REAL,
    num_reviews INTEGER,
    posts_mes INTEGER,
    completitud INTEGER,
    UNIQUE (competidor_id, fecha)
);

-- SECCIÓN 9 · Radar: configuración, ejecuciones, alertas y recomendaciones
CREATE TABLE IF NOT EXISTS gb_radar_config (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL UNIQUE,
    frecuencia TEXT NOT NULL DEFAULT 'semanal',       -- diaria | semanal | manual
    radio_km REAL NOT NULL DEFAULT 5,
    zona TEXT,                                        -- área geográfica a vigilar
    fuentes TEXT,                                     -- JSON array: api_google | api_seo | ia_web
    max_competidores INTEGER NOT NULL DEFAULT 8,
    ultimo_analisis TEXT
);

CREATE TABLE IF NOT EXISTS gb_radar_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    fecha TEXT,
    fuente TEXT,                                      -- fuente(s) usadas
    resumen TEXT,                                     -- informe en lenguaje natural
    num_alertas INTEGER NOT NULL DEFAULT 0,
    num_recomendaciones INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_gb_radar_runs ON gb_radar_runs (listing_id, fecha);

CREATE TABLE IF NOT EXISTS gb_alertas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'sistema',             -- competidor | keyword | review | horario | festivo | sistema
    titulo TEXT NOT NULL,
    detalle TEXT,
    prioridad TEXT NOT NULL DEFAULT 'media',          -- alta | media | baja
    leida INTEGER NOT NULL DEFAULT 0,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_alertas_listing ON gb_alertas (listing_id, leida);

CREATE TABLE IF NOT EXISTS gb_recomendaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'keyword',             -- keyword | post | categoria | atributo | review | foto | horario
    titulo TEXT NOT NULL,
    detalle TEXT,
    prioridad INTEGER NOT NULL DEFAULT 2,             -- 1 alta · 2 media · 3 baja
    puntuacion INTEGER,                               -- potencial 0..100 (panel "oportunidades ahora")
    keyword_id INTEGER,                               -- si aplica
    estado TEXT NOT NULL DEFAULT 'nueva',             -- nueva | tarea | post | hecha | descartada
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_recos_listing ON gb_recomendaciones (listing_id, estado);

-- SECCIÓN 1 (modo manual) · Tareas pendientes de aplicar en Google
CREATE TABLE IF NOT EXISTS gb_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER,
    cuenta_id INTEGER,
    titulo TEXT NOT NULL,
    detalle TEXT,
    origen TEXT NOT NULL DEFAULT 'manual',            -- manual | cambio | radar | recomendacion | review
    estado TEXT NOT NULL DEFAULT 'pendiente',         -- pendiente | aplicada | descartada
    fecha_aplicada TEXT,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_gb_tareas_estado ON gb_tareas (estado);

-- DASHBOARD · Métricas diarias de rendimiento (vistas, clics, llamadas, rutas)
CREATE TABLE IF NOT EXISTS gb_metricas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    listing_id INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    vistas INTEGER NOT NULL DEFAULT 0,
    clicks_web INTEGER NOT NULL DEFAULT 0,
    llamadas INTEGER NOT NULL DEFAULT 0,
    rutas INTEGER NOT NULL DEFAULT 0,
    UNIQUE (listing_id, fecha)
);
