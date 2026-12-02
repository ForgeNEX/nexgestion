<?php
/**
 * NEX Obras · gob_rrhh — lib del módulo RRHH de obra.
 *
 * Carga la lib compartida de la suite (gob_base, dependencia dura) y define los
 * catálogos de dominio RRHH (renombrados del monolito gestion_obras con prefijo
 * gobh_) más el motor propio: gobh_recalcular_coste_hora, que lee gob_fichajes
 * + gob_trabajadores (propias) y ESCRIBE gob_categorias de gob_base — contrato
 * pactado con base (gob_coste_hora la lee para el motor de presupuestos).
 */

require_once __DIR__ . '/../gob_base/lib.php';

if (defined('GOBH_RRHH_LIB')) return;
define('GOBH_RRHH_LIB', 1);

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS DE DOMINIO RRHH
// Claves = enums/defaults exactos de db/install.sqlite.sql.
// ═══════════════════════════════════════════════════════════════════════════

function gobh_estados_trabajador(): array {
    return gob_catalog('rrhh.estados_trabajador', [
        'activo'   => ['label' => 'Activo',   'color' => 'emerald'],
        'baja'     => ['label' => 'Baja',     'color' => 'rose'],
        'inactivo' => ['label' => 'Inactivo', 'color' => 'slate'],
    ]);
}

function gobh_tipos_fichaje(): array {
    return gob_catalog('rrhh.tipos_fichaje', [
        'normal' => ['label' => 'Normal', 'color' => 'blue'],
        'extra'  => ['label' => 'Extra',  'color' => 'orange'],
    ]);
}

function gobh_estados_parte(): array {
    return gob_catalog('rrhh.estados_parte', [
        'pendiente' => ['label' => 'Pendiente', 'color' => 'amber'],
        'validado'  => ['label' => 'Validado',  'color' => 'emerald'],
    ]);
}

function gobh_tipos_ausencia(): array {
    return gob_catalog('rrhh.tipos_ausencia', [
        'vacaciones' => ['label' => 'Vacaciones', 'color' => 'sky'],
        'baja'       => ['label' => 'Baja',       'color' => 'rose'],
        'permiso'    => ['label' => 'Permiso',    'color' => 'violet'],
    ]);
}

function gobh_estados_prl(): array {
    return gob_catalog('rrhh.estados_prl', [
        'vigente'   => ['label' => 'Vigente',   'color' => 'emerald'],
        'caducada'  => ['label' => 'Caducada',  'color' => 'red'],
        'pendiente' => ['label' => 'Pendiente', 'color' => 'amber'],
    ]);
}

function gobh_estados_aprobacion_ausencia(): array {
    return gob_catalog('rrhh.estados_aprobacion_ausencia', [
        'pendiente' => ['label' => 'Pendiente',  'color' => 'amber'],
        'aprobada'  => ['label' => 'Aprobada',   'color' => 'emerald'],
        'rechazada' => ['label' => 'Rechazada',  'color' => 'rose'],
    ]);
}

function gobh_tipos_documento_trabajador(): array {
    return gob_catalog('rrhh.tipos_documento_trabajador', [
        'contrato'    => ['label' => 'Contrato',    'color' => 'indigo'],
        'dni'         => ['label' => 'DNI/NIE',     'color' => 'slate'],
        'certificado' => ['label' => 'Certificado', 'color' => 'emerald'],
        'formacion'   => ['label' => 'Formación',   'color' => 'sky'],
        'otro'        => ['label' => 'Otro',        'color' => 'slate'],
    ]);
}

function gobh_severidades_incidencia(): array {
    return gob_catalog('rrhh.severidades_incidencia', [
        'baja'    => ['label' => 'Baja',    'color' => 'slate'],
        'media'   => ['label' => 'Media',   'color' => 'amber'],
        'alta'    => ['label' => 'Alta',    'color' => 'rose'],
    ]);
}

// ═══════════════════════════════════════════════════════════════════════════
// PERMISOS · comprobación NO bloqueante para mostrar/ocultar UI condicional
// (gob_require() de gob_base corta la vista; aquí necesitamos un booleano).
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Igual que gob_require() pero sin cortar la ejecución: para condicionar
 * botones (p.ej. aprobar/rechazar ausencias) al permiso real del grupo del
 * usuario. En preview standalone (sin GestorModulos/auth real) siempre true.
 */
function gobh_can(string $permission): bool {
    if (!class_exists('\\App\\Modulos\\GestorModulos') || !function_exists('auth_get_current_user')) {
        return true; // Preview standalone: acceso total.
    }
    try {
        $pdo  = $GLOBALS['pdo'] ?? null;
        $user = gob_current_user();
        $groupId = isset($user['group_id']) ? (int)$user['group_id'] : null;
        $gestor = new \App\Modulos\GestorModulos($pdo, realpath(__DIR__ . '/../../') ?: null);
        return $gestor->tienePermiso('gob_rrhh', $permission, $groupId);
    } catch (Throwable $e) {
        return false;
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// UX · Escape en los <input type="date"> del módulo
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Bloquea el comportamiento NATIVO del navegador por el que pulsar Escape
 * dentro de un input[type=date] BORRA lo que se había escrito (Chrome/Edge
 * revierten el valor al cerrar el selector). Aquí Escape solo cierra el
 * selector: se conserva el valor y el foco se queda en el campo.
 *
 * Detalles de implementación (leer antes de tocar):
 *  - Delegación en `document` en fase de CAPTURA: sobrevive a los swaps de
 *    HTMX (la región se reemplaza entera y un listener por input se perdería)
 *    y llega antes que el manejador por defecto.
 *  - Acotado al módulo: solo actúa si el input cuelga de un contenedor
 *    [data-module-root="gob_rrhh"], nunca sobre el resto del CRM.
 *  - Guard versionado en window: el shell del core NO se recarga al navegar,
 *    así que un guard booleano dejaría congelada la primera versión del
 *    script; con la versión en la clave, una corrección sí llega al usuario.
 *  - Red de seguridad: además de preventDefault, se restaura el valor en el
 *    siguiente tick por si algún navegador lo limpia fuera del evento.
 */
function gobh_date_esc_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobh-date-esc">
(function () {
  var V = '1.2.0';
  if (window.__gobhDateEscInit === V) return;
  window.__gobhDateEscInit = V;
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' && e.key !== 'Esc' && e.keyCode !== 27) return;
    var t = e.target;
    if (!t || t.tagName !== 'INPUT' || String(t.type).toLowerCase() !== 'date') return;
    if (!t.closest || !t.closest('[data-module-root="gob_rrhh"]')) return;
    var v = t.value;
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();
    setTimeout(function () {
      if (t.value !== v) t.value = v;   // el navegador lo limpió: se restaura
      try { t.focus(); } catch (err) {}  // el foco no se pierde al cerrar el selector
    }, 0);
  }, true);
})();
</script>
HTML;
}

// ═══════════════════════════════════════════════════════════════════════════
// MOTOR · Coste/hora real por categoría desde fichajes
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Por categoría: media PONDERADA POR HORAS del coste/hora individual de sus
 * trabajadores sobre los fichajes de los últimos 90 días. Solo se actualizan
 * las categorías con fichajes en ese periodo. Trabajadores con coste_hora <= 0
 * (sin dato) no aportan a la media, para no falsearla a la baja.
 * ESCRIBE gob_categorias (tabla de gob_base): contrato con base — es la fuente
 * de gob_coste_hora() que consume el motor de presupuestos.
 * Devuelve el nº de categorías actualizadas.
 */
function gobh_recalcular_coste_hora(PDO $pdo): int
{
    $rows = $pdo->query("SELECT t.categoria, SUM(f.horas * t.coste_hora) / SUM(f.horas) AS media
                           FROM gob_fichajes f
                           JOIN gob_trabajadores t ON t.id = f.trabajador_id
                          WHERE date(f.fecha) >= " . gob_sql_date_add_days($pdo, -90) . " AND f.horas > 0 AND t.coste_hora > 0
                          GROUP BY t.categoria")->fetchAll(PDO::FETCH_ASSOC);

    $n   = 0;
    $upd = $pdo->prepare("UPDATE gob_categorias SET coste_hora_real = ?, updated_at = " . gob_sql_now($pdo) . " WHERE nombre = ?");
    $ins = $pdo->prepare("INSERT INTO gob_coste_hora_historico (categoria, coste_hora, fecha) VALUES (?,?,?)");
    $hoy = date('Y-m-d');
    foreach ($rows as $r) {
        $media = round((float)$r['media'], 2);
        $upd->execute([$media, (string)$r['categoria']]);
        if ($upd->rowCount() > 0) {
            $n++; // solo cuenta si la categoría existe en el maestro
            // Histórico de evolución (una fila por categoría/fecha de recálculo).
            try { $ins->execute([(string)$r['categoria'], $media, $hoy]); } catch (Throwable $e) {}
        }
    }
    return $n;
}

/**
 * Coste/hora efectivo de un trabajador para imputación de mano de obra:
 * 1) override individual en gob_coste_hora_trabajador si existe (prioridad),
 * 2) si no, el coste_hora propio de gob_trabajadores (comportamiento previo).
 */
function gobh_coste_hora_trabajador(PDO $pdo, int $trabajadorId, float $costeBase): float {
    if (!gob_table_exists($pdo, 'gob_coste_hora_trabajador')) return $costeBase;
    try {
        $st = $pdo->prepare("SELECT coste_hora FROM gob_coste_hora_trabajador WHERE trabajador_id = ?");
        $st->execute([$trabajadorId]);
        $v = $st->fetchColumn();
        if ($v !== false && $v !== null && (float)$v > 0) return (float)$v;
    } catch (Throwable $e) {}
    return $costeBase;
}

// ═══════════════════════════════════════════════════════════════════════════
// MIGRACIÓN IDEMPOTENTE · columnas/tablas nuevas sobre una instalación previa
// (mismo patrón que gob_clients_ensure_columns de gob_base y
// gobs_oportunidades_ensure_columns de gob_seguimientos). Segura de llamar en
// cada vista/acción: cachea con static $done y no rompe si faltan permisos
// de ALTER (el módulo sigue funcionando con las columnas antiguas).
// ═══════════════════════════════════════════════════════════════════════════

function gobh_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $mysql = gob_is_mysql($pdo);

    // ── Columnas nuevas sobre gob_ausencias (flujo de aprobación) ──────────
    try {
        $rows = $mysql
            ? $pdo->query('SHOW COLUMNS FROM gob_ausencias')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(gob_ausencias)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        $add = function (string $col, string $mysqlType, string $sqliteType) use ($pdo, $mysql, $cols) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec('ALTER TABLE gob_ausencias ADD COLUMN ' . $col . ' ' . ($mysql ? $mysqlType : $sqliteType));
            }
        };
        $add('estado', "VARCHAR(191) NOT NULL DEFAULT 'pendiente'", "TEXT NOT NULL DEFAULT 'pendiente'");
        $add('obra_id', 'INT NULL', 'INTEGER');
        $add('aprobado_by', 'INT NULL', 'INTEGER');
        $add('aprobado_at', 'TEXT NULL', 'TEXT');
        $add('motivo_rechazo', 'TEXT NULL', 'TEXT');
    } catch (Throwable $e) { /* sin permisos de ALTER u otra causa: no romper la vista */ }

    // ── Columnas nuevas sobre gob_fichajes (geo + desglose horas) ──────────
    try {
        $rows = $mysql
            ? $pdo->query('SHOW COLUMNS FROM gob_fichajes')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(gob_fichajes)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        $add = function (string $col, string $mysqlType, string $sqliteType) use ($pdo, $mysql, $cols) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec('ALTER TABLE gob_fichajes ADD COLUMN ' . $col . ' ' . ($mysql ? $mysqlType : $sqliteType));
            }
        };
        $add('hora_inicio', 'VARCHAR(8) NULL', 'TEXT');
        $add('hora_fin', 'VARCHAR(8) NULL', 'TEXT');
        $add('lat', 'DECIMAL(10,6) NULL', 'REAL');
        $add('lng', 'DECIMAL(10,6) NULL', 'REAL');
        $add('desde_app', 'INT NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0');
        $add('horas_extra', 'DECIMAL(14,2) NOT NULL DEFAULT 0', 'REAL NOT NULL DEFAULT 0');
        $add('horas_nocturnas', 'DECIMAL(14,2) NOT NULL DEFAULT 0', 'REAL NOT NULL DEFAULT 0');
        // Distancia (m) entre el fichaje y la obra, calculada al guardar: hace
        // AUDITABLE la validación de radio (antes solo salía en el toast del
        // momento y se perdía). NULL = no se pudo comprobar.
        $add('dist_obra_m', 'DECIMAL(14,2) NULL', 'REAL');
    } catch (Throwable $e) {}

    // ── Columnas nuevas sobre gob_partes (fotos + incidencia estructurada) ─
    try {
        $rows = $mysql
            ? $pdo->query('SHOW COLUMNS FROM gob_partes')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(gob_partes)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        $add = function (string $col, string $mysqlType, string $sqliteType) use ($pdo, $mysql, $cols) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec('ALTER TABLE gob_partes ADD COLUMN ' . $col . ' ' . ($mysql ? $mysqlType : $sqliteType));
            }
        };
        $add('fotos', 'TEXT NULL', 'TEXT');
        $add('incidencia', 'TEXT NULL', 'TEXT');
        $add('incidencia_severidad', 'VARCHAR(32) NULL', 'TEXT');
        // Firma digital del jefe de obra (canvas HTML5 → PNG en storage/)
        $add('firma_file', 'VARCHAR(255) NULL', 'TEXT');
        $add('firma_nombre', 'VARCHAR(191) NULL', 'TEXT');
        $add('firma_at', 'DATETIME NULL', 'TEXT');
        $add('firma_user_id', 'INT NULL', 'INTEGER');
    } catch (Throwable $e) {}

    // ── Caducidad de EPIs (cascos, arneses… tienen vida útil) ───────────────
    try {
        $rows = $mysql
            ? $pdo->query('SHOW COLUMNS FROM gob_epis')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(gob_epis)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        if ($cols && !in_array('fecha_caducidad', $cols, true)) {
            $pdo->exec('ALTER TABLE gob_epis ADD COLUMN fecha_caducidad ' . ($mysql ? 'DATE NULL' : 'TEXT'));
        }
    } catch (Throwable $e) {}

    // ── Tablas nuevas ───────────────────────────────────────────────────────
    try {
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_coste_hora_historico (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 categoria VARCHAR(191) NOT NULL,
                 coste_hora DECIMAL(14,2) NOT NULL,
                 fecha VARCHAR(191) NOT NULL,
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 KEY idx_gob_coste_hist (categoria, fecha)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_coste_hora_historico (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 categoria TEXT NOT NULL,
                 coste_hora REAL NOT NULL,
                 fecha TEXT NOT NULL,
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
        if (!$mysql) $pdo->exec("CREATE INDEX IF NOT EXISTS idx_gob_coste_hist ON gob_coste_hora_historico(categoria, fecha)");
    } catch (Throwable $e) {}

    try {
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_coste_hora_trabajador (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 trabajador_id INT NOT NULL UNIQUE,
                 coste_hora DECIMAL(14,2) NOT NULL,
                 notas TEXT,
                 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_coste_hora_trabajador (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 trabajador_id INTEGER NOT NULL UNIQUE,
                 coste_hora REAL NOT NULL,
                 notas TEXT,
                 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
    } catch (Throwable $e) {}

    try {
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_rrhh_documentos (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 trabajador_id INT NOT NULL,
                 prl_id INT NULL,
                 nombre TEXT NOT NULL,
                 tipo VARCHAR(64) NOT NULL DEFAULT 'otro',
                 version INT NOT NULL DEFAULT 1,
                 file_name TEXT,
                 notas TEXT,
                 uploaded_by INT NOT NULL DEFAULT 1,
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 KEY idx_gob_rrhh_docs_trab (trabajador_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_rrhh_documentos (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 trabajador_id INTEGER NOT NULL,
                 prl_id INTEGER NULL,
                 nombre TEXT NOT NULL,
                 tipo TEXT NOT NULL DEFAULT 'otro',
                 version INTEGER NOT NULL DEFAULT 1,
                 file_name TEXT,
                 notas TEXT,
                 uploaded_by INTEGER NOT NULL DEFAULT 1,
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
        if (!$mysql) $pdo->exec("CREATE INDEX IF NOT EXISTS idx_gob_rrhh_docs_trab ON gob_rrhh_documentos(trabajador_id)");
    } catch (Throwable $e) {}
}

// ═══════════════════════════════════════════════════════════════════════════
// MOTOR · cálculo de horas extra/nocturnas de un fichaje
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Reglas: horas que superen 8/día para el mismo trabajador+fecha (sumando
 * TODOS sus fichajes del día, no solo el que se está guardando) son extra;
 * las horas cuyo intervalo [hora_inicio,hora_fin) solapa la franja
 * nocturna 22:00–06:00 son nocturnas (requiere hora_inicio/hora_fin; si no
 * se informan, horas_nocturnas queda a 0 — no se puede derivar del total).
 * Devuelve ['extra' => float, 'nocturnas' => float].
 */
function gobh_calcular_desglose_horas(float $horasDia, float $horasFichaje, ?string $horaIni, ?string $horaFin): array {
    // Extra: si el día completo (todos los fichajes del trabajador en la fecha)
    // excede 8h, el exceso se reparte proporcionalmente a la aportación de horas
    // de ESTE fichaje sobre el total del día.
    $extraDia = max(0.0, $horasDia - 8.0);
    $extra = $horasDia > 0 ? round($extraDia * ($horasFichaje / $horasDia), 2) : 0.0;

    $noct = 0.0;
    if ($horaIni && $horaFin && preg_match('/^\d{1,2}:\d{2}$/', $horaIni) && preg_match('/^\d{1,2}:\d{2}$/', $horaFin)) {
        $ini = strtotime('1970-01-01 ' . $horaIni . ':00');
        $fin = strtotime('1970-01-01 ' . $horaFin . ':00');
        if ($fin !== false && $ini !== false) {
            if ($fin <= $ini) $fin += 86400; // turno que cruza medianoche
            $nocSecs = 0;
            // Ventana nocturna del mismo día [22:00, 30:00) (06:00 del día siguiente en segundos desde las 00:00)
            $nocIni = strtotime('1970-01-01 22:00:00');
            $nocFin = strtotime('1970-01-02 06:00:00');
            $ov1 = max(0, min($fin, $nocFin) - max($ini, $nocIni));
            $nocSecs += $ov1;
            $noct = round($nocSecs / 3600, 2);
            $noct = min($noct, $horasFichaje); // nunca más que las horas del propio fichaje
        }
    }
    return ['extra' => $extra, 'nocturnas' => $noct];
}

/**
 * Distancia en metros entre dos coordenadas (fórmula de Haversine).
 */
function gobh_distancia_metros(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $R * $c;
}

/**
 * Parsea gob_obras.geolocalizacion ("lat,lng" o texto libre — el campo NO
 * garantiza formato, ver comentario en gob_obras/db/install.sqlite.sql).
 * Devuelve [lat,lng] o null si no es parseable como coordenadas.
 */
function gobh_parse_geo_obra(?string $geo): ?array {
    if (!$geo) return null;
    if (preg_match('/^\s*(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $geo, $m)) {
        $lat = (float)$m[1]; $lng = (float)$m[2];
        if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) return [$lat, $lng];
    }
    return null;
}

/** Radio (m) admitido entre el fichaje y la obra. Ajuste de suite, configurable. */
function gobh_radio_fichaje_m(): float {
    $r = (float)gob_setting_get('gob_rrhh_radio_fichaje_m', 500);
    return $r > 0 ? $r : 500.0;
}

/**
 * Mapa [obra_id => [lat, lng]] de las obras con geolocalización PARSEABLE.
 * Degrada a [] si el módulo Obras no está instalado o la columna no existe:
 * la verificación de fichajes en obra es opcional, nunca bloquea la vista.
 */
function gobh_obras_geo_map(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    if (!gob_module_active('gob_obras') || !gob_table_exists($pdo, 'gob_obras')
        || !gob_column_exists($pdo, 'gob_obras', 'geolocalizacion')) return $cache;
    try {
        foreach ($pdo->query('SELECT id, geolocalizacion FROM gob_obras') as $r) {
            $g = gobh_parse_geo_obra((string)($r['geolocalizacion'] ?? ''));
            if ($g !== null) $cache[(int)$r['id']] = $g;
        }
    } catch (Throwable $e) {}
    return $cache;
}

/**
 * Estado de verificación por geolocalización de UN fichaje, para pintarlo en el
 * listado. Usa la distancia YA GUARDADA (dist_obra_m, calculada al guardar) y,
 * si no la hay (fichajes anteriores a la columna), la recalcula al vuelo con el
 * mapa de obras.
 *
 * @return array{estado:string, dist:?float} estado ∈ dentro|fuera|sin_geo|sin_ref
 */
function gobh_fichaje_geo_estado(array $f, array $obrasGeo, float $radioM): array {
    $dist = ($f['dist_obra_m'] ?? null) !== null ? (float)$f['dist_obra_m'] : null;
    if ($dist === null) {
        $lat = $f['lat'] ?? null; $lng = $f['lng'] ?? null;
        $obraId = (int)($f['obra_id'] ?? 0);
        if ($lat === null || $lng === null || $lat === '' || $lng === '') return ['estado' => 'sin_geo', 'dist' => null];
        if ($obraId <= 0 || !isset($obrasGeo[$obraId])) return ['estado' => 'sin_ref', 'dist' => null];
        $dist = gobh_distancia_metros((float)$lat, (float)$lng, $obrasGeo[$obraId][0], $obrasGeo[$obraId][1]);
    }
    return ['estado' => $dist <= $radioM ? 'dentro' : 'fuera', 'dist' => round($dist, 0)];
}

/** Chip visual del estado de geolocalización de un fichaje (listado). */
function gobh_geo_chip(array $geo): string {
    $base = 'inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full border text-[10.5px] font-semibold whitespace-nowrap ';
    switch ($geo['estado']) {
        case 'dentro':
            return '<span class="' . $base . 'bg-emerald-50 text-emerald-700 border-emerald-200" title="Fichaje verificado dentro del radio de la obra">'
                 . '<i data-lucide="map-pin-check" class="w-3 h-3"></i>En obra · ' . number_format((float)$geo['dist'], 0, ',', '.') . ' m</span>';
        case 'fuera':
            return '<span class="' . $base . 'bg-rose-50 text-rose-700 border-rose-200" title="Fichaje registrado fuera del radio configurado para la obra">'
                 . '<i data-lucide="map-pin-off" class="w-3 h-3"></i>Fuera · ' . number_format((float)$geo['dist'], 0, ',', '.') . ' m</span>';
        case 'sin_ref':
            return '<span class="' . $base . 'bg-slate-50 text-slate-500 border-slate-200" title="Hay coordenadas del fichaje, pero la obra no tiene una geolocalización parseable como «lat,lng»">'
                 . '<i data-lucide="map-pin" class="w-3 h-3"></i>Sin referencia</span>';
        default:
            return '<span class="text-secondary text-[11px]" title="Fichaje sin coordenadas (alta manual)">—</span>';
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// ALERTAS · caducidades PRL/EPI y desviación del coste/hora
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Usuarios que deben recibir los avisos de RRHH: los jefes de obra con usuario
 * del CRM enlazado (gob_trabajadores.es_jefe_obra + user_id) y, siempre, el
 * administrador (id 1) para que ningún aviso se quede sin destinatario.
 *
 * @return array<int,int>
 */
function gobh_responsables_ids(PDO $pdo): array {
    $ids = [1];
    try {
        foreach ($pdo->query("SELECT DISTINCT user_id FROM gob_trabajadores WHERE es_jefe_obra = 1 AND user_id IS NOT NULL AND user_id > 0") as $r) {
            $ids[] = (int)$r['user_id'];
        }
    } catch (Throwable $e) {}
    return array_values(array_unique(array_filter($ids)));
}

/**
 * Formaciones PRL y EPIs caducados o próximos a caducar.
 * @return array{dias:int, prl_caducadas:array, prl_proximas:array, epi_caducados:array, epi_proximos:array}
 */
function gobh_caducidades_resumen(PDO $pdo, ?int $dias = null): array {
    $dias = $dias ?? (int)gob_setting_get('gob_dias_alerta', 30);
    if ($dias <= 0) $dias = 30;
    $out = ['dias' => $dias, 'prl_caducadas' => [], 'prl_proximas' => [], 'epi_caducados' => [], 'epi_proximos' => []];

    try {
        $st = $pdo->query("SELECT r.id, r.formacion AS concepto, r.fecha_caducidad, t.nombre AS trabajador, r.trabajador_id
                             FROM gob_prl r LEFT JOIN gob_trabajadores t ON t.id = r.trabajador_id
                            WHERE r.fecha_caducidad IS NOT NULL AND date(r.fecha_caducidad) < " . gob_sql_today($pdo) . "
                            ORDER BY date(r.fecha_caducidad) ASC");
        $out['prl_caducadas'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $st = $pdo->query("SELECT r.id, r.formacion AS concepto, r.fecha_caducidad, t.nombre AS trabajador, r.trabajador_id
                             FROM gob_prl r LEFT JOIN gob_trabajadores t ON t.id = r.trabajador_id
                            WHERE r.fecha_caducidad IS NOT NULL AND date(r.fecha_caducidad) >= " . gob_sql_today($pdo) . "
                              AND date(r.fecha_caducidad) <= " . gob_sql_date_add_days($pdo, $dias) . "
                            ORDER BY date(r.fecha_caducidad) ASC");
        $out['prl_proximas'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}

    // Los EPIs solo tienen caducidad desde 1.2.0 (columna nueva y opcional).
    if (gob_column_exists($pdo, 'gob_epis', 'fecha_caducidad')) {
        try {
            $st = $pdo->query("SELECT e.id, e.epi AS concepto, e.fecha_caducidad, t.nombre AS trabajador, e.trabajador_id
                                 FROM gob_epis e LEFT JOIN gob_trabajadores t ON t.id = e.trabajador_id
                                WHERE e.fecha_caducidad IS NOT NULL AND date(e.fecha_caducidad) < " . gob_sql_today($pdo) . "
                                ORDER BY date(e.fecha_caducidad) ASC");
            $out['epi_caducados'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->query("SELECT e.id, e.epi AS concepto, e.fecha_caducidad, t.nombre AS trabajador, e.trabajador_id
                                 FROM gob_epis e LEFT JOIN gob_trabajadores t ON t.id = e.trabajador_id
                                WHERE e.fecha_caducidad IS NOT NULL AND date(e.fecha_caducidad) >= " . gob_sql_today($pdo) . "
                                  AND date(e.fecha_caducidad) <= " . gob_sql_date_add_days($pdo, $dias) . "
                                ORDER BY date(e.fecha_caducidad) ASC");
            $out['epi_proximos'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
    }
    return $out;
}

/**
 * Aviso AUTOMÁTICO de caducidades PRL/EPI antes de que venzan.
 *
 * NO existe en el core un mecanismo de ejecución programada garantizado para
 * los módulos externos (includes/jobs.php se ejecuta solo si algo lo invoca:
 * no hay cron documentado que lo llame). Por eso el aviso se dispara AL ENTRAR
 * EN LA VISTA, con dos sentinelas en gob_settings para no spamear:
 *   · gobh_alert_cad_run_<userId>  → una comprobación al día POR USUARIO.
 *   · gobh_alert_cad_notificado    → una tanda de notificaciones al día en
 *     TOTAL (aunque entren diez usuarios distintos, los responsables reciben
 *     el aviso una sola vez).
 * Si algún día el core sí llama a gobh_run_daily_jobs(), esta misma función se
 * reutiliza desde ahí y las sentinelas evitan el aviso duplicado.
 *
 * @return array{dias:int, total:int, vencidos:int, proximos:int, notificado:bool, resumen:array}
 */
function gobh_alertar_caducidades(PDO $pdo, ?int $userId = null): array {
    $userId = $userId ?: gob_current_user_id();
    $hoy = date('Y-m-d');
    $res = gobh_caducidades_resumen($pdo);
    $vencidos = count($res['prl_caducadas']) + count($res['epi_caducados']);
    $proximos = count($res['prl_proximas']) + count($res['epi_proximos']);
    $out = ['dias' => $res['dias'], 'total' => $vencidos + $proximos, 'vencidos' => $vencidos,
            'proximos' => $proximos, 'notificado' => false, 'resumen' => $res];

    if ($out['total'] === 0) return $out;
    if (gob_setting_get('gobh_alert_cad_run_' . $userId) === $hoy) return $out; // ya revisado hoy por este usuario
    gob_setting_set('gobh_alert_cad_run_' . $userId, $hoy, 'system');
    if (gob_setting_get('gobh_alert_cad_notificado') === $hoy) return $out;     // los responsables ya fueron avisados hoy

    $titulo = 'PRL: ' . ($vencidos > 0 ? $vencidos . ' caducado(s)' : '') . ($vencidos > 0 && $proximos > 0 ? ' y ' : '')
            . ($proximos > 0 ? $proximos . ' por caducar en ' . $res['dias'] . ' días' : '');
    $detalle = [];
    foreach (array_merge($res['prl_caducadas'], $res['epi_caducados']) as $r) {
        $detalle[] = ($r['trabajador'] ?: '#' . $r['trabajador_id']) . ' · ' . $r['concepto'] . ' (venció ' . gob_date_es($r['fecha_caducidad']) . ')';
    }
    foreach (array_merge($res['prl_proximas'], $res['epi_proximos']) as $r) {
        $detalle[] = ($r['trabajador'] ?: '#' . $r['trabajador_id']) . ' · ' . $r['concepto'] . ' (caduca ' . gob_date_es($r['fecha_caducidad']) . ')';
    }
    $msg = implode(' | ', array_slice($detalle, 0, 8)) . (count($detalle) > 8 ? ' …y ' . (count($detalle) - 8) . ' más' : '');
    foreach (gobh_responsables_ids($pdo) as $uid) {
        gob_notify($uid, 'alerta', $titulo, $msg, 'router.php?view=gobh_prl');
    }
    gob_setting_set('gobh_alert_cad_notificado', $hoy, 'system');
    $out['notificado'] = true;
    return $out;
}

/**
 * Desviación del coste/hora REAL (gob_categorias.coste_hora_real, calculado de
 * fichajes) frente al ESTIMADO en los presupuestos.
 *
 * El estimado por categoría se deriva de las partidas presupuestadas con mano
 * de obra: precio_mano_obra es el importe de MO por unidad y horas_mo las horas
 * por unidad, así que el €/h presupuestado de una partida es
 * precio_mano_obra / horas_mo, y el de la categoría, la media PONDERADA por
 * horas totales (cantidad × horas_mo) de sus partidas. Solo cuentan los
 * presupuestos vivos (ni rechazados ni caducados): un presupuesto descartado no
 * es una referencia válida.
 *
 * Degrada con probe: si gob_presupuestos no está instalado devuelve
 * ['disponible' => false] y la vista lo dice, sin inventar datos.
 *
 * @return array{disponible:bool, umbral:float, filas:array, desviadas:int}
 */
function gobh_desviacion_coste_hora(PDO $pdo): array {
    $umbral = (float)gob_setting_get('gob_umbral_desviacion', 10);
    if ($umbral <= 0) $umbral = 10.0;
    $out = ['disponible' => false, 'umbral' => $umbral, 'filas' => [], 'desviadas' => 0];

    if (!gob_module_active('gob_presupuestos')
        || !gob_table_exists($pdo, 'gob_presupuesto_partidas')
        || !gob_table_exists($pdo, 'gob_presupuestos')) return $out;
    $out['disponible'] = true;

    try {
        $rows = $pdo->query("SELECT p.categoria_mo AS categoria,
                                    SUM(p.cantidad * p.horas_mo) AS horas,
                                    SUM(p.cantidad * p.precio_mano_obra) AS importe_mo
                               FROM gob_presupuesto_partidas p
                               JOIN gob_presupuestos b ON b.id = p.presupuesto_id
                              WHERE p.categoria_mo IS NOT NULL AND p.categoria_mo <> ''
                                AND p.horas_mo > 0 AND p.cantidad > 0
                                AND b.estado NOT IN ('rechazado', 'caducado')
                              GROUP BY p.categoria_mo")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return $out;
    }

    $cats = [];
    try {
        foreach ($pdo->query('SELECT nombre, label, coste_hora_real, coste_hora_convenio FROM gob_categorias') as $c) {
            $cats[(string)$c['nombre']] = $c;
        }
    } catch (Throwable $e) {}

    foreach ($rows as $r) {
        $horas = (float)$r['horas'];
        if ($horas <= 0) continue;
        $estimado = round((float)$r['importe_mo'] / $horas, 2);
        $cat  = $cats[(string)$r['categoria']] ?? null;
        $real = ($cat && $cat['coste_hora_real'] !== null && (float)$cat['coste_hora_real'] > 0) ? round((float)$cat['coste_hora_real'], 2) : null;
        if ($estimado <= 0 || $real === null) continue; // sin ambos datos no hay desviación que medir
        $desv = round(($real - $estimado) / $estimado * 100, 1);
        $supera = abs($desv) > $umbral;
        if ($supera) $out['desviadas']++;
        $out['filas'][] = [
            'categoria'  => (string)$r['categoria'],
            'label'      => (string)($cat['label'] ?? $r['categoria']),
            'estimado'   => $estimado,
            'real'       => $real,
            'horas_pres' => round($horas, 2),
            'desviacion' => $desv,
            'supera'     => $supera,
        ];
    }
    usort($out['filas'], fn($a, $b) => abs($b['desviacion']) <=> abs($a['desviacion']));
    return $out;
}

/**
 * Aviso de desviación del coste/hora real vs presupuestado, con la misma
 * política que las caducidades: una tanda al día como máximo (sentinela
 * gobh_alert_desv_notificado en gob_settings), disparada al entrar en la vista
 * de Coste/hora real porque no hay ejecución programada garantizada.
 */
function gobh_alertar_desviacion_coste(PDO $pdo, ?array $desv = null): bool {
    $desv = $desv ?? gobh_desviacion_coste_hora($pdo);
    if (!$desv['disponible'] || $desv['desviadas'] === 0) return false;
    $hoy = date('Y-m-d');
    if (gob_setting_get('gobh_alert_desv_notificado') === $hoy) return false;
    gob_setting_set('gobh_alert_desv_notificado', $hoy, 'system');

    $lineas = [];
    foreach ($desv['filas'] as $f) {
        if (!$f['supera']) continue;
        $lineas[] = $f['label'] . ': real ' . gob_money($f['real']) . '/h vs presupuestado ' . gob_money($f['estimado'])
                  . '/h (' . ($f['desviacion'] > 0 ? '+' : '') . number_format($f['desviacion'], 1, ',', '.') . '%)';
    }
    $titulo = 'Coste/hora real desviado del presupuesto en ' . $desv['desviadas'] . ' categoría(s)';
    $msg = implode(' | ', array_slice($lineas, 0, 8)) . ' · umbral ' . number_format($desv['umbral'], 1, ',', '.') . '%';
    foreach (gobh_responsables_ids($pdo) as $uid) {
        gob_notify($uid, 'alerta', $titulo, $msg, 'router.php?view=gobh_costes_mo');
    }
    return true;
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core). $key identifica el array de pasos registrado en JS con
 * window.gobhGuideSteps[$key] (cada vista vuelca su propio <script> con los
 * pasos justo antes de gobh_guide_engine_js()).
 */
function gobh_guide_button(string $key): string {
    return '<button type="button" onclick="gobhGuideStart(\'' . $key . '\')"
              class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . ' inline-flex">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM (p. ej. pertenece a otra pestaña) el
 * tooltip se muestra centrado en vez de fallar. Namespace propio (gobh) para
 * poder convivir con el motor gemelo de otros módulos gob_* en la misma sesión.
 */
function gobh_guide_engine_js(): string {
    $html = <<<'HTML'
<script data-fragment-script="gobh-guide-engine">
(function () {
  if (window.__gobhGuideEngineInit) return; window.__gobhGuideEngineInit = true;
  window.gobhGuideSteps = window.gobhGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobh-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" aria-label="Cerrar guía" class="__GBH_GUIDE_GHOST__ inline-flex">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' class="__GBH_GUIDE_SECONDARY__ inline-flex">Anterior</button>' +
          '<button type="button" data-gg="next" class="__GBH_GUIDE_PRIMARY__ inline-flex">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.gobhGuideStart = function (key) {
    var steps = window.gobhGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
    return strtr($html, [
        '__GBH_GUIDE_GHOST__' => htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES),
        '__GBH_GUIDE_SECONDARY__' => htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES),
        '__GBH_GUIDE_PRIMARY__' => htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES),
    ]);
}
