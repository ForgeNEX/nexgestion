<?php
/**
 * PROYECTOS · views/proyecto_form.php — vista proyectos_form.
 *
 * Alta/edición de un proyecto: nombre*, cliente* (select con buscador simple
 * Alpine sobre pj_clients_options), objetivo, responsable* (pj_users_options),
 * decisor, fechas inicio/fin, fase, salud, presupuesto (importe y horas),
 * criterios de éxito, cadencia de revisión + próxima revisión. Si llega
 * ?plantilla=N muestra el panel "Se aplicará la plantilla…" con el resumen de
 * su estructura (la aplica proyecto_save al crear). Errores inline
 * pj_field_error + repoblado con old (patrón PATTERNS.md).
 */
require_once __DIR__ . '/../includes/ui.php';
pj_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && isset($flash['errors']) ? (array)$flash['errors'] : [];
$old    = is_array($flash) && isset($flash['old'])    ? (array)$flash['old']    : [];

$id  = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$row = $id > 0 ? pj_fetch('pj_proyectos', $id) : null;
if ($id > 0 && !$row) {
    echo '<div data-module-root="proyectos" x-data class="p-6 text-sm text-red-600">Proyecto no encontrado.</div>' . pj_shared_js();
    return;
}

// Valor de campo: prioridad old (reintento tras error) → fila BD → defecto
$val = function (string $k, $def = '') use ($old, $row) {
    if (array_key_exists($k, $old)) return (string)$old[$k];
    if (is_array($row) && array_key_exists($k, $row)) return (string)($row[$k] ?? '');
    return (string)$def;
};

// Plantilla opcional (solo alta): ?plantilla=N o repoblado desde old
$plantillaId = $id > 0 ? 0 : (int)($_GET['plantilla'] ?? ($old['plantilla_id'] ?? 0));
$plantilla = null; $tplResumen = '';
if ($plantillaId > 0) {
    $plantilla = pj_fetch('pj_plantillas', $plantillaId);
    if ($plantilla) {
        $est = json_decode((string)$plantilla['estructura'], true) ?: [];
        $nIni = count($est['iniciativas'] ?? []);
        $nLis = 0; $nTar = 0; $nSub = 0;
        foreach (($est['iniciativas'] ?? []) as $i) {
            foreach (($i['listas'] ?? []) as $l) {
                $nLis++;
                foreach (($l['tareas'] ?? []) as $t) { $nTar++; $nSub += count($t['subtareas'] ?? []); }
            }
        }
        $nHit = count($est['hitos'] ?? []);
        $tplResumen = $nIni . ' iniciativas · ' . $nLis . ' listas · ' . $nTar . ' tareas'
                    . ($nSub > 0 ? ' (+' . $nSub . ' subtareas)' : '') . ' · ' . $nHit . ' hitos';
    } else {
        $plantillaId = 0;
    }
}

$clientes = pj_clients_options();
$usuarios = pj_users_options();
$clienteSel = (int)$val('client_id', 0);
$backUrl = $id > 0 ? 'router.php?view=proyectos_detalle&id=' . $id : 'router.php?view=proyectos_roadmap';
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast(is_array($flash) && !isset($flash['errors']) ? $flash : null) ?><?= pj_saved_toast() ?>
  <?= pj_page_header($id > 0 ? 'pencil' : 'plus', $id > 0 ? 'Editar proyecto' : 'Nuevo proyecto',
        $id > 0 ? s($row['nombre']) : 'Define el marco del proyecto; el plan fino se construye en el cronograma',
        '', $backUrl, $id > 0 ? 'Volver al detalle' : 'Volver al roadmap') ?>

  <?php if (!empty($errors)): ?>
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[12.5px] text-red-700 flex items-center gap-2">
      <i data-lucide="circle-alert" class="w-4 h-4 shrink-0"></i>
      Revisa los campos marcados: hay <?= count($errors) ?> error<?= count($errors) === 1 ? '' : 'es' ?> de validación.
    </div>
  <?php endif; ?>

  <?php if ($plantilla): ?>
    <div class="mb-4 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3">
      <p class="text-[13px] font-semibold text-indigo-800 flex items-center gap-2">
        <i data-lucide="layout-template" class="w-4 h-4"></i>
        Se aplicará la plantilla «<?= s($plantilla['nombre']) ?>» <?= pj_badge(pj_tipos_plantilla(), $plantilla['tipo']) ?>
      </p>
      <p class="text-[12px] text-indigo-700 mt-1">Estructura: <?= s($tplResumen) ?>. Las fechas se repartirán en días laborables a partir de la fecha de inicio que indiques.</p>
      <a href="router.php?view=proyectos_form" hx-get="router.php?view=proyectos_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="text-[11.5px] text-indigo-600 underline underline-offset-2 mt-1 inline-block">Quitar plantilla y empezar en blanco</a>
    </div>
  <?php endif; ?>

  <form hx-post="router.php?view=proyectos_form&action=proyecto_save" hx-target="#main-content" hx-swap="innerHTML"
        class="bg-surface rounded-xl border border-slate-200 p-5 max-w-4xl">
    <input type="hidden" name="id" value="<?= $id ?>">
    <?php if ($plantillaId > 0): ?><input type="hidden" name="plantilla_id" value="<?= $plantillaId ?>"><?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="md:col-span-2">
        <?= pj_label('Nombre del proyecto', true) ?>
        <input name="nombre" value="<?= s($val('nombre')) ?>" maxlength="200" class="<?= pj_input_cls($errors, 'nombre') ?>" placeholder="P. ej. Web corporativa con cita online">
        <?= pj_field_error($errors, 'nombre') ?>
      </div>

      <?php // x-data en atributo con comillas DOBLES y todo escapado con s():
            // un nombre de cliente con comilla simple (O'Donnell) rompía el
            // atributo x-data='…' y Alpine moría → el desplegable no abría.
            $pjPickerData = '{open:false, q:"", sel:' . (int)$clienteSel . ', selName:'
                          . json_encode($clienteSel > 0 ? ($clientes[$clienteSel] ?? '') : '', JSON_UNESCAPED_UNICODE) . '}'; ?>
      <div x-data="<?= s($pjPickerData) ?>" class="relative">
        <?= pj_label('Cliente', true) ?>
        <input type="hidden" name="client_id" :value="sel">
        <button type="button" @click="open=!open; q=''" @click.outside="open=false"
                class="<?= pj_input_cls($errors, 'client_id') ?> text-left flex items-center justify-between gap-2">
          <span x-text="selName || 'Selecciona un cliente…'" :class="selName ? '' : 'text-slate-400'"></span>
          <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
        </button>
        <div x-show="open" x-cloak class="absolute z-40 mt-1 w-full bg-white rounded-xl border border-slate-200 shadow-xl p-2" style="max-height:260px;overflow-y:auto">
          <input type="text" x-model="q" placeholder="Buscar cliente…" @click.stop
                 class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px] mb-1.5">
          <?php foreach ($clientes as $cid => $cn): ?>
            <a href="#" x-show="q==='' || <?= s(json_encode(mb_strtolower($cn))) ?>.includes(q.toLowerCase())"
               @click.prevent="sel=<?= $cid ?>; selName=<?= s(json_encode($cn, JSON_UNESCAPED_UNICODE)) ?>; open=false"
               class="block px-2.5 py-1.5 rounded-lg text-[12.5px] hover:bg-indigo-50"
               :class="sel===<?= $cid ?> ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-primary'"><?= s($cn) ?></a>
          <?php endforeach; ?>
          <?php if (!$clientes): ?><p class="text-[12px] text-secondary px-2 py-1.5">No hay clientes en el CRM.</p><?php endif; ?>
        </div>
        <?= pj_field_error($errors, 'client_id') ?>
      </div>

      <div>
        <?= pj_label('Responsable del proyecto', true) ?>
        <select name="responsable_user_id" class="<?= pj_input_cls($errors, 'responsable_user_id') ?>">
          <option value="">Selecciona…</option>
          <?php foreach ($usuarios as $uid => $un): ?>
            <option value="<?= $uid ?>" <?= (int)$val('responsable_user_id', 0) === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
          <?php endforeach; ?>
        </select>
        <?= pj_field_error($errors, 'responsable_user_id') ?>
      </div>

      <div class="md:col-span-2">
        <?= pj_label('Objetivo') ?>
        <textarea name="objetivo" rows="2" class="<?= pj_input_cls($errors, 'objetivo') ?>" placeholder="Qué se quiere conseguir con este proyecto"><?= s($val('objetivo')) ?></textarea>
      </div>

      <div>
        <?= pj_label('Decisor (lado cliente / dirección)') ?>
        <select name="decisor_user_id" class="<?= pj_input_cls($errors, 'decisor_user_id') ?>">
          <option value="">Sin decisor asignado</option>
          <?php foreach ($usuarios as $uid => $un): ?>
            <option value="<?= $uid ?>" <?= (int)$val('decisor_user_id', 0) === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <?= pj_label('Fecha de inicio') ?>
          <input type="date" name="fecha_inicio" value="<?= s($val('fecha_inicio')) ?>" class="<?= pj_input_cls($errors, 'fecha_inicio') ?>">
          <?= pj_field_error($errors, 'fecha_inicio') ?>
        </div>
        <div>
          <?= pj_label('Fin objetivo') ?>
          <input type="date" name="fecha_fin" value="<?= s($val('fecha_fin')) ?>" class="<?= pj_input_cls($errors, 'fecha_fin') ?>">
          <?= pj_field_error($errors, 'fecha_fin') ?>
        </div>
      </div>

      <div>
        <?= pj_label('Fase') ?>
        <select name="fase" class="<?= pj_input_cls($errors, 'fase') ?>">
          <?php foreach (pj_fases() as $k => $v): ?>
            <option value="<?= $k ?>" <?= $val('fase', 'planificacion') === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <?= pj_label('Salud') ?>
        <select name="salud" class="<?= pj_input_cls($errors, 'salud') ?>">
          <?php foreach (pj_saludes() as $k => $v): ?>
            <option value="<?= $k ?>" <?= $val('salud', 'verde') === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="text-[10.5px] text-slate-400 mt-1">El motor la recalcula a diario con tareas vencidas, hitos en riesgo y desviaciones.</p>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <?= pj_label('Presupuesto (importe)') ?>
          <input name="presupuesto_importe" value="<?= s($val('presupuesto_importe')) ?>" inputmode="decimal" placeholder="p. ej. 8.500,00" class="<?= pj_input_cls($errors, 'presupuesto_importe') ?>">
          <?= pj_field_error($errors, 'presupuesto_importe') ?>
        </div>
        <div>
          <?= pj_label('Presupuesto (horas)') ?>
          <input name="presupuesto_horas" value="<?= s($val('presupuesto_horas')) ?>" inputmode="decimal" placeholder="p. ej. 120" class="<?= pj_input_cls($errors, 'presupuesto_horas') ?>">
          <?= pj_field_error($errors, 'presupuesto_horas') ?>
        </div>
      </div>

      <div class="md:col-span-2">
        <?= pj_label('Criterios de éxito') ?>
        <textarea name="criterios_exito" rows="2" class="<?= pj_input_cls($errors, 'criterios_exito') ?>" placeholder="Cómo se medirá que el proyecto ha sido un éxito (uno por línea)"><?= s($val('criterios_exito')) ?></textarea>
      </div>

      <div>
        <?= pj_label('Cadencia de revisión con el cliente') ?>
        <select name="cadencia_revision" class="<?= pj_input_cls($errors, 'cadencia_revision') ?>">
          <?php foreach (pj_cadencias() as $k => $v): ?>
            <option value="<?= $k ?>" <?= $val('cadencia_revision', 'quincenal') === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <?= pj_label('Próxima revisión de estado') ?>
        <input type="date" name="proxima_revision" value="<?= s($val('proxima_revision')) ?>" class="<?= pj_input_cls($errors, 'proxima_revision') ?>">
        <?= pj_field_error($errors, 'proxima_revision') ?>
        <p class="text-[10.5px] text-slate-400 mt-1">Si la fijas, se programa la revisión y se crea el evento en el calendario del CRM (si está disponible).</p>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2 mt-5 pt-4 border-t border-slate-100">
      <a href="<?= s($backUrl) ?>" hx-get="<?= s($backUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</a>
      <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
        <i data-lucide="save" class="w-3.5 h-3.5"></i><?= $id > 0 ? 'Guardar cambios' : ($plantillaId > 0 ? 'Crear proyecto con plantilla' : 'Crear proyecto') ?>
      </button>
    </div>
  </form>
</div>
<?= pj_shared_js() ?>
