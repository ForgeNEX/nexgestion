CREATE TABLE IF NOT EXISTS mod_gt_vehicles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    plate TEXT NOT NULL,
    vin TEXT,
    brand TEXT,
    model TEXT,
    model_year INTEGER,
    color TEXT,
    mileage INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (plate),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_gt_work_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    vehicle_id INTEGER NOT NULL,
    public_code TEXT NOT NULL,
    security_lastname TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'recibido',
    order_type TEXT NOT NULL DEFAULT 'reparacion',
    priority TEXT NOT NULL DEFAULT 'media',
    breakdown_reason TEXT,
    general_notes TEXT,
    assigned_user_id INTEGER,
    promised_delivery_at DATETIME,
    intake_fuel_level TEXT,
    intake_key_count INTEGER,
    intake_warning_lights TEXT,
    intake_visible_damage TEXT,
    intake_accessories TEXT,
    intake_checklist_json TEXT,
    intake_signature_data TEXT,
    payment_status TEXT NOT NULL DEFAULT 'pending',
    payment_method TEXT,
    payment_due_at DATETIME,
    paid_at DATETIME,
    paid_amount DECIMAL(10,2),
    payment_notes TEXT,
    opened_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME,
    created_by_user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (public_code),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_gt_work_order_findings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    component_key TEXT NOT NULL,
    severity TEXT NOT NULL DEFAULT 'medium',
    status TEXT NOT NULL DEFAULT 'open',
    title TEXT NOT NULL,
    description TEXT,
    created_by_user_id INTEGER,
    resolved_by_user_id INTEGER,
    resolved_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_findings_order_component
    ON mod_gt_work_order_findings(work_order_id, component_key);
CREATE INDEX IF NOT EXISTS idx_mod_gt_findings_order_status
    ON mod_gt_work_order_findings(work_order_id, status);
CREATE TABLE IF NOT EXISTS mod_gt_work_order_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    event_type TEXT NOT NULL DEFAULT 'note',
    title TEXT NOT NULL,
    description TEXT,
    is_public INTEGER NOT NULL DEFAULT 0,
    event_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_work_orders_priority ON mod_gt_work_orders(priority);

CREATE TABLE IF NOT EXISTS mod_gt_parts_used (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    part_name TEXT NOT NULL,
    erp_product_id INTEGER NULL,
    erp_product_sku TEXT NULL,
    erp_supplier_id INTEGER NULL,
    erp_purchase_order_id INTEGER NULL,
    erp_purchase_order_line_id INTEGER NULL,
    cat_pieza_id INTEGER NULL,
    alm_pieza_id INTEGER NULL,
    alm_descontado NUMERIC NOT NULL DEFAULT 0,
    alm_origen TEXT NULL,
    quantity REAL NOT NULL DEFAULT 1.00,
    unit_cost REAL NOT NULL DEFAULT 0.00,
    unit_price REAL NOT NULL DEFAULT 0.00,
    supplier_id INTEGER,
    supplier_name TEXT,
    supplier_reference TEXT,
    supply_status TEXT NOT NULL DEFAULT 'stock',
    expected_at DATETIME,
    ordered_at DATETIME,
    received_at DATETIME,
    installed_at DATETIME,
    supply_notes TEXT,
    is_public INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gt_suppliers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT,
    phone TEXT,
    contact_name TEXT,
    notes TEXT,
    cif TEXT NULL,
    direccion TEXT NULL,
    cp TEXT NULL,
    ciudad TEXT NULL,
    provincia TEXT NULL,
    web TEXT NULL,
    condiciones_pago TEXT NULL,
    plazo_entrega_dias INTEGER NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_suppliers_active ON mod_gt_suppliers(is_active);
CREATE INDEX IF NOT EXISTS idx_mod_gt_suppliers_name ON mod_gt_suppliers(name);

CREATE TABLE IF NOT EXISTS mod_gt_supplier_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    supplier_id INTEGER NULL,
    supplier_name TEXT NOT NULL,
    public_code TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    total_cost REAL NOT NULL DEFAULT 0.00,
    created_by_user_id INTEGER NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    received_at DATETIME NULL,
    origen TEXT NOT NULL DEFAULT 'ot',
    expected_at TEXT NULL,
    cancelled_at TEXT NULL,
    factura_numero TEXT NULL,
    factura_fecha TEXT NULL,
    factura_importe NUMERIC NULL,
    factura_notas TEXT NULL,
    email_enviado_at TEXT NULL,
    updated_at TEXT NULL,
    UNIQUE (public_code)
);

CREATE TABLE IF NOT EXISTS mod_gt_supplier_order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    supplier_order_id INTEGER NOT NULL,
    work_order_id INTEGER NOT NULL,
    part_id INTEGER NOT NULL,
    part_name TEXT NOT NULL,
    quantity REAL NOT NULL DEFAULT 1.00,
    unit_cost REAL NOT NULL DEFAULT 0.00,
    supplier_reference TEXT NULL,
    expected_at DATETIME NULL,
    supply_status TEXT NOT NULL DEFAULT 'to_order',
    line_total REAL NOT NULL DEFAULT 0.00,
    cat_pieza_id INTEGER NULL,
    cantidad_recibida NUMERIC NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_order_id) REFERENCES mod_gt_supplier_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_supplier_orders_supplier ON mod_gt_supplier_orders(supplier_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_supplier_order_items_order ON mod_gt_supplier_order_items(supplier_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_supplier_order_items_part ON mod_gt_supplier_order_items(part_id);

CREATE TABLE IF NOT EXISTS mod_gt_labor_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    concept TEXT NOT NULL,
    minutes INTEGER NOT NULL DEFAULT 0,
    hourly_rate REAL NOT NULL DEFAULT 0.00,
    is_public INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gt_estimates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL UNIQUE,
    crm_budget_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    notes TEXT,
    total_parts REAL NOT NULL DEFAULT 0.00,
    total_labor REAL NOT NULL DEFAULT 0.00,
    total_tax REAL NOT NULL DEFAULT 0.00,
    total_amount REAL NOT NULL DEFAULT 0.00,
    approved_at DATETIME,
    approved_by_client_id INTEGER,
    approval_note TEXT,
    approval_ip TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_gt_work_order_media (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    media_id INTEGER NOT NULL,
    uploaded_by_user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (work_order_id, media_id),
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS mod_gt_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    settings_json TEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_vehicles_client ON mod_gt_vehicles(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_work_orders_client ON mod_gt_work_orders(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_work_orders_vehicle ON mod_gt_work_orders(vehicle_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_work_orders_status ON mod_gt_work_orders(status);
CREATE INDEX IF NOT EXISTS idx_mod_gt_events_order ON mod_gt_work_order_events(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_events_public ON mod_gt_work_order_events(is_public);
CREATE INDEX IF NOT EXISTS idx_mod_gt_parts_order ON mod_gt_parts_used(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_labor_order ON mod_gt_labor_entries(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_order_media_order ON mod_gt_work_order_media(work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_order_media_media ON mod_gt_work_order_media(media_id);

-- ===== Lista de espera de vehículos (integrada desde lista_espera_vehiculos 1.0.0) =====
-- Lista de espera de vehículos · esquema SQLite (equivalente al de MySQL).
-- Las dos variantes se mantienen a la vez; el core elige por driver.

CREATE TABLE IF NOT EXISTS gtlev_entradas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    cli_nombre TEXT NOT NULL,
    cli_apellidos TEXT NULL,
    cli_telefono TEXT NOT NULL,
    cli_email TEXT NULL,
    cli_nif TEXT NULL,
    cli_direccion TEXT NULL,
    cli_tel_norm TEXT NULL,
    cli_email_norm TEXT NULL,
    cliente_id INTEGER NULL,
    cliente_creado_at TEXT NULL,

    veh_tipo TEXT NOT NULL DEFAULT 'coche',
    veh_matricula TEXT NULL,
    veh_marca TEXT NULL,
    veh_modelo TEXT NULL,
    veh_anio INTEGER NULL,
    veh_vin TEXT NULL,
    veh_color TEXT NULL,
    veh_km INTEGER NULL,

    motivo TEXT NOT NULL,
    notas TEXT NULL,

    plazo_fecha TEXT NULL,
    prioridad TEXT NOT NULL DEFAULT 'neutra',

    estado TEXT NOT NULL DEFAULT 'nuevo',
    origen TEXT NOT NULL DEFAULT 'mostrador',
    asignado_user_id INTEGER NULL,
    cita_fecha TEXT NULL,
    presupuesto_estimado REAL NULL,

    taller_enviado_at TEXT NULL,
    estado_previo TEXT NULL,
    recepcion_ping_at TEXT NULL,
    orden_id INTEGER NULL,

    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);

CREATE INDEX IF NOT EXISTS gtlev_entradas_estado ON gtlev_entradas (estado, prioridad);
CREATE INDEX IF NOT EXISTS gtlev_entradas_plazo ON gtlev_entradas (plazo_fecha);
CREATE INDEX IF NOT EXISTS gtlev_entradas_cliente ON gtlev_entradas (cliente_id);
CREATE INDEX IF NOT EXISTS gtlev_entradas_tel ON gtlev_entradas (cli_tel_norm);
CREATE INDEX IF NOT EXISTS gtlev_entradas_activas ON gtlev_entradas (deleted_at, created_at);

CREATE TABLE IF NOT EXISTS gtlev_adjuntos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entrada_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    mime TEXT NULL,
    tamano INTEGER NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS gtlev_adjuntos_entrada ON gtlev_adjuntos (entrada_id);

CREATE TABLE IF NOT EXISTS gtlev_ajustes (
    clave TEXT NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ===== gtot:inicio · Orden de trabajo y flujo operativo (tablas mod_gt_ot_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_ot_fases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL,
    label TEXT NOT NULL,
    hint TEXT NULL,
    icon TEXT NULL,
    estado_taller TEXT NOT NULL DEFAULT 'recibido',
    req_autorizacion INTEGER NOT NULL DEFAULT 0,
    req_terminado INTEGER NOT NULL DEFAULT 0,
    req_factura INTEGER NOT NULL DEFAULT 0,
    orden INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NULL,
    updated_at TEXT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_ot_fases_slug ON mod_gt_ot_fases (slug);

CREATE TABLE IF NOT EXISTS mod_gt_ot_ordenes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    fase TEXT NOT NULL,
    fase_desde TEXT NULL,
    estado_sync TEXT NULL,
    pausada INTEGER NOT NULL DEFAULT 0,
    pausa_causa TEXT NULL,
    pausa_nota TEXT NULL,
    pausa_desde TEXT NULL,
    ubicacion TEXT NULL,
    km_entrada INTEGER NULL,
    sintomas TEXT NULL,
    trabajos_solicitados TEXT NULL,
    preautorizado INTEGER NOT NULL DEFAULT 0,
    preautorizado_nota TEXT NULL,
    diag_codigos TEXT NULL,
    diag_parametros TEXT NULL,
    diag_pruebas TEXT NULL,
    diag_mediciones TEXT NULL,
    diag_hipotesis TEXT NULL,
    diag_causa TEXT NULL,
    iva_pct REAL NOT NULL DEFAULT 21.00,
    control_notas TEXT NULL,
    cierre_factura_num TEXT NULL,
    cierre_factura_fecha TEXT NULL,
    cierre_sin_factura_motivo TEXT NULL,
    cierre_garantia TEXT NULL,
    cierre_recomendaciones TEXT NULL,
    cierre_proxima_fecha TEXT NULL,
    cierre_proxima_km INTEGER NULL,
    cierre_entregado_a TEXT NULL,
    cierre_entregado_at TEXT NULL,
    firma_cliente TEXT NULL,
    firma_taller TEXT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_ot_ordenes_order ON mod_gt_ot_ordenes (work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_ordenes_fase ON mod_gt_ot_ordenes (fase);

CREATE TABLE IF NOT EXISTS mod_gt_ot_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    tipo TEXT NOT NULL,
    fase_origen TEXT NULL,
    fase_destino TEXT NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_historial_order ON mod_gt_ot_historial (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_tareas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    operacion TEXT NOT NULL,
    responsable_user_id INTEGER NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    minutos_previstos INTEGER NULL,
    minutos_reales INTEGER NULL,
    iniciada_at TEXT NULL,
    observaciones TEXT NULL,
    labor_entry_id INTEGER NULL,
    orden INTEGER NOT NULL DEFAULT 0,
    created_by_user_id INTEGER NULL,
    completed_at TEXT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_tareas_order ON mod_gt_ot_tareas (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_autorizaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    resultado TEXT NOT NULL,
    canal TEXT NOT NULL,
    importe REAL NULL,
    alcance TEXT NULL,
    fecha TEXT NOT NULL,
    user_id INTEGER NULL,
    documento_id INTEGER NULL,
    notas TEXT NULL,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_autorizaciones_order ON mod_gt_ot_autorizaciones (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_presupuesto_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'externo',
    concepto TEXT NOT NULL,
    proveedor TEXT NULL,
    importe REAL NOT NULL DEFAULT 0.00,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_presu_lineas_order ON mod_gt_ot_presupuesto_lineas (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_presupuesto_versiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    version INTEGER NOT NULL,
    total REAL NOT NULL DEFAULT 0.00,
    snapshot_json TEXT NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_presu_versiones_order ON mod_gt_ot_presupuesto_versiones (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_materiales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    part_id INTEGER NOT NULL,
    work_order_id INTEGER NOT NULL,
    estado TEXT NOT NULL DEFAULT 'prevista',
    numero_pedido TEXT NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    updated_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_ot_materiales_part ON mod_gt_ot_materiales (part_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_materiales_order ON mod_gt_ot_materiales (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_comunicaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    canal TEXT NOT NULL,
    direccion TEXT NOT NULL DEFAULT 'saliente',
    asunto TEXT NULL,
    resumen TEXT NOT NULL,
    es_acuerdo INTEGER NOT NULL DEFAULT 0,
    contacto TEXT NULL,
    fecha TEXT NOT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_comunicaciones_order ON mod_gt_ot_comunicaciones (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_checklist (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    clave TEXT NOT NULL,
    etiqueta TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    nota TEXT NULL,
    orden INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER NULL,
    updated_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_checklist_order ON mod_gt_ot_checklist (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    area TEXT NOT NULL DEFAULT 'general',
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    mime TEXT NULL,
    tamano INTEGER NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_ot_documentos_order ON mod_gt_ot_documentos (work_order_id);

CREATE TABLE IF NOT EXISTS mod_gt_ot_ajustes (
    clave TEXT NOT NULL,
    valor TEXT NULL,
    updated_at TEXT NULL,
    PRIMARY KEY (clave)
);
-- ===== gtot:fin =====

-- ===== gtv:inicio · Ficha del vehículo e historial (tablas mod_gt_veh_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_veh_ficha (
    vehicle_id INTEGER NOT NULL PRIMARY KEY,
    tipo TEXT NOT NULL DEFAULT 'turismo',
    sin_matricula INTEGER NOT NULL DEFAULT 0,
    version TEXT NULL,
    uso TEXT NULL,
    flota TEXT NULL,
    combustible TEXT NULL,
    cilindrada_cc INTEGER NULL,
    potencia_kw REAL NULL,
    potencia_cv INTEGER NULL,
    cambio TEXT NULL,
    traccion TEXT NULL,
    codigo_motor TEXT NULL,
    fecha_matriculacion TEXT NULL,
    itv_caducidad TEXT NULL,
    distintivo TEXT NULL,
    seguro_compania TEXT NULL,
    seguro_poliza TEXT NULL,
    seguro_vencimiento TEXT NULL,
    aceite_tipo TEXT NULL,
    aceite_capacidad REAL NULL,
    capacidades TEXT NULL,
    neumatico_del TEXT NULL,
    neumatico_tras TEXT NULL,
    presiones TEXT NULL,
    correa_km INTEGER NULL,
    proximo_mant_fecha TEXT NULL,
    proximo_mant_km INTEGER NULL,
    bici_talla TEXT NULL,
    bici_rueda TEXT NULL,
    bici_grupo TEXT NULL,
    bici_frenos TEXT NULL,
    bici_suspension TEXT NULL,
    bateria_wh INTEGER NULL,
    bateria_voltaje REAL NULL,
    bateria_serie TEXT NULL,
    motor_asistencia TEXT NULL,
    notas_tecnicas TEXT NULL,
    municipio TEXT NULL,
    sermi_tipo TEXT NULL,
    sermi_version TEXT NULL,
    sermi_variante TEXT NULL,
    equipo_auxiliar INTEGER NULL,
    en_venta INTEGER NULL,
    ubicacion TEXT NULL,
    vendido INTEGER NULL,
    numero_motor TEXT NULL,
    neumatico_marca TEXT NULL,
    rev_aceite_fecha TEXT NULL,
    rev_filtros_fecha TEXT NULL,
    rev_correa_fecha TEXT NULL,
    rev_liqfrenos_fecha TEXT NULL,
    rev_aa_fecha TEXT NULL,
    rev_tacografo_fecha TEXT NULL,
    rev_ttee_fecha TEXT NULL,
    rev_gas_fecha TEXT NULL,
    rev_refrigerante_fecha TEXT NULL,
    km_aceite_fecha TEXT NULL,
    km_aceite_ult INTEGER NULL,
    km_aceite_prox INTEGER NULL,
    km_neumaticos_fecha TEXT NULL,
    km_neumaticos_ult INTEGER NULL,
    km_neumaticos_prox INTEGER NULL,
    km_discos_fecha TEXT NULL,
    km_discos_ult INTEGER NULL,
    km_discos_prox INTEGER NULL,
    km_liqfrenos_fecha TEXT NULL,
    km_liqfrenos_ult INTEGER NULL,
    km_liqfrenos_prox INTEGER NULL,
    km_filtros_fecha TEXT NULL,
    km_filtros_ult INTEGER NULL,
    km_filtros_prox INTEGER NULL,
    km_pastillas_fecha TEXT NULL,
    km_pastillas_ult INTEGER NULL,
    km_pastillas_prox INTEGER NULL,
    km_aa_fecha TEXT NULL,
    km_aa_ult INTEGER NULL,
    km_aa_prox INTEGER NULL,
    km_mant_fecha TEXT NULL,
    km_mant_ult INTEGER NULL,
    km_correa_fecha TEXT NULL,
    km_correa_prox INTEGER NULL,
    carrocero TEXT NULL,
    numero_fabricacion TEXT NULL,
    ref_pintura TEXT NULL,
    filtro_aceite TEXT NULL,
    filtro_aire TEXT NULL,
    filtro_polen TEXT NULL,
    filtro_combustible TEXT NULL,
    radio TEXT NULL,
    llave TEXT NULL,
    inmovilizador TEXT NULL,
    vehiculo_sustitucion INTEGER NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    updated_by INTEGER NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mod_gt_veh_propietarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NOT NULL,
    client_id INTEGER NULL,
    desde TEXT NULL,
    hasta TEXT NULL,
    motivo TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_propietarios_vehicle ON mod_gt_veh_propietarios (vehicle_id);

CREATE TABLE IF NOT EXISTS mod_gt_veh_conductores (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    telefono TEXT NULL,
    documento TEXT NULL,
    notas TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_conductores_vehicle ON mod_gt_veh_conductores (vehicle_id);

CREATE TABLE IF NOT EXISTS mod_gt_veh_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    mime TEXT NULL,
    tamano INTEGER NULL,
    caduca TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_documentos_vehicle ON mod_gt_veh_documentos (vehicle_id);

CREATE TABLE IF NOT EXISTS mod_gt_veh_km (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NOT NULL,
    work_order_id INTEGER NULL,
    km INTEGER NOT NULL,
    fecha TEXT NOT NULL,
    origen TEXT NOT NULL DEFAULT 'manual',
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_km_vehicle ON mod_gt_veh_km (vehicle_id);

CREATE TABLE IF NOT EXISTS mod_gt_veh_historial (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NOT NULL,
    accion TEXT NOT NULL,
    resumen TEXT NULL,
    cambios_json TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_historial_vehicle ON mod_gt_veh_historial (vehicle_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_km_order ON mod_gt_veh_km (work_order_id);
CREATE TABLE IF NOT EXISTS mod_gt_veh_recomendaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    vehicle_id INTEGER NOT NULL,
    work_order_id INTEGER NULL,
    descripcion TEXT NOT NULL,
    detalle TEXT NULL,
    urgencia TEXT NOT NULL DEFAULT 'media',
    plazo_fecha TEXT NULL,
    plazo_km INTEGER NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    orden_creada_id INTEGER NULL,
    nota_estado TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_reco_vehicle ON mod_gt_veh_recomendaciones (vehicle_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_veh_reco_estado ON mod_gt_veh_recomendaciones (estado);

CREATE TABLE IF NOT EXISTS mod_gt_trabajos_tipo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    descripcion TEXT NULL,
    tipo_vehiculo TEXT NULL,
    mano_obra_json TEXT NULL,
    piezas_json TEXT NULL,
    usos INTEGER NOT NULL DEFAULT 0,
    activo INTEGER NOT NULL DEFAULT 1,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_trabajos_activo ON mod_gt_trabajos_tipo (activo);
-- ===== gtv:fin =====

-- ===== gtf:inicio · Numeración de órdenes y preparación de factura (mod_gt_num_*, mod_gt_fact_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_num_ordenes (
    work_order_id INTEGER NOT NULL PRIMARY KEY,
    numero TEXT NOT NULL,
    anio INTEGER NOT NULL,
    secuencia INTEGER NOT NULL,
    created_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_num_numero ON mod_gt_num_ordenes (numero);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_num_anio_sec ON mod_gt_num_ordenes (anio, secuencia);

CREATE TABLE IF NOT EXISTS mod_gt_fact_ajustes (
    clave TEXT NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NULL
);

CREATE TABLE IF NOT EXISTS mod_gt_fact_ordenes (
    work_order_id INTEGER NOT NULL PRIMARY KEY,
    estado TEXT NOT NULL DEFAULT 'pendiente',
    descripcion TEXT NULL,
    descripcion_user_id INTEGER NULL,
    descripcion_at TEXT NULL,
    crm_budget_id INTEGER NULL,
    preparada_at TEXT NULL,
    preparada_user_id INTEGER NULL,
    factura_num TEXT NULL,
    factura_fecha TEXT NULL,
    factura_user_id INTEGER NULL,
    sin_factura_motivo TEXT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_fact_estado ON mod_gt_fact_ordenes (estado);
-- ===== gtf:fin =====

-- Permisos por rol del taller (interruptor y grupos con acceso total)
CREATE TABLE IF NOT EXISTS mod_gt_perm_ajustes (
    clave TEXT NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NULL
);

-- ===== gtinv:inicio · Catálogo de piezas, almacén y compras (tablas mod_gt_cat_*, mod_gt_alm_*, mod_gt_cmp_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_cat_piezas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    referencia TEXT NOT NULL,
    nombre TEXT NOT NULL,
    marca TEXT NULL,
    familia TEXT NULL,
    codigo_barras TEXT NULL,
    ref_proveedor TEXT NULL,
    proveedor_id INTEGER NULL,
    unidad TEXT NOT NULL DEFAULT 'ud',
    decimales INTEGER NOT NULL DEFAULT 0,
    es_servicio INTEGER NOT NULL DEFAULT 0,
    coste NUMERIC NOT NULL DEFAULT 0,
    margen NUMERIC NULL,
    pvp NUMERIC NOT NULL DEFAULT 0,
    iva NUMERIC NOT NULL DEFAULT 21,
    compatibilidad TEXT NULL,
    tipos_vehiculo TEXT NULL,
    ubicacion TEXT NULL,
    stock_actual NUMERIC NOT NULL DEFAULT 0,
    stock_minimo NUMERIC NOT NULL DEFAULT 0,
    stock_maximo NUMERIC NOT NULL DEFAULT 0,
    coste_medio NUMERIC NOT NULL DEFAULT 0,
    ultimo_coste NUMERIC NULL,
    notas TEXT NULL,
    activo INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    UNIQUE (referencia)
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_cat_piezas_nombre ON mod_gt_cat_piezas (nombre);
CREATE INDEX IF NOT EXISTS idx_mod_gt_cat_piezas_familia ON mod_gt_cat_piezas (familia);
CREATE INDEX IF NOT EXISTS idx_mod_gt_cat_piezas_barras ON mod_gt_cat_piezas (codigo_barras);
CREATE TABLE IF NOT EXISTS mod_gt_cat_precios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pieza_id INTEGER NOT NULL,
    supplier_id INTEGER NOT NULL,
    ref_proveedor TEXT NULL,
    coste NUMERIC NOT NULL DEFAULT 0,
    plazo_dias INTEGER NULL,
    notas TEXT NULL,
    updated_at TEXT NULL,
    UNIQUE (pieza_id, supplier_id)
);
CREATE TABLE IF NOT EXISTS mod_gt_alm_movimientos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pieza_id INTEGER NOT NULL,
    tipo TEXT NOT NULL,
    cantidad NUMERIC NOT NULL,
    coste_unitario NUMERIC NULL,
    stock_resultante NUMERIC NOT NULL DEFAULT 0,
    work_order_id INTEGER NULL,
    part_id INTEGER NULL,
    pedido_id INTEGER NULL,
    recepcion_id INTEGER NULL,
    recuento_id INTEGER NULL,
    devolucion_id INTEGER NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_alm_mov_pieza ON mod_gt_alm_movimientos (pieza_id, id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_alm_mov_fecha ON mod_gt_alm_movimientos (created_at);
CREATE TABLE IF NOT EXISTS mod_gt_alm_recuentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'abierto',
    familia TEXT NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    cerrado_at TEXT NULL,
    cerrado_by INTEGER NULL
);
CREATE TABLE IF NOT EXISTS mod_gt_alm_recuento_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    recuento_id INTEGER NOT NULL,
    pieza_id INTEGER NOT NULL,
    teorico NUMERIC NOT NULL DEFAULT 0,
    contado NUMERIC NULL,
    UNIQUE (recuento_id, pieza_id)
);
CREATE TABLE IF NOT EXISTS mod_gt_cmp_recepciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id INTEGER NOT NULL,
    albaran TEXT NULL,
    fecha TEXT NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_cmp_rec_pedido ON mod_gt_cmp_recepciones (pedido_id);
CREATE TABLE IF NOT EXISTS mod_gt_cmp_recepcion_lineas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    recepcion_id INTEGER NOT NULL,
    item_id INTEGER NOT NULL,
    cantidad NUMERIC NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS mod_gt_cmp_devoluciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    codigo TEXT NOT NULL,
    supplier_id INTEGER NOT NULL,
    pedido_id INTEGER NULL,
    pieza_id INTEGER NULL,
    descripcion TEXT NOT NULL,
    cantidad NUMERIC NOT NULL DEFAULT 1,
    motivo TEXT NOT NULL DEFAULT 'garantia',
    estado TEXT NOT NULL DEFAULT 'pendiente',
    descontado NUMERIC NOT NULL DEFAULT 0,
    importe_abono NUMERIC NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL,
    enviada_at TEXT NULL,
    resuelta_at TEXT NULL
);
CREATE TABLE IF NOT EXISTS mod_gt_cmp_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    pedido_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'factura',
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    mime TEXT NULL,
    tamano INTEGER NOT NULL DEFAULT 0,
    user_id INTEGER NULL,
    created_at TEXT NULL
);
-- ===== gtinv:fin =====

-- ===== gtcob:inicio · Cobros de la orden (mod_gt_cobros) =====
CREATE TABLE IF NOT EXISTS mod_gt_cobros (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'pago',
    importe NUMERIC NOT NULL DEFAULT 0,
    metodo TEXT NULL,
    fecha TEXT NULL,
    referencia TEXT NULL,
    nota TEXT NULL,
    user_id INTEGER NULL,
    created_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_cobros_orden ON mod_gt_cobros (work_order_id, fecha);
-- ===== gtcob:fin =====

-- ===== gtm:inicio · App móvil: etiqueta QR del vehículo, registro de movimientos y tiempos (mod_gt_etiquetas, mod_gt_movimientos, mod_gt_tiempos) =====
CREATE TABLE IF NOT EXISTS mod_gt_etiquetas (
    work_order_id INTEGER NOT NULL PRIMARY KEY,
    codigo TEXT NOT NULL,
    impresiones INTEGER NOT NULL DEFAULT 0,
    ultima_impresion TEXT NULL,
    created_at TEXT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_etiquetas_codigo ON mod_gt_etiquetas (codigo);
CREATE TABLE IF NOT EXISTS mod_gt_movimientos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    user_id INTEGER NULL,
    accion TEXT NOT NULL,
    titulo TEXT NOT NULL,
    detalle TEXT NULL,
    canal TEXT NOT NULL DEFAULT 'movil',
    fase TEXT NULL,
    created_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_movimientos_orden ON mod_gt_movimientos (work_order_id, created_at);
CREATE INDEX IF NOT EXISTS idx_mod_gt_movimientos_usuario ON mod_gt_movimientos (user_id, created_at);
CREATE TABLE IF NOT EXISTS mod_gt_tiempos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    work_order_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    tarea_id INTEGER NULL,
    concepto TEXT NULL,
    inicio TEXT NOT NULL,
    fin TEXT NULL,
    minutos INTEGER NULL,
    labor_entry_id INTEGER NULL,
    created_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_gt_tiempos_orden ON mod_gt_tiempos (work_order_id);
CREATE INDEX IF NOT EXISTS idx_mod_gt_tiempos_abierto ON mod_gt_tiempos (user_id, fin);
-- ===== gtm:fin =====


-- ===== gtsus:inicio · Sustitución coche: cesión de vehículo de sustitución (mod_gt_sust_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_sust_cesiones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    anio INTEGER NOT NULL,
    secuencia INTEGER NOT NULL,
    numero TEXT NOT NULL,
    client_id INTEGER NOT NULL,
    vehicle_id INTEGER NOT NULL,
    work_order_id INTEGER NULL,
    entrega_at TEXT NOT NULL,
    km_entrega INTEGER NULL,
    deposito_entrega TEXT NULL,
    neumaticos_entrega TEXT NULL,
    danos_entrega TEXT NULL,
    observaciones TEXT NULL,
    condiciones TEXT NULL,
    firma_cliente TEXT NULL,
    firma_cliente_at TEXT NULL,
    firma_taller TEXT NULL,
    devuelto INTEGER NOT NULL DEFAULT 0,
    devuelto_at TEXT NULL,
    km_devolucion INTEGER NULL,
    deposito_devolucion TEXT NULL,
    danos_devolucion TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    deleted_at TEXT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_gt_sust_numero ON mod_gt_sust_cesiones (anio, secuencia);
CREATE INDEX IF NOT EXISTS idx_mod_gt_sust_vehicle ON mod_gt_sust_cesiones (vehicle_id, devuelto);
CREATE INDEX IF NOT EXISTS idx_mod_gt_sust_client ON mod_gt_sust_cesiones (client_id);

CREATE TABLE IF NOT EXISTS mod_gt_sust_ajustes (
    clave TEXT NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NULL
);
-- ===== gtsus:fin =====
