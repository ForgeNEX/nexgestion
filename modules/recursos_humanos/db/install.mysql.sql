-- Recursos Humanos · esquema MySQL (idempotente)

CREATE TABLE IF NOT EXISTS rrhh_departamentos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT NULL,
    responsable_empleado_id INT UNSIGNED NULL,
    color VARCHAR(9) NOT NULL DEFAULT '#6366f1',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rrhh_departamentos_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_empleados (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    foto_path VARCHAR(255) NULL,
    nombre VARCHAR(180) NOT NULL,
    dni VARCHAR(32) NOT NULL,
    fecha_nacimiento DATE NULL,
    telefono VARCHAR(40) NULL,
    email VARCHAR(180) NOT NULL,
    direccion VARCHAR(255) NULL,
    departamento_id INT UNSIGNED NULL,
    puesto VARCHAR(140) NULL,
    responsable_id INT UNSIGNED NULL,
    tipo_contrato VARCHAR(30) NOT NULL DEFAULT 'indefinido',
    fecha_alta DATE NOT NULL,
    fecha_fin_contrato DATE NULL,
    fecha_fin_prueba DATE NULL,
    salario_base DECIMAL(10,2) NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'activo',
    dias_vacaciones_anuales INT NULL,
    etiquetas VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rrhh_empleados_dni (dni),
    KEY idx_rrhh_empleados_departamento (departamento_id, estado),
    KEY idx_rrhh_empleados_responsable (responsable_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_documentos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    empleado_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(30) NOT NULL DEFAULT 'otro',
    nombre VARCHAR(180) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NULL,
    size_bytes BIGINT UNSIGNED NULL,
    periodo VARCHAR(7) NULL,
    fecha_caducidad DATE NULL,
    subido_por VARCHAR(120) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rrhh_documentos_empleado (empleado_id, tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_ausencias (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    empleado_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(30) NOT NULL DEFAULT 'vacaciones',
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    dias_solicitados DECIMAL(5,1) NOT NULL DEFAULT 0,
    motivo TEXT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    documento_path VARCHAR(255) NULL,
    revisado_por VARCHAR(120) NULL,
    revisado_en DATETIME NULL,
    review_notas TEXT NULL,
    fichador_absence_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rrhh_ausencias_empleado (empleado_id, estado),
    KEY idx_rrhh_ausencias_fechas (fecha_inicio, fecha_fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_evaluaciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    empleado_id INT UNSIGNED NOT NULL,
    evaluador_id INT UNSIGNED NULL,
    fecha DATE NOT NULL,
    periodo VARCHAR(60) NOT NULL,
    puntuacion TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comentarios TEXT NULL,
    plan_mejora TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rrhh_evaluaciones_empleado (empleado_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_evaluacion_objetivos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evaluacion_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'parcial',
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_rrhh_objetivos_evaluacion (evaluacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_notas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    empleado_id INT UNSIGNED NOT NULL,
    autor VARCHAR(120) NULL,
    nota TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rrhh_notas_empleado (empleado_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_audit_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    empleado_id INT UNSIGNED NOT NULL,
    campo VARCHAR(80) NOT NULL,
    valor_anterior TEXT NULL,
    valor_nuevo TEXT NULL,
    usuario VARCHAR(120) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rrhh_audit_empleado (empleado_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_festivos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fecha DATE NOT NULL,
    nombre VARCHAR(180) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rrhh_festivos_fecha (fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rrhh_settings (
    clave VARCHAR(80) NOT NULL,
    valor TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO rrhh_settings (clave, valor) VALUES
    ('dias_vacaciones_default', '23'),
    ('alerta_dias_contrato', '30'),
    ('alerta_dias_prueba', '15');

INSERT IGNORE INTO rrhh_departamentos (nombre, descripcion, color) VALUES
    ('Dirección', 'Dirección general y gerencia', '#0f172a'),
    ('Administración', 'Administración, finanzas y RRHH', '#6366f1'),
    ('Comercial', 'Ventas y atención a clientes', '#059669'),
    ('Operaciones', 'Producción y servicios', '#d97706'),
    ('IT', 'Sistemas y tecnología', '#0284c7');

INSERT IGNORE INTO rrhh_festivos (fecha, nombre) VALUES
    ('2026-01-01', 'Año Nuevo'),
    ('2026-01-06', 'Epifanía del Señor'),
    ('2026-04-03', 'Viernes Santo'),
    ('2026-05-01', 'Fiesta del Trabajo'),
    ('2026-08-15', 'Asunción de la Virgen'),
    ('2026-10-12', 'Fiesta Nacional de España'),
    ('2026-12-25', 'Navidad');
