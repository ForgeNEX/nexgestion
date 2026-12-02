-- ============================================================
-- Módulo: broker_hipotecario — Install MySQL (idempotente)
-- ============================================================

-- 1. broker_bancos
CREATE TABLE IF NOT EXISTS broker_bancos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    logo_url VARCHAR(500) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_bancos
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_bancos
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY activo TINYINT(1) NOT NULL DEFAULT 1;

-- 2. broker_notarias
CREATE TABLE IF NOT EXISTS broker_notarias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(200) NOT NULL,
    direccion VARCHAR(300) NULL,
    localidad VARCHAR(150) NULL,
    telefono VARCHAR(30) NULL,
    email VARCHAR(180) NULL,
    notas TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_notarias
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_notarias
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 3. broker_gastos_predefinidos
CREATE TABLE IF NOT EXISTS broker_gastos_predefinidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    tipo ENUM('porcentaje','fijo') NOT NULL DEFAULT 'fijo',
    valor DECIMAL(10,4) NOT NULL DEFAULT 0,
    base ENUM('escrituracion','hipoteca','compraventa') NOT NULL DEFAULT 'escrituracion',
    descripcion VARCHAR(300) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 100,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_gastos_predefinidos
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_gastos_predefinidos
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 4. broker_colaboradores
CREATE TABLE IF NOT EXISTS broker_colaboradores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NULL,
    nombre VARCHAR(200) NOT NULL,
    empresa VARCHAR(200) NULL,
    telefono VARCHAR(30) NULL,
    email VARCHAR(180) NULL,
    tipo ENUM('inmobiliaria','comercial','api','otro') NOT NULL DEFAULT 'otro',
    comision_porcentaje DECIMAL(5,2) NULL,
    comision_fija DECIMAL(10,2) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    notas TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_colaboradores_prospect (prospect_id),
    CONSTRAINT fk_broker_colaboradores_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_colaboradores
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_colaboradores
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 5. broker_inmuebles
CREATE TABLE IF NOT EXISTS broker_inmuebles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    referencia VARCHAR(100) NULL,
    direccion VARCHAR(300) NULL,
    localidad VARCHAR(150) NULL,
    descripcion TEXT NULL,
    precio DECIMAL(12,2) NULL,
    colaborador_id INT UNSIGNED NULL,
    estado ENUM('disponible','reservado','vendido') NOT NULL DEFAULT 'disponible',
    notas TEXT NULL,
    creado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_inmuebles_estado (estado),
    KEY idx_broker_inmuebles_colab (colaborador_id),
    CONSTRAINT fk_broker_inmuebles_colab FOREIGN KEY (colaborador_id) REFERENCES broker_colaboradores(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_inmuebles_user FOREIGN KEY (creado_por) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_inmuebles
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_inmuebles
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 6. broker_simulaciones
-- expediente_id es referencia sin FK para evitar dependencia circular
CREATE TABLE IF NOT EXISTS broker_simulaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(50) NOT NULL,
    titulo VARCHAR(200) NULL,
    precio_inmueble DECIMAL(12,2) NOT NULL DEFAULT 0,
    hipoteca DECIMAL(12,2) NOT NULL DEFAULT 0,
    plazo_anios INT NOT NULL DEFAULT 30,
    tin DECIMAL(5,3) NOT NULL DEFAULT 0,
    tae DECIMAL(5,3) NULL,
    cuota_mensual DECIMAL(10,2) NOT NULL DEFAULT 0,
    ltv DECIMAL(5,2) NULL,
    dti DECIMAL(5,2) NULL,
    gastos_json TEXT NULL,
    datos_json TEXT NULL,
    inmueble_id INT UNSIGNED NULL,
    notaria_id INT UNSIGNED NULL,
    precio_escrituracion DECIMAL(12,2) NULL,
    expediente_id INT UNSIGNED NULL,
    estado ENUM('borrador','validada','convertida') NOT NULL DEFAULT 'borrador',
    creado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_broker_sim_codigo (codigo),
    KEY idx_broker_sim_estado (estado),
    KEY idx_broker_sim_inmueble (inmueble_id),
    CONSTRAINT fk_broker_sim_inmueble FOREIGN KEY (inmueble_id) REFERENCES broker_inmuebles(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_sim_notaria FOREIGN KEY (notaria_id) REFERENCES broker_notarias(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_sim_user FOREIGN KEY (creado_por) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_simulaciones
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_simulaciones
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 7. broker_simulacion_clientes (pivot)
CREATE TABLE IF NOT EXISTS broker_simulacion_clientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    simulacion_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    es_titular TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_broker_sc_sim (simulacion_id),
    KEY idx_broker_sc_client (client_id),
    CONSTRAINT fk_broker_sc_sim FOREIGN KEY (simulacion_id) REFERENCES broker_simulaciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_broker_sc_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_simulacion_clientes
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_simulacion_clientes
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 8. broker_expedientes
CREATE TABLE IF NOT EXISTS broker_expedientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(50) NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    banco_id INT UNSIGNED NULL,
    notaria_id INT UNSIGNED NULL,
    colaborador_id INT UNSIGNED NULL,
    simulacion_id INT UNSIGNED NULL,
    inmueble_id INT UNSIGNED NULL,
    precio_compraventa DECIMAL(12,2) NULL,
    hipoteca_solicitada DECIMAL(12,2) NULL,
    plazo_anios INT NULL,
    estado ENUM('nuevo','documentacion','analisis','aprobado','firma','cerrado','cancelado') NOT NULL DEFAULT 'nuevo',
    honorarios_fijos DECIMAL(10,2) NULL,
    honorarios_porcentaje DECIMAL(5,2) NULL,
    cesion_honorarios DECIMAL(5,2) NULL,
    notas TEXT NULL,
    creado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_broker_exp_codigo (codigo),
    KEY idx_broker_exp_estado (estado),
    KEY idx_broker_exp_client (client_id),
    CONSTRAINT fk_broker_exp_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_broker_exp_banco FOREIGN KEY (banco_id) REFERENCES broker_bancos(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_exp_notaria FOREIGN KEY (notaria_id) REFERENCES broker_notarias(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_exp_colab FOREIGN KEY (colaborador_id) REFERENCES broker_colaboradores(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_exp_sim FOREIGN KEY (simulacion_id) REFERENCES broker_simulaciones(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_exp_inmueble FOREIGN KEY (inmueble_id) REFERENCES broker_inmuebles(id) ON DELETE SET NULL,
    CONSTRAINT fk_broker_exp_user FOREIGN KEY (creado_por) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_expedientes
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_expedientes
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 9. broker_ofertas_bancarias
CREATE TABLE IF NOT EXISTS broker_ofertas_bancarias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    banco_id INT UNSIGNED NOT NULL,
    tin DECIMAL(5,3) NOT NULL DEFAULT 0,
    tae DECIMAL(5,3) NULL,
    cuota DECIMAL(10,2) NOT NULL DEFAULT 0,
    plazo_anios INT NOT NULL DEFAULT 30,
    vinculaciones TEXT NULL,
    notas TEXT NULL,
    estado ENUM('pendiente','aceptada','rechazada') NOT NULL DEFAULT 'pendiente',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_ofertas_exp (expediente_id),
    CONSTRAINT fk_broker_ofertas_exp FOREIGN KEY (expediente_id) REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_broker_ofertas_banco FOREIGN KEY (banco_id) REFERENCES broker_bancos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_ofertas_bancarias
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_ofertas_bancarias
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 10. broker_hitos_expediente
CREATE TABLE IF NOT EXISTS broker_hitos_expediente (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    tipo ENUM('fein','oferta_vinculante','tasacion','firma') NOT NULL,
    fecha DATE NULL,
    completado TINYINT(1) NOT NULL DEFAULT 0,
    notas TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_hitos_exp (expediente_id),
    CONSTRAINT fk_broker_hitos_exp FOREIGN KEY (expediente_id) REFERENCES broker_expedientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_hitos_expediente
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_hitos_expediente
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 11. broker_documentos
CREATE TABLE IF NOT EXISTS broker_documentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    tipo VARCHAR(100) NULL,
    archivo_path VARCHAR(500) NULL,
    estado ENUM('pendiente','entregado','validado','rechazado') NOT NULL DEFAULT 'pendiente',
    notas TEXT NULL,
    subido_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_docs_exp (expediente_id),
    CONSTRAINT fk_broker_docs_exp FOREIGN KEY (expediente_id) REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_broker_docs_user FOREIGN KEY (subido_por) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_documentos
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_documentos
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 12. broker_notas_expediente
CREATE TABLE IF NOT EXISTS broker_notas_expediente (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    contenido TEXT NOT NULL,
    user_id INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_notas_exp (expediente_id),
    CONSTRAINT fk_broker_notas_exp FOREIGN KEY (expediente_id) REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_broker_notas_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_notas_expediente
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_notas_expediente
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 13. broker_tareas_expediente
CREATE TABLE IF NOT EXISTS broker_tareas_expediente (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    completada TINYINT(1) NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_tareas_exp (expediente_id),
    CONSTRAINT fk_broker_tareas_exp FOREIGN KEY (expediente_id) REFERENCES broker_expedientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_broker_tareas_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_tareas_expediente
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_tareas_expediente
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 14. broker_ingresos (perfilado financiero del cliente)
CREATE TABLE IF NOT EXISTS broker_ingresos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(100) NOT NULL DEFAULT 'nomina',
    descripcion VARCHAR(255) NULL,
    importe DECIMAL(10,2) NOT NULL DEFAULT 0,
    periodicidad ENUM('mensual','anual','puntual') NOT NULL DEFAULT 'mensual',
    prorrateo_mensual DECIMAL(10,2) NOT NULL DEFAULT 0,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_ingresos_client (client_id),
    CONSTRAINT fk_broker_ingresos_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_ingresos
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_ingresos
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- 15. broker_deudas (pasivos del cliente)
CREATE TABLE IF NOT EXISTS broker_deudas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(100) NOT NULL DEFAULT 'prestamo',
    descripcion VARCHAR(255) NULL,
    cuota_mensual DECIMAL(10,2) NOT NULL DEFAULT 0,
    saldo_pendiente DECIMAL(12,2) NULL,
    acreedor VARCHAR(200) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_broker_deudas_client (client_id),
    CONSTRAINT fk_broker_deudas_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE broker_deudas
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE broker_deudas
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;
