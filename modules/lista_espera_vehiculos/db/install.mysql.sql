-- Lista de espera de vehículos · esquema MySQL/MariaDB.
-- Prefijo `lev_` para evitar colisiones con otros módulos.
-- El troceador del core parte por cada `;` de línea: no usar `;` dentro de literales.

CREATE TABLE IF NOT EXISTS lev_entradas (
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

    -- Auditoría / soft-delete
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,

    PRIMARY KEY (id),
    KEY lev_entradas_estado (estado, prioridad),
    KEY lev_entradas_plazo (plazo_fecha),
    KEY lev_entradas_cliente (cliente_id),
    KEY lev_entradas_tel (cli_tel_norm),
    KEY lev_entradas_activas (deleted_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lev_adjuntos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    entrada_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(190) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NULL,
    tamano INT UNSIGNED NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY lev_adjuntos_entrada (entrada_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lev_ajustes (
    clave VARCHAR(64) NOT NULL,
    valor TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
