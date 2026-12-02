-- whatsapp · esquema SQLite (preview/fuente de verdad del modelo). Idempotente. Prefijo wa_.

CREATE TABLE IF NOT EXISTS wa_contactos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    telefono VARCHAR(32) NOT NULL,
    nombre VARCHAR(190),
    nombre_perfil_wa VARCHAR(190),
    cliente_id INTEGER,
    prospecto_id INTEGER,
    no_contactar INTEGER NOT NULL DEFAULT 0,
    agente_habitual_id INTEGER,
    primera_vez TIMESTAMP,
    ultima_vez TIMESTAMP,
    num_conversaciones INTEGER NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (telefono)
);
CREATE INDEX IF NOT EXISTS idx_wa_contactos_cliente ON wa_contactos(cliente_id);
CREATE INDEX IF NOT EXISTS idx_wa_contactos_prospecto ON wa_contactos(prospecto_id);

CREATE TABLE IF NOT EXISTS wa_conversaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    contacto_id INTEGER NOT NULL,
    estado VARCHAR(16) NOT NULL DEFAULT 'abierta',
    agente_id INTEGER,
    archivada INTEGER NOT NULL DEFAULT 0,
    silenciada INTEGER NOT NULL DEFAULT 0,
    no_leidos INTEGER NOT NULL DEFAULT 0,
    ultimo_mensaje_en TIMESTAMP,
    ultimo_mensaje_preview VARCHAR(255),
    ultimo_mensaje_tipo VARCHAR(16),
    ultimo_mensaje_direccion VARCHAR(4),
    ventana_24h_expira TIMESTAMP,
    primera_respuesta_en TIMESTAMP,
    primer_mensaje_en TIMESTAMP,
    resuelta_en TIMESTAMP,
    reabierta_veces INTEGER NOT NULL DEFAULT 0,
    resumen_ia TEXT,
    resumen_ia_en TIMESTAMP,
    resumen_ia_msgs_en INTEGER NOT NULL DEFAULT 0,
    intencion_ia VARCHAR(32),
    sentimiento_ia VARCHAR(16),
    urgente INTEGER NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_wa_conv_contacto ON wa_conversaciones(contacto_id);
CREATE INDEX IF NOT EXISTS idx_wa_conv_estado ON wa_conversaciones(estado);
CREATE INDEX IF NOT EXISTS idx_wa_conv_agente ON wa_conversaciones(agente_id);
CREATE INDEX IF NOT EXISTS idx_wa_conv_ultimo ON wa_conversaciones(ultimo_mensaje_en);

CREATE TABLE IF NOT EXISTS wa_mensajes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversacion_id INTEGER NOT NULL,
    direccion VARCHAR(4) NOT NULL,
    tipo VARCHAR(16) NOT NULL DEFAULT 'text',
    contenido TEXT,
    adjunto_url VARCHAR(500),
    adjunto_nombre VARCHAR(190),
    wa_message_id VARCHAR(190),
    estado VARCHAR(16) NOT NULL DEFAULT 'sent',
    error_motivo VARCHAR(255),
    agente_id INTEGER,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (wa_message_id)
);
CREATE INDEX IF NOT EXISTS idx_wa_msg_conv ON wa_mensajes(conversacion_id, creado_en);

CREATE TABLE IF NOT EXISTS wa_etiquetas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre VARCHAR(80) NOT NULL,
    color VARCHAR(16) NOT NULL DEFAULT '#25D366',
    descripcion VARCHAR(255),
    activa INTEGER NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (nombre)
);

CREATE TABLE IF NOT EXISTS wa_conversacion_etiquetas (
    conversacion_id INTEGER NOT NULL,
    etiqueta_id INTEGER NOT NULL,
    PRIMARY KEY (conversacion_id, etiqueta_id)
);

CREATE TABLE IF NOT EXISTS wa_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversacion_id INTEGER NOT NULL,
    contacto_id INTEGER NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    fecha DATE,
    responsable_id INTEGER,
    completada INTEGER NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_wa_tareas_conv ON wa_tareas(conversacion_id);
CREATE INDEX IF NOT EXISTS idx_wa_tareas_contacto ON wa_tareas(contacto_id);

CREATE TABLE IF NOT EXISTS wa_citas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversacion_id INTEGER NOT NULL,
    contacto_id INTEGER NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    fecha DATE NOT NULL,
    hora VARCHAR(5) NOT NULL,
    duracion_min INTEGER NOT NULL DEFAULT 30,
    agente_id INTEGER,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_wa_citas_conv ON wa_citas(conversacion_id);
CREATE INDEX IF NOT EXISTS idx_wa_citas_contacto ON wa_citas(contacto_id);

CREATE TABLE IF NOT EXISTS wa_notas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversacion_id INTEGER NOT NULL,
    contacto_id INTEGER NOT NULL,
    texto TEXT NOT NULL,
    autor_id INTEGER,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_wa_notas_conv ON wa_notas(conversacion_id);

CREATE TABLE IF NOT EXISTS wa_formularios_enviados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversacion_id INTEGER NOT NULL,
    nombre_formulario VARCHAR(190) NOT NULL,
    url VARCHAR(500) NOT NULL,
    completado INTEGER NOT NULL DEFAULT 0,
    respuesta_url VARCHAR(500),
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_wa_form_conv ON wa_formularios_enviados(conversacion_id);

CREATE TABLE IF NOT EXISTS wa_agentes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL,
    rol VARCHAR(16) NOT NULL DEFAULT 'agente',
    ve_todas INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (usuario_id)
);

CREATE TABLE IF NOT EXISTS wa_ajustes (
    clave VARCHAR(80) PRIMARY KEY,
    valor TEXT
);

CREATE TABLE IF NOT EXISTS wa_webhook_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    wa_message_id VARCHAR(190) NOT NULL,
    tipo VARCHAR(24) NOT NULL DEFAULT 'inbound',
    procesado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (wa_message_id, tipo)
);

-- Seeds: etiquetas de partida
INSERT INTO wa_etiquetas (nombre, color, descripcion, activa)
SELECT 'Ventas', '#25D366', 'Interesado en comprar', 1
WHERE NOT EXISTS (SELECT 1 FROM wa_etiquetas WHERE nombre = 'Ventas');
INSERT INTO wa_etiquetas (nombre, color, descripcion, activa)
SELECT 'Soporte', '#3B82F6', 'Consulta o incidencia', 1
WHERE NOT EXISTS (SELECT 1 FROM wa_etiquetas WHERE nombre = 'Soporte');
INSERT INTO wa_etiquetas (nombre, color, descripcion, activa)
SELECT 'Urgente', '#EF4444', 'Requiere atención inmediata', 1
WHERE NOT EXISTS (SELECT 1 FROM wa_etiquetas WHERE nombre = 'Urgente');
INSERT INTO wa_etiquetas (nombre, color, descripcion, activa)
SELECT 'Presupuesto enviado', '#F59E0B', 'Se ha enviado un presupuesto', 1
WHERE NOT EXISTS (SELECT 1 FROM wa_etiquetas WHERE nombre = 'Presupuesto enviado');
INSERT INTO wa_etiquetas (nombre, color, descripcion, activa)
SELECT 'Reclamación', '#DC2626', 'Queja o reclamación', 1
WHERE NOT EXISTS (SELECT 1 FROM wa_etiquetas WHERE nombre = 'Reclamación');

-- Seeds: ajustes por defecto
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_numero', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_numero');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_nombre', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_nombre');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_phone_number_id', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_phone_number_id');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_waba_id', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_waba_id');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_token', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_token');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_verify_token', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_verify_token');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_app_secret', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_app_secret');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_api_version', 'v20.0' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_api_version');
INSERT INTO wa_ajustes (clave, valor) SELECT 'conexion_ultimo_mensaje_en', '' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'conexion_ultimo_mensaje_en');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ver_solo_asignadas', '0' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ver_solo_asignadas');
INSERT INTO wa_ajustes (clave, valor) SELECT 'auto_asignacion', 'ninguna' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'auto_asignacion');
INSERT INTO wa_ajustes (clave, valor) SELECT 'auto_cierre_dias', '0' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'auto_cierre_dias');
INSERT INTO wa_ajustes (clave, valor) SELECT 'horario_activo', '0' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'horario_activo');
INSERT INTO wa_ajustes (clave, valor) SELECT 'horario_inicio', '09:00' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'horario_inicio');
INSERT INTO wa_ajustes (clave, valor) SELECT 'horario_fin', '19:00' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'horario_fin');
INSERT INTO wa_ajustes (clave, valor) SELECT 'horario_dias', '1,2,3,4,5' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'horario_dias');
INSERT INTO wa_ajustes (clave, valor) SELECT 'mensaje_fuera_horario', 'Gracias por tu mensaje. Ahora mismo estamos fuera de horario, te responderemos en cuanto abramos.' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'mensaje_fuera_horario');
INSERT INTO wa_ajustes (clave, valor) SELECT 'alerta_sin_responder_min', '30' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'alerta_sin_responder_min');
INSERT INTO wa_ajustes (clave, valor) SELECT 'sonido_activo', '1' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'sonido_activo');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ai_enabled', '1' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ai_enabled');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ai_resumen_enabled', '1' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ai_resumen_enabled');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ai_sugerencia_enabled', '1' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ai_sugerencia_enabled');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ai_clasificacion_enabled', '1' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ai_clasificacion_enabled');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ai_auto_etiquetar', '0' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ai_auto_etiquetar');
INSERT INTO wa_ajustes (clave, valor) SELECT 'ai_tono', 'Cercano y profesional. Firmar como el equipo, sin firmas personales salvo que se indique.' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'ai_tono');
INSERT INTO wa_ajustes (clave, valor) SELECT 'firma_agente_activa', '0' WHERE NOT EXISTS (SELECT 1 FROM wa_ajustes WHERE clave = 'firma_agente_activa');
