<?php
/**
 * RRHH · Importar empleados desde CSV: plantilla descargable, subida del
 * fichero (form normal, sin HTMX: la acción devuelve flash y se re-renderiza
 * la página) y resumen del resultado (creados / saltados / errores por fila).
 */
require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }
$flash = $module_action_result ?? null;

$cabeceras = ['nombre', 'dni', 'email', 'telefono', 'fecha_nacimiento', 'direccion', 'departamento', 'puesto',
    'dni_responsable', 'tipo_contrato', 'fecha_alta', 'fecha_fin_contrato', 'fecha_fin_prueba', 'salario_base',
    'estado', 'dias_vacaciones_anuales', 'etiquetas'];
?>
<section id="rrhh-importar" class="p-4 md:p-6 space-y-4">

  <!-- Cabecera -->
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h1 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="upload" class="w-5 h-5 text-indigo-500"></i> Importar empleados
      </h1>
      <p class="text-[12px] text-slate-500 mt-0.5">Alta masiva de empleados desde un fichero CSV</p>
    </div>
    <a href="router.php?view=rrhh_empleados" hx-get="router.php?view=rrhh_empleados" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-900 hover:bg-slate-50 transition-colors">
      <i data-lucide="arrow-left" class="w-4 h-4"></i> Volver a empleados
    </a>
  </div>

  <?php if (is_array($flash) && !empty($flash['msg'])): ?>
  <!-- Resultado de la importación -->
  <div class="rounded-xl border p-4 <?php echo !empty($flash['ok']) ? 'bg-emerald-50 border-emerald-200' : 'bg-red-50 border-red-200'; ?>">
    <p class="text-[13px] font-semibold <?php echo !empty($flash['ok']) ? 'text-emerald-800' : 'text-red-700'; ?> flex items-center gap-1.5">
      <i data-lucide="<?php echo !empty($flash['ok']) ? 'check-circle-2' : 'alert-circle'; ?>" class="w-4 h-4"></i>
      <?php echo s((string)$flash['msg']); ?>
    </p>
    <?php if (isset($flash['creados']) || isset($flash['saltados'])): ?>
    <div class="flex flex-wrap gap-3 mt-2.5">
      <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-emerald-200 text-[12px] font-medium text-emerald-700">
        <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> <?php echo (int)($flash['creados'] ?? 0); ?> creados
      </span>
      <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-amber-200 text-[12px] font-medium text-amber-700">
        <i data-lucide="user-x" class="w-3.5 h-3.5"></i> <?php echo (int)($flash['saltados'] ?? 0); ?> saltados (DNI duplicado o fila inválida)
      </span>
    </div>
    <?php endif; ?>
    <?php if (!empty($flash['errors']) && is_array($flash['errors'])): ?>
    <div class="mt-2.5 bg-white rounded-lg border border-slate-200 p-3 max-h-56 overflow-y-auto">
      <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide mb-1.5">Errores por fila</p>
      <ul class="space-y-1">
        <?php foreach ($flash['errors'] as $err): ?>
        <li class="text-[12px] text-red-700 flex items-start gap-1.5">
          <i data-lucide="x-circle" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i> <?php echo s((string)$err); ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
    <?php if (!empty($flash['ok'])): ?>
    <a href="router.php?view=rrhh_empleados" hx-get="router.php?view=rrhh_empleados" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 mt-3 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700 transition-colors">
      <i data-lucide="users" class="w-3.5 h-3.5"></i> Ver empleados
    </a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">

    <!-- Formato esperado -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-3">
      <h2 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i> Formato del fichero
      </h2>
      <ul class="text-[13px] text-slate-600 space-y-1.5 list-disc ml-4">
        <li>Fichero <strong>CSV</strong> separado por <strong>punto y coma (;)</strong> — también se acepta coma (,). Codificación UTF-8.</li>
        <li>Primera fila: cabeceras. Se admiten <strong>en cualquier orden</strong>; las columnas no reconocidas se ignoran.</li>
        <li>Obligatorios por fila: <code class="bg-slate-100 px-1 rounded">nombre</code>, <code class="bg-slate-100 px-1 rounded">dni</code>, <code class="bg-slate-100 px-1 rounded">email</code> y <code class="bg-slate-100 px-1 rounded">fecha_alta</code> (AAAA-MM-DD o DD/MM/AAAA).</li>
        <li>Las filas con <strong>DNI ya existente</strong> (en la base de datos o repetido dentro del fichero) se saltan y se reportan.</li>
        <li><code class="bg-slate-100 px-1 rounded">departamento</code> es el nombre del departamento: si no existe, <strong>se crea automáticamente</strong>.</li>
        <li><code class="bg-slate-100 px-1 rounded">dni_responsable</code> enlaza con el responsable por su DNI (puede ir en otra fila del mismo fichero: se resuelve al final).</li>
        <li><code class="bg-slate-100 px-1 rounded">tipo_contrato</code>: <?php echo s(implode(', ', array_keys(rrhh_tipos_contrato()))); ?> · <code class="bg-slate-100 px-1 rounded">estado</code>: <?php echo s(implode(', ', array_keys(rrhh_estados_empleado()))); ?>.</li>
      </ul>
      <div class="bg-slate-50 rounded-lg border border-slate-200 p-2.5 overflow-x-auto">
        <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1">Cabeceras de la plantilla</p>
        <code class="text-[11px] text-slate-700 whitespace-nowrap"><?php echo s(implode(';', $cabeceras)); ?></code>
      </div>
      <a href="router.php?view=rrhh_importar&action=import_template"
         class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-900 hover:bg-slate-50 transition-colors">
        <i data-lucide="file-down" class="w-4 h-4 text-emerald-600"></i> Descargar plantilla CSV
      </a>
    </div>

    <!-- Subida -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
      <h2 class="text-lg font-semibold text-slate-900 flex items-center gap-2 mb-3">
        <i data-lucide="file-up" class="w-4 h-4 text-indigo-500"></i> Subir fichero
      </h2>
      <!-- Form normal (hx-disable): multipart, la acción devuelve flash y la página se re-renderiza -->
      <form method="POST" enctype="multipart/form-data" hx-disable
            action="router.php?view=rrhh_importar&action=import_empleados" class="space-y-3">
        <label class="block border-2 border-dashed border-slate-300 rounded-xl p-6 text-center cursor-pointer hover:border-indigo-400 hover:bg-indigo-50/40 transition-colors">
          <i data-lucide="upload-cloud" class="w-8 h-8 mx-auto text-slate-300 mb-2"></i>
          <span class="block text-[13px] font-medium text-slate-700">Selecciona el fichero CSV</span>
          <span class="block text-[11px] text-slate-400 mt-0.5">Máx. 10 MB · extensión .csv</span>
          <input type="file" name="csv" accept=".csv,text/csv" required
                 class="mt-3 block w-full text-[12px] text-slate-600 file:mr-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white file:text-[12px] file:font-semibold hover:file:bg-slate-700 file:cursor-pointer">
        </label>
        <button type="submit"
                class="inline-flex items-center gap-1.5 bg-slate-900 text-white rounded-lg px-3.5 py-2 text-sm font-semibold hover:bg-slate-700 transition-colors">
          <i data-lucide="play" class="w-4 h-4"></i> Importar empleados
        </button>
      </form>
      <p class="text-[11px] text-slate-400 mt-3">La importación valida cada fila: las incorrectas se saltan sin bloquear el resto y se muestran aquí con su número de fila.</p>
    </div>
  </div>
</section>

<script data-fragment-script="rrhh-importar">
if (window.lucide) lucide.createIcons();
</script>
