-- Lista de espera de vehículos · esquema SQLite (equivalente al de MySQL).
-- Las dos variantes se mantienen a la vez; el core elige por driver.

CREATE TABLE IF NOT EXISTS lev_entradas (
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

    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT NULL
);

CREATE INDEX IF NOT EXISTS lev_entradas_estado ON lev_entradas (estado, prioridad);
CREATE INDEX IF NOT EXISTS lev_entradas_plazo ON lev_entradas (plazo_fecha);
CREATE INDEX IF NOT EXISTS lev_entradas_cliente ON lev_entradas (cliente_id);
CREATE INDEX IF NOT EXISTS lev_entradas_tel ON lev_entradas (cli_tel_norm);
CREATE INDEX IF NOT EXISTS lev_entradas_activas ON lev_entradas (deleted_at, created_at);

CREATE TABLE IF NOT EXISTS lev_adjuntos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entrada_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    ruta TEXT NOT NULL,
    mime TEXT NULL,
    tamano INTEGER NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS lev_adjuntos_entrada ON lev_adjuntos (entrada_id);

CREATE TABLE IF NOT EXISTS lev_ajustes (
    clave TEXT NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
