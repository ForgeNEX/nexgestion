<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para usar la calculadora.</p></div>';
    return;
}

$serviceLabels = energia_service_labels();
$serviceKeys = energia_service_keys();
$isFloatingModal = (string) ($_GET['modal'] ?? '') === '1';
$calculatorRequest = $isFloatingModal ? $_GET : $_POST;
$config = energia_calculator_config($pdo);
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canSeeCommission = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.ver_comisiones', $groupId);
$contractId = (int) ($_GET['contract_id'] ?? 0);
$clientId = (int) ($_GET['client_id'] ?? 0);
$contract = null;
$datos = [];
$contractLoadError = null;
if ($contractId > 0) {
    $calculatorAccess = energia_contract_access_scope(
        $pdo,
        (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
        $groupId,
        'c',
        'energia_calculator_access'
    );
    $calculatorWhere = array_merge(
        ['c.id = :energia_calculator_contract_id', energia_contract_active_where($pdo, 'c')],
        (array) ($calculatorAccess['where'] ?? [])
    );
    $calculatorParams = array_merge(
        [':energia_calculator_contract_id' => $contractId],
        (array) ($calculatorAccess['params'] ?? [])
    );
    $stmt = $pdo->prepare('SELECT c.* FROM mod_energia_contratos c WHERE ' . implode(' AND ', $calculatorWhere) . ' LIMIT 1');
    $stmt->execute($calculatorParams);
    $contract = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($contract) {
        $decoded = json_decode((string) ($contract['datos_json'] ?? ''), true);
        $datos = is_array($decoded) ? $decoded : [];
        if ($clientId <= 0) {
            $clientId = (int) ($contract['client_id'] ?? 0);
        }
    } else {
        $contractLoadError = 'Contrato no encontrado, eliminado o fuera de tu alcance.';
    }
}

$prefillService = in_array((string) ($contract['servicio'] ?? ''), $serviceKeys, true) ? (string) $contract['servicio'] : 'electricidad';
$serviceFields = is_array($datos['service_fields'][$prefillService] ?? null) ? $datos['service_fields'][$prefillService] : [];
$inputs = [
    'service' => $prefillService,
    'current_monthly_bill' => (string) ($calculatorRequest['current_monthly_bill'] ?? ($datos['factura_actual_mensual'] ?? '')),
    'current_annual_cost' => (string) ($calculatorRequest['current_annual_cost'] ?? ''),
    'potencia' => (string) ($calculatorRequest['potencia'] ?? ($contract['potencia'] ?? '')),
    'consumo_anual_kwh' => (string) ($calculatorRequest['consumo_anual_kwh'] ?? ($serviceFields['consumo_anual_kwh'] ?? ($datos['consumo_anual_kwh'] ?? ''))),
    'consumo_gas_kwh' => (string) ($calculatorRequest['consumo_gas_kwh'] ?? ($datos['consumo_gas_kwh'] ?? '')),
];
$selectedService = in_array((string) ($calculatorRequest['service'] ?? $prefillService), $serviceKeys, true) ? (string) ($calculatorRequest['service'] ?? $prefillService) : $prefillService;
$sim = energia_calculator_simulation($selectedService, $inputs + ['service' => $selectedService], $config);
$commissionPreview = $contract && $canSeeCommission ? energia_commission_policy_preview($pdo, $contract) : null;
$calculatorAction = 'router.php?view=energia_calculadora' . ($isFloatingModal ? '&modal=1' : '') . ($contractId > 0 ? '&contract_id=' . $contractId : '') . ($clientId > 0 ? '&client_id=' . $clientId : '');
?>
<div class="space-y-6 <?php echo $isFloatingModal ? 'p-1' : ''; ?>" data-core-select-engine="native">
  <?php if ($contractLoadError !== null): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($contractLoadError); ?></p></div><?php endif; ?>
  <?php if (!$isFloatingModal): ob_start(); ?>
    <div class="flex gap-2 flex-wrap justify-end">
      <?php if ($contractId > 0): ?><button hx-get="router.php?view=energia_contrato_form&id=<?php echo $contractId; ?>" hx-target="#main-content" class="bg-neutral px-4 py-2 rounded-md label-mono text-[10px] text-primary border border-secondary/20 hover:text-tertiary hover:border-tertiary/30 transition-all">Abrir contrato</button><?php endif; ?>
      <button hx-get="router.php?view=energia_contratos<?php echo $clientId > 0 ? '&client_id=' . $clientId : ''; ?>" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Volver a contratos</button>
    </div>
  <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'default'; $moduleHeroTitle = 'Energía · Calculadora'; $moduleHeroDescription = $contract ? 'Simulación ligada al contrato ' . (string) ($contract['contrato_ref'] ?? '') . ' de ' . (string) ($contract['cliente_nombre'] ?? '') . '.' : 'Calculadora modular para estimar ahorro sin acoplar reglas cerradas al core.'; include __DIR__ . '/../../../views/partials/module_hero.php'; endif; ?>
  <?php if ($isFloatingModal): ?><div class="rounded-lg border border-tertiary/15 bg-tertiary/5 px-4 py-3"><p class="label-mono text-[10px] text-tertiary">Simulación contextual</p><p class="mt-1 text-sm text-secondary"><?php echo $contract ? 'Datos precargados del contrato ' . s((string) ($contract['contrato_ref'] ?? '')) . '.' : 'Calcula un escenario sin abandonar la vista actual.'; ?></p></div><?php endif; ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <section class="xl:col-span-2 bg-surface rounded-lg border border-secondary/10 p-5">
      <form method="<?php echo $isFloatingModal ? 'get' : 'post'; ?>" action="<?php echo s($calculatorAction); ?>" <?php echo $isFloatingModal ? 'data-core-floating-view-form' : ''; ?> class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <label class="block">
          <span class="label-mono text-[10px] text-secondary">Servicio</span>
          <select name="service" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            <?php foreach ($serviceKeys as $svc): ?><option value="<?php echo s($svc); ?>" <?php echo $selectedService === $svc ? 'selected' : ''; ?>><?php echo s($serviceLabels[$svc] ?? ucfirst($svc)); ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary">Factura mensual actual</span>
          <input type="number" min="0" step="0.01" name="current_monthly_bill" value="<?php echo s((string) $inputs['current_monthly_bill']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary">Coste anual actual</span>
          <input type="number" min="0" step="0.01" name="current_annual_cost" value="<?php echo s((string) $inputs['current_annual_cost']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary">Potencia contratada</span>
          <input type="number" min="0" step="0.01" name="potencia" value="<?php echo s((string) $inputs['potencia']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary">Consumo anual luz (kWh)</span>
          <input type="number" min="0" step="0.01" name="consumo_anual_kwh" value="<?php echo s((string) $inputs['consumo_anual_kwh']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary">Consumo anual gas (kWh)</span>
          <input type="number" min="0" step="0.01" name="consumo_gas_kwh" value="<?php echo s((string) $inputs['consumo_gas_kwh']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        </label>
        <div class="md:col-span-2 flex justify-end">
          <button class="px-5 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Recalcular</button>
        </div>
      </form>
    </section>

    <aside class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
      <div>
        <p class="label-mono text-[10px] text-secondary">Resultado</p>
        <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo number_format((float) $sim['annual_saving'], 2, ',', '.'); ?> € / año</h3>
        <p class="text-sm text-secondary"><?php echo number_format((float) $sim['monthly_saving'], 2, ',', '.'); ?> € / mes · <?php echo number_format((float) $sim['saving_ratio'], 2, ',', '.'); ?> % estimado</p>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div class="rounded-md border border-secondary/10 bg-neutral/40 p-3">
          <p class="label-mono text-[9px] text-secondary">Actual</p>
          <p class="text-lg font-display font-bold text-primary"><?php echo number_format((float) $sim['current_annual'], 2, ',', '.'); ?> €</p>
        </div>
        <div class="rounded-md border border-secondary/10 bg-neutral/40 p-3">
          <p class="label-mono text-[9px] text-secondary">Simulado</p>
          <p class="text-lg font-display font-bold text-primary"><?php echo number_format((float) $sim['simulated_annual'], 2, ',', '.'); ?> €</p>
        </div>
      </div>
      <div class="space-y-2">
        <p class="label-mono text-[10px] text-secondary">Metodo</p>
        <?php foreach (($sim['notes'] ?: ['Simulacion sin suficientes datos tarifarios; se usa ahorro porcentual de referencia.']) as $note): ?>
          <p class="text-sm text-secondary"><?php echo s((string) $note); ?></p>
        <?php endforeach; ?>
      </div>
      <div class="space-y-2 border-t border-secondary/10 pt-3">
        <p class="label-mono text-[10px] text-secondary">Parametros activos</p>
        <?php foreach ((array) ($sim['config'] ?? []) as $key => $value): ?>
          <div class="flex items-center justify-between text-sm">
            <span class="text-secondary"><?php echo s(str_replace('_', ' ', (string) $key)); ?></span>
            <span class="text-primary font-semibold"><?php echo s(is_numeric($value) ? (string) $value : (string) $value); ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (is_array($commissionPreview)): ?>
      <div class="space-y-3 border-t border-secondary/10 pt-3">
        <div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Política de comisión</p><p class="text-xs text-secondary mt-1">Lectura prospectiva del catálogo Iberlux para <?php echo s((string) $commissionPreview['periodo']); ?>; no modifica ninguna liquidación.</p></div><button hx-get="router.php?view=energia_comisiones" hx-target="#main-content" class="shrink-0 label-mono text-[9px] text-tertiary">Configurar</button></div>
        <div class="grid grid-cols-2 gap-2"><div class="rounded-md bg-neutral/40 p-3"><p class="label-mono text-[8px] text-secondary">Bruto contrato</p><p class="mt-1 text-lg font-display font-bold text-primary"><?php echo number_format((float) $commissionPreview['bruto_contrato'], 2, ',', '.'); ?> €</p></div><div class="rounded-md bg-neutral/40 p-3"><p class="label-mono text-[8px] text-secondary">Reglas aplicables</p><p class="mt-1 text-lg font-display font-bold text-primary"><?php echo number_format((float) $commissionPreview['reglas_total'], 2, ',', '.'); ?> €</p></div></div>
        <?php if (!empty($commissionPreview['reglas'])): ?><div class="space-y-1"><?php foreach ($commissionPreview['reglas'] as $rule): ?><div class="flex justify-between gap-3 text-xs"><span class="text-secondary"><?php echo s(ucfirst((string) $rule['beneficiario_tipo']) . ' · ' . ucfirst((string) $rule['tipo_calculo'])); ?><?php if ((float) ($rule['mantenimiento'] ?? 0) > 0): ?> · mant. <?php echo number_format((float) $rule['mantenimiento'], 2, ',', '.'); ?> €<?php endif; ?></span><strong class="text-primary"><?php echo number_format((float) $rule['importe'], 2, ',', '.'); ?> €</strong></div><?php endforeach; ?></div><?php else: ?><p class="text-xs text-secondary">No hay reglas directas aplicables al alcance actual del contrato.</p><?php endif; ?>
        <?php if (is_array($commissionPreview['objetivo'])): $objective = $commissionPreview['objetivo']; ?><div class="rounded-md border border-amber-500/15 bg-amber-500/5 p-3"><p class="label-mono text-[8px] text-amber-700">Objetivo mensual · <?php echo (int) $commissionPreview['contratos_periodo']; ?> contratos activos</p><p class="mt-1 text-sm font-semibold text-primary"><?php echo s(trim((string) ($objective['descripcion'] ?? '')) ?: 'Tramo alcanzado'); ?> · <?php echo number_format((float) $commissionPreview['objetivo_total'], 2, ',', '.'); ?> €</p><p class="mt-1 text-[11px] text-secondary">Garantizado <?php echo number_format((float) $objective['importe_garantizado'], 2, ',', '.'); ?> € · <?php echo number_format((float) $objective['comision_por_contrato'], 2, ',', '.'); ?> €/contrato<?php if ($objective['bonus_mant'] !== null): ?> · <?php echo (int) $objective['mantenimientos']; ?> mantenimientos<?php endif; ?></p></div><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if ($contract && $clientId > 0): ?><?php if ($isFloatingModal): ?><button type="button" data-core-floating-view-close class="w-full px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] uppercase text-primary hover:text-tertiary hover:border-tertiary/30 transition-all">Volver al expediente</button><?php else: ?><button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) $contract['id']; ?>&client_id=<?php echo $clientId; ?>" hx-target="#main-content" class="w-full px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] uppercase text-primary hover:text-tertiary hover:border-tertiary/30 transition-all">Volver al expediente</button><?php endif; ?><?php endif; ?>
    </aside>
  </div>
</div>
