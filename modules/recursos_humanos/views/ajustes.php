<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/views/ajustes.php — configuración: departamentos, festivos y general.

require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$flash = $module_action_result ?? null;
$tab = in_array(($_GET['tab'] ?? 'departamentos'), ['departamentos', 'festivos', 'general'], true) ? (string)($_GET['tab'] ?? 'departamentos') : 'departamentos';
$permissionGroupId = isset($current_group_id) ? (int)$current_group_id : null;
$canManage = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('recursos_humanos', 'rrhh_ajustes.gestionar', $permissionGroupId);
$fieldLabel = static function (string $text, string $for, bool $required = false): string {
    return '<label for="' . s($for) . '" class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
        . ($required ? ' <span aria-hidden="true" class="text-danger">*</span>' : '') . '</label>';
};

// Datos
$departamentos = $pdo->query("SELECT d.*, (SELECT COUNT(*) FROM rrhh_empleados e WHERE e.departamento_id = d.id) AS n_emp,
    (SELECT nombre FROM rrhh_empleados e WHERE e.id = d.responsable_empleado_id) AS responsable_nombre
    FROM rrhh_departamentos d ORDER BY d.nombre")->fetchAll(PDO::FETCH_ASSOC);
$empleados = $pdo->query("SELECT id, nombre FROM rrhh_empleados WHERE estado = 'activo' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$festivos = $pdo->query("SELECT * FROM rrhh_festivos ORDER BY fecha")->fetchAll(PDO::FETCH_ASSOC);
$setVac    = (int)rrhh_setting_get($pdo, 'dias_vacaciones_default', '23');
$setContr  = (int)rrhh_setting_get($pdo, 'alerta_dias_contrato', '30');
$setPrueba = (int)rrhh_setting_get($pdo, 'alerta_dias_prueba', '15');

$tabs = ['departamentos' => ['Departamentos', 'building-2'], 'festivos' => ['Días festivos', 'calendar-days'], 'general' => ['General', 'sliders-horizontal']];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Ajustes RRHH';
    $moduleHeroDescription = 'Gestión operativa de Ajustes RRHH.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section id="rrhh-ajustes" class="p-4 md:p-6 space-y-4" x-data="{ depForm: false, dep: {} }">

  <?php if ($flash): ?>
  <div role="<?php echo !empty($flash['ok']) ? 'status' : 'alert'; ?>" class="rounded-lg border px-3.5 py-2.5 text-[13px] flex items-center gap-2 <?php echo !empty($flash['ok']) ? 'bg-success/10 border-success/30 text-success' : 'bg-danger/10 border-danger/30 text-danger'; ?>">
    <i data-lucide="<?php echo !empty($flash['ok']) ? 'check-circle-2' : 'alert-circle'; ?>" class="w-4 h-4 shrink-0"></i>
    <span><?php echo s($flash['msg'] ?? ($flash['ok'] ? 'Hecho.' : 'Error.')); ?></span>
  </div>
  <?php endif; ?>

  <!-- Pestañas -->
  <nav aria-label="Secciones de ajustes RRHH" class="ui-selectable-track inline-flex flex-wrap items-center gap-1 border-b border-secondary/10">
    <?php foreach ($tabs as $tk => [$tl, $ti]): ?>
    <a href="router.php?view=rrhh_ajustes&tab=<?php echo $tk; ?>"
       hx-get="router.php?view=rrhh_ajustes&tab=<?php echo $tk; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       <?php echo ui_selected_attribute($tab === $tk, 'current'); ?>
       class="<?php echo s(ui_selectable_classes('tab')); ?> inline-flex items-center gap-1.5 px-3.5 py-2 text-[13px] font-medium">
      <i data-lucide="<?php echo $ti; ?>" class="w-4 h-4"></i><?php echo s($tl); ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($tab === 'departamentos'): ?>
  <!-- ── DEPARTAMENTOS ─────────────────────────────────────────────────── -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <!-- Lista -->
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/15 shadow-xs overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <h3 class="text-[13px] font-semibold text-primary">Departamentos (<?php echo count($departamentos); ?>)</h3>
        <?php if ($canManage): ?><button type="button" @click="dep = {id:'',nombre:'',descripcion:'',color:'#6366f1',responsable_empleado_id:'',activo:1}; depForm = true"
                class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-1.5">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i> Nuevo</button>
        <?php endif; ?>
      </div>
      <table class="w-full text-[13px]">
        <thead class="bg-neutral text-secondary text-[11px] uppercase tracking-wide">
          <tr><th class="text-left px-4 py-2 font-medium">Departamento</th><th class="text-left px-3 py-2 font-medium">Responsable</th><th class="text-center px-3 py-2 font-medium">Empleados</th><?php if ($canManage): ?><th class="text-right px-4 py-2 font-medium">Acciones</th><?php endif; ?></tr>
        </thead>
        <tbody class="divide-y divide-secondary/10">
        <?php foreach ($departamentos as $d): ?>
          <tr class="hover:bg-neutral">
            <td class="px-4 py-2.5">
              <div class="flex items-center gap-2">
                <span class="w-3 h-3 rounded-full shrink-0" style="background:<?php echo s($d['color']); ?>"></span>
                <div>
                  <a href="router.php?view=rrhh_empleados&dep=<?php echo (int)$d['id']; ?>" hx-get="router.php?view=rrhh_empleados&dep=<?php echo (int)$d['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="font-medium text-primary hover:text-tertiary"><?php echo s($d['nombre']); ?></a>
                  <?php if (!$d['activo']): ?><span class="ml-1.5 <?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>">inactivo</span><?php endif; ?>
                  <?php if ($d['descripcion']): ?><p class="text-[11px] text-secondary"><?php echo s($d['descripcion']); ?></p><?php endif; ?>
                </div>
              </div>
            </td>
            <td class="px-3 py-2.5 text-secondary"><?php echo s($d['responsable_nombre'] ?? '—'); ?></td>
            <td class="px-3 py-2.5 text-center"><span class="inline-flex min-w-[24px] justify-center <?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>"><?php echo (int)$d['n_emp']; ?></span></td>
            <?php if ($canManage): ?><td class="px-4 py-2.5 text-right whitespace-nowrap">
              <button type="button" aria-label="Editar departamento <?php echo s($d['nombre']); ?>" @click='dep = <?php echo s(json_encode(["id"=>(int)$d["id"],"nombre"=>$d["nombre"],"descripcion"=>$d["descripcion"]??"","color"=>$d["color"],"responsable_empleado_id"=>$d["responsable_empleado_id"]?(int)$d["responsable_empleado_id"]:"","activo"=>(int)$d["activo"]], JSON_UNESCAPED_UNICODE)); ?>; depForm = true'
                      class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              <form method="POST" action="router.php?view=rrhh_ajustes&action=departamento_delete&tab=departamentos" class="inline"
                    hx-post="router.php?view=rrhh_ajustes&action=departamento_delete&tab=departamentos" hx-target="#main-content" hx-swap="innerHTML"
                    hx-confirm="¿Eliminar el departamento «<?php echo s($d['nombre']); ?>»? Los empleados asignados quedarán sin departamento.">
                <input type="hidden" name="id" value="<?php echo (int)$d['id']; ?>">
                <button type="submit" aria-label="Eliminar departamento <?php echo s($d['nombre']); ?>" class="<?php echo s(ui_button_classes('danger', 'sm', true)); ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
              </form>
            </td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$departamentos): ?><tr><td colspan="<?php echo $canManage ? 4 : 3; ?>" class="px-4 py-8 text-center text-secondary text-[12px]">Aún no hay departamentos.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Formulario alta/edición (panel Alpine) -->
    <?php if ($canManage): ?>
    <div class="bg-surface rounded-xl border border-secondary/15 shadow-xs p-4" x-show="depForm" x-cloak>
      <h3 class="text-[13px] font-semibold text-primary mb-3" x-text="dep.id ? 'Editar departamento' : 'Nuevo departamento'"></h3>
      <form method="POST" action="router.php?view=rrhh_ajustes&action=departamento_save&tab=departamentos"
            hx-post="router.php?view=rrhh_ajustes&action=departamento_save&tab=departamentos" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
        <input type="hidden" name="id" :value="dep.id">
        <div>
          <?php echo $fieldLabel('Nombre', 'rrhh-ajustes-dep-nombre', true); ?>
          <input id="rrhh-ajustes-dep-nombre" type="text" name="nombre" x-model="dep.nombre" required class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
        </div>
        <div>
          <?php echo $fieldLabel('Descripción', 'rrhh-ajustes-dep-descripcion'); ?>
          <input id="rrhh-ajustes-dep-descripcion" type="text" name="descripcion" x-model="dep.descripcion" class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo $fieldLabel('Color', 'rrhh-ajustes-dep-color'); ?>
            <input id="rrhh-ajustes-dep-color" type="color" name="color" x-model="dep.color" class="<?php echo s(ui_field_classes('color', 'sm')); ?>">
          </div>
          <div>
            <?php echo $fieldLabel('Activo', 'rrhh-ajustes-dep-activo'); ?>
            <select id="rrhh-ajustes-dep-activo" name="activo" x-model="dep.activo" data-core-select data-core-select-engine="native" data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
              <option value="1">Sí</option><option value="0">No</option></select>
          </div>
        </div>
        <div>
          <?php echo $fieldLabel('Responsable (organigrama)', 'rrhh-ajustes-dep-responsable'); ?>
          <select id="rrhh-ajustes-dep-responsable" name="responsable_empleado_id" x-model="dep.responsable_empleado_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar responsable…" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
            <option value="">— Sin responsable —</option>
            <?php foreach ($empleados as $e): ?>
            <option value="<?php echo (int)$e['id']; ?>"><?php echo s($e['nombre']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex flex-1 justify-center">Guardar</button>
          <button type="button" @click="depForm = false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button>
        </div>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <?php elseif ($tab === 'festivos'): ?>
  <!-- ── FESTIVOS ──────────────────────────────────────────────────────── -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/15 shadow-xs overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10"><h3 class="text-[13px] font-semibold text-primary">Calendario laboral (<?php echo count($festivos); ?> festivos)</h3>
        <p class="text-[11px] text-secondary">Los días festivos y los fines de semana no cuentan como días laborables al calcular ausencias.</p></div>
      <table class="w-full text-[13px]">
        <thead class="bg-neutral text-secondary text-[11px] uppercase tracking-wide"><tr><th class="text-left px-4 py-2 font-medium">Fecha</th><th class="text-left px-3 py-2 font-medium">Día</th><th class="text-left px-3 py-2 font-medium">Festivo</th><?php if ($canManage): ?><th class="text-right px-4 py-2 font-medium">Acciones</th><?php endif; ?></tr></thead>
        <tbody class="divide-y divide-secondary/10">
        <?php $diasSem = ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
        foreach ($festivos as $f): $dow = (int)date('N', strtotime($f['fecha'] . ' 12:00:00')); ?>
          <tr class="hover:bg-neutral">
            <td class="px-4 py-2 font-medium text-primary"><?php echo s($f['fecha']); ?></td>
            <td class="px-3 py-2 text-secondary capitalize"><?php echo s($diasSem[$dow] ?? ''); ?></td>
            <td class="px-3 py-2 text-secondary"><?php echo s($f['nombre']); ?></td>
            <?php if ($canManage): ?><td class="px-4 py-2 text-right">
              <form method="POST" action="router.php?view=rrhh_ajustes&action=festivo_delete&tab=festivos" class="inline"
                    hx-post="router.php?view=rrhh_ajustes&action=festivo_delete&tab=festivos" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este festivo?">
                <input type="hidden" name="id" value="<?php echo (int)$f['id']; ?>">
                <button type="submit" aria-label="Eliminar festivo <?php echo s($f['nombre']); ?>" class="<?php echo s(ui_button_classes('danger', 'sm', true)); ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
              </form>
            </td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$festivos): ?><tr><td colspan="<?php echo $canManage ? 4 : 3; ?>" class="px-4 py-8 text-center text-secondary text-[12px]">Sin festivos configurados.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($canManage): ?><div class="bg-surface rounded-xl border border-secondary/15 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-primary mb-3">Añadir festivo</h3>
      <form method="POST" action="router.php?view=rrhh_ajustes&action=festivo_save&tab=festivos"
            hx-post="router.php?view=rrhh_ajustes&action=festivo_save&tab=festivos" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
        <div>
          <?php echo $fieldLabel('Fecha', 'rrhh-ajustes-festivo-fecha', true); ?>
          <input id="rrhh-ajustes-festivo-fecha" type="date" data-core-datepicker name="fecha" required value="<?php echo s($flash['old']['fecha'] ?? ''); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
        </div>
        <div>
          <?php echo $fieldLabel('Nombre', 'rrhh-ajustes-festivo-nombre', true); ?>
          <input id="rrhh-ajustes-festivo-nombre" type="text" name="nombre" required placeholder="p. ej. Feria de Abril" value="<?php echo s($flash['old']['nombre'] ?? ''); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
        </div>
        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex w-full justify-center">Añadir</button>
      </form>
    </div><?php endif; ?>
  </div>

  <?php else: ?>
  <!-- ── GENERAL ───────────────────────────────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-secondary/15 shadow-xs p-5 max-w-xl">
    <h3 class="text-[13px] font-semibold text-primary mb-4">Parámetros generales</h3>
    <?php if ($canManage): ?><form method="POST" action="router.php?view=rrhh_ajustes&action=rrhh_settings_save&tab=general"
          hx-post="router.php?view=rrhh_ajustes&action=rrhh_settings_save&tab=general" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
    <?php else: ?><div class="space-y-4" aria-readonly="true"><?php endif; ?>
      <div>
        <?php echo $fieldLabel('Días de vacaciones anuales por defecto', 'rrhh-ajustes-vacaciones'); ?>
        <p class="text-[11px] text-secondary mb-1.5">Se aplica a los empleados que no tengan un total propio configurado en su ficha.</p>
        <input id="rrhh-ajustes-vacaciones" type="number" name="dias_vacaciones_default" min="0" max="366" value="<?php echo $setVac; ?>" <?php echo $canManage ? '' : 'disabled'; ?> class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?>">
      </div>
      <div>
        <?php echo $fieldLabel('Alerta de fin de contrato (días de antelación)', 'rrhh-ajustes-alerta-contrato'); ?>
        <input id="rrhh-ajustes-alerta-contrato" type="number" name="alerta_dias_contrato" min="0" max="365" value="<?php echo $setContr; ?>" <?php echo $canManage ? '' : 'disabled'; ?> class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?>">
      </div>
      <div>
        <?php echo $fieldLabel('Alerta de fin de periodo de prueba (días de antelación)', 'rrhh-ajustes-alerta-prueba'); ?>
        <input id="rrhh-ajustes-alerta-prueba" type="number" name="alerta_dias_prueba" min="0" max="365" value="<?php echo $setPrueba; ?>" <?php echo $canManage ? '' : 'disabled'; ?> class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?>">
      </div>
      <?php if ($canManage): ?><button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex">Guardar ajustes</button><?php endif; ?>
    <?php if ($canManage): ?></form><?php else: ?></div><?php endif; ?>
  </div>
  <?php endif; ?>

</section>

<script data-fragment-script="rrhh-ajustes">
(function () {
  if (window.lucide) window.lucide.createIcons();
})();
</script>
