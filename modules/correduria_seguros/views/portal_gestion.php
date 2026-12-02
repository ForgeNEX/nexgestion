<?php
/**
 * MOD-19 · PORTAL DEL CLIENTE — gestión de accesos.
 * KPIs (activos, invitaciones pendientes, logins 30d, adopción) · búsqueda ·
 * filtro por estado del portal · tabla de clientes con acciones (invitar,
 * activar/desactivar, reset de contraseña) · panel con la URL pública.
 * ?partial=table re-renderiza solo #cs-por-region (el input no pierde el foco).
 */
require_once __DIR__ . '/../includes/ui.php';

cs_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// ── Filtros (q + estado del portal) ──────────────────────────────────────────
$where = ['c.deleted_at IS NULL']; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = "(" . cs_sql_name_concat('c.first_name', 'c.last_name') . " LIKE ? OR c.company_name LIKE ? OR c.nif LIKE ? OR c.email LIKE ? OR pu.email LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
    $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
}
$stFilter = trim((string)($_GET['st'] ?? ''));
if (isset(cs_portal_statuses()[$stFilter])) {
    $where[] = 'pu.status = ?'; $params[] = $stFilter;
    $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_portal_statuses()[$stFilter]['label']];
} elseif ($stFilter === 'sin') {
    $where[] = 'pu.id IS NULL';
    $chips[] = ['k' => 'st', 'label' => 'Estado: Sin invitar'];
}
if (cs_role() === 'agente') { $where[] = 'c.agent_id = ?'; $params[] = cs_agent_id(); }
$whereSql = implode(' AND ', $where);

$sortCol = (string)($_GET['s'] ?? 'nombre');
$sortDir = (string)($_GET['d'] ?? 'asc');
$orderBy = cs_sort_sql([
    'nombre'   => "COALESCE(c.company_name, " . cs_sql_name_concat('c.last_name', 'c.first_name') . ")",
    'email'    => 'COALESCE(pu.email, c.email)',
    'estado'   => "COALESCE(pu.status, 'zz_sin')",
    'invitado' => 'pu.created_at',
    'acceso'   => 'pu.last_login',
], $sortCol, $sortDir, "COALESCE(c.company_name, " . cs_sql_name_concat('c.last_name', 'c.first_name') . ")");

$fromSql = 'FROM cs_clients c LEFT JOIN cs_portal_users pu ON pu.client_id = c.id';
$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) {$fromSql} WHERE {$whereSql}", $params, $perPage);

$st = $pdo->prepare("SELECT c.id, c.client_type, c.first_name, c.last_name, c.company_name, c.nif,
        c.email AS cli_email, c.portal_access,
        pu.id AS pu_id, pu.email AS pu_email, pu.status AS pu_status, pu.password AS pu_password,
        pu.activation_token, pu.created_at AS pu_created, pu.last_login
        {$fromSql} WHERE {$whereSql} ORDER BY {$orderBy}, c.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs (respetan el ámbito del rol agente) ─────────────────────────────────
$own = cs_role() === 'agente' ? ' AND c.agent_id = ' . cs_agent_id() : '';
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM cs_portal_users pu JOIN cs_clients c ON c.id = pu.client_id AND c.deleted_at IS NULL
                              WHERE pu.status = 'activo'{$own}")->fetchColumn();
$kPend    = (int)$pdo->query("SELECT COUNT(*) FROM cs_portal_users pu JOIN cs_clients c ON c.id = pu.client_id AND c.deleted_at IS NULL
                              WHERE pu.status = 'pendiente_activacion'{$own}")->fetchColumn();
$kLogin30 = (int)$pdo->query("SELECT COUNT(*) FROM cs_portal_users pu JOIN cs_clients c ON c.id = pu.client_id AND c.deleted_at IS NULL
                              WHERE pu.last_login IS NOT NULL AND pu.last_login >= '" . date('Y-m-d H:i:s', strtotime('-30 days')) . "'{$own}")->fetchColumn();
$kElegibles = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients c WHERE c.deleted_at IS NULL AND c.email IS NOT NULL AND c.email != ''{$own}")->fetchColumn();
$kAdopcion  = $kElegibles > 0 ? round($kActivos * 100 / $kElegibles, 1) : 0.0;

$urlFn = fn(array $over = [], array $remove = []) => cs_qs('portal_gestion', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('portal_gestion', $over, array_values(array_unique([...$remove, 'partial'])));

// URL pública del portal (absoluta para copiar/compartir)
$portalRel = app_public_url('correduria/portal');
$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$dir       = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$portalAbs = !empty($_SERVER['HTTP_HOST']) ? $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/' . $portalRel : $portalRel;
// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-por-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'portal_accesos_activos', 'label' => 'Accesos activos', 'value' => (string)$kActivos, 'tone' => 'success',
          'href' => $fallbackUrlFn(['st' => 'activo', 'p' => 1], ['q']),
          'hx' => ['get' => $urlFn(['st' => 'activo', 'p' => 1], ['q']), 'target' => '#cs-por-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'portal_invitaciones_pendientes', 'label' => 'Invitaciones pendientes', 'value' => (string)$kPend, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => 'pendiente_activacion', 'p' => 1], ['q']),
          'hx' => ['get' => $urlFn(['st' => 'pendiente_activacion', 'p' => 1], ['q']), 'target' => '#cs-por-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'portal_logins_30_dias', 'label' => 'Logins últimos 30 días', 'value' => (string)$kLogin30, 'tone' => 'neutral',
      ],
      [
          'id' => 'portal_adopcion', 'label' => 'Adopción del portal', 'value' => cs_pct($kAdopcion), 'tone' => 'neutral',
          'hint' => $kActivos . ' de ' . $kElegibles . ' clientes con email',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-por-region', cs_url('portal_gestion')); ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10">
          <tr>
            <?php
            echo cs_th('nombre', 'Cliente', $sortCol, $sortDir, $urlFn, '#cs-por-region');
            echo cs_th('email', 'Email de acceso', $sortCol, $sortDir, $urlFn, '#cs-por-region');
            echo cs_th('estado', 'Estado portal', $sortCol, $sortDir, $urlFn, '#cs-por-region');
            echo cs_th('invitado', 'Invitado', $sortCol, $sortDir, $urlFn, '#cs-por-region');
            echo cs_th('acceso', 'Último acceso', $sortCol, $sortDir, $urlFn, '#cs-por-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(6, 'No hay clientes que coincidan con los filtros.', 'globe'); ?>
          <?php foreach ($rows as $r):
              $name  = cs_client_name($r);
              $dUrl  = cs_url('cliente_detalle', ['id' => (int)$r['id']]);
              $email = (string)($r['pu_email'] ?? $r['cli_email'] ?? '');
              $puId  = (int)($r['pu_id'] ?? 0);
              $puSt  = (string)($r['pu_status'] ?? ''); ?>
          <tr class="border-b border-secondary/10 hover:bg-tertiary/5 transition-colors">
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 font-semibold text-primary hover:text-tertiary">
                <?php echo cs_avatar($name); ?><?php echo s($name); ?>
              </a>
            </td>
            <td class="px-3 py-2">
              <?php if ($email !== ''): ?>
              <p class="text-[12px] text-primary"><?php echo s($email); ?></p>
              <?php else: ?>
              <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[11px] flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>Sin email en la ficha</p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php echo $puId > 0
                  ? cs_badge(cs_portal_statuses(), $puSt)
                  : cs_badge(['sin' => ['label' => 'Sin invitar', 'color' => 'slate']], 'sin'); ?>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]" title="<?php echo s(cs_datetime_es($r['pu_created'] ?? null)); ?>">
              <?php echo $puId > 0 ? s(cs_ago($r['pu_created'])) : '—'; ?>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]" title="<?php echo s(cs_datetime_es($r['last_login'] ?? null)); ?>">
              <?php echo !empty($r['last_login']) ? s(cs_ago($r['last_login'])) : '—'; ?>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if (cs_can('gestionar')): ?>
                  <?php if ($puId === 0 || $puSt === 'pendiente_activacion'): ?>
                    <?php if ($email !== ''): ?>
                    <button type="button" onclick="csPorInvite(<?php echo (int)$r['id']; ?>, '<?php echo s(addslashes($name)); ?>')"
                            class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"
                            title="<?php echo $puId === 0 ? 'Enviar invitación al portal' : 'Reenviar invitación (nuevo enlace)'; ?>">
                      <i data-lucide="mail-plus" class="w-3.5 h-3.5"></i><?php echo $puId === 0 ? 'Invitar' : 'Reenviar'; ?>
                    </button>
                    <?php else: ?>
                    <span class="text-[11px] text-secondary italic pr-1">Añade un email para invitar</span>
                    <?php endif; ?>
                  <?php endif; ?>
                  <?php if ($puId > 0 && $puSt !== 'pendiente_activacion'): ?>
                  <button type="button" onclick="csPorToggle(<?php echo $puId; ?>, '<?php echo s($puSt); ?>', '<?php echo s(addslashes($name)); ?>')"
                          class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"
                          title="<?php echo $puSt === 'activo' ? 'Desactivar acceso' : 'Activar acceso'; ?>">
                    <i data-lucide="<?php echo $puSt === 'activo' ? 'power-off' : 'power'; ?>" class="w-4 h-4"></i>
                  </button>
                  <button type="button" onclick="csPorReset(<?php echo $puId; ?>, '<?php echo s(addslashes($name)); ?>')"
                          class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Restablecer contraseña (nuevo enlace)">
                    <i data-lucide="key-round" class="w-4 h-4"></i>
                  </button>
                  <?php endif; ?>
                <?php endif; ?>
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Ver ficha del cliente"><i data-lucide="eye" class="w-4 h-4"></i></a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-por-region', 'asegurados'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = cs_btn($portalRel, 'external-link', 'Abrir portal', 'secondary', false);
  echo cs_page_header('globe', 'Portal del cliente', 'Accesos, invitaciones y actividad del área privada · MOD-19', $actions);
  ?>

  <!-- URL pública del portal -->
  <div data-ds-tone="info" class="rounded-xl px-3.5 py-2.5 mb-4 flex flex-wrap items-center gap-2">
    <i data-lucide="link" data-ds-accent="info" data-ds-accent-role="text" class="w-4 h-4 shrink-0"></i>
    <p class="text-[12px] font-semibold">URL pública del portal:</p>
    <input id="cs-por-url" type="text" readonly value="<?php echo s($portalAbs); ?>"
           class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> bg-neutral/50 text-secondary font-medium flex-1 min-w-[240px]"
           onclick="this.select()">
    <button type="button" onclick="csPorCopy()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
      <i data-lucide="copy" class="w-3.5 h-3.5"></i>Copiar
    </button>
    <a href="<?php echo s($portalRel); ?>" target="_blank" rel="noopener noreferrer" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
      <i data-lucide="external-link" class="w-3.5 h-3.5"></i>Abrir
    </a>
  </div>

  <?php if (is_array($flash) && !empty($flash['activation_url'])): ?>
  <!-- Enlace de activación de la última invitación / reset (flash del router) -->
  <div data-ds-tone="success" class="rounded-xl px-3.5 py-2.5 mb-4 flex flex-wrap items-center gap-2">
    <i data-lucide="key-round" data-ds-accent="success" data-ds-accent-role="text" class="w-4 h-4 shrink-0"></i>
    <p class="text-[12px] font-semibold">Enlace de activación (caduca en 7 días):</p>
    <input type="text" readonly value="<?php echo s((string)$flash['activation_url']); ?>"
           class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> bg-neutral/50 text-secondary font-medium flex-1 min-w-[240px]" onclick="this.select()">
  </div>
  <?php endif; ?>

  <!-- Barra de búsqueda + filtro (fuera de la región: no pierde el foco) -->
  <form id="cs-por-filters" hx-get="<?php echo s(cs_url('portal_gestion', ['partial' => 'table'])); ?>"
        hx-target="#cs-por-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_portal_gestion">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nombre, NIF o email…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="st" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado portal: todos</option>
      <?php foreach (cs_portal_statuses() as $k => $m): ?>
      <option value="<?php echo s($k); ?>" <?php echo $stFilter === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option>
      <?php endforeach; ?>
      <option value="sin" <?php echo $stFilter === 'sin' ? 'selected' : ''; ?>>Sin invitar</option>
    </select>
  </form>

  <?php echo $regionHtml; ?>
</div>

<div id="cs-por-link-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
  <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
  <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="cs-por-link-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <div>
          <h2 id="cs-por-link-title" data-cs-link-title class="text-lg font-bold text-primary">Enlace del portal</h2>
          <p class="mt-1 text-sm text-secondary">Comparte este enlace con el cliente. Caduca en 7 días. (En producción se envía por email; aquí el envío es simulado.)</p>
        </div>
        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</button>
      </header>
      <div class="core-pines-modal__body">
        <input type="text" readonly data-cs-link-value onclick="this.select()"
               class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'block', 'mono'), ENT_QUOTES) ?> bg-neutral/50 text-secondary font-medium">
      </div>
      <footer class="core-pines-modal__footer">
        <a data-cs-link-open href="#" target="_blank" rel="noopener noreferrer" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Probar enlace</a>
        <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button>
      </footer>
    </section>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-portal-gestion">
(function () {
  if (window.__csPortalGestionInit) return;
  window.__csPortalGestionInit = true;
  window.csPorCopy = function () {
    var inp = document.getElementById('cs-por-url');
    if (!inp || !window.CorePines || typeof window.CorePines.copyText !== 'function') return;
    window.CorePines.copyText({
      value: inp.value,
      successMessage: 'URL del portal copiada.',
      errorMessage: 'No se pudo copiar la URL del portal.'
    });
  };

  // Modal con el enlace de activación (además del toast) para poder copiarlo
  window.csPorShowLink = function (title, url) {
    var modal = document.getElementById('cs-por-link-modal');
    if (!modal || !window.CorePines) return;
    var linkValue = modal.querySelector('[data-cs-link-value]');
    var linkOpen = modal.querySelector('[data-cs-link-open]');
    modal.querySelector('[data-cs-link-title]').textContent = title;
    linkValue.value = url;
    linkOpen.href = url;
    window.CorePines.mountModals(modal.parentNode || document);
    window.CorePines.openModal(modal, { initialFocus: '[data-cs-link-value]' });
  };

  window.csPorInvite = function (clientId, name) {
    csConfirm('Se generará un enlace de activación (7 días) para <strong>' + name + '</strong> y se registrará el envío de la invitación por email.', function () {
      csPost('router.php?view=correduria_portal_gestion&action=por_invite', { client_id: clientId }, function (j) {
        if (j && j.ok) {
          if (j.activation_url) csPorShowLink('Invitación para ' + name, j.activation_url);
          csReload('#cs-por-region');
        }
      });
    }, { title: '¿Invitar al portal?', danger: false, okLabel: 'Sí, invitar' });
  };

  window.csPorToggle = function (id, status, name) {
    var activar = status !== 'activo';
    csConfirm(activar
        ? 'El cliente <strong>' + name + '</strong> volverá a poder entrar en el portal con su contraseña.'
        : 'El cliente <strong>' + name + '</strong> dejará de poder acceder al portal (podrás reactivarlo cuando quieras).', function () {
      csPost('router.php?view=correduria_portal_gestion&action=por_toggle', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-por-region');
      });
    }, { title: activar ? '¿Activar acceso?' : '¿Desactivar acceso?', danger: !activar, okLabel: activar ? 'Sí, activar' : 'Sí, desactivar' });
  };

  window.csPorReset = function (id, name) {
    csConfirm('Se generará un nuevo enlace para que <strong>' + name + '</strong> establezca otra contraseña. La actual seguirá funcionando hasta completar el cambio.', function () {
      csPost('router.php?view=correduria_portal_gestion&action=por_reset', { id: id }, function (j) {
        if (j && j.ok) {
          if (j.activation_url) csPorShowLink('Restablecer contraseña de ' + name, j.activation_url);
          csReload('#cs-por-region');
        }
      });
    }, { title: '¿Restablecer contraseña?', danger: false, okLabel: 'Sí, generar enlace' });
  };
})();
</script>
