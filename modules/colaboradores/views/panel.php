<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/guide.php';
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$search  = trim($_GET['search'] ?? '');
$fTipo   = $_GET['tipo'] ?? '';
$fEstado = $_GET['estado'] ?? '';
$offset  = ($page - 1) * $perPage;

// Load dynamic tipos and estados
$tipoLabels  = [];
$estadoLabels = [];
$estadoColors = [];
$tipoBadge   = [];

$defaultTipoBadge = [
    'comercial' => 'text-blue-700 bg-blue-500/10',
    'freelance'  => 'text-violet-700 bg-violet-500/10',
    'empleado'   => 'text-emerald-700 bg-emerald-500/10',
    'proveedor'  => 'text-amber-700 bg-amber-500/10',
    'socio'      => 'text-rose-700 bg-rose-500/10',
];
$colorPool = [
    'text-blue-700 bg-blue-500/10',
    'text-violet-700 bg-violet-500/10',
    'text-emerald-700 bg-emerald-500/10',
    'text-amber-700 bg-amber-500/10',
    'text-rose-700 bg-rose-500/10',
    'text-sky-700 bg-sky-500/10',
];

try {
    $st = $pdo->query('SELECT slug, nombre FROM col_tipos ORDER BY orden ASC');
    $i = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tipoLabels[$r['slug']]  = $r['nombre'];
        $tipoBadge[$r['slug']]   = $defaultTipoBadge[$r['slug']] ?? $colorPool[$i % count($colorPool)];
        $i++;
    }
} catch (Throwable $e) {
    $tipoLabels  = ['comercial' => 'Comercial', 'freelance' => 'Freelance', 'empleado' => 'Empleado', 'proveedor' => 'Proveedor', 'socio' => 'Socio'];
    $tipoBadge   = $defaultTipoBadge;
}

$estadosAll = [];
try {
    $st = $pdo->query('SELECT * FROM col_estados ORDER BY orden ASC');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $estadoLabels[$r['slug']]  = $r['nombre'];
        $estadoColors[$r['slug']]  = $r['color_class'];
        $estadosAll[] = $r;
    }
} catch (Throwable $e) {
    $estadoLabels = ['activo' => 'Activo', 'inactivo' => 'Inactivo', 'baja' => 'Baja', 'suspendido' => 'Suspendido'];
    $estadoColors = ['activo' => 'text-emerald-700 bg-emerald-500/10', 'inactivo' => 'text-secondary bg-neutral', 'baja' => 'text-red-700 bg-red-500/10', 'suspendido' => 'text-amber-700 bg-amber-500/10'];
    foreach ($estadoLabels as $slug => $label) {
        $estadosAll[] = ['slug' => $slug, 'nombre' => $label, 'color_class' => $estadoColors[$slug], 'show_as_card' => 1];
    }
}

// KPI counts per estado
$statsAll = [];
try {
    $st = $pdo->query('SELECT estado, COUNT(*) cnt FROM col_colaboradores GROUP BY estado');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $statsAll[$r['estado']] = (int)$r['cnt'];
    }
} catch (Throwable $e) {}

// Query filters
$where  = [];
$params = [];
if ($search !== '') {
    $like    = "%{$search}%";
    $where[] = '(c.nombre LIKE ? OR c.apellidos LIKE ? OR c.email_personal LIKE ? OR c.telefono LIKE ? OR c.codigo_interno LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($fTipo !== '') {
    $where[] = 'c.tipo = ?';
    $params[] = $fTipo;
}
if ($fEstado !== '') {
    $where[] = 'c.estado = ?';
    $params[] = $fEstado;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = 0;
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM col_colaboradores c {$whereSql}");
    $st->execute($params);
    $total = (int)$st->fetchColumn();
} catch (Throwable $e) {}

$pages = max(1, (int)ceil($total / $perPage));

$rows = [];
try {
    $st = $pdo->prepare("
        SELECT c.id, c.nombre, c.apellidos, c.tipo, c.email_personal, c.telefono, c.estado, c.codigo_interno, c.foto_url,
               e.nombre AS empresa_nombre
        FROM col_colaboradores c
        LEFT JOIN col_empresas e ON e.id = c.empresa_id
        {$whereSql}
        ORDER BY c.id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'colaboradores_admin.gestionar', $groupId)
    : false;

$baseUrl = 'router.php?view=colaboradores_panel';
function col_qs(string $key, string $val, array $extra = []): string {
    $p = array_merge(['search' => $_GET['search'] ?? '', 'tipo' => $_GET['tipo'] ?? '', 'estado' => $_GET['estado'] ?? '', 'page' => $_GET['page'] ?? '1'], $extra, [$key => $val]);
    return http_build_query(array_filter($p, fn($v) => $v !== ''));
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Colaboradores';
    $moduleHeroDescription = 'Gestión operativa de Colaboradores.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="colaboradores" class="space-y-5">

    <!-- Cabecera -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <?php if ($isAdmin): ?>
                <a id="col-guide-admin" hx-get="router.php?view=colaboradores_admin" hx-target="#main-content"
                   class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer">
                    ⚙ Configuración del módulo
                </a>
            <?php endif; ?>
            <button id="col-guide-nuevo" onclick="document.getElementById('col-form-crear').classList.toggle('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> whitespace-nowrap">
                + Nuevo colaborador
            </button>
            <?php echo col_guide_button('panel'); ?>
        </div>
    </div>

    <!-- Flash -->
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'Operación completada.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error.')); ?></div>
    <?php endif; ?>

    <!-- KPIs dinámicos -->
    <?php $kpiEstados = array_filter($estadosAll, fn($e) => (int)$e['show_as_card'] === 1); ?>
    <?php if (!empty($kpiEstados)): ?>
    <div id="col-guide-kpis" class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <?php foreach ($kpiEstados as $e): ?>
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary"><?php echo s((string)$e['nombre']); ?></p>
                <p class="text-2xl font-display font-bold <?php echo explode(' ', $e['color_class'])[0] ?? 'text-primary'; ?>">
                    <?php echo $statsAll[$e['slug']] ?? 0; ?>
                </p>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Formulario crear (colapsable) -->
    <section id="col-form-crear" class="hidden bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <h3 class="font-display font-bold text-primary uppercase">Nuevo colaborador</h3>
            <!-- Toggle persona / empresa -->
            <div class="flex rounded-md overflow-hidden border border-secondary/20 label-mono text-[10px]">
                <button type="button" id="col-tipo-btn-persona"
                        onclick="colSetModoCrear('persona')"
                        class="px-4 py-1.5 bg-tertiary text-white transition-colors">
                    👤 Persona
                </button>
                <button type="button" id="col-tipo-btn-empresa"
                        onclick="colSetModoCrear('empresa')"
                        class="px-4 py-1.5 bg-neutral text-secondary transition-colors">
                    🏢 Empresa
                </button>
            </div>
        </div>
        <form hx-post="router.php?view=colaboradores_panel&action=create" hx-target="#main-content">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <input type="text" name="nombre" id="col-crear-nombre" required maxlength="100" placeholder="Nombre *" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <input type="text" name="apellidos" id="col-crear-apellidos" maxlength="150" placeholder="Apellidos" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <input type="text" name="cargo" id="col-crear-cargo" required maxlength="150" placeholder="Cargo / Puesto *" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <input type="email" name="email_personal" id="col-crear-email" required maxlength="120" placeholder="Email personal *" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <input type="text" name="telefono" required maxlength="30" placeholder="Teléfono *" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <input type="text" name="fecha_alta" required placeholder="Fecha de alta *" data-core-datepicker data-core-datepicker-placeholder="Fecha de alta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <select name="tipo" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                    <option value="">Tipo *</option>
                    <?php foreach ($tipoLabels as $v => $l): ?><option value="<?php echo s($v); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
                </select>
                <select name="estado" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                    <?php foreach ($estadoLabels as $v => $l): ?>
                        <option value="<?php echo s($v); ?>"><?php echo s($l); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="zona_geografica" maxlength="100" placeholder="Zona geográfica" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div class="flex justify-end gap-2 mt-3">
                <button type="button" onclick="document.getElementById('col-form-crear').classList.add('hidden')" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </div>
        </form>
    </section>

    <script data-fragment-script="colaboradores-panel-1">
    function colSetModoCrear(modo) {
        var btnPersona = document.getElementById('col-tipo-btn-persona');
        var btnEmpresa = document.getElementById('col-tipo-btn-empresa');
        var apellidos  = document.getElementById('col-crear-apellidos');
        var cargo      = document.getElementById('col-crear-cargo');
        var nombre     = document.getElementById('col-crear-nombre');
        var email      = document.getElementById('col-crear-email');

        if (modo === 'empresa') {
            btnPersona.className = btnPersona.className.replace('bg-tertiary text-white', 'bg-neutral text-secondary');
            btnEmpresa.className = btnEmpresa.className.replace('bg-neutral text-secondary', 'bg-tertiary text-white');
            apellidos.classList.add('hidden');
            apellidos.removeAttribute('name');
            nombre.placeholder = 'Nombre de la empresa *';
            cargo.value = 'Empresa colaboradora';
            cargo.classList.add('hidden');
            cargo.setAttribute('readonly', '');
            email.placeholder = 'Email de la empresa *';
        } else {
            btnPersona.className = btnPersona.className.replace('bg-neutral text-secondary', 'bg-tertiary text-white');
            btnEmpresa.className = btnEmpresa.className.replace('bg-tertiary text-white', 'bg-neutral text-secondary');
            apellidos.classList.remove('hidden');
            apellidos.setAttribute('name', 'apellidos');
            nombre.placeholder = 'Nombre *';
            if (cargo.value === 'Empresa colaboradora') cargo.value = '';
            cargo.classList.remove('hidden');
            cargo.removeAttribute('readonly');
            email.placeholder = 'Email personal *';
        }
    }
    </script>

    <!-- Filtros y búsqueda -->
    <section id="col-guide-filtros" class="bg-surface rounded-lg border border-secondary/10 p-4">
        <form hx-get="router.php?view=colaboradores_panel" hx-target="#main-content" class="flex flex-wrap gap-3 items-end">
            <input type="text" name="search" value="<?php echo s($search); ?>" placeholder="Buscar colaborador..."
                   class="flex-1 min-w-[200px] bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <select name="tipo" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Todos los tipos</option>
                <?php foreach ($tipoLabels as $v => $l): ?>
                    <option value="<?php echo s($v); ?>" <?php if ($fTipo === $v) echo 'selected'; ?>><?php echo s($l); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="estado" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Todos los estados</option>
                <?php foreach ($estadoLabels as $v => $l): ?>
                    <option value="<?php echo s($v); ?>" <?php if ($fEstado === $v) echo 'selected'; ?>><?php echo s($l); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Filtrar</button>
            <?php if ($search || $fTipo || $fEstado): ?>
                <a hx-get="<?php echo $baseUrl; ?>" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer">Limpiar</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Tabla -->
    <section id="col-guide-tabla" class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <?php if (empty($rows)): ?>
            <p class="p-6 label-mono text-[10px] text-secondary">No hay colaboradores que coincidan con los filtros.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-secondary/10 bg-neutral/40">
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Nombre / Empresa</th>
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Tipo</th>
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Email</th>
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Teléfono</th>
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Estado</th>
                            <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($rows as $r): ?>
                            <?php
                                $nombreCompleto = s(trim(($r['nombre'] ?? '') . ' ' . ($r['apellidos'] ?? '')));
                                $tipoKey  = $r['tipo'] ?? '';
                                $estadoKey = $r['estado'] ?? '';
                                $perfilUrl = 'router.php?view=colaboradores_perfil&id=' . (int)$r['id'];
                            ?>
                            <tr class="hover:bg-neutral/20 transition-colors">
                                <td class="px-4 py-3">
                                    <a hx-get="<?php echo $perfilUrl; ?>" hx-target="#main-content"
                                       class="flex items-center gap-2.5 cursor-pointer group">
                                        <?php if (!empty($r['foto_url'])): ?>
                                            <img src="<?php echo s((string)$r['foto_url']); ?>" alt=""
                                                 class="w-8 h-8 rounded-full object-cover border border-secondary/20 shrink-0">
                                        <?php else: ?>
                                            <span class="w-8 h-8 rounded-full bg-neutral border border-secondary/20 flex items-center justify-center label-mono text-[10px] text-secondary shrink-0">
                                                <?php echo mb_strtoupper(mb_substr($r['nombre'] ?? '?', 0, 1)); ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="font-semibold text-primary group-hover:text-tertiary"><?php echo $nombreCompleto; ?></span>
                                    </a>
                                    <?php if (!empty($r['empresa_nombre'])): ?>
                                        <p class="label-mono text-[10px] text-secondary"><?php echo s((string)$r['empresa_nombre']); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($r['codigo_interno'])): ?>
                                        <p class="label-mono text-[9px] text-secondary/60"><?php echo s((string)$r['codigo_interno']); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo $tipoBadge[$tipoKey] ?? 'text-secondary bg-neutral'; ?>">
                                        <?php echo $tipoLabels[$tipoKey] ?? s($tipoKey); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-secondary hidden md:table-cell"><?php echo s((string)($r['email_personal'] ?? '')); ?></td>
                                <td class="px-4 py-3 text-secondary hidden md:table-cell"><?php echo s((string)($r['telefono'] ?? '')); ?></td>
                                <td class="px-4 py-3">
                                    <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo $estadoColors[$estadoKey] ?? 'text-secondary bg-neutral'; ?>">
                                        <?php echo $estadoLabels[$estadoKey] ?? s($estadoKey); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a hx-get="<?php echo $perfilUrl; ?>" hx-target="#main-content"
                                       class="inline-block px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary cursor-pointer mr-1">Ver</a>
                                    <form hx-post="router.php?view=colaboradores_panel&action=delete" hx-target="#main-content"
                                          hx-confirm="¿Eliminar a <?php echo $nombreCompleto; ?>? Esta acción no se puede deshacer." class="inline">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px]">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Paginación -->
            <?php if ($pages > 1): ?>
                <div class="flex items-center justify-between px-4 py-3 border-t border-secondary/10">
                    <p class="label-mono text-[10px] text-secondary">
                        <?php echo $total; ?> colaborador<?php echo $total !== 1 ? 'es' : ''; ?> · Página <?php echo $page; ?> de <?php echo $pages; ?>
                    </p>
                    <div class="flex gap-1">
                        <?php if ($page > 1): ?>
                            <a hx-get="<?php echo $baseUrl . '&' . col_qs('page', (string)($page - 1)); ?>" hx-target="#main-content"
                               class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer">← Anterior</a>
                        <?php endif; ?>
                        <?php if ($page < $pages): ?>
                            <a hx-get="<?php echo $baseUrl . '&' . col_qs('page', (string)($page + 1)); ?>" hx-target="#main-content"
                               class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer">Siguiente →</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<script data-fragment-script="col-guide-steps-panel">
window.colGuideSteps = window.colGuideSteps || {};
window.colGuideSteps.panel = [
  { sel: null, title: 'Colaboradores', text: 'Listado de todas las personas y empresas que colaboran contigo: empleados, freelances, proveedores, socios y comerciales. Desde aquí se busca, se filtra, se crean nuevas fichas y se accede al perfil completo de cada uno.' },
  { sel: '#col-guide-kpis', title: 'Tarjetas por estado', text: 'Cuentan cuántos colaboradores hay en cada estado (activo, inactivo, baja, suspendido…). Qué estados se muestran aquí como tarjeta se configura desde «Configuración del módulo».' },
  { sel: '#col-guide-nuevo', title: 'Nuevo colaborador', text: 'Abre un formulario rápido para dar de alta una persona o, con el interruptor «Empresa», una empresa colaboradora (oculta apellidos y cargo, que no aplican a una empresa).' },
  { sel: '#col-form-crear', title: 'Alta rápida', text: 'Nombre, cargo, email, teléfono, fecha de alta, tipo y estado. Los demás datos (contratos, evaluaciones, facturación…) se añaden después desde el perfil del colaborador.' },
  { sel: '#col-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre, apellidos, email o teléfono, y combina con tipo (freelance, empleado…) y estado. «Filtrar» aplica la búsqueda y «Limpiar» la quita.' },
  { sel: '#col-guide-tabla', title: 'Listado', text: 'Cada fila lleva a la ficha completa del colaborador («Ver»). «Eliminar» borra el colaborador y pide confirmación porque no se puede deshacer.' },
  { sel: '#col-guide-admin', title: 'Configuración del módulo', text: 'Solo visible para administradores: gestiona los tipos y estados personalizados de colaborador, y qué secciones aparecen en la ficha de cada uno (visible solo para quien tenga el permiso de gestión).' }
];
</script>
<?php echo col_guide_engine_js(); ?>
<script data-fragment-script="col-ux-init">
(function () {
  'use strict';
  function colUxInit(root) {
    if (!root || root.dataset.colUxInited === '1') return;
    root.dataset.colUxInited = '1';

    /* ── 1. Tabulator: Enter avanza al campo siguiente ── */
    root.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var el = e.target;
      if (!el || !['INPUT', 'SELECT'].includes(el.tagName)) return;
      var t = (el.type || '').toLowerCase();
      if (['submit','button','reset','checkbox','radio','file'].includes(t)) return;
      var form = el.closest('form');
      if (!form) return;
      e.preventDefault();
      var sel = 'input:not([type="hidden"]):not([type="submit"]):not([type="button"])' +
                ':not([type="reset"]):not([type="checkbox"]):not([type="radio"]):not([type="file"]),' +
                'select,textarea';
      var fields = Array.from(form.querySelectorAll(sel)).filter(function (f) {
        return !f.disabled && f.offsetParent !== null;
      });
      var i = fields.indexOf(el);
      if (i >= 0 && i < fields.length - 1) {
        var nxt = fields[i + 1];
        nxt.focus();
        if (nxt.tagName === 'INPUT' && !['date','time','datetime-local','color','range'].includes(nxt.type)) {
          try { nxt.select(); } catch (_) {}
        }
      }
    });

    /* ── 2. Motion One: pop en botones de envío ── */
    root.querySelectorAll('button[type="submit"]:not([data-motion-pop])').forEach(function (b) {
      b.setAttribute('data-motion-pop', '1');
    });

    /* ── 3. Motion One: reveal en secciones de formulario ── */
    root.querySelectorAll('section:not([data-motion-reveal])').forEach(function (s) {
      s.setAttribute('data-motion-reveal', '1');
    });

    /* ── 4. AutoAnimate: listas dinámicas cortas ── */
    root.querySelectorAll('.space-y-2,.space-y-1').forEach(function (list) {
      if (!list.dataset.autoAnimate && !list.querySelector('table')) {
        list.setAttribute('data-auto-animate', '1');
      }
    });

    /* ── 5. Activar wrappers del core si están disponibles ── */
    if (window.CoreMotion && typeof window.CoreMotion.mount === 'function') window.CoreMotion.mount(root);
    if (window.CoreAutoAnimate && typeof window.CoreAutoAnimate.mount === 'function') window.CoreAutoAnimate.mount(root);
  }

  /* Init inmediato en carga del fragmento */
  document.querySelectorAll('[data-module-root]').forEach(colUxInit);

  /* Un único listener htmx:afterSwap por sesión de página */
  if (!document._colUxHtmx) {
    document._colUxHtmx = true;
    document.addEventListener('htmx:afterSwap', function () {
      document.querySelectorAll('[data-module-root]').forEach(colUxInit);
    });
  }
})();
</script>
