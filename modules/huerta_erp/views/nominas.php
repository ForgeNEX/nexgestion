<?php
/**
 * Grupo Huerta ERP · Administración › Nóminas (vista `hue_nominas`).
 *
 * Registro mensual de nóminas por trabajador (bruto, SS trabajador, IRPF, neto, SS empresa, otros
 * costes, COSTE EMPRESA calculado, horas extra, dietas y PDF de la gestoría). Pestañas:
 *  - Matriz: trabajadores × meses del año con el coste empresa, subtotales por línea (fibra /
 *    reformas / oficina, según tec_tecnicos.linea o la ficha de RRHH) y totales por mes.
 *  - Registro del mes: detalle de cada nómina con totales, PDF, edición y borrado.
 * Importador CSV/XLSX de la gestoría (nominas_importar, plantilla nominas_plantilla) y export XLSX.
 * Estas cifras son la fuente de COSTE REAL de personal (hue_nominas_coste / hue_nomina_coste_tecnico).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/hue_admin.php';
hue_require('ver');
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
$flash = $module_action_result ?? null;

if (!hue_admin_schema_ready($pdo)) {
    echo '<div data-module-root="huerta_erp" class="p-6"><div class="bg-surface rounded-xl border border-secondary/10 p-6 text-center text-sm text-secondary">'
        . 'El esquema de Administración no está instalado. Reinstala o actualiza el módulo <strong>Grupo Huerta ERP</strong>.</div></div>';
    return;
}

$gestionar = tec_puede('hue_nominas.gestionar');
$hoy = tec_today();
$mesActual = substr($hoy, 0, 7);
$tab = (string) ($_GET['tab'] ?? 'matriz');
if (!in_array($tab, ['matriz', 'registro'], true)) {
    $tab = 'matriz';
}
$anio = (int) ($_GET['anio'] ?? substr($hoy, 0, 4));
if ($anio < 2000 || $anio > 2100) {
    $anio = (int) substr($hoy, 0, 4);
}
$linea = (string) ($_GET['linea'] ?? '');
$lineas = hue_admin_lineas();
if (!isset($lineas[$linea])) {
    $linea = '';
}
$ultPer = (string) ($pdo->query('SELECT MAX(periodo) FROM hue_nominas')->fetchColumn() ?: '');
$mesSel = hue_admin_periodo($_GET['mes'] ?? '') ?? ($ultPer !== '' ? $ultPer : date('Y-m', strtotime($mesActual . '-01 -1 month')));
$trabajadores = hue_admin_trabajadores($pdo);
$trabOpts = hue_admin_trabajadores_opciones($pdo);
$tiposNom = hue_admin_tipos_nomina();
$eur = static fn(int $c): string => tec_money($c);
$url = static fn(array $p = []): string => hue_admin_url('hue_nominas', $p);
$fieldCls = s(ui_field_classes('text', 'sm'));
$selectCls = s(ui_field_classes('select', 'sm'));

// Años con nóminas (+ el actual) para el selector
$anios = array_map('intval', $pdo->query('SELECT DISTINCT substr(periodo, 1, 4) FROM hue_nominas ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN));
$anios[] = (int) substr($hoy, 0, 4);
$anios[] = $anio;
$anios = array_values(array_unique($anios));
rsort($anios);

// Nóminas del año (para matriz, KPIs y edición desde la celda)
$st = $pdo->prepare('SELECT * FROM hue_nominas WHERE periodo >= :d1 AND periodo <= :h1 ORDER BY periodo, trabajador_id, tipo');
$st->execute([':d1' => $anio . '-01', ':h1' => $anio . '-12']);
$nomAnio = $st->fetchAll(PDO::FETCH_ASSOC);
$enLinea = static fn(int $tid): bool => $linea === '' || (($trabajadores[$tid]['linea'] ?? 'oficina') === $linea);
$nomAnio = array_values(array_filter($nomAnio, static fn($n) => $enLinea((int) $n['trabajador_id'])));
$celdas = [];
foreach ($nomAnio as $n) {
    $celdas[(int) $n['trabajador_id']][(string) $n['periodo']][] = $n;
}
$costeAnio = array_sum(array_map(static fn($n) => (int) $n['coste_empresa_cents'], $nomAnio));
$netoAnio = array_sum(array_map(static fn($n) => (int) $n['neto_cents'], $nomAnio));
$brutoAnio = array_sum(array_map(static fn($n) => (int) $n['bruto_cents'], $nomAnio));

// Registro del mes seleccionado
$st = $pdo->prepare('SELECT * FROM hue_nominas WHERE periodo = :p ORDER BY trabajador_id, tipo');
$st->execute([':p' => $mesSel]);
$nomMes = array_values(array_filter($st->fetchAll(PDO::FETCH_ASSOC), static fn($n) => $enLinea((int) $n['trabajador_id'])));
$ordenTrab = array_flip(array_keys($trabajadores));
usort($nomMes, static fn($a, $b) => [$ordenTrab[(int) $a['trabajador_id']] ?? PHP_INT_MAX, $a['tipo']] <=> [$ordenTrab[(int) $b['trabajador_id']] ?? PHP_INT_MAX, $b['tipo']]);
$costeMes = array_sum(array_map(static fn($n) => (int) $n['coste_empresa_cents'], $nomMes));
$conNomina = array_flip(array_map(static fn($n) => (int) $n['trabajador_id'], $nomMes));
$sinNomina = array_filter($trabajadores, static fn($t) => $t['estado'] === 'activo' && !isset($conNomina[$t['id']]) && ($linea === '' || $t['linea'] === $linea));

/** JSON de una nómina para el modal de edición (importes en euros con coma). */
$nomJson = static function (array $n) use ($trabajadores): string {
    $e = static fn($c): string => number_format(((int) $c) / 100, 2, ',', '');
    return s(json_encode([
        'id' => (int) $n['id'], 'trabajador_id' => (int) $n['trabajador_id'], 'periodo' => $n['periodo'], 'tipo' => $n['tipo'],
        'bruto' => $e($n['bruto_cents']), 'ss_trabajador' => $e($n['ss_trabajador_cents']), 'irpf' => $e($n['irpf_cents']), 'neto' => $e($n['neto_cents']),
        'ss_empresa' => $e($n['ss_empresa_cents']), 'otros_costes' => $e($n['otros_costes_cents']), 'horas_extra' => tec_fmt_num((float) $n['horas_extra'], 2),
        'horas_extra_importe' => $e($n['horas_extra_cents']), 'dietas' => $e($n['dietas_cents']), 'notas' => (string) $n['notas'],
        'pdf' => (string) ($n['pdf_nombre'] ?? ''), 'nombre' => $trabajadores[(int) $n['trabajador_id']]['nombre'] ?? '',
    ], JSON_UNESCAPED_UNICODE));
};

$descargas = '<a href="' . s($url(['action' => 'nominas_plantilla', 'periodo' => $mesSel])) . '" hx-boost="false" target="_blank" rel="noopener" class="' . s(ui_button_classes('ghost', 'sm')) . '"><i data-lucide="file-down" class="w-3.5 h-3.5"></i>Plantilla</a>'
    . '<a href="' . s($url(['action' => 'nominas_export', 'anio' => $anio, 'linea' => $linea, 'modo' => $tab === 'registro' ? 'detalle' : 'matriz'])) . '" hx-boost="false" target="_blank" rel="noopener" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>Exportar Excel</a>';
if ($gestionar) {
    $descargas .= '<button type="button" aria-haspopup="dialog" aria-controls="hue-nom-imp-modal" data-hue-nom-open="import" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar gestoría</button>'
        . '<button type="button" aria-haspopup="dialog" aria-controls="hue-nom-modal" data-hue-nom-open="nueva" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva nómina</button>';
}
$back = hue_btn(hue_admin_url('hue_rrhh'), 'users', 'RRHH', 'ghost');
?>
<div data-module-root="huerta_erp" id="hue-nom-root" data-mes="<?= s($mesSel) ?>" x-data>
  <?= hue_flash_toast($flash) ?>
  <?= hue_page_header('receipt-euro', 'Nóminas', 'Coste real de personal: registro mensual de la gestoría, coste empresa por trabajador, mes y línea', $back . $descargas) ?>

  <?= hue_kpis([
      ['label' => 'Coste empresa ' . $anio, 'value' => $eur($costeAnio), 'sub' => count($nomAnio) . ' nóminas' . ($linea ? ' · ' . $lineas[$linea]['label'] : '')],
      ['label' => 'Coste ' . hue_admin_mes_label($mesSel), 'value' => $eur($costeMes), 'sub' => count($nomMes) . ' nóminas', 'url' => $url(['tab' => 'registro', 'mes' => $mesSel, 'anio' => $anio, 'linea' => $linea])],
      ['label' => 'Bruto ' . $anio, 'value' => $eur($brutoAnio)],
      ['label' => 'Neto pagado ' . $anio, 'value' => $eur($netoAnio)],
      ['label' => 'Activos sin nómina', 'value' => (string) count($sinNomina), 'sub' => 'en ' . hue_admin_mes_label($mesSel)],
  ]) ?>

  <?= hue_tabs([
      'matriz' => ['label' => 'Matriz anual', 'url' => $url(['anio' => $anio, 'linea' => $linea]), 'icon' => 'table'],
      'registro' => ['label' => 'Registro del mes', 'url' => $url(['tab' => 'registro', 'anio' => $anio, 'linea' => $linea, 'mes' => $mesSel]), 'icon' => 'list', 'count' => count($nomMes)],
  ], $tab) ?>

  <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="hue_nominas"><input type="hidden" name="tab" value="<?= s($tab) ?>">
    <?php if ($tab === 'matriz'): ?>
    <select name="anio" aria-label="Año" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>"><?php foreach ($anios as $a): ?><option value="<?= $a ?>" <?= $a === $anio ? 'selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
    <?php else: ?>
    <input type="month" name="mes" aria-label="Mes" value="<?= s($mesSel) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
    <input type="hidden" name="anio" value="<?= $anio ?>">
    <?php endif; ?>
    <select name="linea" aria-label="Línea" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todas las líneas</option>
      <?php foreach ($lineas as $k => $l): ?><option value="<?= s($k) ?>" <?= $linea === $k ? 'selected' : '' ?>><?= s($l['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

<?php if ($tab === 'matriz'):
    $meses = hue_admin_meses($anio . '-01', $anio . '-12');
    $totMes = [];
    $porLinea = [];
    ?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[12px] hue-nom-matriz">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-secondary sticky left-0 bg-surface z-10 min-w-[190px]">Trabajador</th>
        <?php foreach ($meses as $m): ?><th class="px-2 py-2 text-right text-[11px] font-semibold uppercase tracking-wide whitespace-nowrap <?= $m === $mesActual ? 'text-primary' : 'text-secondary' ?>">
          <a href="<?= s($url(['tab' => 'registro', 'mes' => $m, 'anio' => $anio, 'linea' => $linea])) ?>" hx-get="<?= s($url(['tab' => 'registro', 'mes' => $m, 'anio' => $anio, 'linea' => $linea])) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="hover:underline"><?= s(hue_admin_mes_label($m)) ?></a></th><?php endforeach; ?>
        <th class="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wide text-secondary">Total</th>
      </tr></thead>
      <tbody>
      <?php $hayFilas = false;
      foreach ($lineas as $lk => $lv):
          if ($linea !== '' && $lk !== $linea) {
              continue;
          }
          $filas = array_filter($trabajadores, static fn($t) => $t['linea'] === $lk && ($t['estado'] === 'activo' || isset($celdas[$t['id']])));
          if (!$filas) {
              continue;
          }
          $hayFilas = true;
          $sub = [];
          ?>
        <tr class="bg-neutral/40 border-b border-secondary/10"><td colspan="<?= count($meses) + 2 ?>" class="px-3 py-1.5 sticky left-0"><?= hue_badge($lineas, $lk) ?> <span class="text-[11px] text-secondary"><?= count($filas) ?> trabajadores</span></td></tr>
        <?php foreach ($filas as $t): $totT = 0; ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-1.5 sticky left-0 bg-surface z-10"><span class="font-medium text-primary"><?= s($t['nombre']) ?></span><?= $t['estado'] !== 'activo' ? ' <span class="text-[10.5px] text-tertiary">(' . s($t['estado']) . ')</span>' : '' ?></td>
          <?php foreach ($meses as $m):
              $ns = $celdas[$t['id']][$m] ?? [];
              $c = array_sum(array_map(static fn($n) => (int) $n['coste_empresa_cents'], $ns));
              $totT += $c;
              $sub[$m] = ($sub[$m] ?? 0) + $c;
              $txt = $c ? number_format($c / 100, 0, ',', '.') : ($gestionar ? '+' : '·');
              $title = $c ? tec_money($c) . (count($ns) > 1 ? ' (' . count($ns) . ' nóminas)' : '') : 'Sin nómina';
              ?>
          <td class="px-1 py-1 text-right">
            <?php if (count($ns) === 1 && $gestionar): ?>
            <button type="button" class="hue-nom-cell" data-hue-nom-edit='<?= $nomJson($ns[0]) ?>' title="<?= s($title) ?>"><?= s($txt) ?><?= $ns[0]['pdf_ruta'] ? '<i data-lucide="paperclip" class="w-2.5 h-2.5 inline ml-0.5 text-tertiary"></i>' : '' ?></button>
            <?php elseif (count($ns) > 1): $ru = $url(['tab' => 'registro', 'mes' => $m, 'anio' => $anio, 'linea' => $linea]); ?>
            <a href="<?= s($ru) ?>" hx-get="<?= s($ru) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="hue-nom-cell" title="<?= s($title) ?>"><?= s($txt) ?>*</a>
            <?php elseif ($gestionar): ?>
            <button type="button" class="hue-nom-cell hue-nom-cell--vacia" data-hue-nom-new="<?= (int) $t['id'] ?>" data-periodo="<?= s($m) ?>" title="Registrar nómina de <?= s($t['nombre']) ?> · <?= s(hue_admin_mes_label($m)) ?>"><?= s($txt) ?></button>
            <?php else: ?>
            <span class="hue-nom-cell <?= $c ? '' : 'hue-nom-cell--vacia' ?>" title="<?= s($title) ?>"><?= s($txt) ?></span>
            <?php endif; ?>
          </td>
          <?php endforeach; ?>
          <td class="px-3 py-1.5 text-right font-semibold whitespace-nowrap"><?= $totT ? s(tec_money($totT)) : '—' ?></td>
        </tr>
        <?php endforeach;
          foreach ($sub as $m => $c) {
              $totMes[$m] = ($totMes[$m] ?? 0) + $c;
          }
          $porLinea[$lk] = $sub;
          ?>
        <tr class="border-b border-secondary/10 bg-neutral/20">
          <td class="px-3 py-1.5 sticky left-0 bg-surface z-10 text-[11.5px] font-semibold text-secondary">Subtotal <?= s($lv['label']) ?></td>
          <?php foreach ($meses as $m): ?><td class="px-2 py-1.5 text-right text-[11.5px] font-semibold text-secondary whitespace-nowrap"><?= !empty($sub[$m]) ? s(number_format($sub[$m] / 100, 0, ',', '.')) : '—' ?></td><?php endforeach; ?>
          <td class="px-3 py-1.5 text-right text-[11.5px] font-semibold whitespace-nowrap"><?= s(tec_money(array_sum($sub))) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$hayFilas) echo hue_empty(count($meses) + 2, 'No hay trabajadores en esta línea. Dalos de alta en Trabajadores.', 'users'); ?>
      </tbody>
      <tfoot class="border-t-2 border-secondary/20 bg-neutral/30"><tr>
        <td class="px-3 py-2 sticky left-0 bg-surface z-10 font-semibold">Total coste empresa</td>
        <?php foreach ($meses as $m): ?><td class="px-2 py-2 text-right font-semibold whitespace-nowrap"><?= !empty($totMes[$m]) ? s(number_format($totMes[$m] / 100, 0, ',', '.')) : '—' ?></td><?php endforeach; ?>
        <td class="px-3 py-2 text-right font-bold whitespace-nowrap"><?= s(tec_money(array_sum($totMes))) ?></td>
      </tr></tfoot>
    </table></div>
  </div>
  <p class="text-[11.5px] text-secondary flex items-center gap-1.5 mb-4"><i data-lucide="info" class="w-3.5 h-3.5"></i>Importes en euros (coste empresa = bruto + SS empresa + otros costes). <?= $gestionar ? 'Pulsa una celda para registrar o editar la nómina.' : '' ?> * = varias nóminas en el mes (paga extra, finiquito…).</p>
  <?php
    $colL = ['fibra' => '#0ea5e9', 'reformas' => '#f59e0b', 'ambas' => '#8b5cf6', 'oficina' => '#64748b'];
    $series = [];
    $cols = [];
    foreach ($porLinea as $lk => $sub) {
        if (!array_sum($sub)) {
            continue;
        }
        $series[] = ['name' => $lineas[$lk]['label'], 'stack' => 'coste', 'data' => array_map(static fn($m) => round(($sub[$m] ?? 0) / 100, 2), $meses)];
        $cols[] = $colL[$lk];
    }
    if ($series):
        $cfg = ['chart' => ['type' => 'bar', 'height' => 260, 'stacked' => true, 'toolbar' => ['show' => false]], 'series' => $series,
            'xaxis' => ['categories' => array_map(static fn($m) => hue_admin_mes_label($m), $meses)], 'colors' => $cols];
        ?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="chart-column" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Coste empresa por mes y línea · <?= $anio ?></p></div>
    <div class="p-3"><div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfg, JSON_UNESCAPED_UNICODE)) ?>" style="min-height:260px"></div></div>
  </div>
  <?php endif; ?>

<?php else: /* registro del mes */
    $tot = ['bruto_cents' => 0, 'ss_trabajador_cents' => 0, 'irpf_cents' => 0, 'neto_cents' => 0, 'ss_empresa_cents' => 0, 'otros_costes_cents' => 0, 'coste_empresa_cents' => 0, 'dietas_cents' => 0];
    $hx = 0.0;
    ?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th_plain('Trabajador') ?><?= hue_th_plain('Tipo') ?><?= hue_th_plain('Bruto', 'right') ?><?= hue_th_plain('SS trab.', 'right') ?><?= hue_th_plain('IRPF', 'right') ?>
        <?= hue_th_plain('Neto', 'right') ?><?= hue_th_plain('SS empresa', 'right') ?><?= hue_th_plain('Otros', 'right') ?><?= hue_th_plain('Coste empresa', 'right') ?>
        <?= hue_th_plain('H. extra', 'right') ?><?= hue_th_plain('Dietas', 'right') ?><?= hue_th_plain('', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$nomMes) echo hue_empty(12, 'Sin nóminas en ' . hue_admin_mes_label($mesSel, false) . '. Impórtalas del fichero de la gestoría o regístralas a mano.', 'receipt-euro'); ?>
        <?php foreach ($nomMes as $n):
            foreach ($tot as $k => $v) {
                $tot[$k] += (int) $n[$k];
            }
            $hx += (float) $n['horas_extra'];
            $t = $trabajadores[(int) $n['trabajador_id']] ?? null;
            $pdfUrl = $url(['action' => 'nomina_pdf', 'id' => $n['id']]); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2"><span class="font-medium text-primary"><?= s($t['nombre'] ?? ('#' . $n['trabajador_id'])) ?></span>
            <span class="block text-[11px] text-secondary"><?= s($t['dni'] ?? '') ?><?= $t ? ' · ' . s($lineas[$t['linea']]['label'] ?? '') : '' ?><?= $n['origen'] === 'importacion' ? ' · importada' : '' ?></span></td>
          <td class="px-3 py-2"><?= hue_badge($tiposNom, $n['tipo']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap"><?= s($eur((int) $n['bruto_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap text-secondary"><?= s($eur((int) $n['ss_trabajador_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap text-secondary"><?= s($eur((int) $n['irpf_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap"><?= s($eur((int) $n['neto_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap text-secondary"><?= s($eur((int) $n['ss_empresa_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap text-secondary"><?= s($eur((int) $n['otros_costes_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap font-semibold"><?= s($eur((int) $n['coste_empresa_cents'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap"><?= (float) $n['horas_extra'] ? s(tec_fmt_num((float) $n['horas_extra'], 2)) . ' h' : '—' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap"><?= (int) $n['dietas_cents'] ? s($eur((int) $n['dietas_cents'])) : '—' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($n['pdf_ruta']): ?><a href="<?= s($pdfUrl) ?>" hx-boost="false" target="_blank" rel="noopener" aria-label="Ver PDF de la nómina" title="<?= s((string) $n['pdf_nombre']) ?>" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> inline-flex"><i data-lucide="file-text" class="w-3.5 h-3.5"></i></a><?php endif; ?>
            <?php if ($gestionar): ?>
            <button type="button" aria-label="Editar nómina" aria-haspopup="dialog" aria-controls="hue-nom-modal" data-hue-nom-edit='<?= $nomJson($n) ?>' class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar nómina" data-hue-nom-del="<?= (int) $n['id'] ?>" data-msg="Se eliminará la nómina de <?= s($t['nombre'] ?? '') ?> (<?= s(hue_admin_mes_label((string) $n['periodo'])) ?>) y su PDF." class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($nomMes): ?>
      <tfoot class="border-t-2 border-secondary/20 bg-neutral/30 font-semibold"><tr>
        <td class="px-3 py-2" colspan="2">Total <?= s(hue_admin_mes_label($mesSel)) ?></td>
        <?php foreach (['bruto_cents', 'ss_trabajador_cents', 'irpf_cents', 'neto_cents', 'ss_empresa_cents', 'otros_costes_cents', 'coste_empresa_cents'] as $k): ?>
        <td class="px-3 py-2 text-right whitespace-nowrap"><?= s($eur($tot[$k])) ?></td>
        <?php endforeach; ?>
        <td class="px-3 py-2 text-right whitespace-nowrap"><?= $hx ? s(tec_fmt_num($hx, 2)) . ' h' : '—' ?></td>
        <td class="px-3 py-2 text-right whitespace-nowrap"><?= s($eur($tot['dietas_cents'])) ?></td>
        <td></td>
      </tr></tfoot>
      <?php endif; ?>
    </table></div>
  </div>
  <?php if ($sinNomina): ?>
  <div class="bg-surface rounded-xl border border-secondary/10 p-3.5 mb-4">
    <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="user-x" class="w-3.5 h-3.5"></i>Activos sin nómina en <?= s(hue_admin_mes_label($mesSel, false)) ?> (<?= count($sinNomina) ?>)</p>
    <div class="flex flex-wrap gap-1.5">
      <?php foreach ($sinNomina as $t): ?>
        <?php if ($gestionar): ?><button type="button" data-hue-nom-new="<?= (int) $t['id'] ?>" data-periodo="<?= s($mesSel) ?>" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="plus" class="w-3 h-3"></i><?= s($t['nombre']) ?></button>
        <?php else: ?><?= hue_admin_badge($t['nombre'], 'neutral') ?><?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($gestionar): ?>
  <!-- Modal nómina -->
  <div id="hue-nom-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-nom-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-nom-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-nom-form" class="core-pines-modal__form" data-hue-nom-form="nomina_guardar" enctype="multipart/form-data">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-nom-title" class="core-pines-modal__title">Nueva nómina</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-2 md:grid-cols-4 gap-3">
          <div class="col-span-2"><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= $selectCls ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $id => $n): ?><option value="<?= (int) $id ?>"><?= s($n) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Periodo', true) ?><input type="month" name="periodo" class="<?= $fieldCls ?>"><p data-err="periodo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Tipo') ?><select name="tipo" class="<?= $selectCls ?>"><?php foreach ($tiposNom as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Bruto (total devengado) €', true) ?><input name="bruto" inputmode="decimal" data-hue-calc class="<?= $fieldCls ?> text-right" placeholder="0,00"><p data-err="bruto" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('SS trabajador €') ?><input name="ss_trabajador" inputmode="decimal" data-hue-calc class="<?= $fieldCls ?> text-right" placeholder="0,00"></div>
          <div><?= hue_label('IRPF €') ?><input name="irpf" inputmode="decimal" data-hue-calc class="<?= $fieldCls ?> text-right" placeholder="0,00"></div>
          <div><?= hue_label('Neto (líquido) €') ?><input name="neto" inputmode="decimal" class="<?= $fieldCls ?> text-right" data-hue-neto placeholder="auto"></div>
          <div><?= hue_label('SS empresa €') ?><input name="ss_empresa" inputmode="decimal" data-hue-calc class="<?= $fieldCls ?> text-right" placeholder="0,00"></div>
          <div><?= hue_label('Otros costes €') ?><input name="otros_costes" inputmode="decimal" data-hue-calc class="<?= $fieldCls ?> text-right" placeholder="0,00"></div>
          <div class="col-span-2 flex flex-col justify-end"><span class="<?= s(ui_field_label_classes('sm')) ?>">Coste empresa</span>
            <p class="text-[18px] font-bold text-primary" data-hue-coste>0,00 €</p><span class="text-[10.5px] text-secondary">bruto + SS empresa + otros costes</span></div>
          <div><?= hue_label('Horas extra (h)') ?><input name="horas_extra" inputmode="decimal" class="<?= $fieldCls ?> text-right" placeholder="0"></div>
          <div><?= hue_label('Importe horas extra €') ?><input name="horas_extra_importe" inputmode="decimal" class="<?= $fieldCls ?> text-right" placeholder="0,00"></div>
          <div><?= hue_label('Dietas €') ?><input name="dietas" inputmode="decimal" class="<?= $fieldCls ?> text-right" placeholder="0,00"></div>
          <div><?= hue_label('Notas') ?><input name="notas" class="<?= $fieldCls ?>"></div>
          <div class="col-span-2 md:col-span-4"><?= hue_label('PDF de la gestoría') ?><input type="file" name="pdf" accept="application/pdf,.pdf" class="<?= $fieldCls ?>"><p data-err="pdf" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p>
            <label data-hue-pdf-actual hidden class="mt-1 flex items-center gap-1.5 text-[11.5px] text-secondary"><input type="checkbox" name="quitar_pdf" value="1"> Quitar el PDF actual (<span data-hue-pdf-nombre></span>)</label></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El bruto incluye horas extra y dietas; esos campos son informativos. Si el neto se deja vacío se calcula: bruto − SS trabajador − IRPF.</p>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar nómina</button>
        </footer>
      </form>
    </section></div>
  </div>

  <!-- Modal importar -->
  <div id="hue-nom-imp-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-nom-imp-title" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-nom-imp-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-nom-imp-form" class="core-pines-modal__form" data-hue-nom-form="nominas_importar" enctype="multipart/form-data">
        <header class="core-pines-modal__header">
          <h3 id="hue-nom-imp-title" class="core-pines-modal__title">Importar nóminas de la gestoría</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body space-y-3">
          <div><?= hue_label('Fichero CSV o XLSX', true) ?><input type="file" name="fichero" accept=".csv,.xlsx,text/csv" class="<?= $fieldCls ?>"><p data-err="fichero" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Mes de las nóminas') ?><input type="month" name="periodo" value="<?= s($mesSel) ?>" class="<?= $fieldCls ?>"><p class="<?= s(ui_field_help_classes('sm')) ?>">Se usa si el fichero no trae columna «Periodo».</p><p data-err="periodo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <label class="flex items-center gap-2 text-[12.5px]"><input type="checkbox" name="sobrescribir" value="1"> Actualizar las nóminas que ya existan (mismo trabajador, mes y tipo)</label>
          <p class="text-[11.5px] text-secondary">Cada fila se empareja con el trabajador por <strong>DNI/NIE</strong> y, si no, por <strong>nombre</strong>. Columnas: DNI, Trabajador, Periodo, Tipo, Bruto (o Total devengado), SS trabajador, IRPF, Neto (o Líquido), SS empresa, Otros costes, Coste empresa, Horas extra, Dietas.
            <a href="<?= s($url(['action' => 'nominas_plantilla', 'periodo' => $mesSel])) ?>" hx-boost="false" target="_blank" rel="noopener" class="text-primary underline">Descargar plantilla</a>.</p>
          <div data-hue-imp-res hidden class="rounded-lg border border-secondary/10 bg-neutral/30 p-3 text-[12px] space-y-1"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cerrar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Importar</button>
        </footer>
      </form>
    </section></div>
  </div>
<?php endif; ?>
</div>
<style>
  [data-module-root="huerta_erp"] .hue-nom-cell { display: inline-block; min-width: 3.4rem; padding: .2rem .35rem; border-radius: .375rem; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  [data-module-root="huerta_erp"] button.hue-nom-cell:hover, [data-module-root="huerta_erp"] a.hue-nom-cell:hover { background: rgba(99, 102, 241, .10); }
  [data-module-root="huerta_erp"] .hue-nom-cell--vacia { color: rgba(100, 116, 139, .55); text-align: center; }
</style>
<?= hue_shared_js() ?>
<script data-fragment-script="huerta-hue_nominas">
(function () {
  if (window.__hueNomInit) return;
  window.__hueNomInit = true;
  var BASE = 'router.php?view=hue_nominas';
  function root() { return document.getElementById('hue-nom-root'); }
  function reload() { if (window.hueReload) window.hueReload('#main-content'); }
  function modal(id, open, focus) {
    if (!window.CorePines) { var m = document.getElementById(id); if (m) m.hidden = !open; return; }
    if (open) window.CorePines.openModal(id, focus ? { initialFocus: focus } : undefined); else window.CorePines.closeModal(id);
    if (window.hueIcons) window.hueIcons(document.getElementById(id));
  }
  function num(v) { v = String(v || '').trim(); if (!v) return 0; if (v.indexOf(',') >= 0) v = v.replace(/\./g, '').replace(',', '.'); var n = parseFloat(v.replace(/[^0-9.\-]/g, '')); return isNaN(n) ? 0 : n; }
  function eur(n) { return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; }
  function recalc(f) {
    var b = num(f.elements.bruto.value), ssE = num(f.elements.ss_empresa.value), ot = num(f.elements.otros_costes.value);
    var out = f.querySelector('[data-hue-coste]'); if (out) out.textContent = eur(b + ssE + ot);
    var ne = f.elements.neto; if (ne) ne.placeholder = 'auto: ' + eur(b - num(f.elements.ss_trabajador.value) - num(f.elements.irpf.value));
  }
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function showErrs(f, errs) { Object.keys(errs || {}).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = errs[k]; p.classList.remove('hidden'); } }); }
  function abrirNomina(d) {
    var f = document.getElementById('hue-nom-form'); if (!f) return;
    f.reset(); clearErrs(f); f.elements.id.value = '';
    Object.keys(d || {}).forEach(function (k) { var el = f.elements[k]; if (el && el.type !== 'file' && d[k] != null && typeof d[k] !== 'object') el.value = d[k]; });
    var pa = f.querySelector('[data-hue-pdf-actual]');
    if (pa) { pa.hidden = !(d && d.pdf); var pn = f.querySelector('[data-hue-pdf-nombre]'); if (pn) pn.textContent = (d && d.pdf) || ''; }
    document.getElementById('hue-nom-title').textContent = d && d.id ? 'Editar nómina · ' + (d.nombre || '') : 'Nueva nómina';
    recalc(f);
    modal('hue-nom-modal', true, d && d.trabajador_id ? '[name="bruto"]' : '[name="trabajador_id"]');
  }

  document.addEventListener('click', function (e) {
    if (!e.target.closest || !root() || !root().contains(e.target)) return;
    var ed = e.target.closest('[data-hue-nom-edit]');
    if (ed) { try { abrirNomina(JSON.parse(ed.getAttribute('data-hue-nom-edit'))); } catch (err) { console.error(err); } return; }
    var nw = e.target.closest('[data-hue-nom-new]');
    if (nw) { abrirNomina({ trabajador_id: nw.getAttribute('data-hue-nom-new'), periodo: nw.getAttribute('data-periodo') }); return; }
    var op = e.target.closest('[data-hue-nom-open]');
    if (op) {
      if (op.getAttribute('data-hue-nom-open') === 'import') {
        var fi = document.getElementById('hue-nom-imp-form'); if (!fi) return;
        fi.reset(); clearErrs(fi); var r = fi.querySelector('[data-hue-imp-res]'); r.hidden = true; r.innerHTML = '';
        modal('hue-nom-imp-modal', true, '[name="fichero"]');
      } else {
        var fs = root().querySelector('form[hx-get] [name="mes"]');
        abrirNomina({ periodo: fs ? fs.value : root().getAttribute('data-mes') });
      }
      return;
    }
    var del = e.target.closest('[data-hue-nom-del]');
    if (del) {
      window.hueConfirm(del.getAttribute('data-msg') || '¿Eliminar nómina?', function () {
        window.huePost(BASE + '&action=nomina_eliminar', { id: del.getAttribute('data-hue-nom-del') }, function (j) { if (j && j.ok) reload(); });
      }, { title: '¿Eliminar nómina?', okLabel: 'Eliminar' });
      return;
    }
    // Cerrar el importador tras una importación con avisos: refrescar la vista
    var cl = e.target.closest('#hue-nom-imp-modal [data-core-pines-modal-close]');
    if (cl && cl.closest('form').getAttribute('data-importado') === '1') { setTimeout(reload, 50); }
  });
  document.addEventListener('input', function (e) {
    if (e.target && e.target.matches && e.target.matches('#hue-nom-form [data-hue-calc]')) recalc(e.target.form);
  });
  document.addEventListener('submit', function (e) {
    var f = e.target.closest ? e.target.closest('form[data-hue-nom-form]') : null;
    if (!f) return;
    e.preventDefault(); clearErrs(f);
    var accion = f.getAttribute('data-hue-nom-form');
    var btn = f.querySelector('[type=submit]'); if (btn) btn.disabled = true;
    var pr = window.huePost(BASE + '&action=' + accion, new FormData(f), function (j) {
      if (!j) return;
      if (accion === 'nominas_importar') {
        var res = f.querySelector('[data-hue-imp-res]');
        var avisos = (j.sin_emparejar || []).length + (j.errores || []).length;
        if (j.ok && !avisos) { modal('hue-nom-imp-modal', false); reload(); return; }
        if (j.errors) showErrs(f, j.errors);
        if (j.ok) f.setAttribute('data-importado', '1');
        var html = '';
        if (j.creadas != null) html += '<p><strong>' + j.creadas + '</strong> creadas · <strong>' + j.actualizadas + '</strong> actualizadas · ' + j.omitidas + ' sin cambios</p>';
        if ((j.sin_emparejar || []).length) html += '<p class="font-semibold mt-1">Sin emparejar (revisa DNI o nombre en Trabajadores / RRHH):</p><ul class="list-disc pl-4">' + j.sin_emparejar.map(function (x) { var li = document.createElement('li'); li.textContent = x; return li.outerHTML; }).join('') + '</ul>';
        if ((j.errores || []).length) html += '<p class="font-semibold mt-1">Errores:</p><ul class="list-disc pl-4">' + j.errores.map(function (x) { var li = document.createElement('li'); li.textContent = x; return li.outerHTML; }).join('') + '</ul>';
        if (html) { res.innerHTML = html; res.hidden = false; }
        return;
      }
      if (j.ok) { modal('hue-nom-modal', false); reload(); } else if (j.errors) showErrs(f, j.errors);
    });
    if (pr && pr.finally) pr.finally(function () { if (btn) btn.disabled = false; });
  });
})();
</script>
