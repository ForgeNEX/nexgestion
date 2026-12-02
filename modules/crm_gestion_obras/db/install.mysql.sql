-- ═══════════════════════════════════════════════════════════════════════════
-- CORECONS · crm_gestion_obras — esquema MySQL (InnoDB, utf8mb4). Idempotente por
-- CREATE TABLE IF NOT EXISTS. Índices declarados dentro del CREATE TABLE porque
-- MySQL no soporta CREATE INDEX IF NOT EXISTS. Traducido de install.sqlite.sql.
-- ═══════════════════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS go_settings (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  valor TEXT,
  grupo VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_notificaciones (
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

CREATE TABLE IF NOT EXISTS go_auditoria (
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

CREATE TABLE IF NOT EXISTS go_numeracion (
  prefijo VARCHAR(20) NOT NULL,
  anio INT NOT NULL,
  ultimo INT NOT NULL DEFAULT 0,
  PRIMARY KEY (prefijo, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_leads (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  empresa TEXT,
  telefono TEXT,
  email TEXT,
  canal VARCHAR(191) NOT NULL DEFAULT 'manual',
  tipo_proyecto VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  zona TEXT,
  presupuesto_estimado DECIMAL(14,2),
  clasificacion VARCHAR(191) NOT NULL DEFAULT 'frio',
  score INT NOT NULL DEFAULT 0,
  prob_cierre DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado VARCHAR(191) NOT NULL DEFAULT 'nuevo',
  motivo_descarte TEXT,
  agente_id INT,
  client_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_leads_estado (estado, clasificacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_interacciones (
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

CREATE TABLE IF NOT EXISTS go_oportunidades (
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

CREATE TABLE IF NOT EXISTS go_etapas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  icon VARCHAR(64) NOT NULL DEFAULT 'circle',
  orden INT NOT NULL DEFAULT 0,
  activo TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_preventas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  oportunidad_id INT,
  client_id INT NOT NULL,
  condiciones TEXT,
  importe_senal DECIMAL(14,2) NOT NULL DEFAULT 0,
  forma_pago VARCHAR(191) NOT NULL DEFAULT 'transferencia',
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  fecha TEXT NOT NULL,
  contrato_generado INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_presupuestos (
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

CREATE TABLE IF NOT EXISTS go_presupuesto_capitulos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  nombre TEXT NOT NULL,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_go_cap_pre (presupuesto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_presupuesto_partidas (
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

CREATE TABLE IF NOT EXISTS go_precios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio_base DECIMAL(14,2) NOT NULL DEFAULT 0,
  fuente VARCHAR(191) NOT NULL DEFAULT 'propio',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_precios_cod (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_obras (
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

CREATE TABLE IF NOT EXISTS go_crono_tareas (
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

CREATE TABLE IF NOT EXISTS go_tareas (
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

CREATE TABLE IF NOT EXISTS go_subcontratas (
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

CREATE TABLE IF NOT EXISTS go_subcontrata_hitos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subcontrata_id INT NOT NULL,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT,
  pagado INT NOT NULL DEFAULT 0,
  pagado_at TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_documentos (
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

CREATE TABLE IF NOT EXISTS go_incidencias (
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

CREATE TABLE IF NOT EXISTS go_incidencia_acciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  incidencia_id INT NOT NULL,
  accion TEXT NOT NULL,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_certificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  obra_id INT NOT NULL,
  fase TEXT NOT NULL,
  pct_completado DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  evidencias TEXT,
  factura_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_cert_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_facturas (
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

CREATE TABLE IF NOT EXISTS go_tesoreria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'cobro',
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha_prevista VARCHAR(191) NOT NULL,
  fecha_real TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'previsto',
  obra_id INT,
  factura_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_tes_estado (estado, fecha_prevista)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_avales (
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

CREATE TABLE IF NOT EXISTS go_costes (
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

CREATE TABLE IF NOT EXISTS go_trabajadores (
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

CREATE TABLE IF NOT EXISTS go_categorias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label TEXT NOT NULL,
  coste_hora_convenio DECIMAL(14,2) NOT NULL DEFAULT 0,
  coste_hora_real DECIMAL(14,2),
  rendimiento_ref DECIMAL(14,2),
  justificacion_ajuste TEXT,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_fichajes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  obra_id INT NOT NULL,
  partida_id INT,
  fecha VARCHAR(191) NOT NULL,
  horas DECIMAL(14,2) NOT NULL DEFAULT 0,
  tipo VARCHAR(191) NOT NULL DEFAULT 'normal',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  parte_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_fich_obra (obra_id, fecha),
  KEY idx_go_fich_trab (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_partes (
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

CREATE TABLE IF NOT EXISTS go_ausencias (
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

CREATE TABLE IF NOT EXISTS go_epis (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  epi TEXT NOT NULL,
  fecha_entrega TEXT NOT NULL,
  notas TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_prl (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  formacion TEXT NOT NULL,
  estado VARCHAR(191) NOT NULL DEFAULT 'vigente',
  fecha TEXT,
  fecha_caducidad TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_proveedores (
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

CREATE TABLE IF NOT EXISTS go_materiales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_tarifas (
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

CREATE TABLE IF NOT EXISTS go_tarifa_historial (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tarifa_id INT NOT NULL,
  precio_anterior DECIMAL(14,2),
  precio_nuevo DECIMAL(14,2) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_pedidos (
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

CREATE TABLE IF NOT EXISTS go_pedido_lineas (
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

CREATE TABLE IF NOT EXISTS go_garantias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'acabados',
  fecha_inicio TEXT NOT NULL,
  duracion_meses INT NOT NULL DEFAULT 12,
  fecha_fin TEXT NOT NULL,
  estado VARCHAR(191) NOT NULL DEFAULT 'activa',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_gar_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_riesgos (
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

CREATE TABLE IF NOT EXISTS go_paneles (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  nombre TEXT NOT NULL,
  widgets_json TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_mercado (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  region TEXT NOT NULL,
  zona TEXT NOT NULL,
  precio_m2 DECIMAL(14,2) NOT NULL DEFAULT 0,
  tendencia_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  demanda VARCHAR(191) NOT NULL DEFAULT 'media',
  fecha TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_sentimientos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(191) NOT NULL DEFAULT 'encuesta',
  entity_id INT,
  client_id INT,
  texto TEXT NOT NULL,
  sentimiento VARCHAR(191) NOT NULL DEFAULT 'neutral',
  tema TEXT,
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_catalogo (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorías de material del catálogo/tarifas (go_catalogo.categoria,
-- go_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS go_categorias_material (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO go_categorias_material (nombre, label, color) VALUES
  ('estructura',     'Estructura',     'indigo'),
  ('albanileria',    'Albañilería',    'orange'),
  ('fontaneria',     'Fontanería',     'sky'),
  ('electricidad',   'Electricidad',   'amber'),
  ('carpinteria',    'Carpintería',    'teal'),
  ('pintura',        'Pintura',        'fuchsia'),
  ('aislamiento',    'Aislamiento',    'violet'),
  ('revestimientos', 'Revestimientos', 'lime'),
  ('general',        'General',        'slate');

CREATE TABLE IF NOT EXISTS go_plantillas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS go_plantilla_partidas (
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
INSERT IGNORE INTO go_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);
