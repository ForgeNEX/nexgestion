-- ═══════════════════════════════════════════════════════════════════════════
-- CAPTACIÓN DE VEHÍCULOS · esquema SQLite (entorno de preview)
-- Prefijo de tablas cv_. Espejo exacto de db/install.mysql.sql.
-- Fechas ISO (Y-m-d / Y-m-d H:i:s), decimales con punto.
-- ═══════════════════════════════════════════════════════════════════════════

-- ── Captaciones (registro maestro: bloques A-K del pedido) ─────────────────
CREATE TABLE IF NOT EXISTS cv_captaciones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,

  -- Propiedad del registro (bloqueo de captación)
  comercial_id INTEGER,                    -- users.id · comercial captador
  comercial_nombre TEXT,                   -- cache legible
  asignado_en TEXT,                        -- fecha/hora de asignación (no editable)
  asignacion_pendiente INTEGER DEFAULT 0,  -- 1 = importada sin agente resoluble: espera reparto en la bandeja «Scrapeados»

  -- Bloque A · Origen del anuncio
  plataforma TEXT,                         -- clave de cv_opciones lista='plataforma'
  anuncio_url TEXT,
  fecha_deteccion TEXT,                    -- Y-m-d
  precio_anunciado REAL,
  captura_path TEXT,
  captura_nombre TEXT,

  -- Bloque A2 · Snapshot del anuncio (importador scrapper, v1.5.0)
  anuncio_portal_id TEXT,                  -- «ID Anuncio» del portal (dedupe fuerte con plataforma)
  anuncio_titulo TEXT,
  anuncio_descripcion TEXT,
  anuncio_num_fotos INTEGER,
  anuncio_precio_anterior REAL,
  anuncio_publicado_en TEXT,               -- Y-m-d · «F. Publicación» del anuncio
  scrap_extraido_en TEXT,                  -- Y-m-d · «Fecha» de extracción del scrapper
  anuncio_actualizado_en TEXT,             -- última vez que un lote detectó cambios en el anuncio
  anuncio_visto_en TEXT,                   -- última vez que el anuncio apareció en un lote de su portal
  anuncio_estado TEXT DEFAULT 'activo',    -- activo|retirado|republicado (ciclo del ANUNCIO)
  anuncio_retirado_en TEXT,
  anuncio_sospechoso INTEGER DEFAULT 0,    -- «¿Sospechoso?» (filtro anti-profesionales)
  anuncio_sospecha_motivo TEXT,
  import_lote_id INTEGER,                  -- último lote de importación que tocó la fila

  -- Bloque B · Ubicación del vehículo
  provincia TEXT,
  poblacion TEXT,
  direccion TEXT,
  codigo_postal TEXT,
  ubicacion_url TEXT,
  distancia_km REAL,
  acceso_notas TEXT,

  -- Bloque C · Propietario
  prop_nombre TEXT,
  prop_nombre_norm TEXT,                   -- normalizado para detección difusa
  prop_tel1 TEXT,
  prop_tel1_norm TEXT,                     -- solo dígitos, sin prefijo nacional
  prop_tel2 TEXT,
  prop_tel2_norm TEXT,
  prop_email TEXT,
  prop_email_norm TEXT,
  prop_nif TEXT,
  prop_tipo TEXT,                          -- particular|empresa|autonomo|otro_profesional
  prop_direccion_fiscal TEXT,
  cliente_id INTEGER,                      -- clients.id si está vinculado al CRM
  contacto_preferido TEXT,                 -- llamada|whatsapp|email|presencial
  horario_contacto TEXT,
  prop_idioma TEXT,                        -- clave de cv_opciones lista='idioma'
  prop_whatsapp INTEGER DEFAULT 0,         -- WhatsApp disponible
  prop_observaciones TEXT,

  -- Bloque D · Identificación del vehículo
  matricula TEXT,
  matricula_norm TEXT,                     -- sin espacios/guiones, mayúsculas
  matricula_fuzzy TEXT,                    -- confusiones 0/O 1/I 8/B 5/S 2/Z resueltas
  vin TEXT,
  vin_norm TEXT,
  marca TEXT,
  modelo TEXT,
  version TEXT,
  anio INTEGER,
  fecha_matriculacion TEXT,
  km INTEGER,
  combustible TEXT,
  cambio TEXT,
  potencia_cv INTEGER,
  cilindrada INTEGER,
  puertas INTEGER,
  color TEXT,
  etiqueta_dgt TEXT,

  -- Bloque E · Situación legal y administrativa
  itv_vigente INTEGER DEFAULT 0,
  itv_caducidad TEXT,
  tiene_cargas INTEGER DEFAULT 0,
  cargas_importe REAL,
  cargas_entidad TEXT,
  embargos INTEGER DEFAULT 0,
  num_propietarios INTEGER,
  impuesto_al_dia INTEGER DEFAULT 0,
  uso_anterior TEXT,
  siniestros INTEGER DEFAULT 0,
  siniestros_desc TEXT,
  informe_dgt INTEGER DEFAULT 0,
  informe_dgt_path TEXT,
  informe_dgt_nombre TEXT,

  -- Bloque G · Equipamiento y extras
  num_llaves TEXT,
  mando_adicional INTEGER DEFAULT 0,
  manuales INTEGER DEFAULT 0,
  rueda_repuesto TEXT,
  gato_herramientas INTEGER DEFAULT 0,
  alfombrillas INTEGER DEFAULT 0,
  chaleco_triangulos INTEGER DEFAULT 0,
  extras TEXT,

  -- Bloque H · Estado físico y mecánico
  estado_carroceria TEXT,
  danos_desc TEXT,
  estado_pintura TEXT,
  estado_tapiceria TEXT,
  estado_neumaticos TEXT,
  correa_cambiada INTEGER DEFAULT 0,
  correa_km INTEGER,
  testigos INTEGER DEFAULT 0,
  testigos_desc TEXT,
  arranca_ok INTEGER DEFAULT 1,
  averias TEXT,
  obs_mecanicas TEXT,

  -- Bloque I · Valoración económica
  precio_pedido REAL,
  valoracion_interna REAL,
  precio_mercado REAL,
  coste_reacond REAL,
  precio_venta_estimado REAL,
  precio_final REAL,
  forma_pago TEXT,
  oferta_importe REAL,                     -- oferta (€) realizada al propietario
  comision_importe REAL,                   -- comisión pactada

  -- Bloque J · Tipo de captación y compromiso
  tipo_adquisicion TEXT,                   -- compra_directa|deposito_venta|intermediacion|permuta
  dias_comprometidos INTEGER,
  compromiso_inicio TEXT,
  compromiso_fin TEXT,                     -- calculado (inicio + días)
  importe_garantizado REAL,
  terminos TEXT,
  acuerdo_path TEXT,
  acuerdo_nombre TEXT,
  vehiculo_entrega_id INTEGER,             -- permuta: vehículo de flota entregado a cambio

  -- Bloque K · Seguimiento
  estado TEXT DEFAULT 'nueva',             -- clave de cv_opciones lista='estado'
  motivo_rechazo TEXT,
  prioridad TEXT DEFAULT 'media',
  proxima_accion TEXT,
  proxima_accion_fecha TEXT,
  notas_internas TEXT,

  -- Archivado automático por inactividad
  ultima_actividad TEXT,
  archivado_en TEXT,
  archivado_tipo TEXT,                     -- auto|manual
  archivado_motivo TEXT,
  estado_previo TEXT,                      -- estado antes de archivar (para reactivar)
  mantener_activa_veces INTEGER DEFAULT 0,
  aviso_archivo_en TEXT,                   -- fecha del último preaviso enviado
  liberado_en TEXT,                        -- captación liberada (reclamable)
  reactivada_en TEXT,
  reactivada_por TEXT,
  comercial_anterior_id INTEGER,

  -- Volcado a Inventario/Flota
  inventario_vehiculo_id INTEGER,
  volcado_en TEXT,
  volcado_por TEXT,

  -- Contacto y metadatos
  ultimo_contacto_at TEXT,
  ultimo_contacto_resultado TEXT,
  created_at TEXT,
  updated_at TEXT,
  created_by TEXT,
  updated_by TEXT,
  deleted_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_capt_estado     ON cv_captaciones (estado);
CREATE INDEX IF NOT EXISTS idx_cv_capt_comercial  ON cv_captaciones (comercial_id);
CREATE INDEX IF NOT EXISTS idx_cv_capt_matricula  ON cv_captaciones (matricula_norm);
CREATE INDEX IF NOT EXISTS idx_cv_capt_tel1       ON cv_captaciones (prop_tel1_norm);
CREATE INDEX IF NOT EXISTS idx_cv_capt_tel2       ON cv_captaciones (prop_tel2_norm);
CREATE INDEX IF NOT EXISTS idx_cv_capt_archivado  ON cv_captaciones (archivado_en);
CREATE INDEX IF NOT EXISTS idx_cv_capt_actividad  ON cv_captaciones (ultima_actividad);
CREATE INDEX IF NOT EXISTS idx_cv_anuncio_portal  ON cv_captaciones (plataforma, anuncio_portal_id);
CREATE INDEX IF NOT EXISTS idx_cv_asig_pend       ON cv_captaciones (asignacion_pendiente, created_at);

-- ── Registro de contactos con el propietario ───────────────────────────────
CREATE TABLE IF NOT EXISTS cv_contactos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  fecha TEXT,                              -- Y-m-d H:i:s
  usuario_id INTEGER,
  usuario TEXT,
  tipo TEXT,                               -- llamada|whatsapp|email|visita|sms
  resultado TEXT,                          -- contactado|no_contesta|rechaza|interesado|pide_tiempo|cierra_trato
  notas TEXT,
  created_at TEXT,
  duracion_seg INTEGER,                    -- duración de la llamada en segundos
  objecion TEXT,                           -- clave de cv_opciones lista='objecion'
  interes TEXT,                            -- clave de cv_opciones lista='interes'
  disponibilidad TEXT,
  precio_esperado REAL,
  estado_coche TEXT,
  proximo_seguimiento TEXT,                -- Y-m-d H:i:s
  audio_path TEXT,                         -- grabación de la llamada (storage del módulo)
  audio_nombre TEXT,
  audio_mime TEXT,
  audio_size INTEGER
);
CREATE INDEX IF NOT EXISTS idx_cv_cont_capt ON cv_contactos (captacion_id);

-- ── Lotes de importación (plantilla y scrapper) ────────────────────────────
CREATE TABLE IF NOT EXISTS cv_import_lotes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  fichero TEXT,
  modo TEXT,                               -- plantilla|scrapper
  portales TEXT,                           -- csv de claves de plataforma presentes en el lote
  total INTEGER DEFAULT 0,
  nuevas INTEGER DEFAULT 0,
  actualizadas INTEGER DEFAULT 0,
  sin_cambios INTEGER DEFAULT 0,
  ya_gestionadas INTEGER DEFAULT 0,
  retiradas INTEGER DEFAULT 0,
  republicadas INTEGER DEFAULT 0,
  duplicadas INTEGER DEFAULT 0,
  errores INTEGER DEFAULT 0,
  sync_retiradas INTEGER DEFAULT 0,        -- el fichero contenía TODOS los anuncios activos de sus portales
  usuario_id INTEGER,
  usuario TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_lotes_created ON cv_import_lotes (created_at);

-- ── Eventos del ciclo de vida del anuncio (por lote de importación) ────────
CREATE TABLE IF NOT EXISTS cv_anuncio_eventos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  lote_id INTEGER,
  tipo TEXT,                               -- alta|precio_baja|precio_sube|cambio|retirado|republicado
  campo TEXT,
  valor_anterior TEXT,
  valor_nuevo TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_aev_capt ON cv_anuncio_eventos (captacion_id);
CREATE INDEX IF NOT EXISTS idx_cv_aev_tipo ON cv_anuncio_eventos (tipo);

-- ── Seguimientos programados (agenda del captador) ─────────────────────────
CREATE TABLE IF NOT EXISTS cv_seguimientos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  fecha_prevista TEXT,                     -- Y-m-d H:i:s
  motivo TEXT,
  prioridad TEXT DEFAULT 'media',
  estado TEXT DEFAULT 'pendiente',         -- pendiente|hecho|cancelado|reprogramado
  resultado TEXT,
  contacto_id INTEGER,                     -- cv_contactos.id que originó el seguimiento
  creado_por_id INTEGER,
  creado_por TEXT,
  completado_en TEXT,
  completado_por TEXT,
  created_at TEXT,
  updated_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_seg_capt   ON cv_seguimientos (captacion_id);
CREATE INDEX IF NOT EXISTS idx_cv_seg_estado ON cv_seguimientos (estado, fecha_prevista);

-- ── Galería de fotos ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_fotos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  categoria TEXT DEFAULT 'exterior',       -- exterior|interior|motor|cuentakilometros|danos|documentacion
  path TEXT,
  filename TEXT,
  mime TEXT,
  size INTEGER,
  es_principal INTEGER DEFAULT 0,
  orden INTEGER DEFAULT 0,
  usuario TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_fotos_capt ON cv_fotos (captacion_id);

-- ── Checklist de documentación: definición de ítems (configurable) ─────────
CREATE TABLE IF NOT EXISTS cv_doc_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  clave TEXT,
  nombre TEXT,
  orden INTEGER DEFAULT 0,
  acepta_adjunto INTEGER DEFAULT 1,
  adjunto_obligatorio INTEGER DEFAULT 0,
  obligatorio_inventario INTEGER DEFAULT 0, -- exigido para volcar a Inventario
  es_sistema INTEGER DEFAULT 0,
  oculto INTEGER DEFAULT 0,
  created_at TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_cv_doc_items_uq ON cv_doc_items (clave);

-- ── Checklist de documentación: estado por captación + adjuntos ────────────
CREATE TABLE IF NOT EXISTS cv_documentos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  item_id INTEGER,                         -- cv_doc_items.id (NULL = "otro documento")
  item_clave TEXT,
  nombre TEXT,                             -- nombre libre para documentos "otros"
  entregado INTEGER DEFAULT 0,
  path TEXT,
  filename TEXT,
  mime TEXT,
  size INTEGER,
  usuario TEXT,
  created_at TEXT,
  updated_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_docs_capt ON cv_documentos (captacion_id);

-- ── Notas internas ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_notas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  texto TEXT,
  usuario_id INTEGER,
  usuario TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_notas_capt ON cv_notas (captacion_id);

-- ── Historial de auditoría (inmutable) ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_auditoria (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER,
  tipo TEXT,        -- creacion|campo|estado|traspaso|duplicado|archivo|reactivacion|inventario|contacto|documento|foto|nota|config
  campo TEXT,
  valor_anterior TEXT,
  valor_nuevo TEXT,
  motivo TEXT,
  usuario_id INTEGER,
  usuario TEXT,
  ip TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_audit_capt ON cv_auditoria (captacion_id);
CREATE INDEX IF NOT EXISTS idx_cv_audit_tipo ON cv_auditoria (tipo);

-- ── Intentos de duplicado (bloqueados o avisados) ──────────────────────────
CREATE TABLE IF NOT EXISTS cv_duplicados (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER,                    -- registro existente que provocó el bloqueo
  captacion_nueva_id INTEGER,              -- registro creado si se forzó
  valor TEXT,                              -- valor tecleado que coincidió
  campo TEXT,                              -- matricula|prop_tel1|prop_tel2|vin|prop_nombre|anuncio_url
  porcentaje INTEGER,
  resultado TEXT,                          -- bloqueado|aviso|confirmado_distinto|forzado_admin|archivo
  usuario_id INTEGER,
  usuario TEXT,
  comercial_propietario TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_dup_capt ON cv_duplicados (captacion_id);

-- ── Solicitudes de traspaso ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_transferencias (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  de_usuario_id INTEGER,
  de_usuario TEXT,
  a_usuario_id INTEGER,
  a_usuario TEXT,
  solicitante_id INTEGER,
  solicitante TEXT,
  motivo TEXT,
  estado TEXT DEFAULT 'pendiente',         -- pendiente|aprobada|rechazada
  resuelto_por TEXT,
  resuelto_en TEXT,
  created_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_transf_capt ON cv_transferencias (captacion_id);

-- ── Ajustes del módulo (fuente de verdad propia) ───────────────────────────
CREATE TABLE IF NOT EXISTS cv_settings (
  clave TEXT NOT NULL PRIMARY KEY,
  valor TEXT,
  updated_at TEXT
);

-- ── Opciones configurables de todos los desplegables ───────────────────────
CREATE TABLE IF NOT EXISTS cv_opciones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lista TEXT NOT NULL,                     -- plataforma|estado|motivo_rechazo|tipo_adquisicion|...
  clave TEXT NOT NULL,
  etiqueta TEXT,
  color TEXT DEFAULT 'slate',
  icono TEXT,
  orden INTEGER DEFAULT 0,
  es_defecto INTEGER DEFAULT 0,
  oculto INTEGER DEFAULT 0,
  es_sistema INTEGER DEFAULT 0,            -- claves que el motor usa por nombre
  created_at TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_cv_opciones_uq ON cv_opciones (lista, clave);

-- ── Pestañas de la ficha (configurables) ───────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_pestanas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  clave TEXT NOT NULL,
  nombre TEXT,
  icono TEXT,
  orden INTEGER DEFAULT 0,
  oculto INTEGER DEFAULT 0,
  es_sistema INTEGER DEFAULT 0,
  created_at TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_cv_pestanas_uq ON cv_pestanas (clave);

-- ── Bloques de campos (configurables) ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_bloques (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  clave TEXT NOT NULL,
  nombre TEXT,
  icono TEXT,
  pestana TEXT DEFAULT 'resumen',          -- cv_pestanas.clave
  orden INTEGER DEFAULT 0,
  oculto INTEGER DEFAULT 0,
  es_sistema INTEGER DEFAULT 0,
  created_at TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_cv_bloques_uq ON cv_bloques (clave);

-- ── Campos (los de sistema describen columnas reales de cv_captaciones) ────
CREATE TABLE IF NOT EXISTS cv_campos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  bloque TEXT,                             -- cv_bloques.clave
  clave TEXT NOT NULL,                     -- columna real (sistema) o clave del campo custom
  etiqueta TEXT,
  tipo TEXT,                               -- texto|texto_largo|numero|decimal|moneda|porcentaje|fecha|fechahora|si_no|select|multiselect|url|telefono|email|archivo|imagen|galeria|calculado|relacion|estrellas
  obligatorio INTEGER DEFAULT 0,
  valor_defecto TEXT,
  ayuda TEXT,
  validaciones TEXT,                       -- JSON
  lista TEXT,                              -- cv_opciones.lista si tipo=select/multiselect
  relacion TEXT,                           -- clients|flota|users si tipo=relacion
  formula TEXT,                            -- si tipo=calculado
  orden INTEGER DEFAULT 0,
  oculto INTEGER DEFAULT 0,
  en_tabla INTEGER DEFAULT 0,
  filtrable INTEGER DEFAULT 0,
  exportable INTEGER DEFAULT 1,
  es_sistema INTEGER DEFAULT 0,
  protegido INTEGER DEFAULT 0,             -- no se puede ocultar ni borrar (solo renombrar)
  created_at TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_cv_campos_uq ON cv_campos (clave);

-- ── Valores de campos personalizados ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_valores (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  captacion_id INTEGER NOT NULL,
  campo_id INTEGER NOT NULL,
  campo_clave TEXT,
  valor TEXT,
  updated_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cv_valores_capt ON cv_valores (captacion_id);
CREATE UNIQUE INDEX IF NOT EXISTS idx_cv_valores_uq ON cv_valores (captacion_id, campo_id);

-- ── Perfiles de configuración exportables ──────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_perfiles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT,
  descripcion TEXT,
  payload TEXT,                            -- JSON con bloques/campos/opciones/checklist
  usuario TEXT,
  created_at TEXT
);

-- ── Historial de cambios de configuración ──────────────────────────────────
CREATE TABLE IF NOT EXISTS cv_config_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ambito TEXT,                             -- campo|bloque|pestana|opcion|checklist|ajuste|perfil
  objeto TEXT,
  accion TEXT,                             -- crear|editar|ocultar|mostrar|eliminar|reordenar|restaurar|importar
  detalle TEXT,
  usuario_id INTEGER,
  usuario TEXT,
  created_at TEXT
);

-- ═══════════════════════════════════════════════════════════════════════════
-- MAESTROS DE SISTEMA
-- ═══════════════════════════════════════════════════════════════════════════

-- Pestañas de la ficha
INSERT OR IGNORE INTO cv_pestanas (clave, nombre, icono, orden, es_sistema) VALUES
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
INSERT OR IGNORE INTO cv_bloques (clave, nombre, icono, pestana, orden, es_sistema) VALUES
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
INSERT OR IGNORE INTO cv_doc_items (clave, nombre, orden, acepta_adjunto, adjunto_obligatorio, obligatorio_inventario, es_sistema) VALUES
 ('permiso_circulacion', 'Permiso de circulación',        10, 1, 0, 1, 1),
 ('ficha_tecnica',       'Ficha técnica (ITV)',           20, 1, 0, 1, 1),
 ('recibo_impuesto',     'Último recibo del impuesto',    30, 1, 0, 0, 1),
 ('libro_mantenimiento', 'Libro de mantenimiento',        40, 1, 0, 0, 1),
 ('facturas_taller',     'Facturas de mantenimiento',     50, 1, 0, 0, 1),
 ('contrato_compra',     'Contrato de compraventa firmado',60,1, 0, 1, 1),
 ('dni_propietario',     'DNI del propietario',           70, 1, 0, 0, 1),
 ('cancelacion_cargas',  'Justificante de cancelación de cargas', 80, 1, 0, 0, 1);

-- Opciones configurables
INSERT OR IGNORE INTO cv_opciones (lista, clave, etiqueta, color, icono, orden, es_defecto, es_sistema) VALUES
 -- Plataformas de origen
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
 -- Estados de captación (claves de sistema: el motor las usa por nombre;
 -- las claves NO-sistema del pipeline son borrables por el administrador)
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
 -- Motivos de rechazo
 ('motivo_rechazo','precio','No se acuerda el precio','amber',NULL,10,0,0),
 ('motivo_rechazo','estado','Vehículo en mal estado','red',NULL,20,0,0),
 ('motivo_rechazo','vendido','Vendido a otra persona','slate',NULL,30,0,0),
 ('motivo_rechazo','ilocalizable','Propietario ilocalizable','zinc',NULL,40,0,0),
 ('motivo_rechazo','cargas','No se pueden levantar las cargas','orange',NULL,50,0,0),
 ('motivo_rechazo','documentacion','Documentación incompleta','violet',NULL,60,0,0),
 ('motivo_rechazo','no_interesa','No le interesa','red',NULL,65,0,0),
 ('motivo_rechazo','otro','Otro','slate',NULL,70,0,0),
 -- Prioridad
 ('prioridad','alta','Alta','red','chevrons-up',10,0,1),
 ('prioridad','media','Media','amber','equal',20,1,1),
 ('prioridad','baja','Baja','slate','chevrons-down',30,0,1),
 -- Tipo de captación
 ('tipo_adquisicion','compra_directa','Compra directa','emerald','shopping-cart',10,1,1),
 ('tipo_adquisicion','deposito_venta','Depósito de venta con compromiso de compra','violet','handshake',20,0,1),
 ('tipo_adquisicion','intermediacion','Venta en intermediación (comisión)','blue','percent',30,0,1),
 ('tipo_adquisicion','permuta','Permuta por otro vehículo','amber','repeat',40,0,1),
 -- Tipo de propietario
 ('tipo_propietario','particular','Particular','slate','user',10,1,0),
 ('tipo_propietario','empresa','Empresa','blue','building-2',20,0,0),
 ('tipo_propietario','autonomo','Autónomo','teal','briefcase',30,0,0),
 ('tipo_propietario','otro_profesional','Otro profesional','violet','users',40,0,0),
 -- Vía de contacto preferida
 ('contacto_preferido','llamada','Llamada','blue','phone',10,1,0),
 ('contacto_preferido','whatsapp','WhatsApp','emerald','message-circle',20,0,0),
 ('contacto_preferido','email','Email','violet','mail',30,0,0),
 ('contacto_preferido','presencial','En persona','amber','user-check',40,0,0),
 -- Combustible
 ('combustible','gasolina','Gasolina','orange','fuel',10,0,0),
 ('combustible','diesel','Diésel','slate','fuel',20,0,0),
 ('combustible','hibrido','Híbrido','teal','leaf',30,0,0),
 ('combustible','hibrido_enchufable','Híbrido enchufable','cyan','plug-zap',40,0,0),
 ('combustible','electrico','Eléctrico','emerald','zap',50,0,0),
 ('combustible','glp','GLP','sky','flame',60,0,0),
 ('combustible','gnc','GNC','indigo','flame',70,0,0),
 -- Cambio
 ('cambio','manual','Manual','slate','settings-2',10,0,0),
 ('cambio','automatico','Automático','indigo','cog',20,0,0),
 -- Etiqueta DGT
 ('etiqueta_dgt','0','0 (Cero emisiones)','blue','badge',10,0,0),
 ('etiqueta_dgt','eco','ECO','emerald','badge',20,0,0),
 ('etiqueta_dgt','c','C','amber','badge',30,0,0),
 ('etiqueta_dgt','b','B','orange','badge',40,0,0),
 ('etiqueta_dgt','sin','Sin etiqueta','slate','badge-x',50,0,0),
 -- Uso anterior
 ('uso_anterior','particular','Particular','slate',NULL,10,1,0),
 ('uso_anterior','taxi','Taxi/VTC','amber',NULL,20,0,0),
 ('uso_anterior','rent_a_car','Rent a car','sky',NULL,30,0,0),
 ('uso_anterior','autoescuela','Autoescuela','violet',NULL,40,0,0),
 ('uso_anterior','empresa','Empresa/Flota','blue',NULL,50,0,0),
 ('uso_anterior','desconocido','Desconocido','zinc',NULL,60,0,0),
 -- Forma de pago
 ('forma_pago','transferencia','Transferencia bancaria','blue','landmark',10,1,0),
 ('forma_pago','efectivo','Efectivo','emerald','banknote',20,0,0),
 ('forma_pago','permuta','Permuta','amber','repeat',30,0,0),
 ('forma_pago','mixto','Mixto','violet','layers',40,0,0),
 -- Tipos de contacto
 ('contacto_tipo','llamada','Llamada','blue','phone',10,1,1),
 ('contacto_tipo','whatsapp','WhatsApp','emerald','message-circle',20,0,1),
 ('contacto_tipo','email','Email','violet','mail',30,0,1),
 ('contacto_tipo','visita','Visita','amber','map-pin',40,0,1),
 ('contacto_tipo','sms','SMS','slate','message-square',50,0,1),
 -- Resultados de contacto
 ('contacto_resultado','contactado','Contactado','emerald','check',10,1,1),
 ('contacto_resultado','no_contesta','No contesta','slate','phone-off',20,0,1),
 ('contacto_resultado','rechaza','Rechaza','red','x',30,0,1),
 ('contacto_resultado','interesado','Interesado','blue','thumbs-up',40,0,1),
 ('contacto_resultado','pide_tiempo','Pide tiempo','amber','clock',50,0,1),
 ('contacto_resultado','cierra_trato','Cierra trato','violet','handshake',60,0,1),
 ('contacto_resultado','cita_agendada','Cita agendada','indigo','calendar-check',70,0,1),
 ('contacto_resultado','volver_llamar','Volver a llamar','amber','phone-outgoing',80,0,1),
 -- Objeciones registradas en la llamada (catálogo del cliente, editable)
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
 -- Nivel de interés detectado en la llamada
 ('interes','muy_alto','Muy alto','emerald','flame',10,0,0),
 ('interes','alto','Alto','blue','thumbs-up',20,0,0),
 ('interes','medio','Medio','amber','equal',30,1,0),
 ('interes','bajo','Bajo','orange','thumbs-down',40,0,0),
 ('interes','nulo','Nulo','red','x',50,0,0),
 -- Idioma del propietario
 ('idioma','es','Español','blue',NULL,10,1,0),
 ('idioma','en','Inglés','sky',NULL,20,0,0),
 ('idioma','fr','Francés','indigo',NULL,30,0,0),
 ('idioma','de','Alemán','amber',NULL,40,0,0),
 ('idioma','it','Italiano','emerald',NULL,50,0,0),
 ('idioma','pt','Portugués','red',NULL,60,0,0),
 ('idioma','ar','Árabe','teal',NULL,70,0,0),
 ('idioma','otro','Otro','slate',NULL,80,0,0),
 -- Número de llaves
 ('num_llaves','1','1 llave','amber',NULL,10,0,0),
 ('num_llaves','2','2 llaves','emerald',NULL,20,1,0),
 ('num_llaves','0','Ninguna','red',NULL,30,0,0),
 -- Rueda de repuesto
 ('rueda_repuesto','completa','Rueda completa','emerald',NULL,10,0,0),
 ('rueda_repuesto','galleta','Rueda galleta','amber',NULL,20,0,0),
 ('rueda_repuesto','kit','Kit antipinchazos','sky',NULL,30,0,0),
 ('rueda_repuesto','no','Sin repuesto','red',NULL,40,0,0),
 -- Estado de carrocería / tapicería
 ('estado_general','excelente','Excelente','emerald',NULL,10,0,0),
 ('estado_general','bueno','Bueno','sky',NULL,20,1,0),
 ('estado_general','regular','Regular','amber',NULL,30,0,0),
 ('estado_general','malo','Malo','red',NULL,40,0,0),
 -- Estado de la pintura
 ('estado_pintura','original','Original','emerald',NULL,10,1,0),
 ('estado_pintura','parcial','Parcialmente repintado','amber',NULL,20,0,0),
 ('estado_pintura','total','Totalmente repintado','orange',NULL,30,0,0),
 -- Estado de neumáticos
 ('estado_neumaticos','nuevos','Nuevos','emerald',NULL,10,0,0),
 ('estado_neumaticos','buenos','Buenos','sky',NULL,20,1,0),
 ('estado_neumaticos','medio','Medio desgaste','amber',NULL,30,0,0),
 ('estado_neumaticos','cambiar','Para cambiar','red',NULL,40,0,0),
 -- Categorías de foto
 ('foto_categoria','exterior','Exterior','blue','car',10,1,1),
 ('foto_categoria','interior','Interior','violet','armchair',20,0,1),
 ('foto_categoria','motor','Motor','slate','cog',30,0,1),
 ('foto_categoria','cuentakilometros','Cuentakilómetros','amber','gauge',40,0,1),
 ('foto_categoria','danos','Daños','red','alert-triangle',50,0,1),
 ('foto_categoria','documentacion','Documentación','emerald','file-text',60,0,1);

-- Ajustes por defecto
INSERT OR IGNORE INTO cv_settings (clave, valor, updated_at) VALUES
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
