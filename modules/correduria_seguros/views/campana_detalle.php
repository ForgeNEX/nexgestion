<?php
/**
 * MOD-18 · CAMPAÑAS — resultados de una campaña.
 * Métricas grandes con barras (enviados, abiertos %, clicks %, rebotados,
 * desuscritos) · embudo proporcional · tabla de destinatarios paginada con
 * filtro por estado (?partial=table sobre #cs-camdet-region) · acciones:
 * enviar ahora (cam_send), pausar/reanudar, reenviar a no abiertos
 * (cam_resend → nueva campaña dirigida), duplicar, editar.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_campanas.php';

$flash = $module_action_result ?? null;
$id  = (int)($_GET['id'] ?? 0);
$cam = cs_fetch('cs_campaigns', $id);
if (!$cam) { echo '<div class="p-4 text-red-600 text-sm">Campaña no encontrada.</div>'; return; }
cs_require('ver');

if (!function_exists('cs_cam_type_chip')) {
    /** Chip tipo de campaña con icono (email/whatsapp/carta). */
    function cs_cam_type_chip(?string $t): string {
        $m = cs_campaign_types()[$t] ?? ['label' => (string)$t, 'icon' => 'megaphone', 'color' => 'slate'];
        $c = cs_color_classes($m['color'] ?? 'slate');
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium whitespace-nowrap ' . $c['badge'] . '">'
             . '<i data-lucide="' . s($m['icon']) . '" class="w-3 h-3"></i>' . s($m['label']) . '</span>';
    }
}

$partial = ($_GET['partial'] ?? '') === 'table';
$rst = (string)($_GET['rst'] ?? '');
if (!isset(cs_recipient_statuses()[$rst])) $rst = '';

// ── Métricas en vivo desde los destinatarios ────────────────────────────────
$byStatus = [];
$stq = $pdo->prepare('SELECT status, COUNT(*) AS n FROM cs_campaign_recipients WHERE campaign_id = ? GROUP BY status');
$stq->execute([$id]);
foreach ($stq->fetchAll() as $r) $byStatus[$r['status']] = (int)$r['n'];
$tot = array_sum($byStatus);
$stq = $pdo->prepare('SELECT COUNT(*) AS op, SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) AS cl
                      FROM cs_campaign_recipients WHERE campaign_id = ? AND opened_at IS NOT NULL');
$stq->execute([$id]);
$opRow   = $stq->fetch();
$opened  = (int)($opRow['op'] ?? 0);
$clicked = (int)($opRow['cl'] ?? 0);
$sent    = $tot - ($byStatus['pendiente'] ?? 0);
$bounced = $byStatus['rebotado'] ?? 0;
$unsub   = $byStatus['desuscrito'] ?? 0;
$noOpen  = $byStatus['enviado'] ?? 0; // enviados que no abrieron
$pctOf   = fn(int $n, int $base) => $base > 0 ? round($n * 100 / $base, 1) : 0.0;

$editable = in_array($cam['status'], ['borrador', 'programada', 'pausada'], true);
$filters  = json_decode((string)$cam['segment_filters'], true) ?: [];
$segDesc  = cs_cam_segment_desc((string)$cam['segment_type'], $filters);

$urlFn = fn(array $over = [], array $remove = []) => cs_qs('campana_detalle', $over + ['id' => $id, 'partial' => 'table'], $remove);

// ── Región: tabla de destinatarios ──────────────────────────────────────────
$rWhere = 'r.campaign_id = ?'; $rParams = [$id];
if ($rst !== '') { $rWhere .= ' AND r.status = ?'; $rParams[] = $rst; }
$perPage = cs_per_page();
[$rTotal, $rPage, $rLast, $rOffset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_campaign_recipients r WHERE {$rWhere}", $rParams, $perPage);
$stq = $pdo->prepare("SELECT r.*, c.client_type, c.first_name, c.last_name, c.company_name
                      FROM cs_campaign_recipients r LEFT JOIN cs_clients c ON c.id = r.client_id
                      WHERE {$rWhere} ORDER BY r.opened_at IS NULL, r.id ASC LIMIT {$perPage} OFFSET {$rOffset}");
$stq->execute($rParams);
$recips = $stq->fetchAll();

ob_start();
?>
<div id="cs-camdet-region" data-url="<?php echo s($urlFn()); ?>">
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex flex-wrap items-center gap-1.5 px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5 mr-2"><i data-lucide="users" class="w-3.5 h-3.5 text-indigo-500"></i>Destinatarios</p>
      <a href="#" hx-get="<?php echo s($urlFn(['p' => 1], ['rst'])); ?>" hx-target="#cs-camdet-region" hx-swap="outerHTML" <?php echo ui_selected_attribute($rst === '', 'current'); ?>
         class="<?= htmlspecialchars(ui_selectable_classes('chip'), ENT_QUOTES) ?> inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-medium">Todos (<?php echo $tot; ?>)</a>
      <?php foreach (cs_recipient_statuses() as $k => $m): if (empty($byStatus[$k])) continue; ?>
      <a href="#" hx-get="<?php echo s($urlFn(['rst' => $k, 'p' => 1])); ?>" hx-target="#cs-camdet-region" hx-swap="outerHTML" <?php echo ui_selected_attribute($rst === $k, 'current'); ?>
         class="<?= htmlspecialchars(ui_selectable_classes('chip'), ENT_QUOTES) ?> inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-medium">
        <?php echo s($m['label']); ?> (<?php echo (int)$byStatus[$k]; ?>)</a>
      <?php endforeach; ?>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr><?php echo cs_th_plain('Asegurado') . cs_th_plain('Email') . cs_th_plain('Estado') . cs_th_plain('Enviado') . cs_th_plain('Abierto') . cs_th_plain('Click'); ?></tr>
        </thead>
        <tbody>
          <?php if (!$recips) echo cs_empty(6, $tot === 0 ? 'Aún no hay destinatarios: se generan al programar o enviar la campaña.' : 'No hay destinatarios con este estado.', 'users'); ?>
          <?php foreach ($recips as $r):
              $rName = $r['client_id'] ? cs_client_name($r) : '—';
              $cUrl  = $r['client_id'] ? cs_url('cliente_detalle', ['id' => (int)$r['client_id']]) : null; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2">
              <?php if ($cUrl): ?>
              <a href="<?php echo s($cUrl); ?>" hx-get="<?php echo s($cUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 font-medium text-primary hover:text-indigo-600"><?php echo cs_avatar($rName); ?><?php echo s($rName); ?></a>
              <?php else: echo s($rName); endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s((string)$r['email']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_recipient_statuses(), $r['status']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo cs_datetime_es($r['sent_at']); ?></td>
            <td class="px-3 py-2 text-[12px] <?php echo $r['opened_at'] ? 'text-emerald-600 font-medium' : 'text-secondary'; ?>"><?php echo cs_datetime_es($r['opened_at']); ?></td>
            <td class="px-3 py-2 text-[12px] <?php echo $r['clicked_at'] ? 'text-indigo-600 font-medium' : 'text-secondary'; ?>"><?php echo cs_datetime_es($r['clicked_at']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($rTotal, $rPage, $rLast, $rOffset, $perPage, $urlFn, '#cs-camdet-region', 'destinatarios'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

// ── Tarjeta de métrica grande con barra ──────────────────────────────────────
$metricCard = function (string $label, int $value, float $pct, string $color, string $icon, string $pctLabel = 'de enviados'): string {
    $c = cs_color_classes($color);
    return '<div class="bg-surface rounded-xl border border-slate-200 p-3.5">'
         . '<div class="flex items-start justify-between gap-1"><p class="text-[11px] text-secondary">' . s($label) . '</p>'
         . '<i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 ' . $c['text'] . ' shrink-0"></i></div>'
         . '<p class="text-2xl font-bold ' . $c['text'] . ' mt-0.5">' . $value
         . ' <span class="text-[12px] font-semibold text-secondary">(' . number_format($pct, 1, ',', '.') . ' %)</span></p>'
         . '<div class="mt-2 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">'
         . '<div class="h-full rounded-full ' . $c['dot'] . '" style="width:' . min(100, $pct) . '%"></div></div>'
         . '<p class="text-[10px] text-slate-400 mt-1">' . s($pctLabel) . '</p></div>';
};
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $hdrActions = '';
  if ($editable && cs_can('editar')) $hdrActions .= cs_btn(cs_url('campana_form', ['id' => $id]), 'pencil', 'Editar', 'secondary');
  if (cs_can('crear')) $hdrActions .= '<button type="button" onclick="csCamDetDuplicate(' . $id . ')"
      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
      <i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>';
  if (in_array($cam['status'], ['programada', 'enviando', 'pausada'], true) && cs_can('editar')) {
      $isPaused = $cam['status'] === 'pausada';
      $hdrActions .= '<button type="button" onclick="csCamDetPause(' . $id . ')"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
          <i data-lucide="' . ($isPaused ? 'play' : 'pause') . '" class="w-3.5 h-3.5"></i>' . ($isPaused ? 'Reanudar' : 'Pausar') . '</button>';
  }
  if ($cam['status'] === 'enviada' && $noOpen > 0 && cs_can('editar')) {
      $hdrActions .= '<button type="button" onclick="csCamDetResend(' . $id . ', ' . $noOpen . ')"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-[12.5px] font-semibold text-indigo-700 hover:bg-indigo-100">
          <i data-lucide="redo-2" class="w-3.5 h-3.5"></i>Reenviar a no abiertos (' . $noOpen . ')</button>';
  }
  if ($editable && cs_can('editar')) {
      $hdrActions .= '<button type="button" onclick="csCamDetSend(' . $id . ', \'' . s(addslashes($cam['name'])) . '\')"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-[12.5px] font-semibold text-white hover:bg-slate-700">
          <i data-lucide="send" class="w-3.5 h-3.5"></i>Enviar ahora</button>';
  }
  echo cs_page_header('megaphone', s($cam['name']) . ' ' . cs_badge(cs_campaign_statuses(), $cam['status']),
      'Campaña #' . $id . ' · Resultados', $hdrActions, cs_url('campanas'), 'Volver a campañas');
  ?>

  <!-- Métricas grandes -->
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php
    echo $metricCard('Enviados', $sent, $pctOf($sent, $tot), 'indigo', 'send', 'de ' . $tot . ' destinatarios');
    echo $metricCard('Abiertos', $opened, $pctOf($opened, $sent), 'emerald', 'mail-open');
    echo $metricCard('Clicks', $clicked, $pctOf($clicked, $sent), 'purple', 'mouse-pointer-click');
    echo $metricCard('Rebotados', $bounced, $pctOf($bounced, $sent), 'red', 'mail-x');
    echo $metricCard('Desuscritos', $unsub, $pctOf($unsub, $sent), 'orange', 'user-minus');
    ?>
  </div>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 space-y-4">
      <!-- Embudo -->
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="filter" class="w-3.5 h-3.5 text-indigo-500"></i>Embudo de la campaña</p>
        <?php if ($tot === 0): ?>
          <p class="text-[12px] text-secondary">Sin datos todavía: los destinatarios se generan al programar o enviar.</p>
        <?php else:
          $funnel = [
              ['label' => 'Destinatarios', 'n' => $tot,     'cls' => 'bg-slate-400'],
              ['label' => 'Enviados',      'n' => $sent,    'cls' => 'bg-indigo-400'],
              ['label' => 'Abiertos',      'n' => $opened,  'cls' => 'bg-emerald-500'],
              ['label' => 'Clicks',        'n' => $clicked, 'cls' => 'bg-purple-500'],
          ];
          foreach ($funnel as $f):
            $w = $tot > 0 ? max(2, round($f['n'] * 100 / $tot)) : 0; ?>
          <div class="flex items-center gap-3 mb-2">
            <span class="w-24 text-[11.5px] text-secondary shrink-0 text-right"><?php echo s($f['label']); ?></span>
            <div class="flex-1 h-6 rounded-md bg-slate-50 overflow-hidden">
              <div class="h-full rounded-md <?php echo $f['cls']; ?> flex items-center justify-end px-2" style="width:<?php echo $w; ?>%">
                <span class="text-[10.5px] font-bold text-white"><?php echo $f['n']; ?></span>
              </div>
            </div>
            <span class="w-14 text-[11px] font-semibold text-primary shrink-0"><?php echo number_format($pctOf($f['n'], $tot), 1, ',', '.'); ?> %</span>
          </div>
          <?php endforeach; endif; ?>
      </div>

      <!-- Destinatarios (región paginada con filtro por estado) -->
      <?php echo $regionHtml; ?>
    </div>

    <!-- Columna derecha: detalles + contenido -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 text-indigo-500"></i>Detalles</p>
        <div class="space-y-2">
          <?php foreach ([
              'Canal'      => cs_cam_type_chip($cam['type']),
              'Estado'     => cs_badge(cs_campaign_statuses(), $cam['status']),
              'Segmento'   => '<span class="text-[12px] font-medium text-primary text-right">' . s($segDesc) . '</span>',
              'Programada' => '<span class="text-[12px] font-medium text-primary">' . cs_datetime_es($cam['scheduled_at']) . '</span>',
              'Enviada'    => '<span class="text-[12px] font-medium text-primary">' . cs_datetime_es($cam['sent_at']) . '</span>',
              'Creada'     => '<span class="text-[12px] font-medium text-primary">' . cs_date_es($cam['created_at']) . '</span>',
          ] as $lbl => $val): ?>
          <div class="flex items-start justify-between gap-3 border-b border-dotted border-slate-200 pb-1.5">
            <span class="text-[12px] text-secondary shrink-0"><?php echo s($lbl); ?></span><?php echo $val; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="file-text" class="w-3.5 h-3.5 text-indigo-500"></i>Contenido</p>
        <?php if ($cam['subject']): ?><p class="text-[12.5px] font-semibold text-primary mb-1.5"><?php echo s($cam['subject']); ?></p><?php endif; ?>
        <p class="text-[12px] text-primary whitespace-pre-line bg-slate-50 rounded-lg p-3 border border-slate-100 max-h-72 overflow-y-auto"><?php echo s((string)$cam['body']); ?></p>
      </div>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-campana-detalle">
(function () {
  if (window.__csCampanaDetalleInit) return;
  window.__csCampanaDetalleInit = true;

  function reloadDetail(id) {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=correduria_campana_detalle&id=' + id, { target: '#main-content', swap: 'innerHTML' });
  }

  window.csCamDetSend = function (id, name) {
    csConfirm('Se enviará la campaña <strong>' + name + '</strong> a todos los destinatarios de su segmento (envío simulado en preview).', function () {
      csPost('router.php?view=correduria_campanas&action=cam_send', { id: id }, function (j) {
        if (j && j.ok) reloadDetail(id);
      });
    }, { title: '¿Enviar campaña ahora?', danger: false, okLabel: 'Sí, enviar' });
  };

  window.csCamDetPause = function (id) {
    csPost('router.php?view=correduria_campanas&action=cam_pause', { id: id }, function (j) {
      if (j && j.ok) reloadDetail(id);
    });
  };

  window.csCamDetResend = function (id, n) {
    csConfirm('Se creará una <strong>nueva campaña</strong> dirigida a los ' + n + ' destinatarios que no abrieron el mensaje. Podrás revisarla antes de enviarla.', function () {
      csPost('router.php?view=correduria_campanas&action=cam_resend', { id: id }, function (j) {
        if (j && j.ok && j.id && window.htmx) {
          htmx.ajax('GET', 'router.php?view=correduria_campana_form&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
        }
      });
    }, { title: '¿Reenviar a no abiertos?', danger: false, okLabel: 'Crear reenvío' });
  };

  window.csCamDetDuplicate = function (id) {
    csPost('router.php?view=correduria_campanas&action=cam_duplicate', { id: id }, function (j) {
      if (j && j.ok && j.id && window.htmx) {
        htmx.ajax('GET', 'router.php?view=correduria_campana_form&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      }
    });
  };
})();
</script>
