<?php
/**
 * gestor_rrss · rrss_panel — Vista AGENCIA: clientes y marcas.
 * KPIs globales + cards por CLIENTE con sub-cards de marca (logo, colores,
 * chips de plataformas con estado, salud) + buscador/filtros + export.
 * NO exige marca activa. Aislamiento: solo marcas visibles (gr_user_brands).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../includes/ui.php';

gr_shell_open($pdo, ['active' => 'rrss_panel', 'title' => 'Clientes y marcas']);

$brands = gr_user_brands($pdo);
$brandIds = array_map(static fn($b) => (int) $b['id'], $brands);
$in = $brandIds ? implode(',', $brandIds) : '0'; // enteros casteados → seguro

// ── Cuentas por marca (una sola consulta) ───────────────────────────────────
$cuentasPorMarca = [];
try {
    foreach ($pdo->query("SELECT marca_id, plataforma, estado, followers FROM gr_cuentas WHERE marca_id IN ($in) ORDER BY plataforma")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cuentasPorMarca[(int) $c['marca_id']][] = $c;
    }
} catch (Throwable $e) { /* sin cuentas */ }

// ── KPIs agencia ────────────────────────────────────────────────────────────
$kClientes = count(array_unique(array_map(static fn($b) => (int) $b['client_id'], $brands)));
$kMarcas = count($brands);
$kConectadas = 0;
$kExpiradas = 0;
foreach ($cuentasPorMarca as $lista) {
    foreach ($lista as $c) {
        if ($c['estado'] === 'conectada') { $kConectadas++; }
        elseif ($c['estado'] === 'expirada') { $kExpiradas++; }
    }
}
$desde30 = date('Y-m-d H:i:s', strtotime('-30 days')); // fecha relativa en PHP
$st = $pdo->prepare("SELECT COUNT(*) FROM gr_posts WHERE marca_id IN ($in) AND estado IN ('publicado','parcial') AND published_at >= ?");
$st->execute([$desde30]);
$kPosts30 = (int) $st->fetchColumn();
$kInbox = (int) $pdo->query("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id IN ($in) AND estado = 'nueva'")->fetchColumn();

// ── Filtros (GET sobre la misma vista) ──────────────────────────────────────
$q = trim((string) ($_GET['q'] ?? ''));
$fCliente = (int) ($_GET['cliente'] ?? 0);
$fEstado = (string) ($_GET['estado'] ?? '');

// El desplegable lista TODOS los clientes del CRM, no solo los que ya tienen
// marca: si no, con cero marcas el filtro sale vacío y no hay por dónde empezar.
$clientesFiltro = [];
try {
    foreach ($pdo->query('SELECT id, name FROM clients ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $clientesFiltro[(int) $c['id']] = (string) $c['name'];
    }
} catch (Throwable $e) {
    error_log('[gestor_rrss panel clientes] ' . $e->getMessage());
}
// Y los de las marcas visibles, por si alguna apunta a un cliente ya borrado.
foreach ($brands as $b) {
    $cid = (int) $b['client_id'];
    if (!isset($clientesFiltro[$cid])) { $clientesFiltro[$cid] = (string) ($b['cliente_nombre'] ?? 'Sin cliente'); }
}
asort($clientesFiltro);

$filtradas = array_values(array_filter($brands, static function ($b) use ($q, $fCliente, $fEstado, $cuentasPorMarca) {
    if ($fCliente > 0 && (int) $b['client_id'] !== $fCliente) { return false; }
    if ($fEstado === 'activa' || $fEstado === 'pausada') {
        if ((string) $b['estado'] !== $fEstado) { return false; }
    } elseif ($fEstado === 'con_expiradas') {
        $exp = 0;
        foreach ($cuentasPorMarca[(int) $b['id']] ?? [] as $c) { if ($c['estado'] === 'expirada') { $exp++; } }
        if ($exp === 0) { return false; }
    }
    if ($q !== '') {
        $blob = mb_strtolower(($b['nombre'] ?? '') . ' ' . ($b['cliente_nombre'] ?? '') . ' ' . ($b['sector'] ?? '') . ' ' . ($b['zona'] ?? ''));
        if (!str_contains($blob, mb_strtolower($q))) { return false; }
    }
    return true;
}));

// Agrupar por cliente
$porCliente = [];
foreach ($filtradas as $b) {
    $porCliente[(int) $b['client_id']]['nombre'] = (string) ($b['cliente_nombre'] ?? 'Sin cliente');
    $porCliente[(int) $b['client_id']]['marcas'][] = $b;
}

$kpiCard = static function (string $icon, string $label, string $value, string $color, ?string $sub = null): string {
    $s = '<div class="rounded-xl border bg-white p-4 flex items-center gap-3" style="min-width:0">'
       . '<span style="width:38px;height:38px;border-radius:10px;background:' . $color . '1a;color:' . $color . ';display:inline-flex;align-items:center;justify-content:center;flex:none"><i data-lucide="' . $icon . '" style="width:19px;height:19px"></i></span>'
       . '<div style="min-width:0"><div class="text-xl font-bold leading-tight" style="color:#1e293b">' . $value . '</div>'
       . '<div class="text-xs" style="color:#64748b">' . s($label) . ($sub !== null ? ' · ' . s($sub) : '') . '</div></div></div>';
    return $s;
};
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Clientes y marcas';
    $moduleHeroDescription = 'Gestión operativa de Redes · Clientes y marcas.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="flex justify-end mb-2"><?= gr_guide_button('panel') ?></div>

<!-- KPIs agencia -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px" class="mb-4" id="gr-panel-kpis">
    <?= $kpiCard('users', 'Clientes con marcas', (string) $kClientes, '#4f46e5') ?>
    <?= $kpiCard('badge-check', 'Marcas gestionadas', (string) $kMarcas, '#0ea5e9') ?>
    <?= $kpiCard('plug-zap', 'Cuentas conectadas', (string) $kConectadas, '#22c55e', $kExpiradas > 0 ? $kExpiradas . ' expiradas' : 'todas al día') ?>
    <?= $kpiCard('send', 'Posts últimos 30 días', (string) $kPosts30, '#f59e0b') ?>
    <?= $kpiCard('inbox', 'Interacciones sin responder', (string) $kInbox, $kInbox > 0 ? '#ef4444' : '#22c55e') ?>
</div>

<!-- Barra: buscador + filtros + acciones -->
<div id="gr-panel-filtros" class="rounded-xl border bg-white p-3 mb-4 flex flex-wrap items-center gap-2">
    <form method="get" action="router.php" class="flex flex-wrap items-center gap-2" style="flex:1;min-width:260px" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="rrss_panel">
        <div class="relative" style="flex:1;min-width:180px">
            <input type="text" name="q" value="<?= s($q) ?>" placeholder="Buscar marca, cliente, sector o zona…"
                   class="w-full rounded-lg border text-sm py-1.5 px-3">
        </div>
        <select name="cliente" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
            <option value="0">Todos los clientes</option>
            <?php foreach ($clientesFiltro as $cid => $cnom): ?>
                <option value="<?= (int) $cid ?>"<?= $fCliente === (int) $cid ? ' selected' : '' ?>><?= s($cnom) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
            <option value="">Todas</option>
            <option value="activa"<?= $fEstado === 'activa' ? ' selected' : '' ?>>Activas</option>
            <option value="pausada"<?= $fEstado === 'pausada' ? ' selected' : '' ?>>Pausadas</option>
            <option value="con_expiradas"<?= $fEstado === 'con_expiradas' ? ' selected' : '' ?>>Con cuentas expiradas</option>
        </select>
        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm" style="color:#334155">
            <i data-lucide="filter" style="width:14px;height:14px"></i>Filtrar
        </button>
        <?php if ($q !== '' || $fCliente > 0 || $fEstado !== ''): ?>
            <a href="router.php?view=rrss_panel" class="text-xs" style="color:#64748b" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Limpiar</a>
        <?php endif; ?>
    </form>
    <div class="flex items-center gap-2 ml-auto" id="gr-panel-acciones">
        <a href="router.php?view=rrss_panel&action=marcas_export&formato=csv" target="_blank" hx-boost="false"
           class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm" style="color:#334155">
            <i data-lucide="download" style="width:14px;height:14px"></i>Exportar
        </a>
        <a href="router.php?view=rrss_panel&action=marcas_export&formato=xlsx" target="_blank" hx-boost="false"
           class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm" style="color:#334155" title="Exportar a Excel">
            <i data-lucide="file-spreadsheet" style="width:14px;height:14px"></i>Excel
        </a>
        <a href="router.php?view=rrss_marca_form"
           class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm text-white" style="background:var(--gr-primary)" hx-get="router.php?view=rrss_marca_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <i data-lucide="plus" style="width:14px;height:14px"></i>Nueva marca
        </a>
    </div>
</div>

<?php if (!$porCliente): ?>
    <div class="rounded-2xl border bg-white p-10 text-center">
        <i data-lucide="building-2" style="width:36px;height:36px;margin:0 auto;color:#94a3b8"></i>
        <h3 class="mt-3 text-lg font-semibold" style="color:#1e293b"><?= $brands ? 'Ninguna marca coincide con los filtros' : 'Aún no hay marcas' ?></h3>
        <p class="text-sm mt-1" style="color:#64748b"><?= $brands ? 'Prueba a limpiar la búsqueda o los filtros.' : 'Crea la primera marca de un cliente para empezar a gestionar sus redes.' ?></p>
        <a href="router.php?view=rrss_marca_form" class="inline-flex items-center gap-2 mt-4 rounded-lg px-4 py-2 text-sm text-white" style="background:var(--gr-primary)" hx-get="router.php?view=rrss_marca_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <i data-lucide="plus" style="width:15px;height:15px"></i>Nueva marca
        </a>
    </div>
<?php endif; ?>

<!-- Cards por cliente -->
<?php foreach ($porCliente as $cid => $grupo): ?>
    <div class="rounded-2xl border bg-white mb-4 overflow-hidden">
        <div class="flex items-center gap-2 px-4 py-3" style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
            <?= gr_avatar(null, $grupo['nombre'], 28, '#64748b') ?>
            <span class="font-semibold text-sm" style="color:#1e293b"><?= s($grupo['nombre']) ?></span>
            <span class="text-xs" style="color:#64748b"><?= count($grupo['marcas']) ?> marca<?= count($grupo['marcas']) === 1 ? '' : 's' ?></span>
        </div>
        <div class="p-4" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px">
            <?php foreach ($grupo['marcas'] as $m):
                $mid = (int) $m['id'];
                $cuentas = $cuentasPorMarca[$mid] ?? [];
                $expiradas = 0;
                foreach ($cuentas as $c) { if ($c['estado'] === 'expirada') { $expiradas++; } }
            ?>
            <div class="rounded-xl border overflow-hidden" style="border-left:4px solid <?= s($m['color_primario'] ?: '#4f46e5') ?>">
                <div class="p-3 flex items-start gap-3">
                    <?= gr_avatar($m['logo_url'] ?? null, (string) $m['nombre'], 40, (string) ($m['color_primario'] ?: '#4f46e5')) ?>
                    <div style="min-width:0;flex:1">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-sm truncate" style="color:#1e293b"><?= s($m['nombre']) ?></span>
                            <?= gr_badge((string) $m['estado']) ?>
                        </div>
                        <div class="text-xs mt-0.5" style="color:#64748b">
                            <?= s($m['sector'] ?: 'Sin sector') ?><?= $m['zona'] ? ' · ' . s($m['zona']) : '' ?>
                        </div>
                        <span class="inline-flex mt-1.5" style="width:64px;height:5px;border-radius:9999px;background:linear-gradient(90deg,<?= s($m['color_primario'] ?: '#4f46e5') ?>,<?= s($m['color_secundario'] ?: '#0ea5e9') ?>)"></span>
                    </div>
                </div>
                <div class="px-3 pb-2 flex flex-wrap gap-1">
                    <?php if ($cuentas): foreach ($cuentas as $c): ?>
                        <?= gr_platform_chip((string) $c['plataforma'], (string) $c['estado']) ?>
                    <?php endforeach; else: ?>
                        <span class="text-xs" style="color:#94a3b8">Sin cuentas conectadas todavía</span>
                    <?php endif; ?>
                </div>
                <div class="px-3 pb-3 flex items-center gap-2">
                    <?php if ($expiradas > 0): ?>
                        <span class="inline-flex items-center gap-1 text-xs rounded-full px-2 py-0.5" style="background:#fef3c7;color:#92400e">
                            <i data-lucide="alert-triangle" style="width:12px;height:12px"></i><?= $expiradas ?> cuenta<?= $expiradas === 1 ? '' : 's' ?> expirada<?= $expiradas === 1 ? '' : 's' ?>
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1 text-xs" style="color:#16a34a">
                            <i data-lucide="check-circle-2" style="width:12px;height:12px"></i>Salud OK
                        </span>
                    <?php endif; ?>
                    <div class="ml-auto flex items-center gap-1.5">
                        <a href="router.php?view=rrss_marca_form&id=<?= $mid ?>"
                           class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs" style="color:#334155" title="Editar marca" hx-get="router.php?view=rrss_marca_form&id=<?= $mid ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
                            <i data-lucide="pencil" style="width:13px;height:13px"></i>Editar
                        </a>
                        <button type="button"
                                data-gr-action="router.php?view=rrss_panel&action=marca_switch"
                                data-gr-params='{"marca_id":<?= $mid ?>}'
                                data-gr-redirect="router.php?view=rrss_marca"
                                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs text-white"
                                style="background:<?= s($m['color_primario'] ?: '#4f46e5') ?>" title="Activar esta marca y entrar en su hub">
                            <i data-lucide="log-in" style="width:13px;height:13px"></i>Entrar
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<script data-fragment-script="gr-guide-steps-panel">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.panel = [
  { sel: null, title: 'Clientes y marcas', text: 'Vista de agencia: aquí ves TODOS los clientes con marca dada de alta y puedes entrar en el hub de cada una. Es el punto de partida cuando gestionas varios clientes desde una sola cuenta.' },
  { sel: '#gr-panel-kpis', title: 'Indicadores de la agencia', text: 'Clientes con marcas, marcas gestionadas, cuentas conectadas (con las expiradas aparte), publicaciones de los últimos 30 días e interacciones sin responder en toda la cartera.' },
  { sel: '#gr-panel-filtros', title: 'Buscador y filtros', text: 'Busca por nombre de marca, cliente, sector o zona, y filtra por cliente concreto o por estado de la marca (activa/pausada/con cuentas expiradas).' },
  { sel: '#gr-panel-acciones', title: 'Exportar y nueva marca', text: 'Exporta el listado de marcas a CSV o Excel, o da de alta una marca nueva para un cliente del CRM (branding, tono de voz, hashtags y keywords).' },
  { sel: null, title: 'Tarjetas de marca', text: 'Cada marca muestra sus cuentas conectadas por plataforma (con el punto de color indicando su salud) y un aviso si tiene cuentas expiradas que reconectar.' },
  { sel: null, title: 'Editar y Entrar', text: 'El botón «Editar» abre el formulario de la marca. «Entrar» la activa como marca de trabajo y te lleva a su Hub: a partir de ahí, cuentas, publicaciones, calendario, bandeja, radar y ajustes trabajan siempre sobre ESA marca.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>
