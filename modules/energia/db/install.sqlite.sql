CREATE TABLE IF NOT EXISTS mod_energia_comercializadoras (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL,
  servicio TEXT NOT NULL DEFAULT 'electricidad',
  comision_base NUMERIC NOT NULL DEFAULT 0,
  cuenta_ingreso TEXT DEFAULT NULL,
  cuenta_empresa TEXT DEFAULT NULL,
  cuenta_gerencia TEXT DEFAULT NULL,
  cuenta_comercial TEXT DEFAULT NULL,
  bonus_config TEXT DEFAULT NULL,
  modo_retro_comision TEXT DEFAULT NULL,
  modo_proporcional INTEGER NOT NULL DEFAULT 0,
  retro_comision_dias INTEGER DEFAULT NULL,
  email_requerido_contratos INTEGER NOT NULL DEFAULT 0,
  notificacion_email_activa INTEGER NOT NULL DEFAULT 0,
  notificacion_email TEXT DEFAULT NULL,
  valor_mantenimiento NUMERIC NOT NULL DEFAULT 0,
  docs_obligatorios TEXT DEFAULT NULL,
  logo TEXT DEFAULT NULL,
  activa INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_comercializadoras_servicio ON mod_energia_comercializadoras(servicio);
CREATE INDEX IF NOT EXISTS idx_mod_energia_comercializadoras_activa ON mod_energia_comercializadoras(activa);

CREATE TABLE IF NOT EXISTS mod_energia_tarifas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  comercializadora_id INTEGER NOT NULL,
  nombre TEXT NOT NULL,
  tipo_suministro TEXT NOT NULL DEFAULT 'electricidad',
  codigo_tarifa TEXT DEFAULT NULL,
  num_periodos INTEGER NOT NULL DEFAULT 1,
  pp1 NUMERIC NOT NULL DEFAULT 0, pp2 NUMERIC NOT NULL DEFAULT 0, pp3 NUMERIC NOT NULL DEFAULT 0, pp4 NUMERIC NOT NULL DEFAULT 0, pp5 NUMERIC NOT NULL DEFAULT 0, pp6 NUMERIC NOT NULL DEFAULT 0,
  pe1 NUMERIC NOT NULL DEFAULT 0, pe2 NUMERIC NOT NULL DEFAULT 0, pe3 NUMERIC NOT NULL DEFAULT 0, pe4 NUMERIC NOT NULL DEFAULT 0, pe5 NUMERIC NOT NULL DEFAULT 0, pe6 NUMERIC NOT NULL DEFAULT 0,
  terminalizacion NUMERIC NOT NULL DEFAULT 0,
  tipo_liquidacion_mwh NUMERIC NOT NULL DEFAULT 0,
  indexada_mercado INTEGER NOT NULL DEFAULT 0,
  discriminacion_horaria INTEGER NOT NULL DEFAULT 0,
  precios_json TEXT DEFAULT NULL,
  condiciones_json TEXT DEFAULT NULL,
  tipo_cliente TEXT NOT NULL DEFAULT 'ambos',
  renovacion_automatica INTEGER NOT NULL DEFAULT 1,
  permanencia_meses INTEGER NOT NULL DEFAULT 0,
  gas_termino_fijo NUMERIC NOT NULL DEFAULT 0,
  gas_tv1 NUMERIC NOT NULL DEFAULT 0, gas_tv2 NUMERIC NOT NULL DEFAULT 0, gas_tv3 NUMERIC NOT NULL DEFAULT 0,
  gas_terminalizacion NUMERIC NOT NULL DEFAULT 0,
  gas_residencial INTEGER NOT NULL DEFAULT 1,
  gas_indexada_pmd INTEGER NOT NULL DEFAULT 0,
  tipo_tarifa TEXT NOT NULL DEFAULT 'electricidad',
  precio_termino_energia NUMERIC NOT NULL DEFAULT 0,
  precio_termino_potencia NUMERIC NOT NULL DEFAULT 0,
  cuota_fija_anual NUMERIC NOT NULL DEFAULT 0,
  valor NUMERIC NOT NULL DEFAULT 0,
  activa INTEGER NOT NULL DEFAULT 1,
  vigente_desde TEXT DEFAULT NULL,
  vigente_hasta TEXT DEFAULT NULL,
  notas TEXT DEFAULT NULL,
  descripcion TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_tarifas_comercializadora ON mod_energia_tarifas(comercializadora_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_tarifas_tipo ON mod_energia_tarifas(tipo_suministro);
CREATE INDEX IF NOT EXISTS idx_mod_energia_tarifas_activa ON mod_energia_tarifas(activa);

CREATE TABLE IF NOT EXISTS mod_energia_gerencias (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL,
  descripcion TEXT DEFAULT NULL,
  director_user_id INTEGER DEFAULT NULL,
  manager_user_id INTEGER DEFAULT NULL,
  tipo_pago TEXT NOT NULL DEFAULT 'fijo',
  modo_comision TEXT DEFAULT NULL,
  contratos_min INTEGER NOT NULL DEFAULT 0,
  distribucion_json TEXT DEFAULT NULL,
  activa INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_gerencias_director ON mod_energia_gerencias(director_user_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_gerencias_manager ON mod_energia_gerencias(manager_user_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_gerencias_activa ON mod_energia_gerencias(activa);

CREATE TABLE IF NOT EXISTS mod_energia_gerencia_miembros (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  gerencia_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  rol TEXT NOT NULL DEFAULT 'miembro',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(gerencia_id, user_id),
  FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_miembro_gerencia ON mod_energia_gerencia_miembros(gerencia_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_miembro_user ON mod_energia_gerencia_miembros(user_id);

CREATE TABLE IF NOT EXISTS mod_energia_gerencia_comercializadoras (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  gerencia_id INTEGER NOT NULL,
  comercializadora_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(gerencia_id, comercializadora_id),
  FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE CASCADE,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_comercial_gerencia ON mod_energia_gerencia_comercializadoras(gerencia_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_ger_comercial_comercial ON mod_energia_gerencia_comercializadoras(comercializadora_id);

CREATE TABLE IF NOT EXISTS mod_energia_contratos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_ref TEXT NOT NULL UNIQUE,
  referencia_externa TEXT DEFAULT NULL,
  referencia_comercializadora TEXT DEFAULT NULL,
  client_id INTEGER DEFAULT NULL,
  prospect_id INTEGER DEFAULT NULL,
  comercializadora_id INTEGER DEFAULT NULL,
  comercializadora_gas_id INTEGER DEFAULT NULL,
  gerencia_id INTEGER DEFAULT NULL,
  owner_user_id INTEGER DEFAULT NULL,
  servicio TEXT NOT NULL DEFAULT 'electricidad',
  estado TEXT NOT NULL DEFAULT 'borrador',
  cliente_nombre TEXT NOT NULL,
  cliente_doc TEXT DEFAULT NULL,
  cups TEXT DEFAULT NULL,
  cups_gas TEXT DEFAULT NULL,
  potencia TEXT DEFAULT NULL,
  potencia_gas TEXT DEFAULT NULL,
  tipo_suministro TEXT DEFAULT NULL,
  tipo_suministro_gas TEXT DEFAULT NULL,
  num_contrato_fibra TEXT DEFAULT NULL,
  referencia_alarma TEXT DEFAULT NULL,
  direccion_gas TEXT DEFAULT NULL,
  segunda_direccion_gas TEXT DEFAULT NULL,
  codigo_postal_gas TEXT DEFAULT NULL,
  ciudad_gas TEXT DEFAULT NULL,
  provincia_gas TEXT DEFAULT NULL,
  sevilla_energia INTEGER NOT NULL DEFAULT 0,
  retrocomision_dias INTEGER NOT NULL DEFAULT 0,
  retrocomision_dias_gas INTEGER NOT NULL DEFAULT 0,
  urgente_at TEXT DEFAULT NULL,
  fecha_real_entrada TEXT DEFAULT NULL,
  fecha_ultima_entrada_valida TEXT DEFAULT NULL,
  tarifa TEXT DEFAULT NULL,
  tarifa_gas TEXT DEFAULT NULL,
  tarifa_id INTEGER DEFAULT NULL,
  tarifa_gas_id INTEGER DEFAULT NULL,
  datos_json TEXT DEFAULT NULL,
  comision_estimada NUMERIC NOT NULL DEFAULT 0,
  bonus_estimado NUMERIC NOT NULL DEFAULT 0,
  fecha_alta TEXT DEFAULT NULL,
  fecha_activacion TEXT DEFAULT NULL,
  fecha_baja TEXT DEFAULT NULL,
  fecha_cancelacion TEXT DEFAULT NULL,
  comision_pagada_comercializadora INTEGER NOT NULL DEFAULT 0,
  fecha_pago_comercializadora TEXT DEFAULT NULL,
  legacy_iberlux_id INTEGER DEFAULT NULL,
  legacy_fecha_creacion TEXT DEFAULT NULL,
  legacy_valor_contrato_pagado INTEGER DEFAULT NULL,
  legacy_comision_pagada INTEGER DEFAULT NULL,
  legacy_comision_pagada_periodo_id INTEGER DEFAULT NULL,
  legacy_comision_pagada_at TEXT DEFAULT NULL,
  renewed_from_contract_id INTEGER DEFAULT NULL,
  bloqueado INTEGER NOT NULL DEFAULT 0,
  bloqueado_motivo TEXT DEFAULT NULL,
  deleted_at TEXT DEFAULT NULL,
  fecha_ultimo_cambio TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE SET NULL,
  FOREIGN KEY (gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_estado ON mod_energia_contratos(estado);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_servicio ON mod_energia_contratos(servicio);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_ref_externa ON mod_energia_contratos(referencia_externa);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_ref_comercializadora ON mod_energia_contratos(referencia_comercializadora);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_cliente ON mod_energia_contratos(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_owner ON mod_energia_contratos(owner_user_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_gerencia ON mod_energia_contratos(gerencia_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_comercializadora ON mod_energia_contratos(comercializadora_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_comercializadora_gas ON mod_energia_contratos(comercializadora_gas_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_tarifa ON mod_energia_contratos(tarifa_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_tarifa_gas ON mod_energia_contratos(tarifa_gas_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_renewed_from ON mod_energia_contratos(renewed_from_contract_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_bloqueado ON mod_energia_contratos(bloqueado);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_deleted_at ON mod_energia_contratos(deleted_at);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_fecha_alta ON mod_energia_contratos(fecha_alta);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_fecha_cambio ON mod_energia_contratos(fecha_ultimo_cambio);
CREATE UNIQUE INDEX IF NOT EXISTS idx_mod_energia_contratos_legacy_iberlux_id ON mod_energia_contratos(legacy_iberlux_id) WHERE legacy_iberlux_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS mod_energia_eventos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_id INTEGER NOT NULL,
  tipo TEXT NOT NULL,
  detalle TEXT DEFAULT NULL,
  payload_json TEXT DEFAULT NULL,
  actor_user_id INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_energia_incidencias (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  legacy_iberlux_id INTEGER UNIQUE,
  legacy_estado TEXT,
  legacy_prioridad TEXT,
  legacy_payload_json TEXT,
  contrato_id INTEGER NOT NULL,
  motivo TEXT NOT NULL,
  prioridad TEXT NOT NULL DEFAULT 'media' CHECK(prioridad IN ('baja','media','alta','critica')),
  estado TEXT NOT NULL DEFAULT 'abierta' CHECK(estado IN ('abierta','resuelta','cancelada')),
  notas TEXT,
  opened_by_user_id INTEGER,
  resolved_by_user_id INTEGER,
  opened_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_incidencias_contrato ON mod_energia_incidencias(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_incidencias_estado ON mod_energia_incidencias(estado);

CREATE TABLE IF NOT EXISTS mod_energia_etiquetas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nombre TEXT NOT NULL UNIQUE,
  color TEXT NOT NULL DEFAULT '#6366f1',
  activa INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_etiquetas_activa ON mod_energia_etiquetas(activa);

CREATE TABLE IF NOT EXISTS mod_energia_contrato_etiquetas (
  contrato_id INTEGER NOT NULL,
  etiqueta_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (contrato_id, etiqueta_id),
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE,
  FOREIGN KEY (etiqueta_id) REFERENCES mod_energia_etiquetas(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contrato_etiquetas_etiqueta ON mod_energia_contrato_etiquetas(etiqueta_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_eventos_contrato ON mod_energia_eventos(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_eventos_tipo ON mod_energia_eventos(tipo);
CREATE INDEX IF NOT EXISTS idx_mod_energia_eventos_fecha ON mod_energia_eventos(created_at);

CREATE TABLE IF NOT EXISTS mod_energia_desbloqueos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_id INTEGER NOT NULL,
  contrato_duplicado_id INTEGER DEFAULT NULL,
  criterio TEXT NOT NULL,
  valor_detectado TEXT DEFAULT NULL,
  estado TEXT NOT NULL DEFAULT 'pendiente',
  notas_solicitud TEXT DEFAULT NULL,
  notas_revision TEXT DEFAULT NULL,
  created_by INTEGER DEFAULT NULL,
  reviewed_by INTEGER DEFAULT NULL,
  reviewed_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE,
  FOREIGN KEY (contrato_duplicado_id) REFERENCES mod_energia_contratos(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_desbloqueos_contrato ON mod_energia_desbloqueos(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_desbloqueos_estado ON mod_energia_desbloqueos(estado);

CREATE TABLE IF NOT EXISTS mod_energia_liquidaciones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  periodo TEXT NOT NULL UNIQUE,
  estado TEXT NOT NULL DEFAULT 'borrador',
  total_bruto NUMERIC NOT NULL DEFAULT 0,
  total_empresa NUMERIC NOT NULL DEFAULT 0,
  total_gerencias NUMERIC NOT NULL DEFAULT 0,
  total_directores NUMERIC NOT NULL DEFAULT 0,
  total_gerentes NUMERIC NOT NULL DEFAULT 0,
  total_venta_propia_gerente NUMERIC NOT NULL DEFAULT 0,
  total_equipo_gerente NUMERIC NOT NULL DEFAULT 0,
  total_comerciales NUMERIC NOT NULL DEFAULT 0,
  total_recuperaciones NUMERIC NOT NULL DEFAULT 0,
  integrity_review_notes TEXT DEFAULT NULL,
  integrity_reviewed_by INTEGER DEFAULT NULL,
  integrity_reviewed_at TEXT DEFAULT NULL,
  created_by INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liquidaciones_estado ON mod_energia_liquidaciones(estado);

CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  contrato_id INTEGER NOT NULL,
  gerencia_id INTEGER DEFAULT NULL,
  director_user_id INTEGER DEFAULT NULL,
  manager_user_id INTEGER DEFAULT NULL,
  owner_user_id INTEGER DEFAULT NULL,
  tipo_linea TEXT NOT NULL DEFAULT 'comision',
  motivo_ajuste TEXT DEFAULT NULL,
  recovery_status TEXT DEFAULT NULL,
  recovery_notes TEXT DEFAULT NULL,
  recovery_resolved_at TEXT DEFAULT NULL,
  ingreso_bruto NUMERIC NOT NULL DEFAULT 0,
  pct_empresa NUMERIC NOT NULL DEFAULT 40.00,
  pct_gerencia NUMERIC NOT NULL DEFAULT 20.00,
  pct_comercial NUMERIC NOT NULL DEFAULT 40.00,
  importe_empresa NUMERIC NOT NULL DEFAULT 0,
  importe_gerencia NUMERIC NOT NULL DEFAULT 0,
  importe_director NUMERIC NOT NULL DEFAULT 0,
  importe_gerente NUMERIC NOT NULL DEFAULT 0,
  gerente_scope TEXT NOT NULL DEFAULT 'sin_gerente',
  importe_gerente_venta_propia NUMERIC NOT NULL DEFAULT 0,
  importe_gerente_equipo NUMERIC NOT NULL DEFAULT 0,
  importe_comercial NUMERIC NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_items_liquidacion ON mod_energia_liquidacion_items(liquidacion_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_items_contrato ON mod_energia_liquidacion_items(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_items_tipo ON mod_energia_liquidacion_items(tipo_linea);

CREATE TABLE IF NOT EXISTS mod_energia_comisiones_historicas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contrato_id INTEGER NOT NULL,
  legacy_comision_id INTEGER DEFAULT NULL UNIQUE,
  legacy_periodo_id INTEGER DEFAULT NULL,
  beneficiario_tipo TEXT NOT NULL,
  beneficiario_legacy_id INTEGER DEFAULT NULL,
  beneficiario_label TEXT DEFAULT NULL,
  importe_comision NUMERIC NOT NULL DEFAULT 0,
  es_pagado INTEGER NOT NULL DEFAULT 0,
  regla_legacy_id INTEGER DEFAULT NULL,
  calculo_detalle_json TEXT DEFAULT NULL,
  legacy_created_at TEXT DEFAULT NULL,
  imported_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contrato_id) REFERENCES mod_energia_contratos(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_hist_contrato ON mod_energia_comisiones_historicas(contrato_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_hist_periodo ON mod_energia_comisiones_historicas(legacy_periodo_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_hist_pagada ON mod_energia_comisiones_historicas(es_pagado);

CREATE TABLE IF NOT EXISTS mod_energia_comisiones_config (
  id INTEGER PRIMARY KEY AUTOINCREMENT, comercializadora_id INTEGER NOT NULL, tarifa_id INTEGER DEFAULT NULL,
  importe_bruto_iberlux NUMERIC NOT NULL DEFAULT 0, notas TEXT DEFAULT NULL, activa INTEGER NOT NULL DEFAULT 1,
  legacy_iberlux_id INTEGER DEFAULT NULL UNIQUE, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE,
  FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_mod_energia_com_config_carrier_tariff ON mod_energia_comisiones_config(comercializadora_id, tarifa_id);
CREATE TABLE IF NOT EXISTS mod_energia_comisiones_objetivos (
  id INTEGER PRIMARY KEY AUTOINCREMENT, contratos_desde INTEGER NOT NULL, contratos_hasta INTEGER DEFAULT NULL,
  gerencia_id INTEGER DEFAULT NULL,
  importe_garantizado NUMERIC NOT NULL DEFAULT 0, comision_por_contrato NUMERIC NOT NULL DEFAULT 0, bonus_mant NUMERIC DEFAULT NULL,
  descripcion TEXT DEFAULT NULL, activo INTEGER NOT NULL DEFAULT 1, legacy_iberlux_id INTEGER DEFAULT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_obj_gerencia ON mod_energia_comisiones_objetivos(gerencia_id);
CREATE TABLE IF NOT EXISTS mod_energia_comisiones_reglas (
  id INTEGER PRIMARY KEY AUTOINCREMENT, comercializadora_id INTEGER DEFAULT NULL, tarifa_id INTEGER DEFAULT NULL,
  beneficiario_tipo TEXT NOT NULL, beneficiario_user_id INTEGER DEFAULT NULL, beneficiario_gerencia_id INTEGER DEFAULT NULL,
  beneficiario_legacy_id INTEGER DEFAULT NULL, tipo_calculo TEXT NOT NULL DEFAULT 'fijo', valor NUMERIC NOT NULL DEFAULT 0,
  valor_mant NUMERIC DEFAULT NULL, activo INTEGER NOT NULL DEFAULT 1, legacy_iberlux_id INTEGER DEFAULT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE SET NULL,
  FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL,
  FOREIGN KEY (beneficiario_gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_revisiones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  notes TEXT NOT NULL,
  preflight_snapshot_json TEXT DEFAULT NULL,
  summary_snapshot_json TEXT DEFAULT NULL,
  actor_user_id INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_reviews_liquidacion ON mod_energia_liquidacion_revisiones(liquidacion_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_reviews_fecha ON mod_energia_liquidacion_revisiones(created_at);

CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_issue_resolutions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  issue_code TEXT NOT NULL,
  issue_scope TEXT NOT NULL DEFAULT 'warning',
  issue_label TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'pendiente',
  notes TEXT DEFAULT NULL,
  resolved_by INTEGER DEFAULT NULL,
  resolved_at TEXT DEFAULT NULL,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_energia_liq_issue_resolution ON mod_energia_liquidacion_issue_resolutions(liquidacion_id, issue_code);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_issue_resolution_scope ON mod_energia_liquidacion_issue_resolutions(issue_scope);

CREATE TABLE IF NOT EXISTS mod_energia_liquidacion_ejecuciones (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  liquidacion_id INTEGER NOT NULL,
  action_code TEXT NOT NULL DEFAULT 'close_liquidacion',
  result_status TEXT NOT NULL DEFAULT 'ok',
  actor_user_id INTEGER DEFAULT NULL,
  logic_version TEXT NOT NULL DEFAULT 'energia-liquidaciones-v2-preflight-20260703',
  preflight_ok INTEGER NOT NULL DEFAULT 1,
  preflight_snapshot_json TEXT DEFAULT NULL,
  summary_snapshot_json TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (liquidacion_id) REFERENCES mod_energia_liquidaciones(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_exec_liquidacion ON mod_energia_liquidacion_ejecuciones(liquidacion_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_exec_action_fecha ON mod_energia_liquidacion_ejecuciones(action_code, created_at);

CREATE TABLE IF NOT EXISTS mod_energia_estados (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  clave TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  color TEXT DEFAULT NULL,
  orden INTEGER NOT NULL DEFAULT 100,
  activo INTEGER NOT NULL DEFAULT 1,
  transition_kind TEXT NOT NULL DEFAULT 'normal',
  requires_motive INTEGER NOT NULL DEFAULT 0,
  requires_operational_date INTEGER NOT NULL DEFAULT 0,
  operational_date_field TEXT DEFAULT NULL,
  marks_urgent INTEGER NOT NULL DEFAULT 0,
  allowed_when_paid INTEGER NOT NULL DEFAULT 0,
  automation_event TEXT DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_estados_orden ON mod_energia_estados(orden);
CREATE INDEX IF NOT EXISTS idx_mod_energia_estados_activo ON mod_energia_estados(activo);

INSERT OR IGNORE INTO mod_energia_estados (clave, nombre, color, orden, activo) VALUES
('borrador','Borrador',NULL,10,1),
('pendiente','Pendiente',NULL,20,1),
('pendiente_comprobacion','Pendiente comprobación','#f59e0b',25,1),
('validacion','Validación',NULL,30,1),
('scoring','Scoring','#a855f7',35,1),
('activo','Activo',NULL,40,1),
('incidencia','Incidencia','#ef4444',45,1),
('rechazado','Rechazado',NULL,50,1),
('en_tramite','En trámite','#f59e0b',55,1),
('cancelado','Cancelado',NULL,60,1),
('pendiente_documentacion','Pendiente documentación','#0ea5e9',65,1),
('vencido','Vencido','#dc2626',68,1),
('baja_anticipada','Baja anticipada','#f97316',75,1),
('no_firmado','No firmado','#64748b',32,1),
('pendiente_firma','Pendiente de firma','#38bdf8',33,1),
('contratado','Contratado','#22c55e',38,1),
('contratado_cae','Contratado CAE','#14b8a6',39,1),
('puente','Puente','#94a3b8',42,1),
('pendiente_preevaluacion','Pendiente de preevaluación','#f59e0b',43,1),
('viable','Viable','#10b981',44,1),
('no_viable','No viable','#ef4444',48,1),
('cortado','Cortado','#dc2626',70,1),
('titular_incorrecto','Titular incorrecto','#f43f5e',71,1),
('pendiente_verificacion','Pendiente de verificación','#0ea5e9',72,1),
('pendiente_sms','Pendiente SMS','#8b5cf6',73,1);

UPDATE mod_energia_estados SET requires_operational_date = 1, operational_date_field = 'fecha_activacion', automation_event = 'contract.activated' WHERE clave = 'activo';
UPDATE mod_energia_estados SET requires_operational_date = 1, operational_date_field = 'fecha_cancelacion', automation_event = 'contract.dropped' WHERE clave IN ('cancelado', 'baja_anticipada', 'cortado');
UPDATE mod_energia_estados SET transition_kind = 'incident', requires_motive = 1 WHERE clave IN ('incidencia', 'rechazado', 'no_viable', 'cortado', 'titular_incorrecto');
UPDATE mod_energia_estados SET marks_urgent = 1 WHERE clave IN ('incidencia', 'baja_anticipada', 'cancelado', 'rechazado', 'titular_incorrecto', 'scoring', 'cortado', 'no_viable');
UPDATE mod_energia_estados SET allowed_when_paid = 1 WHERE clave = 'baja_anticipada';
UPDATE mod_energia_estados SET automation_event = 'contract.dropped' WHERE clave IN ('rechazado', 'no_viable');
UPDATE mod_energia_estados SET automation_event = 'contract.expired' WHERE clave = 'vencido';
