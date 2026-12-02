CREATE TABLE IF NOT EXISTS mod_gt_vehicles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    plate VARCHAR(20) NOT NULL,
    vin VARCHAR(40) NULL,
    brand VARCHAR(80) NULL,
    model VARCHAR(120) NULL,
    model_year SMALLINT NULL,
    color VARCHAR(40) NULL,
    mileage INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_gt_plate (plate),
    KEY idx_mod_gt_vehicles_client (client_id),
    CONSTRAINT fk_mod_gt_vehicles_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_work_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    vehicle_id INT UNSIGNED NOT NULL,
    public_code VARCHAR(32) NOT NULL,
    security_lastname VARCHAR(160) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'recibido',
    order_type VARCHAR(40) NOT NULL DEFAULT 'reparacion',
    priority VARCHAR(20) NOT NULL DEFAULT 'media',
    breakdown_reason TEXT NULL,
    general_notes TEXT NULL,
    assigned_user_id INT UNSIGNED NULL,
    promised_delivery_at DATETIME NULL,
    intake_fuel_level VARCHAR(40) NULL,
    intake_key_count INT UNSIGNED NULL,
    intake_warning_lights TEXT NULL,
    intake_visible_damage TEXT NULL,
    intake_accessories TEXT NULL,
    intake_checklist_json LONGTEXT NULL,
    intake_signature_data LONGTEXT NULL,
    payment_status VARCHAR(40) NOT NULL DEFAULT 'pending',
    payment_method VARCHAR(80) NULL,
    payment_due_at DATETIME NULL,
    paid_at DATETIME NULL,
    paid_amount DECIMAL(10,2) NULL,
    payment_notes TEXT NULL,
    opened_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_gt_public_code (public_code),
    KEY idx_mod_gt_work_orders_client (client_id),
    KEY idx_mod_gt_work_orders_vehicle (vehicle_id),
    KEY idx_mod_gt_work_orders_status (status),
    KEY idx_mod_gt_work_orders_priority (priority),
    CONSTRAINT fk_mod_gt_work_orders_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_mod_gt_work_orders_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_work_order_findings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    component_key VARCHAR(80) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium',
    status VARCHAR(30) NOT NULL DEFAULT 'open',
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    resolved_by_user_id INT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mod_gt_findings_order_component (work_order_id, component_key),
    KEY idx_mod_gt_findings_order_status (work_order_id, status),
    CONSTRAINT fk_mod_gt_findings_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_work_order_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(50) NOT NULL DEFAULT 'note',
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    event_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_gt_events_order (work_order_id),
    KEY idx_mod_gt_events_public (is_public),
    CONSTRAINT fk_mod_gt_events_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_parts_used (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    part_name VARCHAR(180) NOT NULL,
    erp_product_id INT UNSIGNED NULL,
    erp_product_sku VARCHAR(120) NULL,
    erp_supplier_id INT UNSIGNED NULL,
    erp_purchase_order_id INT UNSIGNED NULL,
    erp_purchase_order_line_id INT UNSIGNED NULL,
    cat_pieza_id INT UNSIGNED NULL,
    alm_pieza_id INT UNSIGNED NULL,
    alm_descontado DECIMAL(14,3) NOT NULL DEFAULT 0,
    alm_origen VARCHAR(20) NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    supplier_id INT UNSIGNED NULL,
    supplier_name VARCHAR(180) NULL,
    supplier_reference VARCHAR(120) NULL,
    supply_status VARCHAR(40) NOT NULL DEFAULT 'stock',
    expected_at DATETIME NULL,
    ordered_at DATETIME NULL,
    received_at DATETIME NULL,
    installed_at DATETIME NULL,
    supply_notes TEXT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_gt_parts_order (work_order_id),
    CONSTRAINT fk_mod_gt_parts_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_suppliers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(80) NULL,
    contact_name VARCHAR(180) NULL,
    notes TEXT NULL,
    cif VARCHAR(40) NULL,
    direccion VARCHAR(190) NULL,
    cp VARCHAR(12) NULL,
    ciudad VARCHAR(120) NULL,
    provincia VARCHAR(120) NULL,
    web VARCHAR(190) NULL,
    condiciones_pago VARCHAR(190) NULL,
    plazo_entrega_dias INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mod_gt_suppliers_active (is_active),
    KEY idx_mod_gt_suppliers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_supplier_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT UNSIGNED NULL,
    supplier_name VARCHAR(180) NOT NULL,
    public_code VARCHAR(32) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    received_at DATETIME NULL,
    origen VARCHAR(20) NOT NULL DEFAULT 'ot',
    expected_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    factura_numero VARCHAR(80) NULL,
    factura_fecha DATE NULL,
    factura_importe DECIMAL(12,2) NULL,
    factura_notas TEXT NULL,
    email_enviado_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_supplier_orders_code (public_code),
    KEY idx_mod_gt_supplier_orders_supplier (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_supplier_order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_order_id INT UNSIGNED NOT NULL,
    work_order_id INT UNSIGNED NOT NULL,
    part_id INT UNSIGNED NOT NULL,
    part_name VARCHAR(180) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    supplier_reference VARCHAR(120) NULL,
    expected_at DATETIME NULL,
    supply_status VARCHAR(40) NOT NULL DEFAULT 'to_order',
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cat_pieza_id INT UNSIGNED NULL,
    cantidad_recibida DECIMAL(14,3) NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_gt_supplier_order_items_order (supplier_order_id),
    KEY idx_mod_gt_supplier_order_items_part (part_id),
    CONSTRAINT fk_mod_gt_supplier_order_items_order FOREIGN KEY (supplier_order_id) REFERENCES mod_gt_supplier_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_labor_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    concept VARCHAR(180) NOT NULL,
    minutes INT UNSIGNED NOT NULL DEFAULT 0,
    hourly_rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mod_gt_labor_order (work_order_id),
    CONSTRAINT fk_mod_gt_labor_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_estimates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    crm_budget_id INT UNSIGNED NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    total_parts DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_labor DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_tax DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    approved_at DATETIME NULL,
    approved_by_client_id INT UNSIGNED NULL,
    approval_note VARCHAR(255) NULL,
    approval_ip VARCHAR(64) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_gt_estimate_order (work_order_id),
    CONSTRAINT fk_mod_gt_estimate_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_work_order_media (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    media_id INT UNSIGNED NOT NULL,
    uploaded_by_user_id INT UNSIGNED NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mod_gt_order_media (work_order_id, media_id),
    KEY idx_mod_gt_order_media_order (work_order_id),
    KEY idx_mod_gt_order_media_media (media_id),
    CONSTRAINT fk_mod_gt_order_media_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    settings_json LONGTEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Lista de espera de vehículos (integrada desde lista_espera_vehiculos 1.0.0) =====
-- Lista de espera de vehículos · esquema MySQL/MariaDB.
-- Prefijo `gtlev_` para evitar colisiones con otros módulos.
-- El troceador del core parte por cada `;` de línea: no usar `;` dentro de literales.

CREATE TABLE IF NOT EXISTS gtlev_entradas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- Posible cliente (datos mínimos para poder pasarlo a Clientes del core)
    cli_nombre VARCHAR(120) NOT NULL,
    cli_apellidos VARCHAR(160) NULL,
    cli_telefono VARCHAR(40) NOT NULL,
    cli_email VARCHAR(190) NULL,
    cli_nif VARCHAR(40) NULL,
    cli_direccion VARCHAR(255) NULL,
    cli_tel_norm VARCHAR(40) NULL,
    cli_email_norm VARCHAR(190) NULL,
    cliente_id INT UNSIGNED NULL,
    cliente_creado_at DATETIME NULL,

    -- Vehículo (datos para poder abrir la recepción en Taller)
    veh_tipo VARCHAR(20) NOT NULL DEFAULT 'coche',
    veh_matricula VARCHAR(20) NULL,
    veh_marca VARCHAR(80) NULL,
    veh_modelo VARCHAR(120) NULL,
    veh_anio SMALLINT UNSIGNED NULL,
    veh_vin VARCHAR(40) NULL,
    veh_color VARCHAR(40) NULL,
    veh_km INT UNSIGNED NULL,

    -- Trabajo / motivo
    motivo TEXT NOT NULL,
    notas TEXT NULL,

    -- Plazo (semáforo verde/rojo) y prioridad
    plazo_fecha DATE NULL,
    prioridad VARCHAR(10) NOT NULL DEFAULT 'neutra',

    -- Extras de gestión
    estado VARCHAR(20) NOT NULL DEFAULT 'nuevo',
    origen VARCHAR(20) NOT NULL DEFAULT 'mostrador',
    asignado_user_id INT UNSIGNED NULL,
    cita_fecha DATETIME NULL,
    presupuesto_estimado DECIMAL(10,2) NULL,

    -- Enlace con Taller de reparaciones
    taller_enviado_at DATETIME NULL,
    -- «En recepción»: estado al que vuelve si la recepción se cancela, y latido de la recepción abierta
    estado_previo VARCHAR(20) NULL,
    recepcion_ping_at DATETIME NULL,
    -- Orden de trabajo registrada desde su recepción
    orden_id INT UNSIGNED NULL,

    -- Auditoría / soft-delete
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,

    PRIMARY KEY (id),
    KEY gtlev_entradas_estado (estado, prioridad),
    KEY gtlev_entradas_plazo (plazo_fecha),
    KEY gtlev_entradas_cliente (cliente_id),
    KEY gtlev_entradas_tel (cli_tel_norm),
    KEY gtlev_entradas_activas (deleted_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gtlev_adjuntos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    entrada_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(190) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NULL,
    tamano INT UNSIGNED NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY gtlev_adjuntos_entrada (entrada_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gtlev_ajustes (
    clave VARCHAR(64) NOT NULL,
    valor TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== gtot:inicio · Orden de trabajo y flujo operativo (tablas mod_gt_ot_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_ot_fases (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(60) NOT NULL,
    label VARCHAR(80) NOT NULL,
    hint VARCHAR(160) NULL,
    icon VARCHAR(40) NULL,
    estado_taller VARCHAR(40) NOT NULL DEFAULT 'recibido',
    req_autorizacion TINYINT(1) NOT NULL DEFAULT 0,
    req_terminado TINYINT(1) NOT NULL DEFAULT 0,
    req_factura TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_ot_fases_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_ordenes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    fase VARCHAR(60) NOT NULL,
    fase_desde DATETIME NULL,
    estado_sync VARCHAR(40) NULL,
    pausada TINYINT(1) NOT NULL DEFAULT 0,
    pausa_causa VARCHAR(20) NULL,
    pausa_nota TEXT NULL,
    pausa_desde DATETIME NULL,
    ubicacion VARCHAR(80) NULL,
    km_entrada INT NULL,
    sintomas TEXT NULL,
    trabajos_solicitados TEXT NULL,
    preautorizado TINYINT(1) NOT NULL DEFAULT 0,
    preautorizado_nota VARCHAR(255) NULL,
    diag_codigos TEXT NULL,
    diag_parametros TEXT NULL,
    diag_pruebas TEXT NULL,
    diag_mediciones TEXT NULL,
    diag_hipotesis TEXT NULL,
    diag_causa TEXT NULL,
    iva_pct DECIMAL(5,2) NOT NULL DEFAULT 21.00,
    control_notas TEXT NULL,
    cierre_factura_num VARCHAR(60) NULL,
    cierre_factura_fecha DATE NULL,
    cierre_sin_factura_motivo VARCHAR(255) NULL,
    cierre_garantia TEXT NULL,
    cierre_recomendaciones TEXT NULL,
    cierre_proxima_fecha DATE NULL,
    cierre_proxima_km INT NULL,
    cierre_entregado_a VARCHAR(160) NULL,
    cierre_entregado_at DATETIME NULL,
    firma_cliente LONGTEXT NULL,
    firma_taller LONGTEXT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_ot_ordenes_order (work_order_id),
    KEY idx_mod_gt_ot_ordenes_fase (fase),
    CONSTRAINT fk_mod_gt_ot_ordenes_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_historial (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(20) NOT NULL,
    fase_origen VARCHAR(60) NULL,
    fase_destino VARCHAR(60) NULL,
    nota TEXT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_ot_historial_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_historial_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_tareas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    operacion VARCHAR(180) NOT NULL,
    responsable_user_id INT UNSIGNED NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    minutos_previstos INT NULL,
    minutos_reales INT NULL,
    iniciada_at DATETIME NULL,
    observaciones TEXT NULL,
    labor_entry_id INT UNSIGNED NULL,
    orden INT NOT NULL DEFAULT 0,
    created_by_user_id INT UNSIGNED NULL,
    completed_at DATETIME NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    KEY idx_mod_gt_ot_tareas_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_tareas_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_autorizaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    resultado VARCHAR(20) NOT NULL,
    canal VARCHAR(20) NOT NULL,
    importe DECIMAL(12,2) NULL,
    alcance TEXT NULL,
    fecha DATETIME NOT NULL,
    user_id INT UNSIGNED NULL,
    documento_id INT UNSIGNED NULL,
    notas TEXT NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_ot_autorizaciones_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_autorizaciones_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_presupuesto_lineas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'externo',
    concepto VARCHAR(180) NOT NULL,
    proveedor VARCHAR(180) NULL,
    importe DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NULL,
    KEY idx_mod_gt_ot_presu_lineas_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_presu_lineas_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_presupuesto_versiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    version INT NOT NULL,
    total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    snapshot_json LONGTEXT NULL,
    nota VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_ot_presu_versiones_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_presu_versiones_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_materiales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    part_id INT UNSIGNED NOT NULL,
    work_order_id INT UNSIGNED NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'prevista',
    numero_pedido VARCHAR(60) NULL,
    nota VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_ot_materiales_part (part_id),
    KEY idx_mod_gt_ot_materiales_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_materiales_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_comunicaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    canal VARCHAR(20) NOT NULL,
    direccion VARCHAR(20) NOT NULL DEFAULT 'saliente',
    asunto VARCHAR(180) NULL,
    resumen TEXT NOT NULL,
    es_acuerdo TINYINT(1) NOT NULL DEFAULT 0,
    contacto VARCHAR(160) NULL,
    fecha DATETIME NOT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_ot_comunicaciones_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_comunicaciones_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_checklist (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    clave VARCHAR(60) NOT NULL,
    etiqueta VARCHAR(180) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    nota VARCHAR(255) NULL,
    orden INT NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    updated_at DATETIME NULL,
    KEY idx_mod_gt_ot_checklist_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_checklist_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_documentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    area VARCHAR(20) NOT NULL DEFAULT 'general',
    nombre VARCHAR(190) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NULL,
    tamano INT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_ot_documentos_order (work_order_id),
    CONSTRAINT fk_mod_gt_ot_documentos_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_ot_ajustes (
    clave VARCHAR(64) NOT NULL,
    valor TEXT NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtot:fin =====

-- ===== gtv:inicio · Ficha del vehículo e historial (tablas mod_gt_veh_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_veh_ficha (
    vehicle_id INT UNSIGNED NOT NULL PRIMARY KEY,
    tipo VARCHAR(30) NOT NULL DEFAULT 'turismo',
    sin_matricula TINYINT(1) NOT NULL DEFAULT 0,
    version VARCHAR(190) NULL,
    uso VARCHAR(40) NULL,
    flota VARCHAR(190) NULL,
    combustible VARCHAR(40) NULL,
    cilindrada_cc INT NULL,
    potencia_kw DECIMAL(10,2) NULL,
    potencia_cv INT NULL,
    cambio VARCHAR(40) NULL,
    traccion VARCHAR(40) NULL,
    codigo_motor VARCHAR(190) NULL,
    fecha_matriculacion DATE NULL,
    itv_caducidad DATE NULL,
    distintivo VARCHAR(40) NULL,
    seguro_compania VARCHAR(190) NULL,
    seguro_poliza VARCHAR(190) NULL,
    seguro_vencimiento DATE NULL,
    aceite_tipo VARCHAR(190) NULL,
    aceite_capacidad DECIMAL(10,2) NULL,
    capacidades TEXT NULL,
    neumatico_del VARCHAR(190) NULL,
    neumatico_tras VARCHAR(190) NULL,
    presiones VARCHAR(190) NULL,
    correa_km INT NULL,
    proximo_mant_fecha DATE NULL,
    proximo_mant_km INT NULL,
    bici_talla VARCHAR(190) NULL,
    bici_rueda VARCHAR(190) NULL,
    bici_grupo VARCHAR(190) NULL,
    bici_frenos VARCHAR(190) NULL,
    bici_suspension VARCHAR(190) NULL,
    bateria_wh INT NULL,
    bateria_voltaje DECIMAL(10,2) NULL,
    bateria_serie VARCHAR(190) NULL,
    motor_asistencia VARCHAR(190) NULL,
    notas_tecnicas TEXT NULL,
    municipio VARCHAR(190) NULL,
    sermi_tipo VARCHAR(190) NULL,
    sermi_version VARCHAR(190) NULL,
    sermi_variante VARCHAR(190) NULL,
    equipo_auxiliar TINYINT(1) NULL,
    en_venta TINYINT(1) NULL,
    ubicacion VARCHAR(190) NULL,
    vendido TINYINT(1) NULL,
    numero_motor VARCHAR(190) NULL,
    neumatico_marca VARCHAR(190) NULL,
    rev_aceite_fecha DATE NULL,
    rev_filtros_fecha DATE NULL,
    rev_correa_fecha DATE NULL,
    rev_liqfrenos_fecha DATE NULL,
    rev_aa_fecha DATE NULL,
    rev_tacografo_fecha DATE NULL,
    rev_ttee_fecha DATE NULL,
    rev_gas_fecha DATE NULL,
    rev_refrigerante_fecha DATE NULL,
    km_aceite_fecha DATE NULL,
    km_aceite_ult INT NULL,
    km_aceite_prox INT NULL,
    km_neumaticos_fecha DATE NULL,
    km_neumaticos_ult INT NULL,
    km_neumaticos_prox INT NULL,
    km_discos_fecha DATE NULL,
    km_discos_ult INT NULL,
    km_discos_prox INT NULL,
    km_liqfrenos_fecha DATE NULL,
    km_liqfrenos_ult INT NULL,
    km_liqfrenos_prox INT NULL,
    km_filtros_fecha DATE NULL,
    km_filtros_ult INT NULL,
    km_filtros_prox INT NULL,
    km_pastillas_fecha DATE NULL,
    km_pastillas_ult INT NULL,
    km_pastillas_prox INT NULL,
    km_aa_fecha DATE NULL,
    km_aa_ult INT NULL,
    km_aa_prox INT NULL,
    km_mant_fecha DATE NULL,
    km_mant_ult INT NULL,
    km_correa_fecha DATE NULL,
    km_correa_prox INT NULL,
    carrocero VARCHAR(190) NULL,
    numero_fabricacion VARCHAR(190) NULL,
    ref_pintura VARCHAR(190) NULL,
    filtro_aceite VARCHAR(190) NULL,
    filtro_aire VARCHAR(190) NULL,
    filtro_polen VARCHAR(190) NULL,
    filtro_combustible VARCHAR(190) NULL,
    radio VARCHAR(190) NULL,
    llave VARCHAR(190) NULL,
    inmovilizador VARCHAR(190) NULL,
    vehiculo_sustitucion TINYINT(1) NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    updated_by INT UNSIGNED NULL,
    CONSTRAINT fk_mod_gt_veh_ficha_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_veh_propietarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NULL,
    desde DATE NULL,
    hasta DATE NULL,
    motivo VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_veh_propietarios_vehicle (vehicle_id),
    CONSTRAINT fk_mod_gt_veh_propietarios_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_veh_conductores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    telefono VARCHAR(40) NULL,
    documento VARCHAR(40) NULL,
    notas VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_veh_conductores_vehicle (vehicle_id),
    CONSTRAINT fk_mod_gt_veh_conductores_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_veh_documentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(30) NOT NULL DEFAULT 'otro',
    nombre VARCHAR(190) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NULL,
    tamano INT NULL,
    caduca DATE NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_veh_documentos_vehicle (vehicle_id),
    CONSTRAINT fk_mod_gt_veh_documentos_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_veh_km (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    work_order_id INT UNSIGNED NULL,
    km INT NOT NULL,
    fecha DATETIME NOT NULL,
    origen VARCHAR(20) NOT NULL DEFAULT 'manual',
    nota VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_veh_km_vehicle (vehicle_id),
    KEY idx_mod_gt_veh_km_order (work_order_id),
    CONSTRAINT fk_mod_gt_veh_km_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_veh_historial (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    accion VARCHAR(30) NOT NULL,
    resumen VARCHAR(255) NULL,
    cambios_json LONGTEXT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_veh_historial_vehicle (vehicle_id),
    CONSTRAINT fk_mod_gt_veh_historial_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_veh_recomendaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    work_order_id INT UNSIGNED NULL,
    descripcion VARCHAR(255) NOT NULL,
    detalle TEXT NULL,
    urgencia VARCHAR(20) NOT NULL DEFAULT 'media',
    plazo_fecha DATE NULL,
    plazo_km INT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    orden_creada_id INT UNSIGNED NULL,
    nota_estado VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    KEY idx_mod_gt_veh_reco_vehicle (vehicle_id),
    KEY idx_mod_gt_veh_reco_estado (estado),
    CONSTRAINT fk_mod_gt_veh_reco_vehicle FOREIGN KEY (vehicle_id) REFERENCES mod_gt_vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_trabajos_tipo (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    tipo_vehiculo VARCHAR(30) NULL,
    mano_obra_json LONGTEXT NULL,
    piezas_json LONGTEXT NULL,
    usos INT NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    KEY idx_mod_gt_trabajos_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtv:fin =====

-- ===== gtf:inicio · Numeración de órdenes y preparación de factura (mod_gt_num_*, mod_gt_fact_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_num_ordenes (
    work_order_id INT UNSIGNED NOT NULL PRIMARY KEY,
    numero VARCHAR(40) NOT NULL,
    anio INT NOT NULL,
    secuencia INT NOT NULL,
    created_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_num_numero (numero),
    UNIQUE KEY uq_mod_gt_num_anio_sec (anio, secuencia),
    CONSTRAINT fk_mod_gt_num_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_fact_ajustes (
    clave VARCHAR(64) NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_fact_ordenes (
    work_order_id INT UNSIGNED NOT NULL PRIMARY KEY,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    descripcion TEXT NULL,
    descripcion_user_id INT UNSIGNED NULL,
    descripcion_at DATETIME NULL,
    crm_budget_id INT UNSIGNED NULL,
    preparada_at DATETIME NULL,
    preparada_user_id INT UNSIGNED NULL,
    factura_num VARCHAR(60) NULL,
    factura_fecha DATE NULL,
    factura_user_id INT UNSIGNED NULL,
    sin_factura_motivo VARCHAR(255) NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    KEY idx_mod_gt_fact_estado (estado),
    CONSTRAINT fk_mod_gt_fact_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtf:fin =====

-- Permisos por rol del taller (interruptor y grupos con acceso total)
CREATE TABLE IF NOT EXISTS mod_gt_perm_ajustes (
    clave VARCHAR(64) NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== gtinv:inicio · Catálogo de piezas, almacén y compras (tablas mod_gt_cat_*, mod_gt_alm_*, mod_gt_cmp_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_cat_piezas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    referencia VARCHAR(80) NOT NULL,
    nombre VARCHAR(190) NOT NULL,
    marca VARCHAR(120) NULL,
    familia VARCHAR(120) NULL,
    codigo_barras VARCHAR(64) NULL,
    ref_proveedor VARCHAR(120) NULL,
    proveedor_id INT UNSIGNED NULL,
    unidad VARCHAR(20) NOT NULL DEFAULT 'ud',
    decimales TINYINT UNSIGNED NOT NULL DEFAULT 0,
    es_servicio TINYINT(1) NOT NULL DEFAULT 0,
    coste DECIMAL(12,4) NOT NULL DEFAULT 0,
    margen DECIMAL(8,2) NULL,
    pvp DECIMAL(12,2) NOT NULL DEFAULT 0,
    iva DECIMAL(5,2) NOT NULL DEFAULT 21,
    compatibilidad TEXT NULL,
    tipos_vehiculo VARCHAR(255) NULL,
    ubicacion VARCHAR(120) NULL,
    stock_actual DECIMAL(14,3) NOT NULL DEFAULT 0,
    stock_minimo DECIMAL(14,3) NOT NULL DEFAULT 0,
    stock_maximo DECIMAL(14,3) NOT NULL DEFAULT 0,
    coste_medio DECIMAL(12,4) NOT NULL DEFAULT 0,
    ultimo_coste DECIMAL(12,4) NULL,
    notas TEXT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_cat_piezas_ref (referencia),
    KEY idx_mod_gt_cat_piezas_nombre (nombre),
    KEY idx_mod_gt_cat_piezas_familia (familia),
    KEY idx_mod_gt_cat_piezas_barras (codigo_barras)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_cat_precios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pieza_id INT UNSIGNED NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    ref_proveedor VARCHAR(120) NULL,
    coste DECIMAL(12,4) NOT NULL DEFAULT 0,
    plazo_dias INT UNSIGNED NULL,
    notas VARCHAR(255) NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_cat_precios (pieza_id, supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_alm_movimientos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pieza_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(30) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    coste_unitario DECIMAL(12,4) NULL,
    stock_resultante DECIMAL(14,3) NOT NULL DEFAULT 0,
    work_order_id INT UNSIGNED NULL,
    part_id INT UNSIGNED NULL,
    pedido_id INT UNSIGNED NULL,
    recepcion_id INT UNSIGNED NULL,
    recuento_id INT UNSIGNED NULL,
    devolucion_id INT UNSIGNED NULL,
    nota VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_alm_mov_pieza (pieza_id, id),
    KEY idx_mod_gt_alm_mov_fecha (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_alm_recuentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'abierto',
    familia VARCHAR(120) NULL,
    nota TEXT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    cerrado_at DATETIME NULL,
    cerrado_by INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_alm_recuento_lineas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recuento_id INT UNSIGNED NOT NULL,
    pieza_id INT UNSIGNED NOT NULL,
    teorico DECIMAL(14,3) NOT NULL DEFAULT 0,
    contado DECIMAL(14,3) NULL,
    UNIQUE KEY uq_mod_gt_alm_rec_linea (recuento_id, pieza_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_cmp_recepciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    albaran VARCHAR(80) NULL,
    fecha DATE NULL,
    nota VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_cmp_rec_pedido (pedido_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_cmp_recepcion_lineas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recepcion_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL DEFAULT 0,
    KEY idx_mod_gt_cmp_rec_lin (recepcion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_cmp_devoluciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    pedido_id INT UNSIGNED NULL,
    pieza_id INT UNSIGNED NULL,
    descripcion VARCHAR(190) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL DEFAULT 1,
    motivo VARCHAR(30) NOT NULL DEFAULT 'garantia',
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    descontado DECIMAL(14,3) NOT NULL DEFAULT 0,
    importe_abono DECIMAL(12,2) NULL,
    nota TEXT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    enviada_at DATETIME NULL,
    resuelta_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_cmp_documentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'factura',
    nombre VARCHAR(190) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NULL,
    tamano INT UNSIGNED NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_cmp_documentos_pedido (pedido_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtinv:fin =====

-- ===== gtcob:inicio · Cobros de la orden (mod_gt_cobros) =====
CREATE TABLE IF NOT EXISTS mod_gt_cobros (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'pago',
    importe DECIMAL(12,2) NOT NULL DEFAULT 0,
    metodo VARCHAR(40) NULL,
    fecha DATETIME NULL,
    referencia VARCHAR(120) NULL,
    nota VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_cobros_orden (work_order_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtcob:fin =====

-- ===== gtm:inicio · App móvil: etiqueta QR del vehículo, registro de movimientos y tiempos (mod_gt_etiquetas, mod_gt_movimientos, mod_gt_tiempos) =====
CREATE TABLE IF NOT EXISTS mod_gt_etiquetas (
    work_order_id INT UNSIGNED NOT NULL PRIMARY KEY,
    codigo VARCHAR(16) NOT NULL,
    impresiones INT UNSIGNED NOT NULL DEFAULT 0,
    ultima_impresion DATETIME NULL,
    created_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_etiquetas_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_movimientos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    accion VARCHAR(40) NOT NULL,
    titulo VARCHAR(180) NOT NULL,
    detalle TEXT NULL,
    canal VARCHAR(20) NOT NULL DEFAULT 'movil',
    fase VARCHAR(60) NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_movimientos_orden (work_order_id, created_at),
    KEY idx_mod_gt_movimientos_usuario (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mod_gt_tiempos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    tarea_id INT UNSIGNED NULL,
    concepto VARCHAR(180) NULL,
    inicio DATETIME NOT NULL,
    fin DATETIME NULL,
    minutos INT UNSIGNED NULL,
    labor_entry_id INT UNSIGNED NULL,
    created_at DATETIME NULL,
    KEY idx_mod_gt_tiempos_orden (work_order_id),
    KEY idx_mod_gt_tiempos_abierto (user_id, fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtm:fin =====


-- ===== gtsus:inicio · Sustitución coche: cesión de vehículo de sustitución (mod_gt_sust_*) =====
CREATE TABLE IF NOT EXISTS mod_gt_sust_cesiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    anio SMALLINT UNSIGNED NOT NULL,
    secuencia INT UNSIGNED NOT NULL,
    numero VARCHAR(30) NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    vehicle_id INT UNSIGNED NOT NULL,
    work_order_id INT UNSIGNED NULL,
    entrega_at DATETIME NOT NULL,
    km_entrega INT NULL,
    deposito_entrega VARCHAR(30) NULL,
    neumaticos_entrega VARCHAR(30) NULL,
    danos_entrega TEXT NULL,
    observaciones TEXT NULL,
    condiciones TEXT NULL,
    firma_cliente MEDIUMTEXT NULL,
    firma_cliente_at DATETIME NULL,
    firma_taller MEDIUMTEXT NULL,
    devuelto TINYINT(1) NOT NULL DEFAULT 0,
    devuelto_at DATETIME NULL,
    km_devolucion INT NULL,
    deposito_devolucion VARCHAR(30) NULL,
    danos_devolucion TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    deleted_at DATETIME NULL,
    UNIQUE KEY uq_mod_gt_sust_numero (anio, secuencia),
    KEY idx_mod_gt_sust_vehicle (vehicle_id, devuelto),
    KEY idx_mod_gt_sust_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_gt_sust_ajustes (
    clave VARCHAR(60) NOT NULL PRIMARY KEY,
    valor MEDIUMTEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== gtsus:fin =====
