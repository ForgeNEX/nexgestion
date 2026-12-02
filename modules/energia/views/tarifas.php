<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_table_exists($pdo, 'mod_energia_tarifas')) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Actualiza el módulo Energía para habilitar el catálogo de tarifas.</p></div>';
    return;
}
$action = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : [];
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canManage = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_tarifas.gestionar', $groupId);
$carriers = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$types = energia_tariff_service_keys();
$filterCarrier = (int) ($_GET['carrier_id'] ?? 0);
$filterType = trim((string) ($_GET['tipo'] ?? ''));
$where = [];
$params = [];
if ($filterCarrier > 0) { $where[] = 't.comercializadora_id = ?'; $params[] = $filterCarrier; }
if (in_array($filterType, $types, true)) { $where[] = 't.tipo_suministro = ?'; $params[] = $filterType; }
$stmt = $pdo->prepare('SELECT t.*, c.nombre AS comercializadora_nombre FROM mod_energia_tarifas t INNER JOIN mod_energia_comercializadoras c ON c.id=t.comercializadora_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.nombre, t.tipo_suministro, t.nombre');
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$tariffForm = static function (array $tariff, bool $create = false) use ($carriers, $types): void {
    $id = (int) ($tariff['id'] ?? 0);
    $prices = json_decode((string) ($tariff['precios_json'] ?? ''), true);
    $conditions = json_decode((string) ($tariff['condiciones_json'] ?? ''), true);
    $tabsId = 'energia-tariff-tabs-' . ($create ? 'new' : $id);
    ?>
    <form hx-post="router.php?view=energia_tarifas&action=save_tarifa" hx-target="#main-content" class="core-pines-modal__form" data-core-select-engine="native" data-energia-tariff-form="1">
      <div class="core-pines-modal__body">
      <input type="hidden" name="id" value="<?php echo $id; ?>">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Comercializadora</span><select name="comercializadora_id" required data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar comercializadora…" class="<?= s(ui_field_classes('select', 'md', 'block', 'body')) ?>"><option value="">Seleccionar</option><?php foreach ($carriers as $carrier): ?><option value="<?php echo (int) $carrier['id']; ?>" <?php echo (int) ($tariff['comercializadora_id'] ?? 0) === (int) $carrier['id'] ? 'selected' : ''; ?>><?php echo s((string) $carrier['nombre']); ?></option><?php endforeach; ?></select></label>
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Nombre comercial</span><input name="nombre" required value="<?php echo s((string) ($tariff['nombre'] ?? '')); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label>
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Suministro</span><select name="tipo_suministro" data-core-select class="<?= s(ui_field_classes('select', 'md', 'block', 'body')) ?>"><?php foreach ($types as $type): ?><option value="<?php echo $type; ?>" <?php echo (string) ($tariff['tipo_suministro'] ?? 'electricidad') === $type ? 'selected' : ''; ?>><?php echo ucfirst($type); ?></option><?php endforeach; ?></select></label>
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Código</span><input name="codigo_tarifa" value="<?php echo s((string) ($tariff['codigo_tarifa'] ?? '')); ?>" placeholder="2.0TD / RL.1" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label>
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">N.º periodos</span><input type="number" name="num_periodos" min="1" max="6" value="<?php echo max(1, (int) ($tariff['num_periodos'] ?? 1)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label>
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Permanencia (meses)</span><input type="number" name="permanencia_meses" min="0" value="<?php echo max(0, (int) ($tariff['permanencia_meses'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label>
        <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Tipo de cliente</span><select name="tipo_cliente" data-core-select class="<?= s(ui_field_classes('select', 'md', 'block', 'body')) ?>"><?php foreach (['ambos' => 'Ambos', 'residencial' => 'Residencial', 'empresa' => 'Empresa'] as $value => $label): ?><option value="<?php echo $value; ?>" <?php echo (string) ($tariff['tipo_cliente'] ?? 'ambos') === $value ? 'selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label>
      </div>
      <div class="core-pines-tabs" data-core-pines-tabs="1" data-core-pines-tabs-variant="line">
        <div class="core-pines-tabs__list overflow-x-auto" role="tablist" aria-label="Secciones de la tarifa"><?php foreach (['precios' => 'Electricidad', 'gas' => 'Gas', 'condiciones' => 'Condiciones', 'datos' => 'Datos avanzados'] as $tabKey => $tabLabel): ?><button id="<?php echo $tabsId . '-tab-' . $tabKey; ?>" type="button" data-core-pines-tab-trigger="1" role="tab" aria-controls="<?php echo $tabsId . '-panel-' . $tabKey; ?>" aria-selected="<?php echo $tabKey === 'precios' ? 'true' : 'false'; ?>" tabindex="<?php echo $tabKey === 'precios' ? '0' : '-1'; ?>" class="core-pines-tabs__trigger shrink-0 label-mono text-[10px] <?php echo $tabKey === 'precios' ? 'is-active' : ''; ?>"><?php echo $tabLabel; ?></button><?php endforeach; ?></div>
        <section id="<?php echo $tabsId; ?>-panel-precios" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-precios" class="core-pines-tabs__panel space-y-3 pt-4"><div><p class="font-display font-bold text-sm text-primary">Término de potencia por período</p><p class="text-xs text-secondary">Importes `pp` del tarifario Iberlux.</p></div><div class="grid grid-cols-2 md:grid-cols-6 gap-2"><?php foreach (range(1, 6) as $period): $field = 'pp' . $period; ?><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">PP<?php echo $period; ?></span><input name="<?php echo $field; ?>" type="number" min="0" step="0.000001" value="<?php echo s((string) ($tariff[$field] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><?php endforeach; ?></div><div><p class="font-display font-bold text-sm text-primary">Término de energía por período</p><p class="text-xs text-secondary">Importes `pe` del tarifario Iberlux.</p></div><div class="grid grid-cols-2 md:grid-cols-6 gap-2"><?php foreach (range(1, 6) as $period): $field = 'pe' . $period; ?><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">PE<?php echo $period; ?></span><input name="<?php echo $field; ?>" type="number" min="0" step="0.000001" value="<?php echo s((string) ($tariff[$field] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><?php endforeach; ?></div></section>
        <section id="<?php echo $tabsId; ?>-panel-gas" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-gas" hidden class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-4"><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Término fijo gas</span><input name="gas_termino_fijo" type="number" min="0" step="0.0001" value="<?php echo s((string) ($tariff['gas_termino_fijo'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><?php foreach (range(1, 3) as $period): $field = 'gas_tv' . $period; ?><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">TV<?php echo $period; ?> gas</span><input name="<?php echo $field; ?>" type="number" min="0" step="0.000001" value="<?php echo s((string) ($tariff[$field] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><?php endforeach; ?><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Terminalización gas</span><input name="gas_terminalizacion" type="number" min="0" step="0.0001" value="<?php echo s((string) ($tariff['gas_terminalizacion'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><div class="md:col-span-3 flex flex-wrap gap-4"><label class="text-sm text-primary"><input type="checkbox" name="gas_residencial" <?php echo !array_key_exists('gas_residencial', $tariff) || (int) $tariff['gas_residencial'] === 1 ? 'checked' : ''; ?> class="<?= s(ui_field_classes('choice', 'md', 'block', 'body')) ?>"> Gas residencial</label><label class="text-sm text-primary"><input type="checkbox" name="gas_indexada_pmd" <?php echo (int) ($tariff['gas_indexada_pmd'] ?? 0) === 1 ? 'checked' : ''; ?> class="<?= s(ui_field_classes('choice', 'md', 'block', 'body')) ?>"> Indexada PMD</label></div></section>
        <section id="<?php echo $tabsId; ?>-panel-condiciones" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-condiciones" hidden class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-4"><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Tipo de tarifa</span><select name="tipo_tarifa" data-core-select class="<?= s(ui_field_classes('select', 'md', 'block', 'body')) ?>"><?php foreach (['electricidad' => 'Electricidad', 'gas' => 'Gas', 'dual' => 'Dual'] as $value => $label): ?><option value="<?php echo $value; ?>" <?php echo (string) ($tariff['tipo_tarifa'] ?? 'electricidad') === $value ? 'selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Terminalización</span><input name="terminalizacion" type="number" min="0" step="0.0001" value="<?php echo s((string) ($tariff['terminalizacion'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Liquidación MWh</span><input name="tipo_liquidacion_mwh" type="number" min="0" step="0.0001" value="<?php echo s((string) ($tariff['tipo_liquidacion_mwh'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Precio término energía</span><input name="precio_termino_energia" type="number" min="0" step="0.000001" value="<?php echo s((string) ($tariff['precio_termino_energia'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Precio término potencia</span><input name="precio_termino_potencia" type="number" min="0" step="0.000001" value="<?php echo s((string) ($tariff['precio_termino_potencia'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Cuota fija anual</span><input name="cuota_fija_anual" type="number" min="0" step="0.01" value="<?php echo s((string) ($tariff['cuota_fija_anual'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Valor comercial</span><input name="valor" type="number" min="0" step="0.01" value="<?php echo s((string) ($tariff['valor'] ?? 0)); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Vigente desde</span><input name="vigente_desde" type="date" value="<?php echo s((string) ($tariff['vigente_desde'] ?? '')); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Vigente hasta</span><input name="vigente_hasta" type="date" value="<?php echo s((string) ($tariff['vigente_hasta'] ?? '')); ?>" class="<?= s(ui_field_classes('text', 'md', 'block', 'body')) ?>"></label><div class="md:col-span-3 flex flex-wrap gap-4"><label class="text-sm text-primary"><input type="checkbox" name="indexada_mercado" <?php echo (int) ($tariff['indexada_mercado'] ?? 0) === 1 ? 'checked' : ''; ?> class="<?= s(ui_field_classes('choice', 'md', 'block', 'body')) ?>"> Indexada de mercado</label><label class="text-sm text-primary"><input type="checkbox" name="discriminacion_horaria" <?php echo (int) ($tariff['discriminacion_horaria'] ?? 0) === 1 ? 'checked' : ''; ?> class="<?= s(ui_field_classes('choice', 'md', 'block', 'body')) ?>"> Discriminación horaria</label></div></section>
        <section id="<?php echo $tabsId; ?>-panel-datos" data-core-pines-tabs-panel="1" role="tabpanel" aria-labelledby="<?php echo $tabsId; ?>-tab-datos" hidden class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-4"><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Precios JSON complementarios</span><textarea name="precios_json" rows="4" placeholder='{"pe1":0.12,"pp1":30}' class="<?= s(ui_field_classes('textarea', 'md', 'block', 'mono')) ?>"><?php echo s(is_array($prices) ? json_encode($prices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''); ?></textarea></label><label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Condiciones JSON complementarias</span><textarea name="condiciones_json" rows="4" placeholder='{"autoconsumo":true}' class="<?= s(ui_field_classes('textarea', 'md', 'block', 'mono')) ?>"><?php echo s(is_array($conditions) ? json_encode($conditions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''); ?></textarea></label><label class="block md:col-span-2"><span class="<?= s(ui_field_label_classes('md')) ?>">Notas operativas</span><textarea name="notas" rows="3" placeholder="Particularidades de contratación, restricciones o aclaraciones internas" class="<?= s(ui_field_classes('textarea', 'md', 'block', 'body')) ?>"><?php echo s((string) ($tariff['notas'] ?? '')); ?></textarea><span class="mt-1 block text-xs text-secondary">Dato histórico de Iberlux separado de la descripción comercial.</span></label></section>
      </div>
      <label class="block"><span class="<?= s(ui_field_label_classes('md')) ?>">Descripción comercial</span><textarea name="descripcion" rows="2" class="<?= s(ui_field_classes('textarea', 'md', 'block', 'body')) ?>"><?php echo s((string) ($tariff['descripcion'] ?? '')); ?></textarea></label>
      <div class="flex flex-wrap gap-4"><label class="text-sm text-primary"><input type="checkbox" name="renovacion_automatica" <?php echo !array_key_exists('renovacion_automatica', $tariff) || (int) $tariff['renovacion_automatica'] === 1 ? 'checked' : ''; ?> class="<?= s(ui_field_classes('choice', 'md', 'block', 'body')) ?>"> Renovación automática</label><label class="text-sm text-primary"><input type="checkbox" name="activa" <?php echo !array_key_exists('activa', $tariff) || (int) $tariff['activa'] === 1 ? 'checked' : ''; ?> class="<?= s(ui_field_classes('choice', 'md', 'block', 'body')) ?>"> Activa</label></div>
      </div>
      <footer class="core-pines-modal__footer">
        <button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary">Cancelar</button>
        <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm"><?php echo $create ? 'Crear tarifa' : 'Guardar cambios'; ?></button>
      </footer>
    </form>
    <?php
};
?>
<div id="energia-tarifas-root" class="space-y-5">
  <?php if (!empty($action['ok'])): ?><div aria-live="polite" data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="indicator" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($action['message'] ?? 'Operación completada.')); ?></p></div><?php elseif (!empty($action['error'])): ?><div aria-live="polite" data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="indicator" class="bg-rose-500/10 border border-rose-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-rose-700"><?php echo s((string) $action['error']); ?></p></div><?php endif; ?>
  <?php ob_start(); ?><div class="flex gap-2"><?php if ($canManage): ?><button type="button" data-energia-modal-open="energia-tariff-create-modal" data-energia-modal-focus="[name='comercializadora_id']" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm">Nueva tarifa</button><?php endif; ?><button hx-get="router.php?view=energia_comercializadoras" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Comercializadoras</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Tarifas y condiciones'; $moduleHeroDescription = 'Planes vigentes por comercializadora, con precios, permanencia y condiciones estructuradas.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
  <section data-core-select-engine="native" class="bg-surface rounded-xl border border-secondary/10 p-4 flex flex-wrap gap-3"><select aria-label="Comercializadora" id="energia-tarifas-carrier" name="carrier_id" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>"><option value="">Todas las comercializadoras</option><?php foreach ($carriers as $carrier): ?><option value="<?php echo (int) $carrier['id']; ?>" <?php echo $filterCarrier === (int) $carrier['id'] ? 'selected' : ''; ?>><?php echo s((string) $carrier['nombre']); ?></option><?php endforeach; ?></select><select aria-label="Tipo de suministro" id="energia-tarifas-type" name="tipo" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>"><option value="">Todos los suministros</option><?php foreach ($types as $type): ?><option value="<?php echo $type; ?>" <?php echo $filterType === $type ? 'selected' : ''; ?>><?php echo ucfirst($type); ?></option><?php endforeach; ?></select><button hx-get="router.php?view=energia_tarifas" hx-target="#main-content" hx-include="#energia-tarifas-carrier,#energia-tarifas-type" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Filtrar</button></section>
  <section class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php foreach ($rows as $row): ?>
      <article class="rounded-xl border border-secondary/10 bg-surface p-5">
        <div class="flex items-start justify-between gap-3"><div><p class="font-display font-bold text-primary"><?php echo s((string) $row['nombre']); ?></p><p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) $row['comercializadora_nombre']); ?> · <?php echo s((string) $row['tipo_suministro']); ?></p></div><span data-ds-component="badge" data-ds-accent="<?php echo (int) $row['activa'] ? 'success' : 'neutral'; ?>" data-ds-accent-role="badge" class="px-2 py-1 rounded-md label-mono text-[9px] <?php echo (int) $row['activa'] ? 'bg-emerald-500/10 text-emerald-700' : 'bg-neutral text-secondary'; ?>"><?php echo (int) $row['activa'] ? 'Activa' : 'Inactiva'; ?></span></div>
        <div class="mt-4 grid grid-cols-2 gap-3 text-sm"><div><p class="label-mono text-[9px] text-secondary">Código</p><p class="font-semibold text-primary"><?php echo s(trim((string) $row['codigo_tarifa']) ?: 'Sin código'); ?></p></div><div><p class="label-mono text-[9px] text-secondary">Permanencia</p><p class="font-semibold text-primary"><?php echo (int) $row['permanencia_meses']; ?> meses</p></div></div>
        <p class="mt-4 text-xs text-secondary"><?php echo s(trim((string) $row['descripcion']) ?: 'Sin descripción.'); ?></p>
        <div class="mt-4 flex gap-2"><button type="button" data-energia-modal-open="energia-tariff-detail-<?php echo (int) $row['id']; ?>" class="flex-1 rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] text-primary">Ver condiciones</button><?php if ($canManage): ?><button type="button" data-energia-modal-open="energia-tariff-edit-<?php echo (int) $row['id']; ?>" data-energia-modal-focus="[name='comercializadora_id']" class="flex-1 rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] text-tertiary">Editar</button><?php endif; ?></div>
        <div id="energia-tariff-detail-<?php echo (int) $row['id']; ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="commercial" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--commercial core-pines-modal--wide">
          <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
          <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-tariff-detail-title-<?php echo (int) $row['id']; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Ficha tarifaria · consulta</p><h3 id="energia-tariff-detail-title-<?php echo (int) $row['id']; ?>" class="text-xl font-display font-bold text-primary"><?php echo s((string) $row['nombre']); ?></h3><p class="mt-1 text-sm text-secondary"><?php echo s((string) $row['comercializadora_nombre']); ?> · <?php echo s((string) $row['tipo_suministro']); ?></p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
            <?php $detailSupply = (string) ($row['tipo_suministro'] ?? 'electricidad'); ?>
            <div class="core-pines-modal__body">
              <dl class="grid grid-cols-2 gap-3 rounded-lg border border-secondary/10 bg-neutral/20 p-4 text-sm">
                <div><dt class="label-mono text-[9px] text-secondary">Vigencia</dt><dd class="mt-1 text-primary"><?php echo s((string) ($row['vigente_desde'] ?? '') ?: 'Sin inicio'); ?> a <?php echo s((string) ($row['vigente_hasta'] ?? '') ?: 'Sin fin'); ?></dd></div>
                <div><dt class="label-mono text-[9px] text-secondary">Renovación</dt><dd class="mt-1 text-primary"><?php echo !empty($row['renovacion_automatica']) ? 'Automática' : 'Manual'; ?></dd></div>
                <div><dt class="label-mono text-[9px] text-secondary">Tipo cliente</dt><dd class="mt-1 text-primary"><?php echo s((string) ($row['tipo_cliente'] ?? 'ambos')); ?></dd></div>
                <?php if (in_array($detailSupply, ['electricidad', 'gas'], true)): ?><div><dt class="label-mono text-[9px] text-secondary">Períodos</dt><dd class="mt-1 text-primary"><?php echo max(1, (int) ($row['num_periodos'] ?? 1)); ?></dd></div><?php endif; ?>
              </dl>
              <?php if ($detailSupply === 'electricidad'): ?>
                <section class="mt-4"><h4 class="font-display font-bold text-primary">Precios eléctricos</h4><div class="mt-2 grid grid-cols-2 gap-2 md:grid-cols-3"><?php foreach (range(1, max(1, min(6, (int) ($row['num_periodos'] ?? 1)))) as $period): ?><div class="rounded-md border border-secondary/10 p-3"><p class="label-mono text-[9px] text-secondary">P<?php echo $period; ?></p><p class="mt-1 text-sm text-primary">PP <?php echo s((string) ($row['pp' . $period] ?? 0)); ?></p><p class="text-sm text-primary">PE <?php echo s((string) ($row['pe' . $period] ?? 0)); ?></p></div><?php endforeach; ?></div></section>
              <?php elseif ($detailSupply === 'gas'): ?>
                <section class="mt-4"><h4 class="font-display font-bold text-primary">Condiciones de gas</h4><p class="mt-1 text-sm text-secondary">Término fijo: <?php echo s((string) ($row['gas_termino_fijo'] ?? 0)); ?> · TV1: <?php echo s((string) ($row['gas_tv1'] ?? 0)); ?> · TV2: <?php echo s((string) ($row['gas_tv2'] ?? 0)); ?> · TV3: <?php echo s((string) ($row['gas_tv3'] ?? 0)); ?></p></section>
              <?php endif; ?>
              <section class="mt-4 rounded-lg border border-secondary/10 p-4"><h4 class="font-display font-bold text-primary">Notas operativas</h4><p class="mt-2 whitespace-pre-wrap text-sm text-secondary"><?php echo s(trim((string) ($row['notas'] ?? '')) ?: 'Sin notas operativas.'); ?></p></section>
            </div>
          </section></div>
        </div>
        <?php if ($canManage): ?>
          <div id="energia-tariff-edit-<?php echo (int) $row['id']; ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-tariff-edit-title-<?php echo (int) $row['id']; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
              <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Ficha tarifaria</p><h3 id="energia-tariff-edit-title-<?php echo (int) $row['id']; ?>" class="text-xl font-display font-bold text-primary"><?php echo s((string) $row['nombre']); ?></h3><p class="mt-1 text-sm text-secondary"><?php echo s((string) $row['comercializadora_nombre']); ?> · condiciones y precios operativos.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
              <?php $tariffForm($row); ?>
            </section></div>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if (!$rows): ?><div class="lg:col-span-2 xl:col-span-3 rounded-xl border border-dashed border-secondary/20 p-10 text-center"><p class="font-display font-bold text-primary">No hay tarifas para este filtro.</p><p class="mt-1 text-sm text-secondary">Crea la primera tarifa de una comercializadora para poder seleccionarla en contratos.</p></div><?php endif; ?>
  </section>
  <?php if ($canManage): ?>
    <div id="energia-tariff-create-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
      <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
      <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-tariff-create-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header"><div><h3 id="energia-tariff-create-title" class="text-xl font-display font-bold text-primary">Nueva tarifa</h3><p class="text-sm text-secondary">Incluye las condiciones que deben acompañar al contrato.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
        <?php $tariffForm([], true); ?>
      </section></div>
    </div>
  <?php endif; ?>
  <script data-fragment-script="energia-tarifas-modal-init">
  (() => {
    const root = document.getElementById('energia-tarifas-root');
    if (!root || root.dataset.modalBound === '1') return;
    root.dataset.modalBound = '1';
    const energyFieldNames = [
      'tipo_tarifa', 'terminalizacion', 'tipo_liquidacion_mwh',
      'precio_termino_energia', 'precio_termino_potencia',
      'indexada_mercado', 'discriminacion_horaria'
    ];
    const setFieldVisible = (form, name, visible) => {
      const control = form.elements.namedItem(name);
      if (!control || control instanceof RadioNodeList) return;
      control.disabled = !visible;
      const field = control.closest('label');
      if (field) field.hidden = !visible;
    };
    const setPanelControlsEnabled = (trigger, enabled) => {
      if (!trigger) return;
      const panel = document.getElementById(trigger.getAttribute('aria-controls') || '');
      if (!panel) return;
      panel.querySelectorAll('input, select, textarea').forEach((control) => {
        control.disabled = !enabled;
      });
    };
    const syncTariffSupply = (form) => {
      const supplySelect = form.elements.namedItem('tipo_suministro');
      if (!supplySelect || supplySelect instanceof RadioNodeList) return;
      const supply = String(supplySelect.value || 'electricidad').toLowerCase();
      const electricityTrigger = form.querySelector('[data-core-pines-tab-trigger="1"][aria-controls$="-panel-precios"]');
      const gasTrigger = form.querySelector('[data-core-pines-tab-trigger="1"][aria-controls$="-panel-gas"]');
      const conditionsTrigger = form.querySelector('[data-core-pines-tab-trigger="1"][aria-controls$="-panel-condiciones"]');
      const isElectricity = supply === 'electricidad';
      const isGas = supply === 'gas';
      const isEnergy = isElectricity || isGas;
      if (electricityTrigger) electricityTrigger.hidden = !isElectricity;
      if (gasTrigger) gasTrigger.hidden = !isGas;
      setPanelControlsEnabled(electricityTrigger, isElectricity);
      setPanelControlsEnabled(gasTrigger, isGas);
      setFieldVisible(form, 'num_periodos', isEnergy);
      energyFieldNames.forEach((name) => setFieldVisible(form, name, isEnergy));
      const preferredTrigger = isElectricity ? electricityTrigger : (isGas ? gasTrigger : conditionsTrigger);
      if (preferredTrigger && window.CorePines) window.CorePines.activateTab(preferredTrigger);
    };
    const bindTariffForm = (form) => {
      if (form.dataset.supplyBound !== '1') {
        form.dataset.supplyBound = '1';
        form.addEventListener('change', (event) => {
          const supplySelect = event.target.closest('select[name="tipo_suministro"]');
          if (supplySelect) syncTariffSupply(form);
        });
      }
      syncTariffSupply(form);
    };
    root.querySelectorAll('[data-energia-tariff-form="1"]').forEach(bindTariffForm);
    root.addEventListener('click', (event) => {
      const trigger = event.target.closest('[data-energia-modal-open]');
      if (!trigger || !root.contains(trigger)) return;
      const modal = document.getElementById(trigger.dataset.energiaModalOpen || '');
      if (!modal || !window.CorePines) return;
      if (window.CoreSelect) window.CoreSelect.mount(modal);
      window.CorePines.mountTabs(modal);
      const form = modal.querySelector('[data-energia-tariff-form="1"]');
      if (form) bindTariffForm(form);
      window.CorePines.openModal(modal, { initialFocus: trigger.dataset.energiaModalFocus || '[data-core-pines-modal-close]' });
    });
  })();
  </script>
</div>
