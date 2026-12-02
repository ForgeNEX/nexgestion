-- ═══════════════════════════════════════════════════════════════════════════
-- Grupo Huerta · huerta_erp — esquema MySQL (InnoDB, utf8mb4). Idempotente por
-- CREATE TABLE IF NOT EXISTS. Índices declarados dentro del CREATE TABLE porque
-- MySQL no soporta CREATE INDEX IF NOT EXISTS. Traducido de install.sqlite.sql.
-- ═══════════════════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS hue_settings (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  valor TEXT,
  grupo VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_notificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  tipo VARCHAR(191) NOT NULL DEFAULT 'info',
  titulo TEXT NOT NULL,
  mensaje TEXT,
  link TEXT,
  is_read INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_notif_user (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_auditoria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  modulo TEXT NOT NULL,
  entidad VARCHAR(191) NOT NULL,
  entidad_id INT NOT NULL DEFAULT 0,
  accion TEXT NOT NULL,
  campo TEXT,
  valor_old TEXT,
  valor_new TEXT,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_audit_ent (entidad, entidad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_numeracion (
  prefijo VARCHAR(20) NOT NULL,
  anio INT NOT NULL,
  ultimo INT NOT NULL DEFAULT 0,
  PRIMARY KEY (prefijo, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_interacciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(191) NOT NULL DEFAULT 'lead',
  entity_id INT NOT NULL,
  client_id INT,
  tipo VARCHAR(191) NOT NULL DEFAULT 'nota',
  titulo TEXT NOT NULL,
  detalle TEXT,
  geolocalizacion TEXT,
  fecha TEXT,
  sentimiento TEXT,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_inter_ent (entity_type, entity_id),
  KEY idx_go_inter_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_oportunidades (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT,
  client_id INT,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  importe_estimado DECIMAL(14,2) NOT NULL DEFAULT 0,
  etapa VARCHAR(191) NOT NULL DEFAULT 'contacto',
  etapa_desde DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado VARCHAR(191) NOT NULL DEFAULT 'abierta',
  motivo_perdida TEXT,
  prob_cierre DECIMAL(14,2) NOT NULL DEFAULT 0,
  agente_id INT,
  presupuesto_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_opp_etapa (estado, etapa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_etapas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  icon VARCHAR(64) NOT NULL DEFAULT 'circle',
  orden INT NOT NULL DEFAULT 0,
  activo TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_presupuestos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  client_id INT NOT NULL,
  oportunidad_id INT,
  obra_id INT,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  plantilla_id INT,
  pem DECIMAL(14,2) NOT NULL DEFAULT 0,
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  margen_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  pec DECIMAL(14,2) NOT NULL DEFAULT 0,
  valido_hasta TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  version INT NOT NULL DEFAULT 1,
  parent_id INT,
  resumen_ia TEXT,
  notas TEXT,
  created_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_pre_estado (estado),
  KEY idx_go_pre_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_presupuesto_capitulos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  nombre TEXT NOT NULL,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_cap_pre (presupuesto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_presupuesto_partidas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  capitulo_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  cantidad DECIMAL(14,2) NOT NULL DEFAULT 1,
  precio_material DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_mano_obra DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_indirecto DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  material_id INT,
  proveedor_id INT,
  categoria_mo TEXT,
  horas_mo DECIMAL(14,2) NOT NULL DEFAULT 0,
  rendimiento TEXT,
  fuente_precio VARCHAR(191) NOT NULL DEFAULT 'manual',
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_par_pre (presupuesto_id),
  KEY idx_go_par_cap (capitulo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_precios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio_base DECIMAL(14,2) NOT NULL DEFAULT 0,
  fuente VARCHAR(191) NOT NULL DEFAULT 'propio',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_precios_cod (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_obras (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  client_id INT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  presupuesto_id INT,
  direccion TEXT,
  geolocalizacion TEXT,
  fecha_inicio TEXT,
  fecha_fin_prevista TEXT,
  fecha_fin_real TEXT,
  jefe_obra_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'planificacion',
  progreso_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe_contratado DECIMAL(14,2) NOT NULL DEFAULT 0,
  umbral_desviacion_pct DECIMAL(14,2) NOT NULL DEFAULT 10,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_obras_estado (estado),
  KEY idx_go_obras_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_crono_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  nombre TEXT NOT NULL,
  fecha_inicio TEXT NOT NULL,
  fecha_fin TEXT NOT NULL,
  dependencia_id INT,
  responsable TEXT,
  progreso_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  es_hito INT NOT NULL DEFAULT 0,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_crono_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  titulo TEXT NOT NULL,
  descripcion TEXT,
  responsable_id INT,
  prioridad VARCHAR(191) NOT NULL DEFAULT 'media',
  fecha_limite TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  recursos TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_tareas_obra (obra_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_subcontratas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  proveedor_id INT NOT NULL,
  tipo_trabajo TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado VARCHAR(191) NOT NULL DEFAULT 'activa',
  puntualidad INT,
  calidad INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_sub_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_subcontrata_hitos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subcontrata_id INT NOT NULL,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT,
  pagado INT NOT NULL DEFAULT 0,
  pagado_at TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  nombre TEXT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'otro',
  version INT NOT NULL DEFAULT 1,
  file_name TEXT,
  notas TEXT,
  visible_cliente INT NOT NULL DEFAULT 0,
  uploaded_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_docs_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_incidencias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  ambito VARCHAR(191) NOT NULL DEFAULT 'obra',
  obra_id INT,
  client_id INT,
  tipo VARCHAR(191) NOT NULL DEFAULT 'otro',
  titulo TEXT NOT NULL,
  descripcion TEXT,
  evidencias TEXT,
  geolocalizacion TEXT,
  responsable_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'abierta',
  fecha_limite TEXT,
  fecha_resolucion TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_inc_ambito (ambito, estado),
  KEY idx_go_inc_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_incidencia_acciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  incidencia_id INT NOT NULL,
  accion TEXT NOT NULL,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_certificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  obra_id INT NOT NULL,
  fase TEXT NOT NULL,
  pct_completado DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  evidencias TEXT,
  factura_id INT,
  factura_ref VARCHAR(191),
  facturada_at VARCHAR(191),
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_cert_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_facturas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  direccion VARCHAR(191) NOT NULL DEFAULT 'emitida',
  client_id INT,
  proveedor_id INT,
  obra_id INT,
  certificacion_id INT,
  pedido_id INT,
  concepto TEXT,
  base DECIMAL(14,2) NOT NULL DEFAULT 0,
  iva_pct DECIMAL(14,2) NOT NULL DEFAULT 21,
  iva DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  forma_pago VARCHAR(191) NOT NULL DEFAULT 'transferencia',
  condicion_pago TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  vencimiento TEXT,
  pagada_at TEXT,
  rectifica_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_fac_dir (direccion, estado),
  KEY idx_go_fac_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tesoreria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'cobro',
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha_prevista VARCHAR(191) NOT NULL,
  fecha_real TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'previsto',
  obra_id INT,
  factura_id INT,
  client_id INT,
  certificacion_id INT,
  factura_ref VARCHAR(191),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_tes_estado (estado, fecha_prevista)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_avales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'aval',
  concepto TEXT NOT NULL,
  entidad TEXT,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  obra_id INT,
  fecha_vencimiento TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_costes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  partida_id INT,
  categoria VARCHAR(191) NOT NULL DEFAULT 'otros',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  origen_id INT,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_costes_obra (obra_id, categoria),
  UNIQUE KEY uq_go_costes_origen (origen, origen_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_trabajadores (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'peon',
  coste_hora DECIMAL(14,2) NOT NULL DEFAULT 0,
  telefono TEXT,
  email TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  fecha_alta TEXT,
  es_jefe_obra INT NOT NULL DEFAULT 0,
  user_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_trab_estado (estado, categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_categorias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label TEXT NOT NULL,
  coste_hora_convenio DECIMAL(14,2) NOT NULL DEFAULT 0,
  coste_hora_real DECIMAL(14,2),
  rendimiento_ref DECIMAL(14,2),
  justificacion_ajuste TEXT,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS hue_partes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  obra_id INT NOT NULL,
  fecha VARCHAR(191) NOT NULL,
  tareas TEXT,
  horas DECIMAL(14,2) NOT NULL DEFAULT 0,
  materiales TEXT,
  observaciones TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  sync_uid VARCHAR(191) UNIQUE,
  validado_by INT,
  validado_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_partes_obra (obra_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_ausencias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'vacaciones',
  fecha_inicio VARCHAR(191) NOT NULL,
  fecha_fin TEXT NOT NULL,
  turno TEXT,
  notas TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_aus_trab (trabajador_id, fecha_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_epis (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  epi TEXT NOT NULL,
  fecha_entrega TEXT NOT NULL,
  notas TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_prl (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  formacion TEXT NOT NULL,
  estado VARCHAR(191) NOT NULL DEFAULT 'vigente',
  fecha TEXT,
  fecha_caducidad TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_proveedores (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  razon_social TEXT,
  nif TEXT,
  telefono TEXT,
  email TEXT,
  condiciones_pago TEXT,
  puntualidad INT NOT NULL DEFAULT 3,
  calidad INT NOT NULL DEFAULT 3,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_materiales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tarifas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  material_id INT NOT NULL,
  proveedor_id INT NOT NULL,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  preferido INT NOT NULL DEFAULT 0,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (material_id, proveedor_id),
  KEY idx_go_tarifas_mat (material_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_tarifa_historial (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tarifa_id INT NOT NULL,
  precio_anterior DECIMAL(14,2),
  precio_nuevo DECIMAL(14,2) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_pedidos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  proveedor_id INT NOT NULL,
  obra_id INT,
  presupuesto_id INT,
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT NOT NULL,
  recibido_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_ped_estado (estado),
  KEY idx_go_ped_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_pedido_lineas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  pedido_id INT NOT NULL,
  material_id INT,
  descripcion TEXT NOT NULL,
  cantidad DECIMAL(14,2) NOT NULL DEFAULT 1,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  recibido INT NOT NULL DEFAULT 0,
  KEY idx_go_pedlin_ped (pedido_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_riesgos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'retraso',
  nivel VARCHAR(191) NOT NULL DEFAULT 'medio',
  probabilidad DECIMAL(14,2) NOT NULL DEFAULT 0,
  descripcion TEXT NOT NULL,
  recomendacion TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  gestionado_by INT,
  gestionado_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_riesgos_obra (obra_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_paneles (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  nombre TEXT NOT NULL,
  widgets_json TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_catalogo (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorías de material del catálogo/tarifas (hue_catalogo.categoria,
-- hue_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS hue_categorias_material (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO hue_categorias_material (nombre, label, color) VALUES
  ('estructura',     'Estructura',     'indigo'),
  ('albanileria',    'Albañilería',    'orange'),
  ('fontaneria',     'Fontanería',     'sky'),
  ('electricidad',   'Electricidad',   'amber'),
  ('carpinteria',    'Carpintería',    'teal'),
  ('pintura',        'Pintura',        'fuchsia'),
  ('aislamiento',    'Aislamiento',    'violet'),
  ('revestimientos', 'Revestimientos', 'lime'),
  ('general',        'General',        'slate');

CREATE TABLE IF NOT EXISTS hue_plantillas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_plantilla_partidas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plantilla_id INT NOT NULL,
  capitulo VARCHAR(191) NOT NULL DEFAULT 'General',
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  cantidad_ref DECIMAL(14,2) NOT NULL DEFAULT 1,
  categoria_mo TEXT,
  horas_mo DECIMAL(14,2) NOT NULL DEFAULT 0,
  material_id INT,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_pltpar_plt (plantilla_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── Datos maestros / reference data (necesarios para operar, NO son datos demo) ──
-- Categorías de oficio del convenio de construcción con su coste/hora de convenio.
-- coste_hora_real queda NULL hasta que el job lo calcule desde fichajes reales.
-- Idempotente (nombre es UNIQUE): reinstalar no duplica.
INSERT IGNORE INTO hue_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);
