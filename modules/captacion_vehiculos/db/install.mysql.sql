-- ═══════════════════════════════════════════════════════════════════════════
-- CAPTACIÓN DE VEHÍCULOS · esquema MySQL/MariaDB 10.x (producción)
-- Prefijo de tablas cv_. Espejo exacto de db/install.sqlite.sql.
-- Reglas MySQL: índices declarados dentro de la tabla (KEY / UNIQUE KEY),
-- porque no todas las versiones admiten índices creados aparte de forma
-- idempotente; nada de TEXT en claves/UNIQUE (VARCHAR con longitud);
-- fechas DATE/DATETIME sin default (las rellena PHP).
-- ═══════════════════════════════════════════════════════════════════════════

-- ── Captaciones (registro maestro: bloques A-K del pedido) ─────────────────
CREATE TABLE IF NOT EXISTS cv_captaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,

  -- Propiedad del registro (bloqueo de captación)
  comercial_id INT NULL,
  comercial_nombre VARCHAR(190) NULL,
  asignado_en DATETIME NULL,
  asignacion_pendiente TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = importada sin agente resoluble: bandeja «Scrapeados»

  -- Bloque A · Origen del anuncio
  plataforma VARCHAR(60) NULL,
  anuncio_url VARCHAR(500) NULL,
  fecha_deteccion DATE NULL,
  precio_anunciado DECIMAL(12,2) NULL,
  captura_path VARCHAR(500) NULL,
  captura_nombre VARCHAR(255) NULL,

  -- Bloque A2 · Snapshot del anuncio (importador scrapper, v1.5.0)
  anuncio_portal_id VARCHAR(80) NULL,
  anuncio_titulo VARCHAR(255) NULL,
  anuncio_descripcion TEXT NULL,
  anuncio_num_fotos INT NULL,
  anuncio_precio_anterior DECIMAL(12,2) NULL,
  anuncio_publicado_en DATE NULL,
  scrap_extraido_en DATE NULL,
  anuncio_actualizado_en DATETIME NULL,
  anuncio_visto_en DATETIME NULL,
  anuncio_estado VARCHAR(20) NULL DEFAULT 'activo',
  anuncio_retirado_en DATETIME NULL,
  anuncio_sospechoso TINYINT(1) NOT NULL DEFAULT 0,
  anuncio_sospecha_motivo VARCHAR(255) NULL,
  import_lote_id INT NULL,

  -- Bloque B · Ubicación del vehículo
  provincia VARCHAR(120) NULL,
  poblacion VARCHAR(190) NULL,
  direccion VARCHAR(255) NULL,
  codigo_postal VARCHAR(20) NULL,
  ubicacion_url VARCHAR(500) NULL,
  distancia_km DECIMAL(8,1) NULL,
  acceso_notas TEXT NULL,

  -- Bloque C · Propietario
  prop_nombre VARCHAR(190) NULL,
  prop_nombre_norm VARCHAR(190) NULL,
  prop_tel1 VARCHAR(40) NULL,
  prop_tel1_norm VARCHAR(40) NULL,
  prop_tel2 VARCHAR(40) NULL,
  prop_tel2_norm VARCHAR(40) NULL,
  prop_email VARCHAR(190) NULL,
  prop_email_norm VARCHAR(190) NULL,
  prop_nif VARCHAR(40) NULL,
  prop_tipo VARCHAR(60) NULL,
  prop_direccion_fiscal VARCHAR(255) NULL,
  cliente_id INT NULL,
  contacto_preferido VARCHAR(60) NULL,
  horario_contacto VARCHAR(190) NULL,
  prop_idioma VARCHAR(40) NULL,
  prop_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
  prop_observaciones TEXT NULL,

  -- Bloque D · Identificación del vehículo
  matricula VARCHAR(20) NULL,
  matricula_norm VARCHAR(20) NULL,
  matricula_fuzzy VARCHAR(20) NULL,
  vin VARCHAR(40) NULL,
  vin_norm VARCHAR(40) NULL,
  marca VARCHAR(80) NULL,
  modelo VARCHAR(120) NULL,
  version VARCHAR(190) NULL,
  anio INT NULL,
  fecha_matriculacion DATE NULL,
  km INT NULL,
  combustible VARCHAR(60) NULL,
  cambio VARCHAR(60) NULL,
  potencia_cv INT NULL,
  cilindrada INT NULL,
  puertas INT NULL,
  color VARCHAR(60) NULL,
  etiqueta_dgt VARCHAR(60) NULL,

  -- Bloque E · Situación legal y administrativa
  itv_vigente TINYINT(1) NOT NULL DEFAULT 0,
  itv_caducidad DATE NULL,
  tiene_cargas TINYINT(1) NOT NULL DEFAULT 0,
  cargas_importe DECIMAL(12,2) NULL,
  cargas_entidad VARCHAR(190) NULL,
  embargos TINYINT(1) NOT NULL DEFAULT 0,
  num_propietarios INT NULL,
  impuesto_al_dia TINYINT(1) NOT NULL DEFAULT 0,
  uso_anterior VARCHAR(60) NULL,
  siniestros TINYINT(1) NOT NULL DEFAULT 0,
  siniestros_desc TEXT NULL,
  informe_dgt TINYINT(1) NOT NULL DEFAULT 0,
  informe_dgt_path VARCHAR(500) NULL,
  informe_dgt_nombre VARCHAR(255) NULL,

  -- Bloque G · Equipamiento y extras
  num_llaves VARCHAR(60) NULL,
  mando_adicional TINYINT(1) NOT NULL DEFAULT 0,
  manuales TINYINT(1) NOT NULL DEFAULT 0,
  rueda_repuesto VARCHAR(60) NULL,
  gato_herramientas TINYINT(1) NOT NULL DEFAULT 0,
  alfombrillas TINYINT(1) NOT NULL DEFAULT 0,
  chaleco_triangulos TINYINT(1) NOT NULL DEFAULT 0,
  extras TEXT NULL,

  -- Bloque H · Estado físico y mecánico
  estado_carroceria VARCHAR(60) NULL,
  danos_desc TEXT NULL,
  estado_pintura VARCHAR(60) NULL,
  estado_tapiceria VARCHAR(60) NULL,
  estado_neumaticos VARCHAR(60) NULL,
  correa_cambiada TINYINT(1) NOT NULL DEFAULT 0,
  correa_km INT NULL,
  testigos TINYINT(1) NOT NULL DEFAULT 0,
  testigos_desc TEXT NULL,
  arranca_ok TINYINT(1) NOT NULL DEFAULT 1,
  averias TEXT NULL,
  obs_mecanicas TEXT NULL,

  -- Bloque I · Valoración económica
  precio_pedido DECIMAL(12,2) NULL,
  valoracion_interna DECIMAL(12,2) NULL,
  precio_mercado DECIMAL(12,2) NULL,
  coste_reacond DECIMAL(12,2) NULL,
  precio_venta_estimado DECIMAL(12,2) NULL,
  precio_final DECIMAL(12,2) NULL,
  forma_pago VARCHAR(60) NULL,
  oferta_importe DECIMAL(12,2) NULL,
  comision_importe DECIMAL(12,2) NULL,

  -- Bloque J · Tipo de captación y compromiso
  tipo_adquisicion VARCHAR(60) NULL,
  dias_comprometidos INT NULL,
  compromiso_inicio DATE NULL,
  compromiso_fin DATE NULL,
  importe_garantizado DECIMAL(12,2) NULL,
  terminos TEXT NULL,
  acuerdo_path VARCHAR(500) NULL,
  acuerdo_nombre VARCHAR(255) NULL,
  vehiculo_entrega_id INT NULL,

  -- Bloque K · Seguimiento
  estado VARCHAR(60) NULL DEFAULT 'nueva',
  motivo_rechazo VARCHAR(60) NULL,
  prioridad VARCHAR(60) NULL DEFAULT 'media',
  proxima_accion VARCHAR(255) NULL,
  proxima_accion_fecha DATE NULL,
  notas_internas TEXT NULL,

  -- Archivado automático por inactividad
  ultima_actividad DATETIME NULL,
  archivado_en DATETIME NULL,
  archivado_tipo VARCHAR(20) NULL,
  archivado_motivo TEXT NULL,
  estado_previo VARCHAR(60) NULL,
  mantener_activa_veces INT NOT NULL DEFAULT 0,
  aviso_archivo_en DATETIME NULL,
  liberado_en DATETIME NULL,
  reactivada_en DATETIME NULL,
  reactivada_por VARCHAR(190) NULL,
  comercial_anterior_id INT NULL,

  -- Volcado a Inventario/Flota
  inventario_vehiculo_id INT NULL,
  volcado_en DATETIME NULL,
  volcado_por VARCHAR(190) NULL,

  -- Contacto y metadatos
  ultimo_contacto_at DATETIME NULL,
  ultimo_contacto_resultado VARCHAR(60) NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  created_by VARCHAR(190) NULL,
  updated_by VARCHAR(190) NULL,
  deleted_at DATETIME NULL,

  KEY idx_cv_capt_estado (estado),
  KEY idx_cv_capt_comercial (comercial_id),
  KEY idx_cv_capt_matricula (matricula_norm),
  KEY idx_cv_capt_tel1 (prop_tel1_norm),
  KEY idx_cv_capt_tel2 (prop_tel2_norm),
  KEY idx_cv_capt_archivado (archivado_en),
  KEY idx_cv_capt_actividad (ultima_actividad),
  KEY idx_cv_anuncio_portal (plataforma, anuncio_portal_id),
  KEY idx_cv_asig_pend (asignacion_pendiente, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Registro de contactos con el propietario ───────────────────────────────
CREATE TABLE IF NOT EXISTS cv_contactos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  fecha DATETIME NULL,
  usuario_id INT NULL,
  usuario VARCHAR(190) NULL,
  tipo VARCHAR(60) NULL,
  resultado VARCHAR(60) NULL,
  notas TEXT NULL,
  created_at DATETIME NULL,
  duracion_seg INT NULL,
  objecion VARCHAR(60) NULL,
  interes VARCHAR(20) NULL,
  disponibilidad VARCHAR(190) NULL,
  precio_esperado DECIMAL(12,2) NULL,
  estado_coche VARCHAR(255) NULL,
  proximo_seguimiento DATETIME NULL,
  audio_path VARCHAR(500) NULL,
  audio_nombre VARCHAR(255) NULL,
  audio_mime VARCHAR(100) NULL,
  audio_size INT NULL,
  KEY idx_cv_cont_capt (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Lotes de importación (plantilla y scrapper) ────────────────────────────
CREATE TABLE IF NOT EXISTS cv_import_lotes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fichero VARCHAR(255) NULL,
  modo VARCHAR(20) NULL,
  portales VARCHAR(255) NULL,
  total INT NOT NULL DEFAULT 0,
  nuevas INT NOT NULL DEFAULT 0,
  actualizadas INT NOT NULL DEFAULT 0,
  sin_cambios INT NOT NULL DEFAULT 0,
  ya_gestionadas INT NOT NULL DEFAULT 0,
  retiradas INT NOT NULL DEFAULT 0,
  republicadas INT NOT NULL DEFAULT 0,
  duplicadas INT NOT NULL DEFAULT 0,
  errores INT NOT NULL DEFAULT 0,
  sync_retiradas TINYINT(1) NOT NULL DEFAULT 0,
  usuario_id INT NULL,
  usuario VARCHAR(190) NULL,
  created_at DATETIME NULL,
  KEY idx_cv_lotes_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Eventos del ciclo de vida del anuncio (por lote de importación) ────────
CREATE TABLE IF NOT EXISTS cv_anuncio_eventos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  lote_id INT NULL,
  tipo VARCHAR(30) NULL,
  campo VARCHAR(60) NULL,
  valor_anterior TEXT NULL,
  valor_nuevo TEXT NULL,
  created_at DATETIME NULL,
  KEY idx_cv_aev_capt (captacion_id),
  KEY idx_cv_aev_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Seguimientos programados (agenda del captador) ─────────────────────────
CREATE TABLE IF NOT EXISTS cv_seguimientos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  fecha_prevista DATETIME NULL,
  motivo VARCHAR(255) NULL,
  prioridad VARCHAR(20) NULL DEFAULT 'media',
  estado VARCHAR(20) NULL DEFAULT 'pendiente',
  resultado TEXT NULL,
  contacto_id INT NULL,
  creado_por_id INT NULL,
  creado_por VARCHAR(190) NULL,
  completado_en DATETIME NULL,
  completado_por VARCHAR(190) NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  KEY idx_cv_seg_capt (captacion_id),
  KEY idx_cv_seg_estado (estado, fecha_prevista)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Galería de fotos ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_fotos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  categoria VARCHAR(60) NULL DEFAULT 'exterior',
  path VARCHAR(500) NULL,
  filename VARCHAR(255) NULL,
  mime VARCHAR(120) NULL,
  size INT NULL,
  es_principal TINYINT(1) NOT NULL DEFAULT 0,
  orden INT NOT NULL DEFAULT 0,
  usuario VARCHAR(190) NULL,
  created_at DATETIME NULL,
  KEY idx_cv_fotos_capt (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Checklist de documentación: definición de ítems (configurable) ─────────
CREATE TABLE IF NOT EXISTS cv_doc_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(60) NULL,
  nombre VARCHAR(190) NULL,
  orden INT NOT NULL DEFAULT 0,
  acepta_adjunto TINYINT(1) NOT NULL DEFAULT 1,
  adjunto_obligatorio TINYINT(1) NOT NULL DEFAULT 0,
  obligatorio_inventario TINYINT(1) NOT NULL DEFAULT 0,
  es_sistema TINYINT(1) NOT NULL DEFAULT 0,
  oculto TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  UNIQUE KEY idx_cv_doc_items_uq (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Checklist de documentación: estado por captación + adjuntos ────────────
CREATE TABLE IF NOT EXISTS cv_documentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  item_id INT NULL,
  item_clave VARCHAR(60) NULL,
  nombre VARCHAR(190) NULL,
  entregado TINYINT(1) NOT NULL DEFAULT 0,
  path VARCHAR(500) NULL,
  filename VARCHAR(255) NULL,
  mime VARCHAR(120) NULL,
  size INT NULL,
  usuario VARCHAR(190) NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  KEY idx_cv_docs_capt (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Notas internas ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_notas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  texto TEXT NULL,
  usuario_id INT NULL,
  usuario VARCHAR(190) NULL,
  created_at DATETIME NULL,
  KEY idx_cv_notas_capt (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Historial de auditoría (inmutable) ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_auditoria (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NULL,
  tipo VARCHAR(60) NULL,
  campo VARCHAR(120) NULL,
  valor_anterior TEXT NULL,
  valor_nuevo TEXT NULL,
  motivo TEXT NULL,
  usuario_id INT NULL,
  usuario VARCHAR(190) NULL,
  ip VARCHAR(64) NULL,
  created_at DATETIME NULL,
  KEY idx_cv_audit_capt (captacion_id),
  KEY idx_cv_audit_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Intentos de duplicado (bloqueados o avisados) ──────────────────────────
CREATE TABLE IF NOT EXISTS cv_duplicados (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NULL,
  captacion_nueva_id INT NULL,
  valor VARCHAR(255) NULL,
  campo VARCHAR(60) NULL,
  porcentaje INT NULL,
  resultado VARCHAR(60) NULL,
  usuario_id INT NULL,
  usuario VARCHAR(190) NULL,
  comercial_propietario VARCHAR(190) NULL,
  created_at DATETIME NULL,
  KEY idx_cv_dup_capt (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Solicitudes de traspaso ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_transferencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  de_usuario_id INT NULL,
  de_usuario VARCHAR(190) NULL,
  a_usuario_id INT NULL,
  a_usuario VARCHAR(190) NULL,
  solicitante_id INT NULL,
  solicitante VARCHAR(190) NULL,
  motivo TEXT NULL,
  estado VARCHAR(60) NULL DEFAULT 'pendiente',
  resuelto_por VARCHAR(190) NULL,
  resuelto_en DATETIME NULL,
  created_at DATETIME NULL,
  KEY idx_cv_transf_capt (captacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Ajustes del módulo (fuente de verdad propia) ───────────────────────────
CREATE TABLE IF NOT EXISTS cv_settings (
  clave VARCHAR(120) NOT NULL PRIMARY KEY,
  valor TEXT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Opciones configurables de todos los desplegables ───────────────────────
CREATE TABLE IF NOT EXISTS cv_opciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lista VARCHAR(60) NOT NULL,
  clave VARCHAR(60) NOT NULL,
  etiqueta VARCHAR(190) NULL,
  color VARCHAR(30) NULL DEFAULT 'slate',
  icono VARCHAR(60) NULL,
  orden INT NOT NULL DEFAULT 0,
  es_defecto TINYINT(1) NOT NULL DEFAULT 0,
  oculto TINYINT(1) NOT NULL DEFAULT 0,
  es_sistema TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  UNIQUE KEY idx_cv_opciones_uq (lista, clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Pestañas de la ficha (configurables) ───────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_pestanas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(60) NOT NULL,
  nombre VARCHAR(190) NULL,
  icono VARCHAR(60) NULL,
  orden INT NOT NULL DEFAULT 0,
  oculto TINYINT(1) NOT NULL DEFAULT 0,
  es_sistema TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  UNIQUE KEY idx_cv_pestanas_uq (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Bloques de campos (configurables) ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_bloques (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(60) NOT NULL,
  nombre VARCHAR(190) NULL,
  icono VARCHAR(60) NULL,
  pestana VARCHAR(60) NULL DEFAULT 'resumen',
  orden INT NOT NULL DEFAULT 0,
  oculto TINYINT(1) NOT NULL DEFAULT 0,
  es_sistema TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  UNIQUE KEY idx_cv_bloques_uq (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Campos (los de sistema describen columnas reales de cv_captaciones) ────
CREATE TABLE IF NOT EXISTS cv_campos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bloque VARCHAR(60) NULL,
  clave VARCHAR(60) NOT NULL,
  etiqueta VARCHAR(190) NULL,
  tipo VARCHAR(60) NULL,
  obligatorio TINYINT(1) NOT NULL DEFAULT 0,
  valor_defecto TEXT NULL,
  ayuda TEXT NULL,
  validaciones TEXT NULL,
  lista VARCHAR(60) NULL,
  relacion VARCHAR(60) NULL,
  formula TEXT NULL,
  orden INT NOT NULL DEFAULT 0,
  oculto TINYINT(1) NOT NULL DEFAULT 0,
  en_tabla TINYINT(1) NOT NULL DEFAULT 0,
  filtrable TINYINT(1) NOT NULL DEFAULT 0,
  exportable TINYINT(1) NOT NULL DEFAULT 1,
  es_sistema TINYINT(1) NOT NULL DEFAULT 0,
  protegido TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  UNIQUE KEY idx_cv_campos_uq (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Valores de campos personalizados ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_valores (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  captacion_id INT NOT NULL,
  campo_id INT NOT NULL,
  campo_clave VARCHAR(60) NULL,
  valor TEXT NULL,
  updated_at DATETIME NULL,
  KEY idx_cv_valores_capt (captacion_id),
  UNIQUE KEY idx_cv_valores_uq (captacion_id, campo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Perfiles de configuración exportables ──────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_perfiles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(190) NULL,
  descripcion TEXT NULL,
  payload LONGTEXT NULL,
  usuario VARCHAR(190) NULL,
  created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Historial de cambios de configuración ──────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_config_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ambito VARCHAR(60) NULL,
  objeto VARCHAR(190) NULL,
  accion VARCHAR(60) NULL,
  detalle TEXT NULL,
  usuario_id INT NULL,
  usuario VARCHAR(190) NULL,
  created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ═══════════════════════════════════════════════════════════════════════════
-- MAESTROS DE SISTEMA
-- ═══════════════════════════════════════════════════════════════════════════

-- Pestañas de la ficha
INSERT IGNORE INTO cv_pestanas (clave, nombre, icono, orden, es_sistema) VALUES
 ('resumen',      'Resumen',            'layout-dashboard', 10, 1),
 ('vehiculo',     'Vehículo',           'car',              20, 1),
 ('propietario',  'Propietario',        'user',             30, 1),
 ('documentacion','Documentación',      'folder-check',     40, 1),
 ('valoracion',   'Valoración',         'calculator',       50, 1),
 ('compromiso',   'Compromiso',         'file-signature',   60, 1),
 ('contactos',    'Contactos y llamadas','phone-call',      70, 1),
 ('media',        'Fotos y multimedia', 'images',           80, 1),
 ('notas',        'Notas',              'sticky-note',      90, 1),
 ('auditoria',    'Historial',          'history',         100, 1);

-- Bloques
INSERT IGNORE INTO cv_bloques (clave, nombre, icono, pestana, orden, es_sistema) VALUES
 ('origen',        'Origen del anuncio',            'megaphone',      'resumen',      10, 1),
 ('ubicacion',     'Ubicación del vehículo',        'map-pin',        'resumen',      20, 1),
 ('propietario',   'Propietario',                   'user',           'propietario',  10, 1),
 ('identificacion','Identificación del vehículo',   'car',            'vehiculo',     10, 1),
 ('legal',         'Situación legal y administrativa','scale',        'vehiculo',     20, 1),
 ('equipamiento',  'Equipamiento y extras',         'package',        'vehiculo',     30, 1),
 ('condicion',     'Estado físico y mecánico',      'wrench',         'vehiculo',     40, 1),
 ('documentacion', 'Documentación',                 'folder-check',   'documentacion',10, 1),
 ('valoracion',    'Valoración económica',          'calculator',     'valoracion',   10, 1),
 ('compromiso',    'Tipo de captación y compromiso','file-signature', 'compromiso',   10, 1),
 ('seguimiento',   'Seguimiento',                   'target',         'resumen',      30, 1);

-- Ítems del checklist de documentación
INSERT IGNORE INTO cv_doc_items (clave, nombre, orden, acepta_adjunto, adjunto_obligatorio, obligatorio_inventario, es_sistema) VALUES
 ('permiso_circulacion', 'Permiso de circulación',        10, 1, 0, 1, 1),
 ('ficha_tecnica',       'Ficha técnica (ITV)',           20, 1, 0, 1, 1),
 ('recibo_impuesto',     'Último recibo del impuesto',    30, 1, 0, 0, 1),
 ('libro_mantenimiento', 'Libro de mantenimiento',        40, 1, 0, 0, 1),
 ('facturas_taller',     'Facturas de mantenimiento',     50, 1, 0, 0, 1),
 ('contrato_compra',     'Contrato de compraventa firmado',60,1, 0, 1, 1),
 ('dni_propietario',     'DNI del propietario',           70, 1, 0, 0, 1),
 ('cancelacion_cargas',  'Justificante de cancelación de cargas', 80, 1, 0, 0, 1);

-- Opciones configurables
INSERT IGNORE INTO cv_opciones (lista, clave, etiqueta, color, icono, orden, es_defecto, es_sistema) VALUES
 ('plataforma','wallapop','Wallapop','teal','smartphone',10,0,0),
 ('plataforma','milanuncios','Milanuncios','amber','newspaper',20,0,0),
 ('plataforma','coches_net','Coches.net','blue','car',30,0,0),
 ('plataforma','autoscout24','Autoscout24','indigo','car',40,0,0),
 ('plataforma','vibbo','Vibbo','violet','tag',50,0,0),
 ('plataforma','facebook','Facebook Marketplace','sky','facebook',60,0,0),
 ('plataforma','instagram','Instagram','pink','instagram',70,0,0),
 ('plataforma','whatsapp','WhatsApp / Telegram','emerald','message-circle',80,0,0),
 ('plataforma','subasta','Subasta online','orange','gavel',90,0,0),
 ('plataforma','concesionario','Otro concesionario','slate','building-2',100,0,0),
 ('plataforma','rent_a_car','Rent a car / Flota','cyan','truck',110,0,0),
 ('plataforma','otro','Otro','slate','more-horizontal',120,0,0),
 ('estado','nueva','Nuevo lead','sky','sparkles',10,1,1),
 ('estado','pendiente_llamada','Pendiente de llamada','amber','phone-outgoing',15,0,0),
 ('estado','contactada','Contactado','blue','phone',20,0,1),
 ('estado','no_contesta','No contesta','slate','phone-missed',22,0,0),
 ('estado','interesado','Interesado','teal','thumbs-up',24,0,0),
 ('estado','seguimiento','En seguimiento','cyan','clock',26,0,0),
 ('estado','cita','Cita agendada','indigo','calendar-check',30,0,1),
 ('estado','inspeccionada','Inspeccionada/Tasada','violet','clipboard-check',40,0,1),
 ('estado','oferta','Oferta enviada','amber','send',50,0,1),
 ('estado','negociando','Negociando','orange','handshake',60,0,1),
 ('estado','contrato_firmado','Contrato firmado','violet','file-signature',65,0,0),
 ('estado','comprada','Vehículo comprado','emerald','check-circle-2',70,0,1),
 ('estado','rechazada','Descartado','red','x-circle',80,0,1),
 ('estado','archivada','Archivada','slate','archive',90,0,1),
 ('estado','liberada','Liberada','zinc','unlock',100,0,1),
 ('motivo_rechazo','precio','No se acuerda el precio','amber',NULL,10,0,0),
 ('motivo_rechazo','estado','Vehículo en mal estado','red',NULL,20,0,0),
 ('motivo_rechazo','vendido','Vendido a otra persona','slate',NULL,30,0,0),
 ('motivo_rechazo','ilocalizable','Propietario ilocalizable','zinc',NULL,40,0,0),
 ('motivo_rechazo','cargas','No se pueden levantar las cargas','orange',NULL,50,0,0),
 ('motivo_rechazo','documentacion','Documentación incompleta','violet',NULL,60,0,0),
 ('motivo_rechazo','no_interesa','No le interesa','red',NULL,65,0,0),
 ('motivo_rechazo','otro','Otro','slate',NULL,70,0,0),
 ('prioridad','alta','Alta','red','chevrons-up',10,0,1),
 ('prioridad','media','Media','amber','equal',20,1,1),
 ('prioridad','baja','Baja','slate','chevrons-down',30,0,1),
 ('tipo_adquisicion','compra_directa','Compra directa','emerald','shopping-cart',10,1,1),
 ('tipo_adquisicion','deposito_venta','Depósito de venta con compromiso de compra','violet','handshake',20,0,1),
 ('tipo_adquisicion','intermediacion','Venta en intermediación (comisión)','blue','percent',30,0,1),
 ('tipo_adquisicion','permuta','Permuta por otro vehículo','amber','repeat',40,0,1),
 ('tipo_propietario','particular','Particular','slate','user',10,1,0),
 ('tipo_propietario','empresa','Empresa','blue','building-2',20,0,0),
 ('tipo_propietario','autonomo','Autónomo','teal','briefcase',30,0,0),
 ('tipo_propietario','otro_profesional','Otro profesional','violet','users',40,0,0),
 ('contacto_preferido','llamada','Llamada','blue','phone',10,1,0),
 ('contacto_preferido','whatsapp','WhatsApp','emerald','message-circle',20,0,0),
 ('contacto_preferido','email','Email','violet','mail',30,0,0),
 ('contacto_preferido','presencial','En persona','amber','user-check',40,0,0),
 ('combustible','gasolina','Gasolina','orange','fuel',10,0,0),
 ('combustible','diesel','Diésel','slate','fuel',20,0,0),
 ('combustible','hibrido','Híbrido','teal','leaf',30,0,0),
 ('combustible','hibrido_enchufable','Híbrido enchufable','cyan','plug-zap',40,0,0),
 ('combustible','electrico','Eléctrico','emerald','zap',50,0,0),
 ('combustible','glp','GLP','sky','flame',60,0,0),
 ('combustible','gnc','GNC','indigo','flame',70,0,0),
 ('cambio','manual','Manual','slate','settings-2',10,0,0),
 ('cambio','automatico','Automático','indigo','cog',20,0,0),
 ('etiqueta_dgt','0','0 (Cero emisiones)','blue','badge',10,0,0),
 ('etiqueta_dgt','eco','ECO','emerald','badge',20,0,0),
 ('etiqueta_dgt','c','C','amber','badge',30,0,0),
 ('etiqueta_dgt','b','B','orange','badge',40,0,0),
 ('etiqueta_dgt','sin','Sin etiqueta','slate','badge-x',50,0,0),
 ('uso_anterior','particular','Particular','slate',NULL,10,1,0),
 ('uso_anterior','taxi','Taxi/VTC','amber',NULL,20,0,0),
 ('uso_anterior','rent_a_car','Rent a car','sky',NULL,30,0,0),
 ('uso_anterior','autoescuela','Autoescuela','violet',NULL,40,0,0),
 ('uso_anterior','empresa','Empresa/Flota','blue',NULL,50,0,0),
 ('uso_anterior','desconocido','Desconocido','zinc',NULL,60,0,0),
 ('forma_pago','transferencia','Transferencia bancaria','blue','landmark',10,1,0),
 ('forma_pago','efectivo','Efectivo','emerald','banknote',20,0,0),
 ('forma_pago','permuta','Permuta','amber','repeat',30,0,0),
 ('forma_pago','mixto','Mixto','violet','layers',40,0,0),
 ('contacto_tipo','llamada','Llamada','blue','phone',10,1,1),
 ('contacto_tipo','whatsapp','WhatsApp','emerald','message-circle',20,0,1),
 ('contacto_tipo','email','Email','violet','mail',30,0,1),
 ('contacto_tipo','visita','Visita','amber','map-pin',40,0,1),
 ('contacto_tipo','sms','SMS','slate','message-square',50,0,1),
 ('contacto_resultado','contactado','Contactado','emerald','check',10,1,1),
 ('contacto_resultado','no_contesta','No contesta','slate','phone-off',20,0,1),
 ('contacto_resultado','rechaza','Rechaza','red','x',30,0,1),
 ('contacto_resultado','interesado','Interesado','blue','thumbs-up',40,0,1),
 ('contacto_resultado','pide_tiempo','Pide tiempo','amber','clock',50,0,1),
 ('contacto_resultado','cierra_trato','Cierra trato','violet','handshake',60,0,1),
 ('contacto_resultado','cita_agendada','Cita agendada','indigo','calendar-check',70,0,1),
 ('contacto_resultado','volver_llamar','Volver a llamar','amber','phone-outgoing',80,0,1),
 ('objecion','ya_vendido','Ya lo ha vendido','slate',NULL,10,0,0),
 ('objecion','no_interesa','No le interesa','red',NULL,20,0,0),
 ('objecion','sin_intermediarios','No quiere intermediarios','orange',NULL,30,0,0),
 ('objecion','sin_prisa','No tiene prisa','amber',NULL,40,0,0),
 ('objecion','vende_el_mismo','Prefiere venderlo él mismo','teal',NULL,50,0,0),
 ('objecion','no_conoce_empresa','No conoce la empresa','sky',NULL,60,0,0),
 ('objecion','no_quiere_contrato','No quiere firmar contrato','indigo',NULL,70,0,0),
 ('objecion','quiere_mas_dinero','Quiere más dinero','emerald',NULL,80,0,0),
 ('objecion','no_deja_coche','No quiere dejar el coche','violet',NULL,90,0,0),
 ('objecion','otra_oferta','Tiene otra oferta','pink',NULL,100,0,0),
 ('objecion','pensandolo','Se lo está pensando','cyan',NULL,110,0,0),
 ('objecion','consultar_pareja','Debe consultarlo con su pareja','blue',NULL,120,0,0),
 ('objecion','no_puede_ahora','No puede ahora','zinc',NULL,130,0,0),
 ('objecion','llamar_otro_dia','Pide que le llamen otro día','amber',NULL,140,0,0),
 ('objecion','no_contesta','No contesta','slate',NULL,150,0,0),
 ('objecion','telefono_incorrecto','Teléfono incorrecto','red',NULL,160,0,0),
 ('objecion','otro','Otra objeción','slate',NULL,170,0,0),
 ('interes','muy_alto','Muy alto','emerald','flame',10,0,0),
 ('interes','alto','Alto','blue','thumbs-up',20,0,0),
 ('interes','medio','Medio','amber','equal',30,1,0),
 ('interes','bajo','Bajo','orange','thumbs-down',40,0,0),
 ('interes','nulo','Nulo','red','x',50,0,0),
 ('idioma','es','Español','blue',NULL,10,1,0),
 ('idioma','en','Inglés','sky',NULL,20,0,0),
 ('idioma','fr','Francés','indigo',NULL,30,0,0),
 ('idioma','de','Alemán','amber',NULL,40,0,0),
 ('idioma','it','Italiano','emerald',NULL,50,0,0),
 ('idioma','pt','Portugués','red',NULL,60,0,0),
 ('idioma','ar','Árabe','teal',NULL,70,0,0),
 ('idioma','otro','Otro','slate',NULL,80,0,0),
 ('num_llaves','1','1 llave','amber',NULL,10,0,0),
 ('num_llaves','2','2 llaves','emerald',NULL,20,1,0),
 ('num_llaves','0','Ninguna','red',NULL,30,0,0),
 ('rueda_repuesto','completa','Rueda completa','emerald',NULL,10,0,0),
 ('rueda_repuesto','galleta','Rueda galleta','amber',NULL,20,0,0),
 ('rueda_repuesto','kit','Kit antipinchazos','sky',NULL,30,0,0),
 ('rueda_repuesto','no','Sin repuesto','red',NULL,40,0,0),
 ('estado_general','excelente','Excelente','emerald',NULL,10,0,0),
 ('estado_general','bueno','Bueno','sky',NULL,20,1,0),
 ('estado_general','regular','Regular','amber',NULL,30,0,0),
 ('estado_general','malo','Malo','red',NULL,40,0,0),
 ('estado_pintura','original','Original','emerald',NULL,10,1,0),
 ('estado_pintura','parcial','Parcialmente repintado','amber',NULL,20,0,0),
 ('estado_pintura','total','Totalmente repintado','orange',NULL,30,0,0),
 ('estado_neumaticos','nuevos','Nuevos','emerald',NULL,10,0,0),
 ('estado_neumaticos','buenos','Buenos','sky',NULL,20,1,0),
 ('estado_neumaticos','medio','Medio desgaste','amber',NULL,30,0,0),
 ('estado_neumaticos','cambiar','Para cambiar','red',NULL,40,0,0),
 ('foto_categoria','exterior','Exterior','blue','car',10,1,1),
 ('foto_categoria','interior','Interior','violet','armchair',20,0,1),
 ('foto_categoria','motor','Motor','slate','cog',30,0,1),
 ('foto_categoria','cuentakilometros','Cuentakilómetros','amber','gauge',40,0,1),
 ('foto_categoria','danos','Daños','red','alert-triangle',50,0,1),
 ('foto_categoria','documentacion','Documentación','emerald','file-text',60,0,1);

-- Ajustes por defecto
INSERT IGNORE INTO cv_settings (clave, valor, updated_at) VALUES
 ('cv_archivo_dias','30',NULL),
 ('cv_archivo_activo','1',NULL),
 ('cv_archivo_dias_por_estado','{"nueva":15,"contactada":15,"negociando":45}',NULL),
 ('cv_archivo_preaviso_dias','3',NULL),
 ('cv_mantener_activa_max','2',NULL),
 ('cv_dias_sin_contacto_tarea','7',NULL),
 ('cv_compromiso_aviso_dias','15',NULL),
 ('cv_compromiso_aviso_dias2','5',NULL),
 ('cv_inventario_exigir_docs','0',NULL),
 ('cv_dup_bloqueo_pct','90',NULL),
 ('cv_dup_aviso_pct','60',NULL),
 ('cv_reactivar_sin_aprobacion','1',NULL),
 ('cv_notif_duplicado','1',NULL),
 ('cv_notif_archivo','1',NULL),
 ('cv_notif_traspaso','1',NULL),
 ('cv_notif_reactivacion','1',NULL),
 ('cv_notif_compromiso','1',NULL),
 ('cv_scrap_retirado_lotes','2',NULL),
 ('cv_lead_olvidado_dias','10',NULL),
 ('cv_nocontesta_max','4',NULL);
-- OJO: cv_schema_version NO se siembra aquí a propósito. La escribe SOLO la
-- migración runtime cv_schema_ensure() (includes/helpers.php) tras comprobar
-- columnas/tablas de verdad: sembrarla marcaría como migradas BD antiguas en
-- entornos que re-ejecutan este install de forma idempotente (p.ej. preview).
