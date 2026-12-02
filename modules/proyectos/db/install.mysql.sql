-- Proyectos · esquema MySQL (idempotente)
-- Reglas aplicadas: nada de TEXT con DEFAULT (VARCHAR(191)); claves sobre VARCHAR;
-- sin índices parciales (UNIQUE sobre columna NULLable permite múltiples NULL en MySQL).

CREATE TABLE IF NOT EXISTS pj_settings (
    setting_key   VARCHAR(191) NOT NULL PRIMARY KEY,
    setting_value TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_notificaciones (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NULL,
    tipo       VARCHAR(20) NOT NULL DEFAULT 'info',
    titulo     VARCHAR(255) NOT NULL,
    mensaje    TEXT,
    link       TEXT,
    clave      VARCHAR(191) NULL,
    leida      TINYINT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY idx_pj_notif_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_auditoria (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NULL,
    entidad     VARCHAR(60) NOT NULL,
    entidad_id  INT NULL,
    user_id     INT NULL,
    user_name   VARCHAR(191) NULL,
    accion      VARCHAR(40) NOT NULL,
    campo       VARCHAR(80) NULL,
    valor_old   TEXT,
    valor_new   TEXT,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_audit_proyecto (proyecto_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_proyectos (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    nombre              VARCHAR(255) NOT NULL,
    client_id           INT NULL,
    cliente_nombre      VARCHAR(255) NULL,
    objetivo            TEXT,
    fase                VARCHAR(30) NOT NULL DEFAULT 'planificacion',
    salud               VARCHAR(10) NOT NULL DEFAULT 'verde',
    responsable_user_id INT NULL,
    fecha_inicio        DATE NULL,
    fecha_fin           DATE NULL,
    presupuesto_importe DECIMAL(12,2) NULL,
    presupuesto_horas   DECIMAL(10,2) NULL,
    criterios_exito     TEXT,
    cadencia_revision   VARCHAR(20) NOT NULL DEFAULT 'quincenal',
    proxima_revision    DATE NULL,
    decisor_user_id     INT NULL,
    baseline_id         INT NULL,
    plantilla_id        INT NULL,
    archivado           TINYINT NOT NULL DEFAULT 0,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_proyectos_cliente (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_iniciativas (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id         INT NOT NULL,
    nombre              VARCHAR(255) NOT NULL,
    color               VARCHAR(20) NOT NULL DEFAULT 'indigo',
    responsable_user_id INT NULL,
    fecha_inicio        DATE NULL,
    fecha_fin           DATE NULL,
    orden               INT NOT NULL DEFAULT 0,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_iniciativas_proyecto (proyecto_id, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_listas (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id   INT NOT NULL,
    iniciativa_id INT NULL,
    nombre        VARCHAR(255) NOT NULL,
    orden         INT NOT NULL DEFAULT 0,
    KEY idx_pj_listas_proyecto (proyecto_id, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_tareas (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id      INT NOT NULL,
    iniciativa_id    INT NULL,
    lista_id         INT NULL,
    parent_id        INT NULL,
    titulo           VARCHAR(255) NOT NULL,
    descripcion      TEXT,
    asignado_user_id INT NULL,
    seguidores       TEXT,
    estado           VARCHAR(20) NOT NULL DEFAULT 'por_hacer',
    prioridad        VARCHAR(20) NOT NULL DEFAULT 'media',
    fecha_inicio     DATE NULL,
    fecha_limite     DATE NULL,
    horas_estimadas  DECIMAL(8,2) NULL,
    horas_reales     DECIMAL(8,2) NOT NULL DEFAULT 0,
    avance           INT NOT NULL DEFAULT 0,
    avance_auto      TINYINT NOT NULL DEFAULT 1,
    orden            INT NOT NULL DEFAULT 0,
    completada_at    DATETIME NULL,
    recordatorio_enviado TINYINT NOT NULL DEFAULT 0,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_tareas_proyecto (proyecto_id, estado),
    KEY idx_pj_tareas_asignado (asignado_user_id, estado),
    KEY idx_pj_tareas_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_dependencias (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id   INT NOT NULL,
    tarea_id      INT NOT NULL,
    depende_de_id INT NOT NULL,
    UNIQUE KEY uq_pj_dep (tarea_id, depende_de_id),
    KEY idx_pj_dep_proyecto (proyecto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_baselines (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    nombre      VARCHAR(191) NOT NULL,
    snapshot    LONGTEXT NOT NULL,
    created_by  INT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_hitos (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id         INT NOT NULL,
    iniciativa_id       INT NULL,
    nombre              VARCHAR(255) NOT NULL,
    tipo                VARCHAR(20) NOT NULL DEFAULT 'hito',
    descripcion         TEXT,
    fecha_objetivo      DATE NULL,
    estado              VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    requiere_aprobacion TINYINT NOT NULL DEFAULT 0,
    entregado_at        DATETIME NULL,
    aprobado_at         DATETIME NULL,
    aviso_enviado       TINYINT NOT NULL DEFAULT 0,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_hitos_proyecto (proyecto_id, fecha_objetivo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_documentos (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    hito_id     INT NULL,
    nombre      VARCHAR(255) NOT NULL,
    media_id    INT NULL,
    url         TEXT,
    subido_por  INT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_docs_proyecto (proyecto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_riesgos (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id         INT NOT NULL,
    descripcion         TEXT NOT NULL,
    probabilidad        VARCHAR(10) NOT NULL DEFAULT 'media',
    impacto             VARCHAR(10) NOT NULL DEFAULT 'medio',
    nivel               INT NOT NULL DEFAULT 4,
    mitigacion          TEXT,
    responsable_user_id INT NULL,
    estado              VARCHAR(20) NOT NULL DEFAULT 'abierto',
    alerta_enviada      TINYINT NOT NULL DEFAULT 0,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_riesgos_proyecto (proyecto_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_revisiones (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id         INT NOT NULL,
    fecha               DATE NOT NULL,
    responsable_user_id INT NULL,
    estado              VARCHAR(20) NOT NULL DEFAULT 'programada',
    acta                TEXT,
    decisiones          TEXT,
    autor_user_id       INT NULL,
    autor_nombre        VARCHAR(191) NULL,
    realizada_at        DATETIME NULL,
    recordatorio_enviado TINYINT NOT NULL DEFAULT 0,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_revisiones_proyecto (proyecto_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_horas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    tarea_id    INT NULL,
    user_id     INT NOT NULL,
    fecha       DATE NOT NULL,
    horas       DECIMAL(6,2) NOT NULL,
    nota        TEXT,
    origen      VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_horas_proyecto (proyecto_id, fecha),
    KEY idx_pj_horas_user (user_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_plantillas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(255) NOT NULL,
    tipo        VARCHAR(30) NOT NULL DEFAULT 'general',
    descripcion TEXT,
    estructura  LONGTEXT NOT NULL,
    origen      VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_ia_drafts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NULL,
    descripcion TEXT NOT NULL,
    params      TEXT,
    draft       LONGTEXT NOT NULL,
    estado      VARCHAR(20) NOT NULL DEFAULT 'borrador',
    proyecto_id INT NULL,
    motor       VARCHAR(20) NOT NULL DEFAULT 'heuristico',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_ticket_links (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id  INT NOT NULL,
    ticket_tabla VARCHAR(60) NOT NULL,
    ticket_id    INT NOT NULL,
    titulo_cache VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pj_ticket (proyecto_id, ticket_tabla, ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pj_notas (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id   INT NOT NULL,
    autor_user_id INT NULL,
    autor_nombre  VARCHAR(191) NULL,
    body          TEXT NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pj_notas_proyecto (proyecto_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ajustes por defecto
INSERT IGNORE INTO pj_settings (setting_key, setting_value) VALUES
    ('umbral_carga_pct',       '130'),
    ('umbral_carga_alto_pct',  '110'),
    ('capacidad_semanal_horas','35'),
    ('dias_aviso_hito',        '7'),
    ('horas_dia_efectivas',    '6'),
    ('ia_temperatura',         '0.4');
