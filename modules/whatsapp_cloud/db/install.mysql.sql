-- whatsapp · esquema MySQL (producción). Generado desde install.sqlite.sql. Prefijo wa_.

CREATE TABLE IF NOT EXISTS wa_contactos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    telefono VARCHAR(32) NOT NULL,
    nombre VARCHAR(190),
    nombre_perfil_wa VARCHAR(190),
    cliente_id INT,
    prospecto_id INT,
    no_contactar TINYINT(1) NOT NULL DEFAULT 0,
    agente_habitual_id INT,
    primera_vez TIMESTAMP NULL,
    ultima_vez TIMESTAMP NULL,
    num_conversaciones INT NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_contactos_telefono (telefono),
    KEY idx_wa_contactos_cliente (cliente_id),
    KEY idx_wa_contactos_prospecto (prospecto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_conversaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contacto_id INT NOT NULL,
    estado VARCHAR(16) NOT NULL DEFAULT 'abierta',
    agente_id INT,
    archivada TINYINT(1) NOT NULL DEFAULT 0,
    silenciada TINYINT(1) NOT NULL DEFAULT 0,
    no_leidos INT NOT NULL DEFAULT 0,
    ultimo_mensaje_en TIMESTAMP NULL,
    ultimo_mensaje_preview VARCHAR(255),
    ultimo_mensaje_tipo VARCHAR(16),
    ultimo_mensaje_direccion VARCHAR(4),
    ventana_24h_expira TIMESTAMP NULL,
    primera_respuesta_en TIMESTAMP NULL,
    primer_mensaje_en TIMESTAMP NULL,
    resuelta_en TIMESTAMP NULL,
    reabierta_veces INT NOT NULL DEFAULT 0,
    resumen_ia TEXT,
    resumen_ia_en TIMESTAMP NULL,
    resumen_ia_msgs_en INT NOT NULL DEFAULT 0,
    intencion_ia VARCHAR(32),
    sentimiento_ia VARCHAR(16),
    urgente TINYINT(1) NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wa_conv_contacto (contacto_id),
    KEY idx_wa_conv_estado (estado),
    KEY idx_wa_conv_agente (agente_id),
    KEY idx_wa_conv_ultimo (ultimo_mensaje_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_mensajes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    direccion VARCHAR(4) NOT NULL,
    tipo VARCHAR(16) NOT NULL DEFAULT 'text',
    contenido TEXT,
    adjunto_url VARCHAR(500),
    adjunto_nombre VARCHAR(190),
    wa_message_id VARCHAR(190),
    estado VARCHAR(16) NOT NULL DEFAULT 'sent',
    error_motivo VARCHAR(255),
    agente_id INT,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_mensajes_wamid (wa_message_id),
    KEY idx_wa_msg_conv (conversacion_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_etiquetas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    color VARCHAR(16) NOT NULL DEFAULT '#25D366',
    descripcion VARCHAR(255),
    activa TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_etiquetas_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_conversacion_etiquetas (
    conversacion_id INT NOT NULL,
    etiqueta_id INT NOT NULL,
    PRIMARY KEY (conversacion_id, etiqueta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_tareas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    contacto_id INT NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    fecha DATE,
    responsable_id INT,
    completada TINYINT(1) NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wa_tareas_conv (conversacion_id),
    KEY idx_wa_tareas_contacto (contacto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_citas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    contacto_id INT NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    fecha DATE NOT NULL,
    hora VARCHAR(5) NOT NULL,
    duracion_min INT NOT NULL DEFAULT 30,
    agente_id INT,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wa_citas_conv (conversacion_id),
    KEY idx_wa_citas_contacto (contacto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_notas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    contacto_id INT NOT NULL,
    texto TEXT NOT NULL,
    autor_id INT,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wa_notas_conv (conversacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_formularios_enviados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    nombre_formulario VARCHAR(190) NOT NULL,
    url VARCHAR(500) NOT NULL,
    completado TINYINT(1) NOT NULL DEFAULT 0,
    respuesta_url VARCHAR(500),
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wa_form_conv (conversacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_agentes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    rol VARCHAR(16) NOT NULL DEFAULT 'agente',
    ve_todas TINYINT(1) NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_agentes_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_ajustes (
    clave VARCHAR(80) PRIMARY KEY,
    valor TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_webhook_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    wa_message_id VARCHAR(190) NOT NULL,
    tipo VARCHAR(24) NOT NULL DEFAULT 'inbound',
    procesado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_webhook_log (wa_message_id, tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO wa_etiquetas (nombre, color, descripcion, activa) VALUES
    ('Ventas', '#25D366', 'Interesado en comprar', 1),
    ('Soporte', '#3B82F6', 'Consulta o incidencia', 1),
    ('Urgente', '#EF4444', 'Requiere atención inmediata', 1),
    ('Presupuesto enviado', '#F59E0B', 'Se ha enviado un presupuesto', 1),
    ('Reclamación', '#DC2626', 'Queja o reclamación', 1);

INSERT IGNORE INTO wa_ajustes (clave, valor) VALUES
    ('conexion_numero', ''),
    ('conexion_nombre', ''),
    ('conexion_phone_number_id', ''),
    ('conexion_waba_id', ''),
    ('conexion_token', ''),
    ('conexion_verify_token', ''),
    ('conexion_app_secret', ''),
    ('conexion_api_version', 'v20.0'),
    ('conexion_ultimo_mensaje_en', ''),
    ('ver_solo_asignadas', '0'),
    ('auto_asignacion', 'ninguna'),
    ('auto_cierre_dias', '0'),
    ('horario_activo', '0'),
    ('horario_inicio', '09:00'),
    ('horario_fin', '19:00'),
    ('horario_dias', '1,2,3,4,5'),
    ('mensaje_fuera_horario', 'Gracias por tu mensaje. Ahora mismo estamos fuera de horario, te responderemos en cuanto abramos.'),
    ('alerta_sin_responder_min', '30'),
    ('sonido_activo', '1'),
    ('ai_enabled', '1'),
    ('ai_resumen_enabled', '1'),
    ('ai_sugerencia_enabled', '1'),
    ('ai_clasificacion_enabled', '1'),
    ('ai_auto_etiquetar', '0'),
    ('ai_tono', 'Cercano y profesional. Firmar como el equipo, sin firmas personales salvo que se indique.'),
    ('firma_agente_activa', '0');
