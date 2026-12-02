-- Recursos Humanos · esquema SQLite (idempotente)

CREATE TABLE IF NOT EXISTS rrhh_departamentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL UNIQUE,
    descripcion TEXT NULL,
    responsable_empleado_id INTEGER NULL,
    color TEXT NOT NULL DEFAULT '#6366f1',
    activo INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS rrhh_empleados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,                -- enlace al usuario del CRM / módulo fichador (time_clock_*.user_id)
    foto_path TEXT NULL,                 -- relativo a storage/uploads del módulo
    nombre TEXT NOT NULL,
    dni TEXT NOT NULL,
    fecha_nacimiento TEXT NULL,
    telefono TEXT NULL,
    email TEXT NOT NULL,
    direccion TEXT NULL,
    departamento_id INTEGER NULL,
    puesto TEXT NULL,
    responsable_id INTEGER NULL,         -- otro rrhh_empleados.id (organigrama)
    tipo_contrato TEXT NOT NULL DEFAULT 'indefinido', -- indefinido|temporal|practicas|freelance|otro
    fecha_alta TEXT NOT NULL,
    fecha_fin_contrato TEXT NULL,
    fecha_fin_prueba TEXT NULL,
    salario_base REAL NULL,
    estado TEXT NOT NULL DEFAULT 'activo', -- activo|baja|inactivo
    dias_vacaciones_anuales INTEGER NULL,  -- NULL → usa el default de rrhh_settings
    etiquetas TEXT NULL,                   -- CSV: "remoto,media jornada,clave"
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_rrhh_empleados_dni ON rrhh_empleados (dni);
CREATE INDEX IF NOT EXISTS idx_rrhh_empleados_departamento ON rrhh_empleados (departamento_id, estado);
CREATE INDEX IF NOT EXISTS idx_rrhh_empleados_responsable ON rrhh_empleados (responsable_id);

CREATE TABLE IF NOT EXISTS rrhh_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    empleado_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'otro',   -- dni|contrato|nomina|certificado|otro
    nombre TEXT NOT NULL,
    file_path TEXT NOT NULL,             -- relativo a storage/uploads del módulo
    mime TEXT NULL,
    size_bytes INTEGER NULL,
    periodo TEXT NULL,                   -- para nóminas: 'YYYY-MM'
    fecha_caducidad TEXT NULL,           -- para certificados/DNI
    subido_por TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rrhh_documentos_empleado ON rrhh_documentos (empleado_id, tipo);

CREATE TABLE IF NOT EXISTS rrhh_ausencias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    empleado_id INTEGER NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'vacaciones', -- vacaciones|baja_medica|permiso|asuntos_propios|otro
    fecha_inicio TEXT NOT NULL,
    fecha_fin TEXT NOT NULL,
    dias_solicitados REAL NOT NULL DEFAULT 0, -- laborables (excluye findes y rrhh_festivos)
    motivo TEXT NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente', -- pendiente|aprobada|rechazada
    documento_path TEXT NULL,                 -- justificante opcional
    revisado_por TEXT NULL,
    revisado_en TEXT NULL,
    review_notas TEXT NULL,
    fichador_absence_id INTEGER NULL,         -- fila espejo en time_clock_absences
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rrhh_ausencias_empleado ON rrhh_ausencias (empleado_id, estado);
CREATE INDEX IF NOT EXISTS idx_rrhh_ausencias_fechas ON rrhh_ausencias (fecha_inicio, fecha_fin);

CREATE TABLE IF NOT EXISTS rrhh_evaluaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    empleado_id INTEGER NOT NULL,
    evaluador_id INTEGER NULL,           -- rrhh_empleados.id
    fecha TEXT NOT NULL,
    periodo TEXT NOT NULL,               -- p.ej. 'S1 2026'
    puntuacion INTEGER NOT NULL DEFAULT 5, -- 1..10
    comentarios TEXT NULL,
    plan_mejora TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rrhh_evaluaciones_empleado ON rrhh_evaluaciones (empleado_id, fecha);

CREATE TABLE IF NOT EXISTS rrhh_evaluacion_objetivos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    evaluacion_id INTEGER NOT NULL,
    titulo TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'parcial', -- cumplido|parcial|no_cumplido
    orden INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_rrhh_objetivos_evaluacion ON rrhh_evaluacion_objetivos (evaluacion_id);

CREATE TABLE IF NOT EXISTS rrhh_notas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    empleado_id INTEGER NOT NULL,
    autor TEXT NULL,
    nota TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rrhh_notas_empleado ON rrhh_notas (empleado_id);

CREATE TABLE IF NOT EXISTS rrhh_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    empleado_id INTEGER NOT NULL,
    campo TEXT NOT NULL,
    valor_anterior TEXT NULL,
    valor_nuevo TEXT NULL,
    usuario TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rrhh_audit_empleado ON rrhh_audit_log (empleado_id, created_at);

CREATE TABLE IF NOT EXISTS rrhh_festivos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    fecha TEXT NOT NULL UNIQUE,          -- 'YYYY-MM-DD'
    nombre TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS rrhh_settings (
    clave TEXT PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO rrhh_settings (clave, valor)
SELECT 'dias_vacaciones_default', '23' WHERE NOT EXISTS (SELECT 1 FROM rrhh_settings WHERE clave = 'dias_vacaciones_default');
INSERT INTO rrhh_settings (clave, valor)
SELECT 'alerta_dias_contrato', '30' WHERE NOT EXISTS (SELECT 1 FROM rrhh_settings WHERE clave = 'alerta_dias_contrato');
INSERT INTO rrhh_settings (clave, valor)
SELECT 'alerta_dias_prueba', '15' WHERE NOT EXISTS (SELECT 1 FROM rrhh_settings WHERE clave = 'alerta_dias_prueba');

INSERT INTO rrhh_departamentos (nombre, descripcion, color)
SELECT 'Dirección', 'Dirección general y gerencia', '#0f172a' WHERE NOT EXISTS (SELECT 1 FROM rrhh_departamentos WHERE nombre = 'Dirección');
INSERT INTO rrhh_departamentos (nombre, descripcion, color)
SELECT 'Administración', 'Administración, finanzas y RRHH', '#6366f1' WHERE NOT EXISTS (SELECT 1 FROM rrhh_departamentos WHERE nombre = 'Administración');
INSERT INTO rrhh_departamentos (nombre, descripcion, color)
SELECT 'Comercial', 'Ventas y atención a clientes', '#059669' WHERE NOT EXISTS (SELECT 1 FROM rrhh_departamentos WHERE nombre = 'Comercial');
INSERT INTO rrhh_departamentos (nombre, descripcion, color)
SELECT 'Operaciones', 'Producción y servicios', '#d97706' WHERE NOT EXISTS (SELECT 1 FROM rrhh_departamentos WHERE nombre = 'Operaciones');
INSERT INTO rrhh_departamentos (nombre, descripcion, color)
SELECT 'IT', 'Sistemas y tecnología', '#0284c7' WHERE NOT EXISTS (SELECT 1 FROM rrhh_departamentos WHERE nombre = 'IT');

INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-01-01', 'Año Nuevo' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-01-01');
INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-01-06', 'Epifanía del Señor' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-01-06');
INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-04-03', 'Viernes Santo' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-04-03');
INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-05-01', 'Fiesta del Trabajo' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-05-01');
INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-08-15', 'Asunción de la Virgen' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-08-15');
INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-10-12', 'Fiesta Nacional de España' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-10-12');
INSERT INTO rrhh_festivos (fecha, nombre) SELECT '2026-12-25', 'Navidad' WHERE NOT EXISTS (SELECT 1 FROM rrhh_festivos WHERE fecha = '2026-12-25');
