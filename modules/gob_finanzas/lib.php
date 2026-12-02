<?php
/**
 * NEX Obras · gob_finanzas/lib.php — catálogos del dominio Control financiero.
 */

require_once __DIR__ . '/../gob_base/lib.php';

if (defined('GOB_FINANZAS_LIB')) return;
define('GOB_FINANZAS_LIB', 1);

function gobf_estados_certificacion(): array {
    return gob_catalog('finanzas.estados_certificacion', [
        'emitida'   => ['label' => 'Emitida',    'color' => 'blue'],
        'aprobada'  => ['label' => 'Aprobada',   'color' => 'indigo'],
        'facturada' => ['label' => 'Facturada',  'color' => 'emerald'],
    ]);
}

/** Nº de aprobaciones distintas necesarias antes de poder facturar una certificación. */
const GOBF_CERT_APROBACIONES_REQUERIDAS = 2;

/** Tipos de justificante adjuntable a una factura RECIBIDA (gob_factura_documentos). */
function gobf_tipos_documento_factura(): array {
    return gob_catalog('finanzas.tipos_documento_factura', [
        'factura'     => ['label' => 'Factura original', 'color' => 'indigo'],
        'justificante'=> ['label' => 'Justificante de pago', 'color' => 'emerald'],
        'albaran'     => ['label' => 'Albarán',          'color' => 'sky'],
        'otro'        => ['label' => 'Otro',             'color' => 'slate'],
    ]);
}

/**
 * Tolerancias configurables del matching de conciliación bancaria.
 * Se guardan en gob_settings (grupo 'finanzas') desde el propio modal de
 * conciliación; los defaults son los valores fijos que tenía el motor antes
 * de hacerlos configurables (±0,01 € y ±5 días).
 */
function gobf_conc_tol_importe(): float {
    $v = gob_dec(gob_setting_get('gobf_conc_tol_importe', '0.01'));
    if ($v === null || $v < 0) $v = 0.01;
    return min(1000.0, round($v, 2));
}

function gobf_conc_tol_dias(): int {
    $v = (int)gob_setting_get('gobf_conc_tol_dias', 5);
    if ($v < 0) $v = 0;
    return min(365, $v);
}

function gobf_tipos_documento_cert(): array {
    return gob_catalog('finanzas.tipos_documento_cert', [
        'foto'     => ['label' => 'Foto',              'color' => 'sky'],
        'acta'     => ['label' => 'Acta',              'color' => 'indigo'],
        'medicion' => ['label' => 'Medición',          'color' => 'amber'],
        'otro'     => ['label' => 'Otro',              'color' => 'slate'],
    ]);
}

function gobf_periodicidades_contrato(): array {
    return gob_catalog('finanzas.periodicidades_contrato', [
        'mensual'    => ['label' => 'Mensual',    'color' => 'sky'],
        'trimestral' => ['label' => 'Trimestral', 'color' => 'indigo'],
        'anual'      => ['label' => 'Anual',      'color' => 'violet'],
    ]);
}

/** Nº de aprobaciones distintas ya registradas para una certificación. */
function gobf_cert_aprobaciones_count(PDO $pdo, int $certId): int {
    $st = $pdo->prepare('SELECT COUNT(*) FROM gob_certificacion_aprobaciones WHERE certificacion_id = ?');
    $st->execute([$certId]);
    return (int)$st->fetchColumn();
}

/** Avanza una fecha 'Y-m-d' según la periodicidad del contrato de mantenimiento. */
function gobf_next_fecha_periodica(string $fecha, string $periodicidad): string {
    $meses = ['mensual' => 1, 'trimestral' => 3, 'anual' => 12][$periodicidad] ?? 1;
    return date('Y-m-d', strtotime($fecha . " +$meses months"));
}

/**
 * Histórico de la doble aprobación de una o varias certificaciones:
 * [certificacion_id => [ ['user_id'=>…, 'nombre'=>…, 'fecha'=>…], … ]].
 * Se resuelve el nombre contra la tabla `users` del core con LEFT JOIN para
 * que siga funcionando si el usuario fue borrado (cae a «Usuario #id»).
 */
function gobf_cert_aprobaciones_map(PDO $pdo, array $certIds): array {
    $ids = array_values(array_unique(array_map('intval', $certIds)));
    $ids = array_filter($ids, fn($i) => $i > 0);
    if (!$ids) return [];
    $in  = implode(',', $ids);
    $out = [];
    try {
        $sql = "SELECT a.certificacion_id, a.user_id, a.fecha, u.name AS nombre
                  FROM gob_certificacion_aprobaciones a
                  LEFT JOIN users u ON u.id = a.user_id
                 WHERE a.certificacion_id IN ($in)
                 ORDER BY a.fecha, a.id";
        foreach ($pdo->query($sql) as $r) {
            $out[(int)$r['certificacion_id']][] = [
                'user_id' => (int)$r['user_id'],
                'nombre'  => trim((string)($r['nombre'] ?? '')) ?: ('Usuario #' . (int)$r['user_id']),
                'fecha'   => (string)$r['fecha'],
            ];
        }
    } catch (Throwable $e) { return []; }
    return $out;
}

/**
 * Emite la factura del ciclo vigente de un contrato de mantenimiento y avanza
 * `proxima_fecha` según la periodicidad. Núcleo COMPARTIDO por la acción manual
 * (gobf_contrato_generar) y por el procesado en lote de los contratos con
 * `auto_generar = 1` (gobf_contrato_generar_pendientes / job diario): la lógica
 * de emisión vive en un único sitio.
 *
 * Devuelve ['ok'=>bool, 'msg'=>string, 'numero'?, 'factura_id'?, 'total'?, 'proxima_fecha'?].
 * NO abre transacción si ya hay una activa (el llamante puede envolver el lote).
 */
function gobf_contrato_emitir_ciclo(PDO $pdo, int $contratoId): array {
    $c = $contratoId > 0 ? gob_fetch('gob_contratos_mantenimiento', $contratoId) : null;
    if (!$c) return ['ok' => false, 'msg' => 'Contrato no encontrado.'];
    if (!(int)$c['activo']) return ['ok' => false, 'msg' => 'El contrato está inactivo.'];
    if (!gob_fetch('clients', (int)$c['client_id'])) return ['ok' => false, 'msg' => 'El cliente del contrato ya no existe.'];

    $base   = round((float)$c['importe'], 2);
    $ivaPct = (float)$c['iva_pct'];
    $iva    = round($base * $ivaPct / 100, 2);
    $total  = round($base + $iva, 2);
    $hoy    = date('Y-m-d');
    $fechaCiclo = (string)$c['proxima_fecha'];
    $vence  = date('Y-m-d', strtotime($fechaCiclo . ' +30 days'));

    $propia = !$pdo->inTransaction();
    try {
        if ($propia) $pdo->beginTransaction();

        $numero = gob_next_number($pdo, 'FAC');
        $pdo->prepare("INSERT INTO gob_facturas (numero, direccion, client_id, obra_id, concepto, base, iva_pct, iva, total, forma_pago, estado, fecha, vencimiento)
                       VALUES (?, 'emitida', ?, ?, ?, ?, ?, ?, ?, 'transferencia', 'emitida', ?, ?)")
            ->execute([$numero, (int)$c['client_id'], $c['obra_id'] ?: null,
                       'Mantenimiento · ' . $c['concepto'] . ' (' . (gobf_periodicidades_contrato()[$c['periodicidad']]['label'] ?? $c['periodicidad']) . ')',
                       $base, $ivaPct, $iva, $total, $fechaCiclo <= $hoy ? $hoy : $fechaCiclo, $vence]);
        $facId = (int)$pdo->lastInsertId();

        $nextFecha = gobf_next_fecha_periodica($fechaCiclo, (string)$c['periodicidad']);
        $pdo->prepare('UPDATE gob_contratos_mantenimiento SET proxima_fecha=? WHERE id=?')->execute([$nextFecha, $contratoId]);

        if ($propia) $pdo->commit();
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'Error al generar la factura del ciclo: ' . $e->getMessage()];
    }

    gob_audit('finanzas', 'gob_contratos_mantenimiento', $contratoId, 'generar_ciclo', 'proxima_fecha', $fechaCiclo, $nextFecha);
    gob_audit('finanzas', 'gob_facturas', $facId, 'crear', 'numero', null, $numero);

    return [
        'ok' => true,
        'msg' => 'Factura ' . $numero . ' emitida por ' . gob_money($total) . '. Próximo ciclo: ' . gob_date_es($nextFecha) . '.',
        'numero' => $numero, 'factura_id' => $facId, 'total' => $total, 'proxima_fecha' => $nextFecha,
    ];
}

/**
 * Contratos activos con auto_generar=1 cuyo ciclo ya venció (proxima_fecha <= hoy).
 * Es la cola de "pendientes" que procesa el botón «Generar todas las pendientes».
 */
function gobf_contratos_auto_pendientes(PDO $pdo): array {
    try {
        $st = $pdo->prepare('SELECT * FROM gob_contratos_mantenimiento
                              WHERE activo = 1 AND COALESCE(auto_generar,0) = 1 AND proxima_fecha <= ?
                              ORDER BY proxima_fecha, id');
        $st->execute([date('Y-m-d')]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/**
 * Auto-crea las tablas de la ola 2026-07-27 (documentos/aprobaciones de
 * certificación, recordatorios de factura, contratos de mantenimiento) y
 * añade las columnas de conciliación bancaria a gob_tesoreria si el core aún
 * no las tiene instaladas (mismo patrón que gobk_categorias_material_ensure_schema
 * en gob_compras: idempotente, silenciosa, una vez por proceso).
 */
function gobf_ensure_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';

    $tables = [
        'gob_certificacion_documentos' => $mysql
            ? "CREATE TABLE IF NOT EXISTS gob_certificacion_documentos (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 certificacion_id INT NOT NULL,
                 nombre VARCHAR(191) NOT NULL,
                 tipo VARCHAR(191) NOT NULL DEFAULT 'foto',
                 version INT NOT NULL DEFAULT 1,
                 file_name VARCHAR(255),
                 notas TEXT,
                 uploaded_by INT,
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 KEY idx_gob_certdoc_cert (certificacion_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_certificacion_documentos (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 certificacion_id INTEGER NOT NULL,
                 nombre TEXT NOT NULL,
                 tipo TEXT NOT NULL DEFAULT 'foto',
                 version INTEGER NOT NULL DEFAULT 1,
                 file_name TEXT,
                 notas TEXT,
                 uploaded_by INTEGER,
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )",
        'gob_certificacion_aprobaciones' => $mysql
            ? "CREATE TABLE IF NOT EXISTS gob_certificacion_aprobaciones (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 certificacion_id INT NOT NULL,
                 user_id INT NOT NULL,
                 fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 UNIQUE KEY uq_gob_certapr (certificacion_id, user_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_certificacion_aprobaciones (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 certificacion_id INTEGER NOT NULL,
                 user_id INTEGER NOT NULL,
                 fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 UNIQUE(certificacion_id, user_id)
               )",
        'gob_factura_recordatorios' => $mysql
            ? "CREATE TABLE IF NOT EXISTS gob_factura_recordatorios (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 factura_id INT NOT NULL,
                 fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 user_id INT,
                 canal VARCHAR(32) NOT NULL DEFAULT 'registro',
                 KEY idx_gob_facrec_fac (factura_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_factura_recordatorios (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 factura_id INTEGER NOT NULL,
                 fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 user_id INTEGER,
                 canal TEXT NOT NULL DEFAULT 'registro'
               )",
        'gob_contratos_mantenimiento' => $mysql
            ? "CREATE TABLE IF NOT EXISTS gob_contratos_mantenimiento (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 client_id INT NOT NULL,
                 obra_id INT,
                 concepto VARCHAR(255) NOT NULL,
                 importe DECIMAL(14,2) NOT NULL DEFAULT 0,
                 iva_pct DECIMAL(14,2) NOT NULL DEFAULT 21,
                 periodicidad VARCHAR(32) NOT NULL DEFAULT 'mensual',
                 proxima_fecha TEXT NOT NULL,
                 activo TINYINT NOT NULL DEFAULT 1,
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 KEY idx_gob_contmant_client (client_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_contratos_mantenimiento (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 client_id INTEGER NOT NULL,
                 obra_id INTEGER,
                 concepto TEXT NOT NULL,
                 importe REAL NOT NULL DEFAULT 0,
                 iva_pct REAL NOT NULL DEFAULT 21,
                 periodicidad TEXT NOT NULL DEFAULT 'mensual',
                 proxima_fecha TEXT NOT NULL,
                 activo INTEGER NOT NULL DEFAULT 1,
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )",
        'gob_factura_documentos' => $mysql
            ? "CREATE TABLE IF NOT EXISTS gob_factura_documentos (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 factura_id INT NOT NULL,
                 nombre VARCHAR(191) NOT NULL,
                 tipo VARCHAR(191) NOT NULL DEFAULT 'factura',
                 version INT NOT NULL DEFAULT 1,
                 file_name VARCHAR(255),
                 notas TEXT,
                 uploaded_by INT,
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 KEY idx_gob_facdoc_fac (factura_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_factura_documentos (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 factura_id INTEGER NOT NULL,
                 nombre TEXT NOT NULL,
                 tipo TEXT NOT NULL DEFAULT 'factura',
                 version INTEGER NOT NULL DEFAULT 1,
                 file_name TEXT,
                 notas TEXT,
                 uploaded_by INTEGER,
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )",
    ];
    foreach ($tables as $table => $ddl) {
        try {
            $pdo->query("SELECT 1 FROM $table LIMIT 1");
        } catch (Throwable $e) {
            try { $pdo->exec($ddl); } catch (Throwable $e2) {}
        }
    }

    // Columnas de conciliación bancaria en gob_tesoreria (idempotente).
    try {
        $pdo->query('SELECT conciliado FROM gob_tesoreria LIMIT 1');
    } catch (Throwable $e) {
        try {
            $pdo->exec('ALTER TABLE gob_tesoreria ADD COLUMN conciliado ' . ($mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'));
            $pdo->exec('ALTER TABLE gob_tesoreria ADD COLUMN conciliado_ref ' . ($mysql ? 'VARCHAR(255)' : 'TEXT'));
        } catch (Throwable $e2) {}
    }

    // Flag de generación automática del ciclo en contratos de mantenimiento.
    try {
        $pdo->query('SELECT auto_generar FROM gob_contratos_mantenimiento LIMIT 1');
    } catch (Throwable $e) {
        try {
            $pdo->exec('ALTER TABLE gob_contratos_mantenimiento ADD COLUMN auto_generar ' . ($mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'));
        } catch (Throwable $e2) {}
    }
}

function gobf_direcciones_factura(): array {
    return [
        'emitida'  => ['label' => 'Emitida',  'color' => 'indigo', 'icon' => 'arrow-up-right'],
        'recibida' => ['label' => 'Recibida', 'color' => 'orange', 'icon' => 'arrow-down-left'],
    ];
}

function gobf_estados_factura(): array {
    return gob_catalog('finanzas.estados_factura', [
        'emitida'     => ['label' => 'Emitida',     'color' => 'blue'],
        'pagada'      => ['label' => 'Pagada',      'color' => 'emerald'],
        'vencida'     => ['label' => 'Vencida',     'color' => 'red'],
        'rectificada' => ['label' => 'Rectificada', 'color' => 'violet'],
    ]);
}

function gobf_condiciones_pago(): array {
    return gob_catalog('finanzas.condiciones_pago', [
        'a_entrega' => ['label' => 'A la entrega', 'color' => 'emerald'],
        'por_hito'  => ['label' => 'Por hito',     'color' => 'indigo'],
        '30_dias'   => ['label' => '30 días',      'color' => 'amber'],
        '60_dias'   => ['label' => '60 días',      'color' => 'orange'],
    ]);
}

function gobf_tipos_tesoreria(): array {
    return gob_catalog('finanzas.tipos_tesoreria', [
        'pago'     => ['label' => 'Pago',     'color' => 'rose',    'icon' => 'arrow-up-right'],
        'cobro'    => ['label' => 'Cobro',    'color' => 'emerald', 'icon' => 'arrow-down-left'],
        'deposito' => ['label' => 'Depósito', 'color' => 'sky',     'icon' => 'piggy-bank'],
    ]);
}

function gobf_estados_tesoreria(): array {
    return gob_catalog('finanzas.estados_tesoreria', [
        'previsto'  => ['label' => 'Previsto',  'color' => 'sky'],
        'realizado' => ['label' => 'Realizado', 'color' => 'emerald'],
        'vencido'   => ['label' => 'Vencido',   'color' => 'red'],
    ]);
}

function gobf_tipos_aval(): array {
    return gob_catalog('finanzas.tipos_aval', [
        'aval'             => ['label' => 'Aval',              'color' => 'indigo'],
        'fianza'           => ['label' => 'Fianza',            'color' => 'sky'],
        'garantia_bancaria'=> ['label' => 'Garantía bancaria', 'color' => 'violet'],
    ]);
}

function gobf_estados_aval(): array {
    return gob_catalog('finanzas.estados_aval', [
        'activo'   => ['label' => 'Activo',   'color' => 'emerald'],
        'renovado' => ['label' => 'Renovado', 'color' => 'blue'],
        'liberado' => ['label' => 'Liberado', 'color' => 'slate'],
    ]);
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core, ver gob_obras). $key identifica el array de pasos
 * registrado en JS con window.gobfGuideSteps[$key] (cada vista vuelca su
 * propio <script> con los pasos justo antes de gobf_guide_engine_js()).
 * Namespace JS PROPIO de este módulo (gobf) para no colisionar con el motor
 * de gob_obras (goboGuideSteps) si ambos módulos coexisten en la sesión.
 */
function gobf_guide_button(string $key): string {
    return '<button type="button" onclick="gobfGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM (p. ej. pertenece a otra pestaña) el
 * tooltip se muestra centrado en vez de fallar.
 */
function gobf_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobf-guide-engine">
(function () {
  if (window.__gobfGuideEngineInit) return; window.__gobfGuideEngineInit = true;
  window.gobfGuideSteps = window.gobfGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobf-guide-backdrop';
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
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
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

  window.gobfGuideStart = function (key) {
    var steps = window.gobfGuideSteps[key];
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
}
