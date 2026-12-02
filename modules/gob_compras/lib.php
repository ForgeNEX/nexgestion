<?php
/**
 * NEX Obras · gob_compras/lib.php — catálogos del dominio Compras
 * (troceo de gestion_obras/includes/helpers.php, tablas gob_).
 */

require_once __DIR__ . '/../gob_base/lib.php';

if (defined('GOB_COMPRAS_LIB')) return;
define('GOB_COMPRAS_LIB', 1);


// ── Compras y proveedores ────────────────────────────────────────────────────

function gobk_estados_proveedor(): array {
    return gob_catalog('compras.estados_proveedor', [
        'activo'   => ['label' => 'Activo',   'color' => 'emerald'],
        'inactivo' => ['label' => 'Inactivo', 'color' => 'slate'],
    ]);
}

/**
 * Auto-crea gob_categorias_material si el core aún no la instaló (el
 * install.*.sql del módulo solo se ejecuta al instalar/reinstalar; un módulo
 * ya instalado en producción no lo relanza solo). Idempotente y silenciosa:
 * una vez por proceso, nunca lanza.
 */
function gobk_categorias_material_ensure_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo->query('SELECT 1 FROM gob_categorias_material LIMIT 1');
        return;
    } catch (Throwable $e) {}
    try {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_categorias_material (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 nombre VARCHAR(191) NOT NULL UNIQUE,
                 label VARCHAR(191) NOT NULL,
                 color VARCHAR(32) NOT NULL DEFAULT 'slate',
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_categorias_material (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 nombre TEXT NOT NULL UNIQUE,
                 label TEXT NOT NULL,
                 color TEXT NOT NULL DEFAULT 'slate',
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
        $seed = $pdo->prepare('INSERT INTO gob_categorias_material (nombre, label, color) VALUES (?,?,?)');
        foreach ([
            ['estructura', 'Estructura', 'indigo'], ['albanileria', 'Albañilería', 'orange'],
            ['fontaneria', 'Fontanería', 'sky'], ['electricidad', 'Electricidad', 'amber'],
            ['carpinteria', 'Carpintería', 'teal'], ['pintura', 'Pintura', 'fuchsia'],
            ['aislamiento', 'Aislamiento', 'violet'], ['revestimientos', 'Revestimientos', 'lime'],
            ['general', 'General', 'slate'],
        ] as $s) {
            try { $seed->execute($s); } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {}
}

/**
 * Categorías de material (gob_categorias_material), gestionables desde
 * Catálogo de precios (crear/editar/eliminar). 'nombre' es la clave estable
 * usada por gob_catalogo.categoria y gob_materiales.categoria; cacheada por
 * petición. Si la tabla no existe (aún) o está vacía, cae a 'general'.
 */
function gobk_categorias_material(): array {
    if (!isset($GLOBALS['__go_cat_material_cache'])) {
        $pdo = $GLOBALS['pdo'];
        gobk_categorias_material_ensure_schema($pdo);
        $cache = [];
        try {
            foreach ($pdo->query('SELECT nombre, label, color FROM gob_categorias_material ORDER BY label') as $r) {
                $cache[$r['nombre']] = ['label' => $r['label'], 'color' => $r['color'] ?: 'slate'];
            }
        } catch (Throwable $e) {}
        if (!$cache) $cache = ['general' => ['label' => 'General', 'color' => 'slate']];
        $GLOBALS['__go_cat_material_cache'] = $cache;
    }
    return $GLOBALS['__go_cat_material_cache'];
}

function gobk_categorias_material_cache_clear(): void {
    unset($GLOBALS['__go_cat_material_cache']);
}

function gobk_estados_pedido(): array {
    return gob_catalog('compras.estados_pedido', [
        'borrador'  => ['label' => 'Borrador',  'color' => 'slate'],
        'enviado'   => ['label' => 'Enviado',   'color' => 'blue'],
        'recibido'  => ['label' => 'Recibido',  'color' => 'emerald'],
        'facturado' => ['label' => 'Facturado', 'color' => 'indigo'],
    ]);
}

/**
 * Orígenes de gob_pedidos: 'manual' (alta directa) o 'presupuesto' (borrador
 * auto-generado por gobp_presupuesto_aceptar al aceptar un presupuesto).
 * Compartido por el listado de pedidos y la ficha/listado de proveedores para
 * destacar visualmente esos borradores automáticos (no deben pasar
 * desapercibidos mezclados con el resto).
 */
function gobk_origenes_pedido(): array {
    return gob_catalog('compras.origenes_pedido', [
        'manual'      => ['label' => 'Manual',            'color' => 'slate'],
        'presupuesto' => ['label' => 'Desde presupuesto',  'color' => 'violet'],
    ]);
}

/**
 * Auto-crea gob_proveedor_evaluaciones si el módulo ya estaba instalado antes
 * de añadir esta tabla (mismo patrón/razón que
 * gobk_categorias_material_ensure_schema: el install.*.sql solo corre en
 * instalación/reinstalación). Idempotente y silenciosa.
 */
function gobk_proveedor_evaluaciones_ensure_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo->query('SELECT 1 FROM gob_proveedor_evaluaciones LIMIT 1');
        return;
    } catch (Throwable $e) {}
    try {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_proveedor_evaluaciones (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 proveedor_id INT NOT NULL,
                 puntualidad INT NOT NULL DEFAULT 3,
                 calidad INT NOT NULL DEFAULT 3,
                 precio INT NOT NULL DEFAULT 3,
                 comentario TEXT,
                 fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 user_id INT,
                 KEY idx_gpe_prov (proveedor_id)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_proveedor_evaluaciones (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 proveedor_id INTEGER NOT NULL,
                 puntualidad INTEGER NOT NULL DEFAULT 3,
                 calidad INTEGER NOT NULL DEFAULT 3,
                 precio INTEGER NOT NULL DEFAULT 3,
                 comentario TEXT,
                 fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 user_id INTEGER
               )");
        if (!$mysql) $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gpe_prov ON gob_proveedor_evaluaciones(proveedor_id)');
    } catch (Throwable $e) {}
}

/**
 * Recalcula gob_proveedores.puntualidad/calidad como media (redondeada 1-5)
 * del histórico de evaluaciones. Mantiene la puntuación visible en el listado
 * y usada por el comparador/motor de presupuestos en sincronía con el
 * histórico, sin tocar el eje 'precio' (que solo vive en el histórico: no
 * hay columna equivalente en gob_proveedores ni la usa ningún otro módulo).
 * Si aún no hay evaluaciones, no toca los valores manuales de la ficha.
 */
function gobk_proveedor_recalcular_score(PDO $pdo, int $proveedorId): void {
    try {
        $st = $pdo->prepare('SELECT AVG(puntualidad) AS pu, AVG(calidad) AS ca, COUNT(*) AS n FROM gob_proveedor_evaluaciones WHERE proveedor_id = ?');
        $st->execute([$proveedorId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r || (int)$r['n'] === 0) return;
        $pu = max(1, min(5, (int)round((float)$r['pu'])));
        $ca = max(1, min(5, (int)round((float)$r['ca'])));
        $pdo->prepare('UPDATE gob_proveedores SET puntualidad = ?, calidad = ? WHERE id = ?')->execute([$pu, $ca, $proveedorId]);
    } catch (Throwable $e) {}
}


// Catálogos compartidos con otras vistas del dominio (unidades del catálogo de
// materiales; estados/condiciones de factura para la vista de facturas de
// proveedor sobre gob_facturas de Finanzas).
function gobk_unidades(): array {
    return gob_catalog('presupuestos.unidades', [
        'm2' => ['label' => 'm²'],
        'm3' => ['label' => 'm³'],
        'ml' => ['label' => 'm lineal'],
        'ud' => ['label' => 'unidad'],
        'h'  => ['label' => 'hora'],
        'kg' => ['label' => 'kg'],
        'pa' => ['label' => 'partida alzada'],
    ]);
}

function gobk_condiciones_pago(): array {
    return gob_catalog('finanzas.condiciones_pago', [
        'a_entrega' => ['label' => 'A la entrega', 'color' => 'emerald'],
        'por_hito'  => ['label' => 'Por hito',     'color' => 'indigo'],
        '30_dias'   => ['label' => '30 días',      'color' => 'amber'],
        '60_dias'   => ['label' => '60 días',      'color' => 'orange'],
    ]);
}

function gobk_estados_factura(): array {
    return gob_catalog('finanzas.estados_factura', [
        'emitida'     => ['label' => 'Emitida',     'color' => 'blue'],
        'pagada'      => ['label' => 'Pagada',      'color' => 'emerald'],
        'vencida'     => ['label' => 'Vencida',     'color' => 'red'],
        'rectificada' => ['label' => 'Rectificada', 'color' => 'violet'],
    ]);
}

/**
 * Precio de material para líneas de pedido — cascada REDUCIDA de Compras:
 * tarifa preferida → tarifa más barata → 0 'manual'. (La cascada completa con
 * catálogo/histórico/banco vive en gob_presupuestos: gobp_precio_material.)
 * @return array{precio: float, fuente: string, detalle: string}
 */
function gobk_precio_material(PDO $pdo, ?int $materialId): array
{
    if ($materialId === null || $materialId <= 0) {
        return ['precio' => 0.0, 'fuente' => 'manual', 'detalle' => 'Sin material vinculado'];
    }
    try {
        $st = $pdo->prepare('SELECT t.precio, t.preferido, p.nombre FROM gob_tarifas t LEFT JOIN gob_proveedores p ON p.id = t.proveedor_id WHERE t.material_id = ? ORDER BY t.preferido DESC, t.precio ASC LIMIT 1');
        $st->execute([$materialId]);
        if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            return ['precio' => round((float)$r['precio'], 2), 'fuente' => 'tarifa',
                    'detalle' => ((int)$r['preferido'] ? 'Tarifa preferida' : 'Mejor tarifa') . ($r['nombre'] ? ' · ' . $r['nombre'] : '')];
        }
    } catch (Throwable $e) {}
    return ['precio' => 0.0, 'fuente' => 'manual', 'detalle' => 'Sin tarifa registrada'];
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual/UX que en gob_obras).
 * $key identifica el array de pasos registrado en JS con
 * window.gobkGuideSteps[$key] (cada vista vuelca su propio <script> con los
 * pasos justo antes de gobk_guide_engine_js()).
 */
function gobk_guide_button(string $key): string {
    return '<button type="button" onclick="gobkGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour, namespace propio de gob_compras (window.gobkGuideSteps /
 * gobkGuideStart) para no colisionar con el de otros módulos gob_* que
 * puedan convivir en la misma sesión de admin. Una sola vez por documento
 * (guardado en <body>, sobrevive a la navegación htmx entre vistas del
 * módulo). Sin dependencias de Alpine: cada paso es {sel, title, text} y si
 * `sel` no está visible en el DOM el tooltip se muestra centrado.
 */
function gobk_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobk-guide-engine">
(function () {
  if (window.__gobkGuideEngineInit) return; window.__gobkGuideEngineInit = true;
  window.gobkGuideSteps = window.gobkGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobk-guide-backdrop';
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

  window.gobkGuideStart = function (key) {
    var steps = window.gobkGuideSteps[key];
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
