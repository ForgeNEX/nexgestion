<?php
/**
 * RRHH · Ficha de empleado (crear / editar).
 * Vista rrhh_empleado_form (&id=N para editar). Form multipart POST a
 * router.php?view=rrhh_empleado_form&action=empleado_save[&id=N].
 * Con errores, el router re-renderiza con $module_action_result = {errors, old}.
 */
require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? (array)($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? (array)($flash['old'] ?? [])    : [];

$id = (int)($_GET['id'] ?? 0);
$emp = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM rrhh_empleados WHERE id = ?');
    $st->execute([$id]);
    $emp = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$emp) $id = 0;
}
$isEdit = $id > 0;

// Prioridad de valores: POST fallido > BD > por defecto
$val = function (string $k, $default = '') use ($old, $emp) {
    if (array_key_exists($k, $old)) return (string)$old[$k];
    if ($emp && array_key_exists($k, $emp) && $emp[$k] !== null) return (string)$emp[$k];
    return (string)$default;
};

$departamentos = $pdo->query('SELECT id, nombre, color FROM rrhh_departamentos WHERE activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
$responsables  = $pdo->prepare("SELECT id, nombre, puesto FROM rrhh_empleados WHERE estado = 'activo' AND id != ? ORDER BY nombre");
$responsables->execute([$id]);
$responsables = $responsables->fetchAll(PDO::FETCH_ASSOC);

// Usuarios del CRM para vincular (marcando los que tienen ficha en el fichador)
$usuarios = [];
$staffIds = [];
try {
    $usuarios = $pdo->query('SELECT u.id, u.name FROM users u ORDER BY u.name')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (rrhh_fichador_activo($pdo)) {
        $staffIds = array_flip(array_map('intval', $pdo->query('SELECT user_id FROM time_clock_staff')->fetchAll(PDO::FETCH_COLUMN) ?: []));
    }
} catch (Throwable $e) { /* sin tabla users */ }

// user_id ya vinculados a OTROS empleados (informativo)
$vinculados = [];
try {
    $st = $pdo->prepare('SELECT user_id, nombre FROM rrhh_empleados WHERE user_id IS NOT NULL AND id != ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $vinculados[(int)$r['user_id']] = (string)$r['nombre'];
} catch (Throwable $e) { /* noop */ }

$defaultVacaciones = rrhh_setting_get($pdo, 'dias_vacaciones_default', '23');

$fieldError = function (string $k) use ($errors): string {
    return isset($errors[$k])
        ? '<p class="mt-1 text-[11px] text-red-600 flex items-center gap-1"><i data-lucide="circle-x" class="w-3 h-3"></i>' . s($errors[$k]) . '</p>'
        : '';
};
$errCls   = fn(string $k) => isset($errors[$k]) ? 'border-red-400 ring-2 ring-red-100' : 'border-slate-200';
$inputCls = 'w-full px-2.5 py-2 rounded-lg border bg-white text-[13px] text-slate-900 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-hidden transition-colors';
$labelCls = 'block text-[11px] font-semibold text-slate-500 mb-1';

$curDep  = $val('departamento_id');
$curResp = $val('responsable_id');
$curTc   = $val('tipo_contrato', 'indefinido');
$curEst  = $val('estado', 'activo');
$curUser = $val('user_id');
$fotoUrl = ($isEdit && !empty($emp['foto_path'])) ? rrhh_file_url((string)$emp['foto_path']) : '';
$backUrl = $isEdit ? 'router.php?view=rrhh_empleado_detalle&id=' . $id : 'router.php?view=rrhh_empleados';
?>
<section id="rrhh-empleado-form" class="p-4 md:p-6 space-y-4">
  <form class="space-y-4" enctype="multipart/form-data"
        hx-post="router.php?view=rrhh_empleado_form&action=empleado_save<?php echo $isEdit ? '&id=' . $id : ''; ?>"
        hx-encoding="multipart/form-data" hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- Cabecera -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-[12px] font-medium text-slate-500 hover:text-slate-900 hover:bg-slate-50">
          <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver
        </a>
        <div>
          <h1 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
            <i data-lucide="user-round-pen" class="w-5 h-5 text-indigo-500"></i>
            <?php echo $isEdit ? 'Editar empleado · ' . s($emp['nombre']) : 'Nuevo empleado'; ?>
          </h1>
          <p class="text-[11px] text-slate-500 mt-0.5">Los campos con * son obligatorios.</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="px-3 py-2 rounded-lg bg-white border border-slate-200 text-[12px] font-semibold text-slate-900 hover:bg-slate-50">Cancelar</a>
        <button type="submit"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700">
          <i data-lucide="circle-check" class="w-4 h-4"></i> Guardar
        </button>
      </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">

      <!-- Datos personales -->
      <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
        <h3 class="text-[13px] font-semibold text-slate-900 mb-3 flex items-center gap-2">
          <i data-lucide="id-card" class="w-4 h-4 text-indigo-500"></i> Datos personales
        </h3>
        <div class="flex items-start gap-4 mb-3">
          <div class="shrink-0">
            <div id="rrhh-foto-preview-wrap" class="w-20 h-20 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden">
              <?php if ($fotoUrl !== ''): ?>
                <img id="rrhh-foto-preview" src="<?php echo s($fotoUrl); ?>" alt="Foto" class="w-full h-full object-cover">
              <?php else: ?>
                <img id="rrhh-foto-preview" src="" alt="" class="w-full h-full object-cover hidden">
                <i data-lucide="user-round" class="w-8 h-8 text-slate-300" id="rrhh-foto-placeholder"></i>
              <?php endif; ?>
            </div>
          </div>
          <div class="grow">
            <label class="<?php echo $labelCls; ?>">Foto <span class="font-normal text-slate-400">(jpg, png, webp · máx. 10 MB)</span></label>
            <input type="file" name="foto" id="rrhh-foto-input" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                   class="block w-full text-[12px] text-slate-500 file:mr-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-slate-100 file:text-slate-700 file:text-[12px] file:font-semibold hover:file:bg-slate-200 cursor-pointer">
            <?php echo $fieldError('foto'); ?>
            <?php if ($isEdit && !empty($emp['foto_path'])): ?>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 mt-2">
              <input type="checkbox" name="quitar_foto" value="1" class="rounded border-slate-300 text-red-600 focus:ring-red-200">
              Quitar la foto actual
            </label>
            <?php endif; ?>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="sm:col-span-2">
            <label class="<?php echo $labelCls; ?>">Nombre completo *</label>
            <input type="text" name="nombre" required value="<?php echo s($val('nombre')); ?>" placeholder="Nombre y apellidos"
                   class="<?php echo $inputCls . ' ' . $errCls('nombre'); ?>">
            <?php echo $fieldError('nombre'); ?>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">DNI / NIE *</label>
            <input type="text" name="dni" required value="<?php echo s($val('dni')); ?>" placeholder="00000000X"
                   class="<?php echo $inputCls . ' ' . $errCls('dni'); ?>">
            <?php echo $fieldError('dni'); ?>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Fecha de nacimiento</label>
            <input type="date" name="fecha_nacimiento" value="<?php echo s($val('fecha_nacimiento')); ?>"
                   class="<?php echo $inputCls . ' ' . $errCls('fecha_nacimiento'); ?>">
            <?php echo $fieldError('fecha_nacimiento'); ?>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Teléfono</label>
            <input type="tel" name="telefono" value="<?php echo s($val('telefono')); ?>" placeholder="600 000 000"
                   class="<?php echo $inputCls; ?> border-slate-200">
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Email *</label>
            <input type="email" name="email" required value="<?php echo s($val('email')); ?>" placeholder="nombre@empresa.es"
                   class="<?php echo $inputCls . ' ' . $errCls('email'); ?>">
            <?php echo $fieldError('email'); ?>
          </div>
          <div class="sm:col-span-2">
            <label class="<?php echo $labelCls; ?>">Dirección</label>
            <input type="text" name="direccion" value="<?php echo s($val('direccion')); ?>" placeholder="Calle, número, ciudad, CP"
                   class="<?php echo $inputCls; ?> border-slate-200">
          </div>
        </div>
      </div>

      <!-- Puesto y organización -->
      <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
        <h3 class="text-[13px] font-semibold text-slate-900 mb-3 flex items-center gap-2">
          <i data-lucide="network" class="w-4 h-4 text-indigo-500"></i> Puesto y organización
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="<?php echo $labelCls; ?>">Departamento</label>
            <select name="departamento_id" class="<?php echo $inputCls; ?> border-slate-200">
              <option value="">— Sin departamento —</option>
              <?php foreach ($departamentos as $d): ?>
              <option value="<?php echo (int)$d['id']; ?>" <?php echo (string)(int)$d['id'] === $curDep ? 'selected' : ''; ?>><?php echo s($d['nombre']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Puesto</label>
            <input type="text" name="puesto" value="<?php echo s($val('puesto')); ?>" placeholder="p. ej. Técnico/a de soporte"
                   class="<?php echo $inputCls; ?> border-slate-200">
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Responsable directo</label>
            <select name="responsable_id" class="<?php echo $inputCls; ?> border-slate-200">
              <option value="">— Sin responsable —</option>
              <?php foreach ($responsables as $r): ?>
              <option value="<?php echo (int)$r['id']; ?>" <?php echo (string)(int)$r['id'] === $curResp ? 'selected' : ''; ?>>
                <?php echo s($r['nombre'] . ($r['puesto'] ? ' · ' . $r['puesto'] : '')); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Estado *</label>
            <select name="estado" class="<?php echo $inputCls; ?> border-slate-200">
              <?php foreach (rrhh_estados_empleado() as $k => $l): ?>
              <option value="<?php echo s($k); ?>" <?php echo $curEst === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="sm:col-span-2">
            <label class="<?php echo $labelCls; ?>">Etiquetas <span class="font-normal text-slate-400">(separadas por comas)</span></label>
            <input type="text" name="etiquetas" id="rrhh-etiquetas-input" value="<?php echo s($val('etiquetas')); ?>"
                   placeholder="remoto, media jornada, clave" class="<?php echo $inputCls; ?> border-slate-200">
            <div class="flex flex-wrap gap-1.5 mt-1.5">
              <?php foreach (['remoto', 'media jornada', 'clave'] as $tag): ?>
              <button type="button" data-rrhh-tag="<?php echo s($tag); ?>"
                      class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">+ <?php echo s($tag); ?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="sm:col-span-2">
            <label class="<?php echo $labelCls; ?>">Vincular con usuario / fichador</label>
            <select name="user_id" class="<?php echo $inputCls . ' ' . $errCls('user_id'); ?>">
              <option value="">— Sin vincular —</option>
              <?php foreach ($usuarios as $u): $uid = (int)$u['id']; ?>
              <option value="<?php echo $uid; ?>" <?php echo (string)$uid === $curUser ? 'selected' : ''; ?>>
                <?php echo s($u['name'])
                    . (isset($staffIds[$uid]) ? ' · ⏱ con fichaje' : '')
                    . (isset($vinculados[$uid]) ? ' (ya vinculado a ' . $vinculados[$uid] . ')' : ''); ?>
              </option>
              <?php endforeach; ?>
            </select>
            <?php echo $fieldError('user_id'); ?>
            <p class="mt-1 text-[10px] text-slate-400">Permite ver sus fichajes del módulo Fichador y sincronizar ausencias aprobadas.</p>
          </div>
        </div>
      </div>

      <!-- Contrato -->
      <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
        <h3 class="text-[13px] font-semibold text-slate-900 mb-3 flex items-center gap-2">
          <i data-lucide="file-signature" class="w-4 h-4 text-indigo-500"></i> Contrato
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="<?php echo $labelCls; ?>">Tipo de contrato *</label>
            <select name="tipo_contrato" class="<?php echo $inputCls; ?> border-slate-200">
              <?php foreach (rrhh_tipos_contrato() as $k => $l): ?>
              <option value="<?php echo s($k); ?>" <?php echo $curTc === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Fecha de alta *</label>
            <input type="date" name="fecha_alta" required value="<?php echo s($val('fecha_alta', $isEdit ? '' : date('Y-m-d'))); ?>"
                   class="<?php echo $inputCls . ' ' . $errCls('fecha_alta'); ?>">
            <?php echo $fieldError('fecha_alta'); ?>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Fin de contrato</label>
            <input type="date" name="fecha_fin_contrato" value="<?php echo s($val('fecha_fin_contrato')); ?>"
                   class="<?php echo $inputCls . ' ' . $errCls('fecha_fin_contrato'); ?>">
            <?php echo $fieldError('fecha_fin_contrato'); ?>
            <p class="mt-1 text-[10px] text-slate-400">Solo para contratos temporales; genera alerta de vencimiento.</p>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Fin de periodo de prueba</label>
            <input type="date" name="fecha_fin_prueba" value="<?php echo s($val('fecha_fin_prueba')); ?>"
                   class="<?php echo $inputCls; ?> border-slate-200">
          </div>
        </div>
      </div>

      <!-- Retribución y vacaciones -->
      <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
        <h3 class="text-[13px] font-semibold text-slate-900 mb-3 flex items-center gap-2">
          <i data-lucide="wallet" class="w-4 h-4 text-indigo-500"></i> Retribución y vacaciones
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="<?php echo $labelCls; ?>">Salario base anual (€)</label>
            <input type="number" name="salario_base" step="0.01" min="0" value="<?php echo s($val('salario_base')); ?>"
                   placeholder="0.00" class="<?php echo $inputCls . ' ' . $errCls('salario_base'); ?>">
            <?php echo $fieldError('salario_base'); ?>
            <p class="mt-1 text-[10px] text-slate-400">Solo informativo: no se usa para cálculos de nómina.</p>
          </div>
          <div>
            <label class="<?php echo $labelCls; ?>">Días de vacaciones anuales</label>
            <input type="number" name="dias_vacaciones_anuales" min="0" max="99" value="<?php echo s($val('dias_vacaciones_anuales')); ?>"
                   placeholder="<?php echo s($defaultVacaciones); ?>" class="<?php echo $inputCls; ?> border-slate-200">
            <p class="mt-1 text-[10px] text-slate-400">Vacío → usa el valor por defecto de Ajustes (<?php echo s($defaultVacaciones); ?> días).</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Pie -->
    <div class="flex items-center justify-end gap-2 pb-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Cancelar</a>
      <button type="submit"
              class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700">
        <i data-lucide="circle-check" class="w-4 h-4"></i> Guardar
      </button>
    </div>
  </form>

  <?php if (is_array($flash) && !empty($flash['msg'])): ?>
  <script data-fragment-script="recursos-humanos-empleado-form-1">window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg:<?php echo json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE); ?>,type:<?php echo json_encode((string)(($flash['ok'] ?? false) ? 'success' : 'error')); ?>}}));</script>
  <?php elseif ($errors): ?>
  <script data-fragment-script="recursos-humanos-empleado-form-2">window.dispatchEvent(new CustomEvent('cp-toast',{detail:{msg:'Revisa los campos marcados en rojo.',type:'error'}}));</script>
  <?php endif; ?>

  <script data-fragment-script="rrhh-empleado-form">
  (function () {
    if (!window.__rrhhEmpleadoFormInit) {
      window.__rrhhEmpleadoFormInit = true;
      // Preview de la foto seleccionada (delegado: sobrevive a los swaps HTMX)
      document.addEventListener('change', function (e) {
        var input = e.target;
        if (!input || input.id !== 'rrhh-foto-input') return;
        var img = document.getElementById('rrhh-foto-preview');
        var ph  = document.getElementById('rrhh-foto-placeholder');
        var f = input.files && input.files[0];
        if (!f || !img) return;
        if (!/^image\//.test(f.type)) return;
        var reader = new FileReader();
        reader.onload = function (ev) {
          img.src = ev.target.result;
          img.classList.remove('hidden');
          if (ph) ph.classList.add('hidden');
        };
        reader.readAsDataURL(f);
      });
      // Chips de etiquetas sugeridas → añaden al CSV sin duplicar
      document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-rrhh-tag]');
        if (!btn) return;
        var inp = document.getElementById('rrhh-etiquetas-input');
        if (!inp) return;
        var tag = btn.getAttribute('data-rrhh-tag');
        var tags = inp.value.split(',').map(function (t) { return t.trim(); }).filter(Boolean);
        if (tags.indexOf(tag) === -1) tags.push(tag);
        inp.value = tags.join(', ');
      });
    }
    if (window.lucide) lucide.createIcons();
  })();
  </script>
</section>
