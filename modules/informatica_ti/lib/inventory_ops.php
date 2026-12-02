<?php

declare(strict_types=1);

/**
 * Informatica TI - Inventario (activos, proveedores, software, documentos).
 *
 * Catalogos, helpers de presentacion y el esquema defensivo de las tres
 * tablas nuevas (mod_it_suppliers, mod_it_client_software, mod_it_documents)
 * mas las columnas nuevas de mod_it_assets. Sigue el mismo patron que
 * lib/maintenance_ops.php y lib/licenses_inventory.php: CREATE TABLE IF NOT
 * EXISTS por si la instalacion no paso por las migraciones, y una comprobacion
 * de columnas para mod_it_assets porque ALTER TABLE no admite "IF NOT EXISTS"
 * de forma portable entre MySQL y SQLite.
 */

/**
 * Catalogo de tipos de activo. La clave es lo que se guarda en
 * mod_it_assets.asset_type; la etiqueta es lo que ve el usuario. Cualquier
 * valor fuera de este catalogo (datos historicos, un tipo libre antiguo)
 * se sigue mostrando tal cual gracias a it_asset_type_label().
 */
function it_inventory_asset_type_catalog(): array
{
    return [
        'ordenador' => 'Ordenador',
        'dispositivo_red' => 'Dispositivo de red',
        'telefono' => 'Teléfono',
        'monitor' => 'Monitor',
        'impresora' => 'Impresora',
        'bastidor' => 'Bastidor / Rack',
        'servidor' => 'Servidor',
        'otro' => 'Otro',
    ];
}

function it_inventory_asset_type_label(string $type): string
{
    $type = strtolower(trim($type));
    $catalog = it_inventory_asset_type_catalog();
    if (isset($catalog[$type])) {
        return $catalog[$type];
    }

    return $type !== '' ? ucfirst($type) : 'Sin tipo';
}

function it_inventory_asset_status_catalog(): array
{
    return [
        'activo' => 'Activo',
        'en_reparacion' => 'En reparación',
        'baja' => 'Baja',
    ];
}

function it_inventory_supplier_category_catalog(): array
{
    return [
        'hardware' => 'Hardware',
        'software' => 'Software',
        'conectividad' => 'Conectividad / ISP',
        'hosting' => 'Hosting / Cloud',
        'otro' => 'Otro',
    ];
}

function it_inventory_software_category_catalog(): array
{
    return [
        'sistema_operativo' => 'Sistema operativo',
        'ofimatica' => 'Ofimática',
        'seguridad' => 'Seguridad / Antivirus',
        'diseño' => 'Diseño / Creatividad',
        'contabilidad' => 'Contabilidad / Gestión',
        'comunicacion' => 'Comunicación',
        'vertical' => 'Software vertical',
        'otro' => 'Otro',
    ];
}

function it_inventory_software_install_type_catalog(): array
{
    return [
        'perpetua' => 'Licencia perpetua',
        'suscripcion' => 'Suscripción',
        'freeware' => 'Gratuito',
        'trial' => 'Prueba',
    ];
}

function it_inventory_software_status_catalog(): array
{
    return [
        'activo' => 'Activo',
        'expirado' => 'Expirado',
        'desinstalado' => 'Desinstalado',
    ];
}

function it_inventory_document_type_catalog(): array
{
    return [
        'manual' => 'Manual',
        'contrato' => 'Contrato',
        'factura' => 'Factura',
        'configuracion' => 'Configuración / Export',
        'runbook' => 'Runbook / Procedimiento',
        'red' => 'Datos de red',
        'otro' => 'Otro',
    ];
}

function it_inventory_document_status_catalog(): array
{
    return [
        'vigente' => 'Vigente',
        'obsoleto' => 'Obsoleto',
    ];
}

/**
 * Tono de insignia (ui_badge_classes) para un estado de dominio. Centralizado
 * aqui para que activos/software/documentos hablen el mismo idioma visual:
 * verde = operativo, ambar = atencion, rojo = de baja/expirado, gris = neutro.
 */
function it_inventory_status_tone(string $status): string
{
    $status = strtolower(trim($status));

    return match ($status) {
        'activo', 'vigente' => 'success',
        'en_reparacion', 'expirado' => 'warning',
        'baja', 'desinstalado' => 'danger',
        default => 'neutral',
    };
}

/**
 * Asegura el esquema defensivo de las tablas NUEVAS del inventario. No toca
 * mod_it_assets (eso lo hace it_inventory_ensure_asset_columns): esta funcion
 * solo crea tablas que no dependen de una migracion previa sobre una tabla ya
 * existente.
 */
function it_inventory_ensure_schema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_suppliers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                category TEXT NOT NULL DEFAULT 'otro',
                contact_name TEXT,
                phone TEXT,
                email TEXT,
                website_url TEXT,
                notes TEXT,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_by INTEGER,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_suppliers_active ON mod_it_suppliers(is_active)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_suppliers_category ON mod_it_suppliers(category)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_client_software (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                asset_id INTEGER,
                license_catalog_id INTEGER,
                assigned_user_id INTEGER,
                software_name TEXT NOT NULL,
                publisher TEXT,
                version TEXT,
                category TEXT NOT NULL DEFAULT 'otro',
                install_type TEXT NOT NULL DEFAULT 'perpetua',
                seats INTEGER NOT NULL DEFAULT 1,
                expires_at TEXT,
                status TEXT NOT NULL DEFAULT 'activo',
                notes TEXT,
                created_by INTEGER,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_software_client ON mod_it_client_software(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_software_asset ON mod_it_client_software(asset_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_software_expires ON mod_it_client_software(expires_at)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_software_status ON mod_it_client_software(status)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_documents (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                asset_id INTEGER,
                assigned_user_id INTEGER,
                title TEXT NOT NULL,
                doc_type TEXT NOT NULL DEFAULT 'otro',
                external_url TEXT,
                notes TEXT,
                status TEXT NOT NULL DEFAULT 'vigente',
                created_by INTEGER,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_documents_client ON mod_it_documents(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_documents_asset ON mod_it_documents(asset_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_documents_type ON mod_it_documents(doc_type)");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_suppliers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(180) NOT NULL,
                category VARCHAR(30) NOT NULL DEFAULT 'otro',
                contact_name VARCHAR(180) NULL,
                phone VARCHAR(60) NULL,
                email VARCHAR(180) NULL,
                website_url VARCHAR(255) NULL,
                notes TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_suppliers_active (is_active),
                KEY idx_it_suppliers_category (category)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_client_software (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                asset_id INT UNSIGNED NULL,
                license_catalog_id INT UNSIGNED NULL,
                assigned_user_id INT UNSIGNED NULL,
                software_name VARCHAR(180) NOT NULL,
                publisher VARCHAR(180) NULL,
                version VARCHAR(80) NULL,
                category VARCHAR(30) NOT NULL DEFAULT 'otro',
                install_type VARCHAR(20) NOT NULL DEFAULT 'perpetua',
                seats INT NOT NULL DEFAULT 1,
                expires_at DATE NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'activo',
                notes TEXT NULL,
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_client_software_client (client_id),
                KEY idx_it_client_software_asset (asset_id),
                KEY idx_it_client_software_expires (expires_at),
                KEY idx_it_client_software_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_documents (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                asset_id INT UNSIGNED NULL,
                assigned_user_id INT UNSIGNED NULL,
                title VARCHAR(220) NOT NULL,
                doc_type VARCHAR(30) NOT NULL DEFAULT 'otro',
                external_url VARCHAR(500) NULL,
                notes TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'vigente',
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_documents_client (client_id),
                KEY idx_it_documents_asset (asset_id),
                KEY idx_it_documents_type (doc_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $ready = true;
}

/**
 * Se asegura de que mod_it_assets tenga las columnas de inventario nuevas.
 * ALTER TABLE ... ADD COLUMN no admite "IF NOT EXISTS" de forma portable
 * (MariaDB si, MySQL < 8.0.29 no), asi que se comprueba antes por catalogo,
 * igual que ya hace GestorModulos::asegurarColumnasMigracionesModulo() para
 * su propia tabla de control.
 */
function it_inventory_ensure_asset_columns(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $existing = [];
    if ($driver === 'sqlite') {
        $cols = $pdo->query('PRAGMA table_info(mod_it_assets)');
        foreach (($cols ? $cols->fetchAll(PDO::FETCH_ASSOC) : []) ?: [] as $col) {
            $existing[strtolower((string) ($col['name'] ?? ''))] = true;
        }
    } else {
        $cols = $pdo->query('SHOW COLUMNS FROM mod_it_assets');
        foreach (($cols ? $cols->fetchAll(PDO::FETCH_ASSOC) : []) ?: [] as $col) {
            $existing[strtolower((string) ($col['Field'] ?? ''))] = true;
        }
    }

    if ($existing === []) {
        // La tabla ni siquiera existe todavia: la crea it_maintenance_ensure_schema().
        $ready = true;
        return;
    }

    $wanted = $driver === 'sqlite'
        ? [
            'manufacturer' => 'TEXT',
            'model' => 'TEXT',
            'asset_tag' => 'TEXT',
            'ip_address' => 'TEXT',
            'mac_address' => 'TEXT',
            'purchase_date' => 'TEXT',
            'purchase_cost' => 'REAL',
            'warranty_expires_at' => 'TEXT',
            'assigned_user_id' => 'INTEGER',
            'supplier_id' => 'INTEGER',
        ]
        : [
            'manufacturer' => 'VARCHAR(120) NULL',
            'model' => 'VARCHAR(120) NULL',
            'asset_tag' => 'VARCHAR(80) NULL',
            'ip_address' => 'VARCHAR(80) NULL',
            'mac_address' => 'VARCHAR(80) NULL',
            'purchase_date' => 'DATE NULL',
            'purchase_cost' => 'DECIMAL(10,2) NULL',
            'warranty_expires_at' => 'DATE NULL',
            'assigned_user_id' => 'INT UNSIGNED NULL',
            'supplier_id' => 'INT UNSIGNED NULL',
        ];

    foreach ($wanted as $column => $definition) {
        if (isset($existing[$column])) {
            continue;
        }
        $pdo->exec("ALTER TABLE mod_it_assets ADD COLUMN {$column} {$definition}");
    }

    $ready = true;
}

/**
 * Usuarios activos para los selects de "Responsable". Reutiliza la tabla
 * core `users` (id, name) igual que el resto del CRM (booking, calendario,
 * proyectos, etc.).
 *
 * El valor activo de `users.status` es 'active', EN INGLÉS: así lo escriben
 * actions/usuarios/{create,update}.php, así lo cuenta actions/usuarios/list.php
 * y así lo lee views/usuarios.php. Esta función filtraba por 'activo' y por
 * tanto no devolvía a NADIE en una instalación real; los tres selects de
 * responsable (Mantenimiento, Software, Documentos) salían vacíos sin dar la
 * cara, porque el try/catch de cada vista se tragaba el hueco.
 *
 * Se usa COALESCE con el mismo valor por defecto que el resto del CRM
 * (`$user['status'] ?? 'active'`): una fila sin estado cuenta como activa, no
 * desaparece.
 */
function it_inventory_fetch_assignable_users(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("SELECT id, name FROM users WHERE COALESCE(status, 'active') = 'active' ORDER BY name ASC LIMIT 500");
    } catch (Throwable $e) {
        // Una instalación sin la columna no debe dejar el select vacío.
        $stmt = false;
    }
    if (!$stmt) {
        $stmt = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 500');
    }

    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function it_inventory_fetch_suppliers(PDO $pdo, bool $onlyActive = true): array
{
    $where = $onlyActive ? 'WHERE is_active = 1' : '';
    $stmt = $pdo->query("SELECT id, name, category FROM mod_it_suppliers {$where} ORDER BY name ASC LIMIT 500");

    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}
