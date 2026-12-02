<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Configuración del módulo (capt_config) — SOLO ADMIN.
 *
 * Seis pestañas internas (?tab=):
 *   campos     · árbol Pestaña → Bloque → Campos con arrastrar y soltar
 *                (campo_orden / bloque_orden), edición inline de cada campo,
 *                alta de campos con los 20 tipos, gestión de bloques y pestañas
 *                y VISTA PREVIA EN VIVO del formulario resultante.
 *   opciones   · desplegables de cv_opciones: renombrar, color, icono, valor por
 *                defecto, ocultar, borrar y reordenar arrastrando.
 *   checklist  · documentos exigidos (cv_doc_items).
 *   ajustes    · todos los valores de cv_settings (config_save).
 *   perfiles   · guardar / aplicar / exportar / importar / borrar (cv_perfiles).
 *   duplicados · panel de revisión periódica (acción dup_panel, fragmento HTML).
 *
 * Acepta también ?bloque=<clave> para abrir directamente el editor en ese
 * bloque (es como enlazan los ⚙️ de la ficha, ver cv_bloque_config_link()).
 *
 * Reglas: nada de Alpine (ningún x-for que se duplique tras un swap de HTMX),
 * arrastre y popovers con JS delegado en document, z-index por style inline,
 * todas las mutaciones por cvPost() contra las acciones del manifest y padding
 * inferior para que el último botón no quede bajo el FAB del chat del core.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */

require_once __DIR__ . '/../includes/campos.php';   // arrastra ui.php + dominio.php
cv_require(['ver', 'gestionar']);

$flash = $module_action_result ?? null;
$pdo   = $GLOBALS['pdo'];

// ── Acceso: la pantalla entera es solo para administradores ─────────────────
if (!cv_es_admin()) {
    echo cv_flash_toast($flash) . cv_shared_js();
    ?>
    <div data-module-root="captacion_vehiculos" style="padding-bottom:6.5rem">
      <?= cv_page_header('settings-2', 'Configuración de captación', 'Ajustes internos del módulo', '',
            'router.php?view=capt_panel', 'Volver a captaciones') ?>
      <div class="bg-surface rounded-xl border border-slate-200 px-5 py-8 text-center" style="max-width:640px;margin:0 auto">
        <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> w-12 h-12 mx-auto mb-3 flex justify-center">
          <i data-lucide="lock" class="w-6 h-6 text-indigo-600"></i>
        </span>
        <p class="text-[14px] font-bold text-primary">Esta pantalla es solo para administradores</p>
        <p class="text-[12.5px] text-secondary mt-1.5 leading-relaxed">
          Aquí se cambian los campos de la ficha, los desplegables y las reglas de archivado y duplicados de todo el
          concesionario, así que solo puede tocarla un administrador. Si necesitas un campo nuevo o cambiar una lista,
          pídeselo a quien administre el CRM.
        </p>
        <div class="mt-4"><?= cv_btn('router.php?view=capt_panel', 'arrow-left', 'Volver a mis captaciones', 'primary') ?></div>
      </div>
    </div>
    <?php
    return;
}

// ── Estado de la pantalla ──────────────────────────────────────────────────
$tabsValidos = ['campos', 'opciones', 'checklist', 'ajustes', 'perfiles', 'duplicados'];
$tab = (string)($_GET['tab'] ?? '');
if (!in_array($tab, $tabsValidos, true)) $tab = 'campos';
$bloqueSel = trim((string)($_GET['bloque'] ?? ''));
if ($bloqueSel !== '') $tab = 'campos';                       // el ⚙️ de la ficha manda
$partial = (string)($_GET['partial'] ?? '');

// ── Datos maestros ─────────────────────────────────────────────────────────
$pestanas = $pdo->query('SELECT * FROM cv_pestanas ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$bloques  = $pdo->query('SELECT * FROM cv_bloques ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$campos   = cv_campos(true);                                   // incluye ocultos, ya ordenados
$tipos    = cv_campos_tipos();

$bloquePorClave = [];
foreach ($bloques as $b) $bloquePorClave[(string)$b['clave']] = $b;
$camposPorBloque = [];
foreach ($campos as $clave => $c) $camposPorBloque[(string)$c['bloque']][$clave] = $c;

if ($bloqueSel !== '' && !isset($bloquePorClave[$bloqueSel])) $bloqueSel = '';
if ($bloqueSel === '') {
    foreach ($bloques as $b) { $bloqueSel = (string)$b['clave']; break; }
}

// Listas de opciones disponibles (las de cv_opciones + las que citen los campos).
$listas = $pdo->query('SELECT lista, COUNT(*) n FROM cv_opciones GROUP BY lista ORDER BY lista')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$listaClaves = [];
foreach ($listas as $l) $listaClaves[(string)$l['lista']] = (int)$l['n'];
foreach ($campos as $c) {
    $l = (string)($c['lista'] ?? '');
    if ($l !== '' && !isset($listaClaves[$l])) $listaClaves[$l] = 0;
}
ksort($listaClaves);

$listaSel = (string)($_GET['lista'] ?? '');
if (!isset($listaClaves[$listaSel])) {
    $listaSel = 'estado';
    if (!isset($listaClaves[$listaSel])) { foreach ($listaClaves as $k => $n) { $listaSel = (string)$k; break; } }
}

// Paleta de colores del módulo (tokens de cv_color_classes).
$tokens   = ['emerald','teal','blue','sky','indigo','violet','purple','fuchsia','lime','amber',
             'orange','yellow','red','rose','slate','cyan','pink','zinc'];
$colorMap = [];
foreach ($tokens as $t) $colorMap[$t] = cv_color_classes($t);

$urlTab = function (string $t, array $extra = []): string {
    $q = ['view' => 'capt_config', 'tab' => $t] + $extra;
    return 'router.php?' . http_build_query($q);
};

// ═══════════════════════════════════════════════════════════════════════════
// VISTA PREVIA EN VIVO (partial recargable por HTMX)
// ═══════════════════════════════════════════════════════════════════════════
/** Panel de vista previa del formulario de un bloque, con los datos actuales. */
$previewPanel = function (string $bloqueClave) use ($bloquePorClave, $bloques): string {
    $url = 'router.php?view=capt_config&partial=preview&bloque=' . rawurlencode($bloqueClave);
    $h  = '<div id="cv-cfg-preview" data-url="' . s($url) . '" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between gap-2 px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">'
        . '<p class="text-[12.5px] font-bold text-primary flex items-center gap-1.5">'
        . '<i data-lucide="eye" class="w-3.5 h-3.5 text-indigo-500"></i>Vista previa del formulario</p>'
        . '<button type="button" onclick="cvCfgPreview()" title="Actualizar la vista previa"
                   class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">'
        . '<i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i></button></div>';
    $h .= '<div class="p-3.5" style="pointer-events:none">';
    $b = $bloquePorClave[$bloqueClave] ?? null;
    if (!$b) {
        $h .= '<p class="text-[12px] text-secondary">Elige un bloque para ver cómo queda su formulario.</p>';
    } else {
        // Valores de partida: los valores por defecto configurados en cada campo.
        $valores = [];
        foreach (cv_campos_bloque($bloqueClave) as $k => $c) {
            $vd = (string)($c['valor_defecto'] ?? '');
            if ($vd !== '') $valores[$k] = $vd;
        }
        $tab = null;
        $h .= cv_bloque_form($b, $valores, [], $tab);
        if ((int)($b['oculto'] ?? 0) === 1) {
            $h .= '<p class="text-[11.5px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 mt-2">'
                . 'Este bloque está oculto: no se verá en la ficha ni en el formulario.</p>';
        }
    }
    $h .= '</div>';
    $h .= '<p class="px-4 py-2 border-t border-slate-100 bg-slate-50/60 text-[11px] text-secondary">'
        . 'Sólo es una muestra: los controles no se pueden rellenar desde aquí.</p>';
    return $h . '</div>';
};

if ($partial === 'preview') {
    echo $previewPanel($bloqueSel);
    return;
}

// ── Recuentos y datos de las demás pestañas ────────────────────────────────
$opciones = [];
if ($tab === 'opciones') {
    $st = $pdo->prepare('SELECT * FROM cv_opciones WHERE lista = ? ORDER BY orden, id');
    $st->execute([$listaSel]);
    $opciones = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$checklist = [];
if ($tab === 'checklist') {
    $checklist = $pdo->query('SELECT * FROM cv_doc_items ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$perfiles = [];
if ($tab === 'perfiles') {
    $perfiles = $pdo->query('SELECT id, nombre, descripcion, usuario, created_at, LENGTH(payload) AS bytes
                             FROM cv_perfiles ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

// Uso de los campos personalizados (para el aviso previo al borrado).
$usoCampo = [];
foreach ($campos as $clave => $c) {
    if ((int)($c['es_sistema'] ?? 0) !== 1) $usoCampo[$clave] = cv_campo_uso((string)$clave);
}

// Historial de configuración (siempre al pie de la pantalla).
$logs = $pdo->query('SELECT * FROM cv_config_log ORDER BY id DESC LIMIT 60')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Ajustes actuales.
$aj = [
    'archivo_activo'      => (int)cv_setting_get('cv_archivo_activo', 1),
    'archivo_dias'        => (int)cv_setting_get('cv_archivo_dias', 30),
    'preaviso'            => (int)cv_setting_get('cv_archivo_preaviso_dias', 3),
    'mantener_max'        => (int)cv_setting_get('cv_mantener_activa_max', 2),
    'sin_contacto'        => (int)cv_setting_get('cv_dias_sin_contacto_tarea', 7),
    'compromiso1'         => (int)cv_setting_get('cv_compromiso_aviso_dias', 15),
    'compromiso2'         => (int)cv_setting_get('cv_compromiso_aviso_dias2', 5),
    'exigir_docs'         => (int)cv_setting_get('cv_inventario_exigir_docs', 0),
    'dup_bloqueo'         => (int)cv_setting_get('cv_dup_bloqueo_pct', 90),
    'dup_aviso'           => (int)cv_setting_get('cv_dup_aviso_pct', 60),
    'reactivar_libre'     => (int)cv_setting_get('cv_reactivar_sin_aprobacion', 1),
    'notif_duplicado'     => (int)cv_setting_get('cv_notif_duplicado', 1),
    'notif_archivo'       => (int)cv_setting_get('cv_notif_archivo', 1),
    'notif_traspaso'      => (int)cv_setting_get('cv_notif_traspaso', 1),
    'notif_reactivacion'  => (int)cv_setting_get('cv_notif_reactivacion', 1),
    'notif_compromiso'    => (int)cv_setting_get('cv_notif_compromiso', 1),
];
$diasEstado = json_decode((string)cv_setting_get('cv_archivo_dias_por_estado', '{}'), true);
if (!is_array($diasEstado)) $diasEstado = [];

echo cv_flash_toast($flash) . cv_saved_toast();

// ── Componentes reutilizables de la pantalla ───────────────────────────────
/** Interruptor compacto (checkbox real dentro de un formulario). */
$toggle = function (string $name, bool $on, string $label, string $title = '', bool $disabled = false): string {
    return '<label class="inline-flex items-center gap-1.5 cursor-pointer select-none' . ($disabled ? ' opacity-50' : '') . '"'
         . ($title !== '' ? ' title="' . s($title) . '"' : '') . '>'
         . '<input type="checkbox" name="' . s($name) . '" value="1"' . ($on ? ' checked' : '') . ($disabled ? ' disabled' : '')
         . ' class="' . s(ui_field_classes('choice', 'sm', 'auto')) . '">'
         . '<span class="text-[11.5px] text-slate-600">' . s($label) . '</span></label>';
};
/** Botón de asa para arrastrar (activa draggable en su fila al pulsarlo). */
$grip = function (string $title = 'Arrastra para reordenar'): string {
    return '<button type="button" data-cv-grip title="' . s($title) . '"
              class="cv-grip ' . s(ui_button_classes('ghost', 'sm', true)) . ' inline-flex shrink-0"
              style="cursor:grab"><i data-lucide="grip-vertical" class="w-3.5 h-3.5"></i></button>';
};
?>
<div id="cv-cfg-root" data-module-root="captacion_vehiculos" data-url="<?= s($urlTab($tab, $tab === 'campos' ? ['bloque' => $bloqueSel] : ($tab === 'opciones' ? ['lista' => $listaSel] : []))) ?>"
     class="cv-cfg-root" hx-history="false">
<style>
/* Hueco inferior: el FAB del chat del core (esquina inferior derecha) tapaba el
   último botón de la pantalla. */
[data-module-root="captacion_vehiculos"].cv-cfg-root { padding-bottom:6.5rem; }
@media (min-width:1024px) { [data-module-root="captacion_vehiculos"] .cv-cfg-actions { padding-right:3.5rem; } }
/* Arrastre: la fila que viaja y la zona que la recibe. */
[data-module-root="captacion_vehiculos"] .cv-dragging { opacity:.45; }
[data-module-root="captacion_vehiculos"] .cv-drop-on  { background:#eef2ff; outline:2px dashed #6366f1; outline-offset:-3px; border-radius:10px; }
[data-module-root="captacion_vehiculos"] .cv-drop-zone { min-height:34px; }
/* Paleta de color: se porta a <body> con el controlador cv-pop, pero el z-index
   se fija aquí (el Tailwind compilado del core no trae las clases z-* altas). */
[data-module-root="captacion_vehiculos"] .cv-paleta { position:absolute; z-index:900; }
[data-module-root="captacion_vehiculos"] details.cv-campo-edit > summary { list-style:none; }
[data-module-root="captacion_vehiculos"] details.cv-campo-edit > summary::-webkit-details-marker { display:none; }
</style>

<?php
$acciones =
    '<button type="button" onclick="cvCfgGuardarTodo()" id="cv-cfg-btn-guardar"
             class="' . s(ui_button_classes('primary', 'sm')) . ' inline-flex">
       <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar cambios</button>'
  . '<button type="button" onclick="cvCfgDescartar()" id="cv-cfg-btn-descartar"
             class="' . s(ui_button_classes('secondary', 'sm')) . ' inline-flex">
       <i data-lucide="undo-2" class="w-3.5 h-3.5"></i>Descartar</button>'
  . '<button type="button" onclick="cvCfgRestaurar()" id="cv-cfg-btn-restaurar"
             class="' . s(ui_button_classes('danger', 'sm')) . ' inline-flex">
       <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>Restaurar por defecto</button>'
  . cv_guide_button('config');

echo cv_page_header('settings-2', 'Configuración de captación',
    'Campos y bloques de la ficha, desplegables, checklist de documentación, reglas de archivado y duplicados, y perfiles de configuración.',
    $acciones, 'router.php?view=capt_panel', 'Captaciones');

echo cv_tabs([
    'campos'     => ['label' => 'Campos y bloques',  'icon' => 'layout-list',   'url' => $urlTab('campos', ['bloque' => $bloqueSel]), 'count' => count($campos)],
    'opciones'   => ['label' => 'Desplegables',      'icon' => 'list',          'url' => $urlTab('opciones', ['lista' => $listaSel]), 'count' => count($listaClaves)],
    'checklist'  => ['label' => 'Checklist',         'icon' => 'folder-check',  'url' => $urlTab('checklist')],
    'ajustes'    => ['label' => 'Ajustes generales', 'icon' => 'sliders-horizontal', 'url' => $urlTab('ajustes')],
    'perfiles'   => ['label' => 'Perfiles',          'icon' => 'save-all',      'url' => $urlTab('perfiles')],
    'duplicados' => ['label' => 'Duplicados',        'icon' => 'copy-check',    'url' => $urlTab('duplicados')],
], $tab);
?>

<?php if ($tab === 'campos'): ?>
<!-- ═══════════════════ 1 · CAMPOS Y BLOQUES ═══════════════════ -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">

  <!-- Árbol Pestaña → Bloque → Campos -->
  <div id="cv-cfg-guide-arbol" class="xl:col-span-2 space-y-3">
    <div class="bg-indigo-50 border border-indigo-200 rounded-xl px-3.5 py-2.5">
      <p class="text-[11.5px] text-indigo-900 leading-snug">
        <i data-lucide="hand" class="w-3.5 h-3.5 inline-block align-text-bottom"></i>
        Arrastra un campo por su asa para cambiarlo de orden o soltarlo en otro bloque; arrastra un bloque para reordenarlo
        o llevarlo a otra pestaña. Cada cambio se guarda al soltar. Los campos protegidos
        (<?= s(implode(', ', ['matricula', 'prop_tel1', 'comercial_id', 'estado', 'tipo_adquisicion'])) ?>) solo se pueden renombrar.
      </p>
    </div>

    <?php foreach ($pestanas as $p):
      $pClave   = (string)$p['clave'];
      $misBloq  = array_values(array_filter($bloques, function ($b) use ($pClave) { return (string)$b['pestana'] === $pClave; }));
    ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <form class="cv-cfg-form flex flex-wrap items-center gap-2 px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"
            data-action="router.php?view=capt_config&action=pestana_save" onsubmit="return cvCfgSubmit(this, event)">
        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <i data-lucide="<?= s((string)($p['icono'] ?: 'square-dashed')) ?>" class="w-4 h-4 text-indigo-500 shrink-0"></i>
        <input type="text" name="nombre" value="<?= s((string)$p['nombre']) ?>" maxlength="120"
               class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> font-semibold" style="width:190px">
        <input type="text" name="icono" value="<?= s((string)($p['icono'] ?? '')) ?>" placeholder="icono lucide" maxlength="40"
               class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>" style="width:120px" title="Nombre del icono en Lucide">
        <input type="number" name="orden" value="<?= (int)$p['orden'] ?>" step="10" min="0" title="Orden de la pestaña"
               class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> text-center" style="width:64px">
        <?= $toggle('oculto', (int)$p['oculto'] === 1, 'Oculta', 'La pestaña no se verá en la ficha') ?>
        <?php if ((int)$p['es_sistema'] === 1): ?>
          <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wide"
                title="Pestaña de sistema: se puede renombrar, reordenar y ocultar, pero no eliminar">
            <i data-lucide="lock" class="w-2.5 h-2.5"></i>Sistema</span>
        <?php endif; ?>
        <span class="ml-auto flex items-center gap-1">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
            <i data-lucide="save" class="w-3 h-3"></i>Guardar</button>
          <?php if ((int)$p['es_sistema'] === 0): ?>
          <button type="button" onclick="cvCfgPestanaBorrar(<?= (int)$p['id'] ?>, <?= s(json_encode((string)$p['nombre'])) ?>)"
                  title="Eliminar la pestaña"
                  class="<?= s(ui_button_classes('danger', 'sm', true)) ?> inline-flex">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          <?php endif; ?>
        </span>
      </form>

      <!-- Zona de bloques de esta pestaña (destino de arrastre de bloques) -->
      <div class="cv-drop-zone p-2.5 space-y-2" data-cv-drop="bloques" data-pestana="<?= s($pClave) ?>">
        <?php if (!$misBloq): ?>
          <p class="text-[11.5px] text-secondary px-1.5 py-2">Esta pestaña no tiene bloques. Arrastra uno aquí o créalo abajo.</p>
        <?php endif; ?>
        <?php foreach ($misBloq as $b):
          $bClave  = (string)$b['clave'];
          $misCam  = $camposPorBloque[$bClave] ?? [];
          $abierto = ($bClave === $bloqueSel);
        ?>
        <div class="cv-bloque rounded-xl border <?= $abierto ? 'border-indigo-300 shadow-xs' : 'border-slate-200' ?> bg-white overflow-hidden"
             id="cv-bloque-<?= s($bClave) ?>" data-cv-drag="bloque" data-clave="<?= s($bClave) ?>">
          <div class="flex flex-wrap items-center gap-1.5 px-2.5 py-2 bg-slate-50/70 border-b border-slate-100">
            <?= $grip('Arrastra el bloque para reordenarlo o cambiarlo de pestaña') ?>
            <i data-lucide="<?= s((string)($b['icono'] ?: 'square-dashed')) ?>" class="w-4 h-4 text-indigo-500 shrink-0"></i>
            <span class="text-[13px] font-semibold text-primary"><?= s((string)$b['nombre']) ?></span>
            <span class="text-[11px] text-secondary"><?= count($misCam) ?> campo(s)</span>
            <?php if ((int)$b['oculto'] === 1): ?>
              <span class="<?= s(ui_badge_classes('warning', 'soft', 'xs')) ?>">
                <i data-lucide="eye-off" class="w-2.5 h-2.5"></i>Oculto</span>
            <?php endif; ?>
            <?php if ((int)$b['es_sistema'] === 1): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-semibold text-slate-500 uppercase tracking-wide"
                    title="Bloque de sistema: solo se puede ocultar, no eliminar">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i>Sistema</span>
            <?php endif; ?>
            <span class="ml-auto flex items-center gap-1">
              <a href="<?= s($urlTab('campos', ['bloque' => $bClave])) ?>"
                 hx-get="<?= s($urlTab('campos', ['bloque' => $bClave])) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 title="Ver este bloque en la vista previa"
                 class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">
                <i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
              <button type="button" onclick="cvCfgToggle('cv-bloque-edit-<?= s($bClave) ?>')" title="Editar el bloque"
                      class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">
                <i data-lucide="settings-2" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="cvCfgToggle('cv-campo-nuevo-<?= s($bClave) ?>')" title="Añadir un campo a este bloque"
                      class="w-7 h-7 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-600 hover:bg-indigo-100 flex items-center justify-center">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i></button>
            </span>
          </div>

          <!-- Editor del bloque -->
          <div id="cv-bloque-edit-<?= s($bClave) ?>" hidden class="px-2.5 py-2.5 border-b border-slate-100 bg-white">
            <form class="cv-cfg-form flex flex-wrap items-end gap-2"
                  data-action="router.php?view=capt_config&action=bloque_save" onsubmit="return cvCfgSubmit(this, event)">
              <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
              <div><?= cv_label('Nombre del bloque') ?>
                <input type="text" name="nombre" value="<?= s((string)$b['nombre']) ?>" maxlength="120"
                       class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>" style="width:220px"></div>
              <div><?= cv_label('Icono Lucide') ?>
                <input type="text" name="icono" value="<?= s((string)($b['icono'] ?? '')) ?>" maxlength="40"
                       class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>" style="width:150px"></div>
              <div><?= cv_label('Pestaña') ?>
                <select name="pestana" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="width:170px">
                  <?php foreach ($pestanas as $pp): ?>
                    <option value="<?= s((string)$pp['clave']) ?>" <?= (string)$pp['clave'] === (string)$b['pestana'] ? 'selected' : '' ?>>
                      <?= s((string)$pp['nombre']) ?></option>
                  <?php endforeach; ?>
                </select></div>
              <div><?= cv_label('Orden') ?>
                <input type="number" name="orden" value="<?= (int)$b['orden'] ?>" step="10" min="0"
                       class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> text-center" style="width:74px"></div>
              <div class="pb-1.5"><?= $toggle('oculto', (int)$b['oculto'] === 1, 'Ocultar el bloque', 'No se pintará en la ficha ni en el formulario') ?></div>
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
                <i data-lucide="save" class="w-3 h-3"></i>Guardar bloque</button>
              <?php if ((int)$b['es_sistema'] === 0): ?>
              <button type="button" onclick="cvCfgBloqueBorrar(<?= (int)$b['id'] ?>, <?= s(json_encode((string)$b['nombre'])) ?>)"
                      class="<?= s(ui_button_classes('danger', 'sm')) ?> inline-flex">
                <i data-lucide="trash-2" class="w-3 h-3"></i>Eliminar bloque</button>
              <?php else: ?>
                <span class="text-[11px] text-secondary pb-2">Los bloques de sistema solo se ocultan.</span>
              <?php endif; ?>
            </form>
          </div>

          <!-- Alta de campo en este bloque -->
          <div id="cv-campo-nuevo-<?= s($bClave) ?>" hidden class="px-2.5 py-2.5 border-b border-slate-100 bg-indigo-50/40">
            <form class="cv-cfg-form flex flex-wrap items-end gap-2"
                  data-action="router.php?view=capt_config&action=campo_save" onsubmit="return cvCfgSubmit(this, event)">
              <input type="hidden" name="bloque" value="<?= s($bClave) ?>">
              <div><?= cv_label('Nombre visible del campo nuevo', true) ?>
                <input type="text" name="etiqueta" maxlength="150" placeholder="p. ej. Nº de expediente"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" style="width:240px" required></div>
              <div><?= cv_label('Tipo') ?>
                <select name="tipo" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="width:200px"
                        onchange="cvCfgTipoCambio(this)">
                  <?php foreach ($tipos as $k => $lab): ?>
                    <option value="<?= s($k) ?>"><?= s($lab) ?></option>
                  <?php endforeach; ?>
                </select></div>
              <div data-cv-if="select,multiselect" hidden><?= cv_label('Lista de opciones') ?>
                <select name="lista" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="width:170px">
                  <option value="">— Elige una lista —</option>
                  <?php foreach ($listaClaves as $lk => $ln): ?><option value="<?= s((string)$lk) ?>"><?= s((string)$lk) ?></option><?php endforeach; ?>
                </select></div>
              <div data-cv-if="relacion" hidden><?= cv_label('Relación con') ?>
                <select name="relacion" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="width:150px">
                  <option value="clients">Clientes</option>
                  <option value="flota">Inventario</option>
                  <option value="users">Usuarios</option>
                </select></div>
              <div class="pb-1.5"><?= $toggle('obligatorio', false, 'Obligatorio') ?></div>
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>Crear campo</button>
              <p class="w-full text-[10.5px] text-slate-500">La clave interna se genera sola a partir del nombre. Después puedes editarlo para añadir ayuda, validaciones o marcarlo como columna de la tabla.</p>
            </form>
          </div>

          <!-- Campos del bloque (zona de arrastre) -->
          <div class="cv-drop-zone divide-y divide-slate-100" data-cv-drop="campos" data-bloque="<?= s($bClave) ?>">
            <?php if (!$misCam): ?>
              <p class="text-[11.5px] text-secondary px-3 py-3">Este bloque no tiene campos. Arrastra uno aquí o pulsa + para crearlo.</p>
            <?php endif; ?>
            <?php foreach ($misCam as $cClave => $c):
              $prot = (int)$c['protegido'] === 1;
              $sis  = (int)$c['es_sistema'] === 1;
              $val  = json_decode((string)($c['validaciones'] ?? ''), true);
              if (!is_array($val)) $val = [];
            ?>
            <div class="cv-campo-row px-2.5 py-2" data-cv-drag="campo" data-clave="<?= s((string)$cClave) ?>">
              <div class="flex flex-wrap items-center gap-1.5">
                <?= $grip('Arrastra el campo para reordenarlo o moverlo de bloque') ?>
                <span class="text-[12.5px] font-semibold text-primary"><?= s((string)$c['etiqueta']) ?></span>
                <?php if ((int)$c['obligatorio'] === 1): ?><span class="text-red-500 text-[12px]" title="Obligatorio">*</span><?php endif; ?>
                <code class="text-[10.5px] text-slate-400"><?= s((string)$cClave) ?></code>
                <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">
                  <?= s($tipos[(string)$c['tipo']] ?? (string)$c['tipo']) ?></span>
                <?php if ($prot): ?>
                  <span class="<?= s(ui_badge_classes('danger', 'soft', 'xs')) ?>"
                        title="Necesario para el control de duplicados: solo se puede renombrar">
                    <i data-lucide="shield" class="w-2.5 h-2.5"></i>Protegido</span>
                <?php elseif ($sis): ?>
                  <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"
                        title="Campo de sistema: se puede renombrar, mover y ocultar, pero no eliminar">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i>Sistema</span>
                <?php endif; ?>
                <?php if ((int)$c['oculto'] === 1): ?>
                  <span class="<?= s(ui_badge_classes('warning', 'soft', 'xs')) ?>">
                    <i data-lucide="eye-off" class="w-2.5 h-2.5"></i>Oculto</span>
                <?php endif; ?>
                <?php if ((int)$c['en_tabla'] === 1): ?><span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">Tabla</span><?php endif; ?>
                <?php if ((int)$c['filtrable'] === 1): ?><span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">Filtro</span><?php endif; ?>
                <?php if ((int)$c['exportable'] === 1): ?><span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">Export</span><?php endif; ?>
                <?php if (!$sis && ($usoCampo[$cClave] ?? 0) > 0): ?>
                  <span class="text-[10.5px] text-secondary" title="Captaciones con este campo relleno"><?= (int)$usoCampo[$cClave] ?> con datos</span>
                <?php endif; ?>
                <span class="ml-auto flex items-center gap-1">
                  <button type="button" onclick="cvCfgToggle('cv-campo-edit-<?= s((string)$cClave) ?>')" title="Editar el campo"
                          class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
                  <button type="button" title="<?= $prot ? 'Campo protegido: no se puede ocultar' : ((int)$c['oculto'] === 1 ? 'Mostrar el campo' : 'Ocultar el campo') ?>"
                          onclick="cvCfgCampoOculto(<?= (int)$c['id'] ?>, <?= (int)$c['oculto'] === 1 ? 0 : 1 ?>, <?= $prot ? 'true' : 'false' ?>)"
                          class="w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 flex items-center justify-center">
                    <i data-lucide="<?= (int)$c['oculto'] === 1 ? 'eye' : 'eye-off' ?>" class="w-3.5 h-3.5"></i></button>
                  <button type="button" title="Eliminar el campo"
                          onclick="cvCfgCampoBorrar(<?= (int)$c['id'] ?>, <?= s(json_encode((string)$c['etiqueta'])) ?>, <?= s(json_encode((string)$cClave)) ?>, <?= $prot ? 'true' : 'false' ?>, <?= $sis ? 'true' : 'false' ?>)"
                          class="w-7 h-7 rounded-lg border border-slate-200 text-slate-400 hover:text-red-600 hover:border-red-200 hover:bg-red-50 flex items-center justify-center">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
                </span>
              </div>

              <!-- Editor del campo -->
              <div id="cv-campo-edit-<?= s((string)$cClave) ?>" hidden class="mt-2 rounded-lg border border-slate-200 bg-slate-50/60 p-2.5">
                <form class="cv-cfg-form grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5"
                      data-action="router.php?view=capt_config&action=campo_save" onsubmit="return cvCfgSubmit(this, event)">
                  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <input type="hidden" name="bloque" value="<?= s($bClave) ?>">
                  <div><?= cv_label('Nombre visible', true) ?>
                    <input type="text" name="etiqueta" value="<?= s((string)$c['etiqueta']) ?>" maxlength="150" required
                           class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                  <div><?= cv_label('Tipo de campo') ?>
                    <select name="tipo" data-core-select onchange="cvCfgTipoCambio(this)" <?= $prot ? 'disabled' : '' ?>
                            class="<?= s(ui_field_classes('select', 'sm')) ?>">
                      <?php foreach ($tipos as $k => $lab): ?>
                        <option value="<?= s($k) ?>" <?= (string)$c['tipo'] === $k ? 'selected' : '' ?>><?= s($lab) ?></option>
                      <?php endforeach; ?>
                    </select></div>
                  <div data-cv-if="select,multiselect" <?= in_array((string)$c['tipo'], ['select', 'multiselect'], true) ? '' : 'hidden' ?>>
                    <?= cv_label('Lista de opciones') ?>
                    <select name="lista" data-core-select <?= $prot ? 'disabled' : '' ?> class="<?= s(ui_field_classes('select', 'sm')) ?>">
                      <option value="">— Ninguna —</option>
                      <?php foreach ($listaClaves as $lk => $ln): ?>
                        <option value="<?= s((string)$lk) ?>" <?= (string)($c['lista'] ?? '') === (string)$lk ? 'selected' : '' ?>><?= s((string)$lk) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <?php if ((string)($c['lista'] ?? '') !== ''): ?>
                      <a href="<?= s($urlTab('opciones', ['lista' => (string)$c['lista']])) ?>"
                         hx-get="<?= s($urlTab('opciones', ['lista' => (string)$c['lista']])) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                         class="text-[11px] text-indigo-600 hover:underline">Editar las opciones de «<?= s((string)$c['lista']) ?>» →</a>
                    <?php endif; ?>
                  </div>
                  <div data-cv-if="relacion" <?= (string)$c['tipo'] === 'relacion' ? '' : 'hidden' ?>>
                    <?= cv_label('Relación con') ?>
                    <select name="relacion" data-core-select <?= $prot ? 'disabled' : '' ?> class="<?= s(ui_field_classes('select', 'sm')) ?>">
                      <option value="">— Ninguna —</option>
                      <option value="clients" <?= (string)($c['relacion'] ?? '') === 'clients' ? 'selected' : '' ?>>Clientes</option>
                      <option value="flota"   <?= (string)($c['relacion'] ?? '') === 'flota'   ? 'selected' : '' ?>>Inventario</option>
                      <option value="users"   <?= (string)($c['relacion'] ?? '') === 'users'   ? 'selected' : '' ?>>Usuarios</option>
                    </select></div>
                  <div data-cv-if="calculado" <?= (string)$c['tipo'] === 'calculado' ? '' : 'hidden' ?>>
                    <?= cv_label('Fórmula') ?>
                    <input type="text" name="formula" value="<?= s((string)($c['formula'] ?? '')) ?>" maxlength="190" placeholder="precio_venta_estimado - precio_final"
                           <?= $prot ? 'disabled' : '' ?> class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                  <div><?= cv_label('Valor por defecto') ?>
                    <input type="text" name="valor_defecto" value="<?= s((string)($c['valor_defecto'] ?? '')) ?>" maxlength="190"
                           <?= $prot ? 'disabled' : '' ?> class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                  <div class="sm:col-span-2 lg:col-span-3"><?= cv_label('Texto de ayuda bajo el campo') ?>
                    <input type="text" name="ayuda" value="<?= s((string)($c['ayuda'] ?? '')) ?>" maxlength="240"
                           <?= $prot ? 'disabled' : '' ?> class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>

                  <div class="sm:col-span-2 lg:col-span-3 grid grid-cols-2 sm:grid-cols-5 gap-2">
                    <div><?= cv_label('Mínimo') ?>
                      <input type="text" name="val_min" value="<?= s((string)($val['min'] ?? '')) ?>" <?= $prot ? 'disabled' : '' ?>
                             class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                    <div><?= cv_label('Máximo') ?>
                      <input type="text" name="val_max" value="<?= s((string)($val['max'] ?? '')) ?>" <?= $prot ? 'disabled' : '' ?>
                             class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                    <div><?= cv_label('Long. mínima') ?>
                      <input type="text" name="val_minlen" value="<?= s((string)($val['minlen'] ?? '')) ?>" <?= $prot ? 'disabled' : '' ?>
                             class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                    <div><?= cv_label('Long. máxima') ?>
                      <input type="text" name="val_maxlen" value="<?= s((string)($val['maxlen'] ?? '')) ?>" <?= $prot ? 'disabled' : '' ?>
                             class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                    <div><?= cv_label('Patrón (regex)') ?>
                      <input type="text" name="val_regex" value="<?= s((string)($val['regex'] ?? '')) ?>" <?= $prot ? 'disabled' : '' ?>
                             class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
                  </div>

                  <div class="sm:col-span-2 lg:col-span-3 flex flex-wrap items-center gap-3 pt-1 border-t border-slate-200">
                    <?= $toggle('obligatorio', (int)$c['obligatorio'] === 1, 'Obligatorio', 'No se podrá guardar la ficha sin rellenarlo', $prot) ?>
                    <?= $toggle('en_tabla',    (int)$c['en_tabla'] === 1,    'Columna de la tabla', 'Aparece como columna en el listado del panel') ?>
                    <?= $toggle('filtrable',   (int)$c['filtrable'] === 1,   'Filtrable', 'Se puede filtrar por él en los listados') ?>
                    <?= $toggle('exportable',  (int)$c['exportable'] === 1,  'Exportable', 'Sale en CSV, Excel y PDF') ?>
                    <?= $toggle('oculto',      (int)$c['oculto'] === 1,      'Oculto', $prot ? 'Los campos protegidos no se pueden ocultar' : 'No se pinta en la ficha ni en el formulario', $prot) ?>
                    <span class="ml-auto flex items-center gap-1.5">
                      <?php if (!$sis): ?>
                      <a href="router.php?view=capt_config&action=config_export_datos&clave=<?= s(rawurlencode((string)$cClave)) ?>&format=xls"
                           target="_blank" rel="noopener" hx-boost="false" title="Descargar los datos guardados en este campo"
                           class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex">
                          <i data-lucide="file-spreadsheet" class="w-3 h-3"></i>Exportar datos</a>
                      <?php endif; ?>
                      <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
                        <i data-lucide="save" class="w-3 h-3"></i>Guardar campo</button>
                    </span>
                  </div>
                  <?php if ($prot): ?>
                    <p class="sm:col-span-2 lg:col-span-3 text-[11px] text-red-700 bg-red-50 border border-red-200 rounded-lg px-2.5 py-1.5">
                      Este campo es necesario para el control de duplicados y no se puede eliminar. Puedes renombrarlo.
                    </p>
                  <?php endif; ?>
                </form>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>

    <!-- Altas de bloque y de pestaña -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <form class="cv-cfg-form bg-surface rounded-xl border border-slate-200 p-3.5"
            data-action="router.php?view=capt_config&action=bloque_save" onsubmit="return cvCfgSubmit(this, event)">
        <p class="text-[12px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="square-plus" class="w-3.5 h-3.5 text-indigo-500"></i>Añadir bloque</p>
        <div class="space-y-2">
          <input type="text" name="nombre" placeholder="Nombre del bloque" maxlength="120" required
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <div class="flex gap-2">
          <input type="text" name="icono" placeholder="icono lucide (opcional)" maxlength="40"
                 class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1">
            <select name="pestana" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="width:160px">
              <?php foreach ($pestanas as $pp): ?>
                <option value="<?= s((string)$pp['clave']) ?>"><?= s((string)$pp['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>Crear bloque</button>
        </div>
      </form>

      <form class="cv-cfg-form bg-surface rounded-xl border border-slate-200 p-3.5"
            data-action="router.php?view=capt_config&action=pestana_save" onsubmit="return cvCfgSubmit(this, event)">
        <p class="text-[12px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="folder-plus" class="w-3.5 h-3.5 text-indigo-500"></i>Añadir pestaña</p>
        <div class="space-y-2">
          <input type="text" name="nombre" placeholder="Nombre de la pestaña" maxlength="120" required
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <input type="text" name="icono" placeholder="icono lucide (opcional)" maxlength="40"
                 class="<?= s(ui_field_classes('text', 'sm')) ?>">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>Crear pestaña</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Vista previa en vivo -->
  <div id="cv-cfg-guide-preview" class="xl:col-span-1">
    <div class="mb-2">
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Bloque en vista previa</label>
      <select data-core-select class="<?= s(ui_field_classes('select', 'sm')) ?>" onchange="cvCfgPreviewBloque(this.value)">
        <?php foreach ($bloques as $b): ?>
          <option value="<?= s((string)$b['clave']) ?>" <?= (string)$b['clave'] === $bloqueSel ? 'selected' : '' ?>>
            <?= s((string)$b['nombre']) ?><?= (int)$b['oculto'] === 1 ? ' (oculto)' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?= $previewPanel($bloqueSel) ?>
  </div>
</div>

<?php elseif ($tab === 'opciones'): ?>
<!-- ═══════════════════ 2 · DESPLEGABLES ═══════════════════ -->
<div class="grid grid-cols-1 xl:grid-cols-4 gap-4 items-start" id="cv-cfg-guide-opciones">
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <p class="px-3.5 py-2.5 text-[12px] font-bold text-primary border-b border-slate-100 bg-slate-50/60 flex items-center gap-1.5">
      <i data-lucide="list" class="w-3.5 h-3.5 text-indigo-500"></i>Listas del módulo</p>
    <div class="max-h-96 overflow-y-auto divide-y divide-slate-100">
      <?php foreach ($listaClaves as $lk => $ln): ?>
        <a href="<?= s($urlTab('opciones', ['lista' => (string)$lk])) ?>"
           hx-get="<?= s($urlTab('opciones', ['lista' => (string)$lk])) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
           <?= s(ui_selected_attribute((string)$lk === $listaSel, 'current')) ?>
           class="<?= s(ui_selectable_classes('row')) ?> flex items-center justify-between gap-2 px-3.5 py-2 text-[12.5px]">
          <span><?= s((string)$lk) ?></span>
          <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= (int)$ln ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="xl:col-span-3 bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
      <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="palette" class="w-4 h-4 text-indigo-500"></i>Opciones de «<?= s($listaSel) ?>»
      </h3>
      <p class="text-[11.5px] text-secondary mt-0.5">
        Arrastra por el asa para reordenar. Las opciones marcadas como <strong>Sistema</strong> las usa el motor por su clave
        interna: se pueden renombrar, recolorear, reordenar y ocultar, pero no borrar ni cambiar de clave.
      </p>
    </div>

    <div class="cv-drop-zone divide-y divide-slate-100" data-cv-drop="opciones" data-lista="<?= s($listaSel) ?>">
      <?php if (!$opciones): ?>
        <p class="px-4 py-6 text-[12.5px] text-secondary">Esta lista todavía no tiene opciones.</p>
      <?php endif; ?>
      <?php foreach ($opciones as $o):
        $oSis = (int)$o['es_sistema'] === 1;
        $cls  = cv_color_classes((string)($o['color'] ?: 'slate'));
      ?>
      <form class="cv-cfg-form flex flex-wrap items-center gap-1.5 px-2.5 py-2 <?= (int)$o['oculto'] === 1 ? 'opacity-60' : '' ?>"
            data-cv-drag="opcion" data-id="<?= (int)$o['id'] ?>"
            data-action="router.php?view=capt_config&action=opcion_save" onsubmit="return cvCfgSubmit(this, event)">
        <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
        <?= $grip() ?>
        <span data-cv-chip class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap <?= $cls['badge'] ?>"
              style="min-width:96px">
          <?php if (!empty($o['icono'])): ?><i data-lucide="<?= s((string)$o['icono']) ?>" class="w-3 h-3"></i><?php endif; ?>
          <span data-cv-chip-text><?= s((string)$o['etiqueta']) ?></span>
        </span>
        <input type="text" name="etiqueta" value="<?= s((string)$o['etiqueta']) ?>" maxlength="150" oninput="cvCfgChipTexto(this)"
             class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1" style="min-width:160px">
        <input type="text" name="clave" value="<?= s((string)$o['clave']) ?>" maxlength="60" <?= $oSis ? 'readonly' : '' ?>
               title="<?= $oSis ? 'Clave de sistema: no se puede cambiar' : 'Clave interna' ?>"
               class="<?= s(ui_field_classes('text', 'sm', 'auto', 'mono')) ?>" style="width:130px">

        <!-- Paleta de color (popover cv-pop: se porta a <body> al abrirse) -->
        <div class="cv-pop" style="position:relative">
          <input type="hidden" name="color" value="<?= s((string)($o['color'] ?: 'slate')) ?>" data-cv-color>
          <button type="button" data-cv-pop-btn aria-haspopup="true" aria-expanded="false" title="Color del chip"
                  class="w-7 h-7 rounded-full border border-slate-300 bg-white flex items-center justify-center hover:border-indigo-400">
            <span data-cv-dot class="w-4 h-4 rounded-full <?= $cls['dot'] ?>"></span>
          </button>
          <div data-cv-pop-panel hidden class="cv-pop-panel cv-pop-solid rounded-xl border border-slate-200 p-2.5"
               style="width:190px;display:grid;grid-template-columns:repeat(6,1fr);gap:6px">
            <?php foreach ($tokens as $t): ?>
              <button type="button" title="<?= s($t) ?>" data-cv-color-pick="<?= s($t) ?>"
                      <?= s(ui_selected_attribute((string)($o['color'] ?? '') === $t, 'pressed')) ?>
                      class="<?= s(ui_button_classes('ghost', 'sm', true)) ?> <?= s(ui_selectable_classes('toggle')) ?> inline-flex w-6 h-6 rounded-full border-2 <?= s($colorMap[$t]['dot']) ?>"></button>
            <?php endforeach; ?>
          </div>
        </div>

        <input type="text" name="icono" value="<?= s((string)($o['icono'] ?? '')) ?>" maxlength="40" placeholder="icono"
               class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>" style="width:110px" title="Nombre del icono en Lucide">
        <?= $toggle('es_defecto', (int)$o['es_defecto'] === 1, 'Por defecto', 'Se preselecciona en los formularios') ?>
        <?= $toggle('oculto', (int)$o['oculto'] === 1, 'Oculta', 'Deja de aparecer en los desplegables') ?>
        <?php if ($oSis): ?>
          <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">
            <i data-lucide="lock" class="w-2.5 h-2.5"></i>Sistema</span>
        <?php endif; ?>
        <span class="ml-auto flex items-center gap-1">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
            <i data-lucide="save" class="w-3 h-3"></i>Guardar</button>
          <?php if (!$oSis): ?>
          <button type="button" onclick="cvCfgOpcionBorrar(<?= (int)$o['id'] ?>, <?= s(json_encode((string)$o['etiqueta'])) ?>)"
                  title="Eliminar la opción"
                  class="<?= s(ui_button_classes('danger', 'sm', true)) ?> inline-flex">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          <?php endif; ?>
        </span>
      </form>
      <?php endforeach; ?>
    </div>

    <form class="cv-cfg-form flex flex-wrap items-end gap-2 px-4 py-3 border-t border-slate-200 bg-slate-50/60"
          data-action="router.php?view=capt_config&action=opcion_save" onsubmit="return cvCfgSubmit(this, event)">
      <input type="hidden" name="lista" value="<?= s($listaSel) ?>">
      <div><?= cv_label('Nueva opción', true) ?>
        <input type="text" name="etiqueta" placeholder="Texto visible" maxlength="150" required
               class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" style="width:230px"></div>
      <div><?= cv_label('Clave interna (opcional)') ?>
        <input type="text" name="clave" placeholder="se genera sola" maxlength="60"
               class="<?= s(ui_field_classes('text', 'sm', 'auto', 'mono')) ?>" style="width:160px"></div>
      <div><?= cv_label('Color') ?>
        <select name="color" data-core-select class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>" style="width:120px">
          <?php foreach ($tokens as $t): ?><option value="<?= s($t) ?>"><?= s($t) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= cv_label('Icono Lucide') ?>
        <input type="text" name="icono" placeholder="opcional" maxlength="40"
               class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>" style="width:130px"></div>
      <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
        <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir opción</button>
    </form>
  </div>
</div>

<?php elseif ($tab === 'checklist'): ?>
<!-- ═══════════════════ 3 · CHECKLIST DE DOCUMENTACIÓN ═══════════════════ -->
<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden" id="cv-cfg-guide-checklist">
  <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
    <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="folder-check" class="w-4 h-4 text-indigo-500"></i>Checklist de documentación
    </h3>
    <p class="text-[11.5px] text-secondary mt-0.5">
      Documentos que se piden en cada captación. Marca cuáles son imprescindibles para pasar el vehículo a Inventario, si
      admiten adjunto y si ese adjunto es obligatorio. Arrastra por el asa para cambiar el orden.
    </p>
  </div>

  <div class="cv-drop-zone divide-y divide-slate-100" data-cv-drop="checklist">
    <?php foreach ($checklist as $it): $itSis = (int)$it['es_sistema'] === 1; ?>
    <form class="cv-cfg-form flex flex-wrap items-center gap-2 px-2.5 py-2 <?= (int)$it['oculto'] === 1 ? 'opacity-60' : '' ?>"
          data-cv-drag="checklist" data-id="<?= (int)$it['id'] ?>"
          data-action="router.php?view=capt_config&action=checklist_save" onsubmit="return cvCfgSubmit(this, event)">
      <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
      <?= $grip() ?>
      <i data-lucide="file-text" class="w-4 h-4 text-slate-400 shrink-0"></i>
      <input type="text" name="nombre" value="<?= s((string)$it['nombre']) ?>" maxlength="190"
             class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1" style="min-width:200px">
      <code class="text-[10.5px] text-slate-400"><?= s((string)$it['clave']) ?></code>
      <?= $toggle('obligatorio_inventario', (int)$it['obligatorio_inventario'] === 1, 'Exigido para Inventario',
                  'Sin él no se puede volcar el vehículo a Inventario') ?>
      <?= $toggle('acepta_adjunto', (int)$it['acepta_adjunto'] === 1, 'Admite adjunto') ?>
      <?= $toggle('adjunto_obligatorio', (int)$it['adjunto_obligatorio'] === 1, 'Adjunto obligatorio',
                  'No basta con marcarlo: hay que subir el fichero') ?>
      <?= $toggle('oculto', (int)$it['oculto'] === 1, 'Oculto') ?>
      <?php if ($itSis): ?>
        <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"
              title="Documento de sistema: solo se puede ocultar">
          <i data-lucide="lock" class="w-2.5 h-2.5"></i>Sistema</span>
      <?php endif; ?>
      <span class="ml-auto flex items-center gap-1">
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
          <i data-lucide="save" class="w-3 h-3"></i>Guardar</button>
        <?php if (!$itSis): ?>
        <button type="button" onclick="cvCfgChecklistBorrar(<?= (int)$it['id'] ?>, <?= s(json_encode((string)$it['nombre'])) ?>)"
                title="Eliminar el documento"
                class="<?= s(ui_button_classes('danger', 'sm', true)) ?> inline-flex">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
        <?php endif; ?>
      </span>
    </form>
    <?php endforeach; ?>
  </div>

  <form class="cv-cfg-form flex flex-wrap items-end gap-2 px-4 py-3 border-t border-slate-200 bg-slate-50/60"
        data-action="router.php?view=capt_config&action=checklist_save" onsubmit="return cvCfgSubmit(this, event)">
    <div><?= cv_label('Nuevo documento', true) ?>
      <input type="text" name="nombre" placeholder="p. ej. Justificante de transferencia" maxlength="190" required
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" style="width:300px"></div>
    <div class="pb-1.5 flex flex-wrap items-center gap-3">
      <?= $toggle('obligatorio_inventario', false, 'Exigido para Inventario') ?>
      <?= $toggle('acepta_adjunto', true, 'Admite adjunto') ?>
      <?= $toggle('adjunto_obligatorio', false, 'Adjunto obligatorio') ?>
    </div>
    <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
      <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir documento</button>
  </form>
</div>

<?php elseif ($tab === 'ajustes'): ?>
<!-- ═══════════════════ 4 · AJUSTES GENERALES ═══════════════════ -->
<form class="cv-cfg-form grid grid-cols-1 xl:grid-cols-2 gap-4 items-start" id="cv-cfg-guide-ajustes"
      data-action="router.php?view=capt_config&action=config_save" onsubmit="return cvCfgSubmit(this, event)">

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
      <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="archive" class="w-4 h-4 text-indigo-500"></i>Archivado automático por inactividad</h3>
      <p class="text-[11.5px] text-secondary mt-0.5">Cuenta como actividad cualquier contacto, cambio de estado, edición, adjunto o nota.</p>
    </div>
    <div class="p-4 space-y-3">
      <label class="flex items-center gap-2 cursor-pointer select-none">
        <input type="checkbox" name="cv_archivo_activo" value="1" <?= $aj['archivo_activo'] === 1 ? 'checked' : '' ?>
               class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>">
        <span class="text-[12.5px] font-semibold text-primary">Archivar solas las captaciones abandonadas</span>
      </label>
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
        <div><?= cv_label('Días de inactividad') ?>
          <input type="number" name="cv_archivo_dias" value="<?= (int)$aj['archivo_dias'] ?>" min="1" max="3650"
                 class="<?= s(ui_field_classes('text')) ?>"></div>
        <div><?= cv_label('Días de preaviso') ?>
          <input type="number" name="cv_archivo_preaviso_dias" value="<?= (int)$aj['preaviso'] ?>" min="0" max="90"
                 class="<?= s(ui_field_classes('text')) ?>"></div>
        <div><?= cv_label('Máx. «Mantener activa»') ?>
          <input type="number" name="cv_mantener_activa_max" value="<?= (int)$aj['mantener_max'] ?>" min="0" max="20"
                 class="<?= s(ui_field_classes('text')) ?>"></div>
      </div>
      <div>
        <p class="text-[11.5px] font-semibold text-slate-600 mb-1.5">Días distintos por estado <span class="font-normal text-slate-400">(0 o vacío = usa el global)</span></p>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
          <?php foreach (cv_opciones('estado', true) as $ek => $eo):
            if (in_array((string)$ek, ['archivada', 'liberada', 'comprada', 'rechazada'], true)) continue; ?>
            <label class="flex items-center gap-1.5">
              <span class="text-[11px] text-secondary flex-1 truncate" title="<?= s((string)$eo['etiqueta']) ?>"><?= s((string)$eo['etiqueta']) ?></span>
              <input type="number" name="dias_estado[<?= s((string)$ek) ?>]" min="0" max="3650"
                     value="<?= isset($diasEstado[(string)$ek]) ? (int)$diasEstado[(string)$ek] : '' ?>"
                     class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> text-center" style="width:62px">
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="space-y-4">
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden" id="cv-cfg-guide-inventario">
      <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
        <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="truck" class="w-4 h-4 text-indigo-500"></i>Paso a Inventario</h3>
        <p class="text-[11.5px] text-secondary mt-0.5">Qué se comprueba antes de volcar el vehículo al módulo de Inventario.</p>
      </div>
      <div class="p-4">
        <label class="flex items-start gap-2 cursor-pointer select-none">
        <input type="checkbox" name="cv_inventario_exigir_docs" value="1" <?= $aj['exigir_docs'] === 1 ? 'checked' : '' ?>
               class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?> mt-0.5">
          <span>
            <span class="text-[12.5px] font-semibold text-primary block">Exigir la documentación obligatoria antes de pasar un vehículo a Inventario</span>
            <span class="text-[11px] text-slate-500 block mt-1">
              Con la casilla marcada no se puede volcar el vehículo si falta algún documento marcado como
              «Exigido para Inventario» en el checklist de documentación.
              Si la desmarcas, el volcado solo comprobará los datos imprescindibles del vehículo
              (matrícula, marca, modelo, año, kilómetros y precio acordado): la ficha pasa a Inventario
              aunque la documentación esté a medias y podrás completarla después.
            </span>
          </span>
        </label>
      </div>
    </div>

    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
        <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="copy-check" class="w-4 h-4 text-indigo-500"></i>Duplicados y traspasos</h3>
      </div>
      <div class="p-4 grid grid-cols-2 gap-3">
        <div><?= cv_label('Bloquea a partir de (%)') ?>
          <input type="number" name="cv_dup_bloqueo_pct" value="<?= (int)$aj['dup_bloqueo'] ?>" min="1" max="100"
                 class="<?= s(ui_field_classes('text')) ?>">
          <p class="text-[10.5px] text-slate-500 mt-1">Por encima de este parecido no se puede guardar la captación.</p></div>
        <div><?= cv_label('Avisa a partir de (%)') ?>
          <input type="number" name="cv_dup_aviso_pct" value="<?= (int)$aj['dup_aviso'] ?>" min="1" max="100"
                 class="<?= s(ui_field_classes('text')) ?>">
          <p class="text-[10.5px] text-slate-500 mt-1">El comercial tendrá que confirmar que no es el mismo propietario.</p></div>
        <div class="col-span-2">
          <label class="flex items-center gap-2 cursor-pointer select-none">
            <input type="checkbox" name="cv_reactivar_sin_aprobacion" value="1" <?= $aj['reactivar_libre'] === 1 ? 'checked' : '' ?>
                   class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>">
            <span class="text-[12.5px] text-primary">Un comercial puede reactivar una captación archivada de otro sin aprobación</span>
          </label>
        </div>
      </div>
    </div>

    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
        <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-500"></i>Seguimiento y compromisos</h3>
      </div>
      <div class="p-4 grid grid-cols-3 gap-3">
        <div><?= cv_label('Días sin contacto → tarea') ?>
          <input type="number" name="cv_dias_sin_contacto_tarea" value="<?= (int)$aj['sin_contacto'] ?>" min="0" max="365"
                 class="<?= s(ui_field_classes('text')) ?>"></div>
        <div><?= cv_label('1.er aviso compromiso') ?>
          <input type="number" name="cv_compromiso_aviso_dias" value="<?= (int)$aj['compromiso1'] ?>" min="0" max="365"
                 class="<?= s(ui_field_classes('text')) ?>"></div>
        <div><?= cv_label('2.º aviso compromiso') ?>
          <input type="number" name="cv_compromiso_aviso_dias2" value="<?= (int)$aj['compromiso2'] ?>" min="0" max="365"
                 class="<?= s(ui_field_classes('text')) ?>"></div>
      </div>
    </div>

    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
        <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="bell" class="w-4 h-4 text-indigo-500"></i>Notificaciones</h3>
        <p class="text-[11.5px] text-secondary mt-0.5">Cada aviso se puede desactivar por separado.</p>
      </div>
      <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-2">
        <?php foreach ([
          'cv_notif_duplicado'    => ['notif_duplicado', 'Intento de duplicado bloqueado'],
          'cv_notif_archivo'      => ['notif_archivo', 'Preaviso y archivado por inactividad'],
          'cv_notif_traspaso'     => ['notif_traspaso', 'Solicitudes y cambios de traspaso'],
          'cv_notif_reactivacion' => ['notif_reactivacion', 'Reactivación de una captación archivada'],
          'cv_notif_compromiso'   => ['notif_compromiso', 'Vencimiento del compromiso de depósito'],
        ] as $key => $meta): ?>
          <label class="flex items-center gap-2 cursor-pointer select-none">
            <input type="checkbox" name="<?= s($key) ?>" value="1" <?= $aj[$meta[0]] === 1 ? 'checked' : '' ?>
                   class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>">
            <span class="text-[12.5px] text-primary"><?= s($meta[1]) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="cv-cfg-actions flex justify-end px-4 py-3 border-t border-slate-200 bg-slate-50/60">
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
          <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar ajustes</button>
      </div>
    </div>
  </div>
</form>

<?php elseif ($tab === 'perfiles'): ?>
<!-- ═══════════════════ 5 · PERFILES DE CONFIGURACIÓN ═══════════════════ -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start" id="cv-cfg-guide-perfiles">
  <div class="xl:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
      <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="save-all" class="w-4 h-4 text-indigo-500"></i>Perfiles guardados</h3>
      <p class="text-[11.5px] text-secondary mt-0.5">
        Al aplicar un perfil se actualiza lo que ya existe y se añade lo que falta; no se borra nada que no venga en él, y
        los campos protegidos solo cambian de nombre.
      </p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-[12.5px]">
        <thead class="bg-slate-900">
          <tr><?= cv_th_plain('Perfil') ?><?= cv_th_plain('Guardado') ?><?= cv_th_plain('Por') ?><?= cv_th_plain('', 'right') ?></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$perfiles): ?>
            <?= cv_empty(4, 'Todavía no has guardado ningún perfil de configuración.', 'save-all') ?>
          <?php endif; ?>
          <?php foreach ($perfiles as $pf): ?>
          <tr class="hover:bg-slate-50/60">
            <td class="px-3 py-2">
              <p class="text-[12.5px] font-semibold text-primary"><?= s((string)$pf['nombre']) ?></p>
              <?php if ((string)($pf['descripcion'] ?? '') !== ''): ?>
                <p class="text-[11px] text-secondary leading-snug"><?= s((string)$pf['descripcion']) ?></p>
              <?php endif; ?>
              <p class="text-[10.5px] text-slate-400"><?= number_format((int)($pf['bytes'] ?? 0) / 1024, 1, ',', '.') ?> KB</p>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(cv_datetime_es((string)$pf['created_at'])) ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s((string)($pf['usuario'] ?? '—')) ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-1">
                <button type="button" onclick="cvCfgPerfilAplicar(<?= (int)$pf['id'] ?>, <?= s(json_encode((string)$pf['nombre'])) ?>)"
                        class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
                  <i data-lucide="check" class="w-3 h-3"></i>Aplicar</button>
                <a href="router.php?view=capt_config&action=perfil_export&id=<?= (int)$pf['id'] ?>"
                   target="_blank" rel="noopener" hx-boost="false" title="Descargar el perfil en JSON"
                   class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> inline-flex" aria-label="Descargar perfil">
                  <i data-lucide="download" class="w-3.5 h-3.5"></i></a>
                <button type="button" onclick="cvCfgPerfilBorrar(<?= (int)$pf['id'] ?>, <?= s(json_encode((string)$pf['nombre'])) ?>)"
                        title="Eliminar el perfil"
                        class="<?= s(ui_button_classes('danger', 'sm', true)) ?> inline-flex" aria-label="Eliminar perfil">
                  <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="space-y-4">
    <form class="cv-cfg-form bg-surface rounded-xl border border-slate-200 p-4"
          data-action="router.php?view=capt_config&action=perfil_save" onsubmit="return cvCfgSubmit(this, event)">
      <p class="text-[12.5px] font-bold text-primary mb-2 flex items-center gap-1.5">
        <i data-lucide="bookmark-plus" class="w-3.5 h-3.5 text-indigo-500"></i>Guardar la configuración actual</p>
      <div class="space-y-2">
        <input type="text" name="nombre" placeholder="Nombre del perfil (p. ej. Concesionario Sevilla)" maxlength="150" required
               class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        <input type="text" name="descripcion" placeholder="Descripción (opcional)" maxlength="240"
               class="<?= s(ui_field_classes('text', 'sm')) ?>">
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
          <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar perfil</button>
      </div>
      <p class="text-[10.5px] text-slate-500 mt-2">Incluye pestañas, bloques, campos, desplegables, checklist y ajustes.</p>
    </form>

    <form class="bg-surface rounded-xl border border-slate-200 p-4" id="cv-cfg-import-form"
          onsubmit="return cvCfgPerfilImportar(this, event)">
      <p class="text-[12.5px] font-bold text-primary mb-2 flex items-center gap-1.5">
        <i data-lucide="upload" class="w-3.5 h-3.5 text-indigo-500"></i>Importar un perfil</p>
      <div class="space-y-2">
        <input type="text" name="nombre" placeholder="Nombre con el que guardarlo (opcional)" maxlength="150"
               class="<?= s(ui_field_classes('text', 'sm')) ?>">
        <input type="file" name="archivo" accept=".json,application/json"
               class="<?= s(ui_field_classes('file', 'sm')) ?>">
        <textarea name="json" rows="3" placeholder="…o pega aquí el contenido del JSON"
                  class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea>
        <label class="flex items-center gap-2 cursor-pointer select-none">
          <input type="checkbox" name="solo_guardar" value="1" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>">
          <span class="text-[11.5px] text-slate-600">Solo guardarlo, sin aplicarlo todavía</span>
        </label>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
          <i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar</button>
      </div>
      <p class="text-[10.5px] text-slate-500 mt-2">Se comprueba la estructura del fichero antes de tocar nada.</p>
    </form>

    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12.5px] font-bold text-primary mb-2 flex items-center gap-1.5">
        <i data-lucide="download" class="w-3.5 h-3.5 text-indigo-500"></i>Exportar la configuración actual</p>
      <a href="router.php?view=capt_config&action=perfil_export" target="_blank" rel="noopener" hx-boost="false"
         class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex">
        <i data-lucide="file-json" class="w-3.5 h-3.5"></i>Descargar JSON</a>
      <p class="text-[10.5px] text-slate-500 mt-2">Sin guardarla antes como perfil.</p>
    </div>
  </div>
</div>

<?php else: ?>
<!-- ═══════════════════ 6 · DUPLICADOS DETECTADOS ═══════════════════ -->
<div id="cv-cfg-guide-duplicados">
  <div hx-post="router.php?view=capt_config&action=dup_panel" hx-trigger="load" hx-swap="outerHTML"
       class="bg-surface rounded-xl border border-slate-200 px-4 py-10 text-center">
    <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> w-10 h-10 mx-auto mb-2 flex justify-center">
      <i data-lucide="loader" class="w-5 h-5 text-slate-500"></i></span>
    <p class="text-[12.5px] text-secondary">Revisando las captaciones vivas con el motor de duplicados…</p>
  </div>
</div>
<?php endif; ?>

<!-- ═══════════════════ HISTORIAL DE CONFIGURACIÓN ═══════════════════ -->
<div class="mt-4 bg-surface rounded-xl border border-slate-200 overflow-hidden" id="cv-cfg-guide-historial">
  <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
    <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="history" class="w-4 h-4 text-indigo-500"></i>Historial de cambios de configuración</h3>
    <p class="text-[11.5px] text-secondary mt-0.5">Qué se cambió, quién y cuándo. Últimos <?= count($logs) ?> movimientos.</p>
  </div>
  <div class="overflow-x-auto" style="max-height:340px">
    <table class="w-full text-[12.5px]">
      <thead class="bg-slate-900">
        <tr><?= cv_th_plain('Fecha') ?><?= cv_th_plain('Ámbito') ?><?= cv_th_plain('Objeto') ?><?= cv_th_plain('Acción') ?><?= cv_th_plain('Detalle') ?><?= cv_th_plain('Usuario') ?></tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (!$logs): ?>
          <?= cv_empty(6, 'Todavía no se ha registrado ningún cambio de configuración.', 'history') ?>
        <?php endif; ?>
        <?php foreach ($logs as $l): ?>
        <tr class="hover:bg-slate-50/60">
          <td class="px-3 py-1.5 text-secondary whitespace-nowrap"><?= s(cv_datetime_es((string)$l['created_at'])) ?></td>
          <td class="px-3 py-1.5"><span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"><?= s((string)$l['ambito']) ?></span></td>
          <td class="px-3 py-1.5 text-primary"><?= s((string)$l['objeto']) ?></td>
          <td class="px-3 py-1.5 text-primary"><?= s((string)$l['accion']) ?></td>
          <td class="px-3 py-1.5 text-secondary"><?= s((string)$l['detalle']) ?></td>
          <td class="px-3 py-1.5 text-secondary whitespace-nowrap"><?= s((string)$l['usuario']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

</div><!-- /cv-cfg-root -->

<script data-fragment-script="cv-config-colormap">
window.cvColorMap = <?= json_encode($colorMap, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script data-fragment-script="cv-guide-steps-config">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.config = [
  { sel: null, title: 'Configuración de captación', text: 'Desde aquí se define cómo es la ficha de captación para todo el concesionario: qué campos tiene, cómo se agrupan, qué opciones traen los desplegables, qué documentos se exigen y cuándo se archivan solas las captaciones abandonadas. Solo la ven los administradores.' },
  { sel: '#cv-cfg-guide-arbol', title: 'Campos y bloques', text: 'El árbol reproduce la ficha: pestañas, dentro bloques y dentro campos. Arrastra un campo por su asa para reordenarlo o soltarlo en otro bloque, y un bloque para cambiarlo de pestaña. El lápiz abre el editor del campo (nombre, tipo, obligatorio, ayuda, validaciones, columna de tabla, filtrable, exportable). Los cinco campos protegidos solo se pueden renombrar.' },
  { sel: '#cv-cfg-guide-preview', title: 'Vista previa en vivo', text: 'Muestra cómo queda el formulario del bloque seleccionado con la configuración actual. Se refresca sola cada vez que guardas un cambio.' },
  { sel: '#cv-cfg-guide-checklist', title: 'Checklist de documentación', text: 'En la pestaña «Checklist». La lista de documentos que se piden en cada captación. La casilla «Exigido para Inventario» marca los que hacen falta para poder volcar el vehículo al módulo de Inventario; se marca y se desmarca y se guarda con el botón Guardar de esa misma fila.' },
  { sel: '#cv-cfg-guide-inventario', title: 'Paso a Inventario', text: 'En la pestaña «Ajustes». Si desactivas «Exigir la documentación obligatoria antes de pasar un vehículo a Inventario», el volcado solo comprobará los datos imprescindibles del vehículo (matrícula, marca, modelo, año, kilómetros y precio acordado) y la ficha podrá pasar a Inventario con la documentación a medias.' },
  { sel: '#cv-cfg-guide-historial', title: 'Historial', text: 'Cada cambio de configuración queda registrado con qué se cambió, quién lo hizo y cuándo. Es solo lectura.' },
  { sel: '#cv-cfg-btn-restaurar', title: 'Restaurar por defecto', text: 'Devuelve campos, bloques, pestañas, desplegables, checklist y ajustes a como venían de fábrica. Pide confirmación y no toca las captaciones ni su historial.' }
];
</script>
<?= cv_guide_engine_js() ?>
<?= cv_shared_js() ?>
<script data-fragment-script="cv-config">
var CV_CFG_BUTTON_SECONDARY = <?= json_encode(ui_button_classes('secondary', 'sm') . ' inline-flex') ?>;
var CV_CFG_BUTTON_DANGER = <?= json_encode(ui_button_classes('danger', 'sm') . ' inline-flex') ?>;
(function () {
  if (window.__cvConfigInit) return;
  window.__cvConfigInit = true;

  var URL_BASE = 'router.php?view=capt_config';

  function raiz() { return document.getElementById('cv-cfg-root'); }

  // ── Recargas ──────────────────────────────────────────────────────────────
  window.cvCfgReload = function () {
    var r = raiz();
    var url = (r && r.getAttribute('data-url')) || URL_BASE;
    if (!window.htmx) { window.location.href = url; return; }
    if (window.__cvCfgReloading) return;
    window.__cvCfgReloading = true;
    setTimeout(function () {
      window.__cvCfgReloading = false;
      htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
    }, 60);
  };
  window.cvCfgDescartar = function () {
    cvConfirm('Se perderán los cambios que hayas escrito y no hayas guardado. ¿Recargamos la configuración tal y como está guardada?',
      function () { cvCfgReload(); }, { danger: false, okLabel: 'Sí, descartar', title: 'Descartar cambios' });
  };
  window.cvCfgPreview = function () {
    var el = document.getElementById('cv-cfg-preview');
    if (!el || !window.htmx) return;
    htmx.ajax('GET', el.getAttribute('data-url'), { target: '#cv-cfg-preview', swap: 'outerHTML' });
  };
  window.cvCfgPreviewBloque = function (clave) {
    if (!clave || !window.htmx) return;
    htmx.ajax('GET', URL_BASE + '&tab=campos&bloque=' + encodeURIComponent(clave), { target: '#main-content', swap: 'innerHTML' });
  };
  window.cvCfgToggle = function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.hidden = !el.hidden;
    if (!el.hidden && window.cvIcons) window.cvIcons();
  };

  // ── Envío de un formulario de configuración ───────────────────────────────
  window.cvCfgSubmit = function (form, ev) {
    if (ev) ev.preventDefault();
    var url = form.getAttribute('data-action');
    if (!url) return false;
    cvPost(url, new FormData(form), function (j) {
      if (!j) return;
      if (j.ok) {
        form.removeAttribute('data-dirty');
        cvCfgReload();
      }
    });
    return false;
  };

  // Marca de "hay cambios sin guardar" para el botón Guardar cambios.
  document.addEventListener('input', function (e) {
    var f = e.target && e.target.closest ? e.target.closest('.cv-cfg-form') : null;
    if (f) f.setAttribute('data-dirty', '1');
  });
  document.addEventListener('change', function (e) {
    var f = e.target && e.target.closest ? e.target.closest('.cv-cfg-form') : null;
    if (f) f.setAttribute('data-dirty', '1');
  });

  window.cvCfgGuardarTodo = function () {
    var forms = document.querySelectorAll('.cv-cfg-form[data-dirty="1"]');
    if (!forms.length) { cvToast('No hay cambios pendientes de guardar.', 'info'); return; }
    var pendientes = forms.length, errores = 0;
    forms.forEach(function (form) {
      var url = form.getAttribute('data-action');
      if (!url) { pendientes--; return; }
      cvPost(url, new FormData(form), function (j) {
        if (!j || !j.ok) errores++;
        form.removeAttribute('data-dirty');
        if (--pendientes <= 0) {
          if (!errores) cvToast('Todos los cambios pendientes se han guardado.', 'success');
          cvCfgReload();
        }
      });
    });
  };

  // ── Mostrar/ocultar campos del editor según el tipo elegido ───────────────
  window.cvCfgTipoCambio = function (sel) {
    var form = sel.closest('form');
    if (!form) return;
    var tipo = sel.value;
    form.querySelectorAll('[data-cv-if]').forEach(function (box) {
      var tipos = (box.getAttribute('data-cv-if') || '').split(',');
      box.hidden = tipos.indexOf(tipo) === -1;
    });
  };

  // ── Chip de color de las opciones (preview en vivo) ───────────────────────
  window.cvCfgChipTexto = function (input) {
    var form = input.closest('form');
    var t = form && form.querySelector('[data-cv-chip-text]');
    if (t) t.textContent = input.value || '—';
  };
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-cv-color-pick]') : null;
    if (!btn) return;
    e.preventDefault();
    var token = btn.getAttribute('data-cv-color-pick');
    var panel = btn.closest('[data-cv-pop-panel]');
    // El panel se porta a <body> al abrirse: su formulario es el del botón que lo abrió.
    var form = panel && panel.__cvForm ? panel.__cvForm : null;
    if (!form) {
      var caja = btn.closest('.cv-pop');
      form = caja ? caja.closest('form') : null;
    }
    if (!form) return;
    var hidden = form.querySelector('[data-cv-color]');
    if (hidden) hidden.value = token;
    var map = (window.cvColorMap || {})[token] || {};
    var chip = form.querySelector('[data-cv-chip]');
    if (chip && map.badge) {
      chip.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap ' + map.badge;
      chip.setAttribute('data-cv-chip', '');
    }
    var dot = form.querySelector('[data-cv-dot]');
    if (dot && map.dot) dot.className = 'w-4 h-4 rounded-full ' + map.dot;
    panel && panel.querySelectorAll('[data-cv-color-pick]').forEach(function (b) {
      b.classList.toggle('border-slate-900', b === btn);
      b.classList.toggle('border-transparent', b !== btn);
    });
    form.setAttribute('data-dirty', '1');
    if (window.cvPopClose) window.cvPopClose();
  });
  // El controlador cv-pop mueve el panel a <body>: guardamos su formulario antes.
  document.addEventListener('mousedown', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-cv-pop-btn]') : null;
    if (!btn) return;
    var caja = btn.closest('.cv-pop');
    var panel = caja && caja.querySelector('[data-cv-pop-panel]');
    if (panel) panel.__cvForm = btn.closest('form');
  }, true);

  // ── Arrastrar y soltar (campos, bloques, opciones y checklist) ────────────
  var arrastrado = null;

  document.addEventListener('mousedown', function (e) {
    var grip = e.target && e.target.closest ? e.target.closest('[data-cv-grip]') : null;
    if (!grip) return;
    var fila = grip.closest('[data-cv-drag]');
    if (fila) fila.setAttribute('draggable', 'true');
  }, true);
  document.addEventListener('mouseup', function () {
    document.querySelectorAll('[data-cv-drag][draggable="true"]').forEach(function (el) {
      if (el !== arrastrado) el.setAttribute('draggable', 'false');
    });
  });

  document.addEventListener('dragstart', function (e) {
    var fila = e.target && e.target.closest ? e.target.closest('[data-cv-drag]') : null;
    if (!fila || fila.getAttribute('draggable') !== 'true') return;
    arrastrado = fila;
    fila.classList.add('cv-dragging');
    try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', fila.getAttribute('data-clave') || fila.getAttribute('data-id') || ''); } catch (err) {}
  });

  document.addEventListener('dragend', function () {
    if (arrastrado) { arrastrado.classList.remove('cv-dragging'); arrastrado.setAttribute('draggable', 'false'); }
    arrastrado = null;
    document.querySelectorAll('.cv-drop-on').forEach(function (z) { z.classList.remove('cv-drop-on'); });
  });

  function zonaCompatible(zona) {
    if (!arrastrado || !zona) return false;
    var tipo = arrastrado.getAttribute('data-cv-drag');
    var destino = zona.getAttribute('data-cv-drop');
    return (tipo === 'campo' && destino === 'campos')
        || (tipo === 'bloque' && destino === 'bloques')
        || (tipo === 'opcion' && destino === 'opciones')
        || (tipo === 'checklist' && destino === 'checklist');
  }

  function despuesDe(zona, y) {
    var hijos = Array.prototype.slice.call(zona.querySelectorAll(':scope > [data-cv-drag]'))
      .filter(function (el) { return el !== arrastrado; });
    var mejor = null, mejorDist = Number.NEGATIVE_INFINITY;
    hijos.forEach(function (el) {
      var caja = el.getBoundingClientRect();
      var d = y - caja.top - caja.height / 2;
      if (d < 0 && d > mejorDist) { mejorDist = d; mejor = el; }
    });
    return mejor;
  }

  document.addEventListener('dragover', function (e) {
    var zona = e.target && e.target.closest ? e.target.closest('[data-cv-drop]') : null;
    if (!zonaCompatible(zona)) return;
    e.preventDefault();
    zona.classList.add('cv-drop-on');
    var ref = despuesDe(zona, e.clientY);
    if (ref) zona.insertBefore(arrastrado, ref);
    else zona.appendChild(arrastrado);
  });
  document.addEventListener('dragleave', function (e) {
    var zona = e.target && e.target.closest ? e.target.closest('[data-cv-drop]') : null;
    if (zona && !zona.contains(e.relatedTarget)) zona.classList.remove('cv-drop-on');
  });

  document.addEventListener('drop', function (e) {
    var zona = e.target && e.target.closest ? e.target.closest('[data-cv-drop]') : null;
    if (!zonaCompatible(zona)) return;
    e.preventDefault();
    zona.classList.remove('cv-drop-on');
    var tipo = arrastrado.getAttribute('data-cv-drag');
    var filas = Array.prototype.slice.call(zona.querySelectorAll(':scope > [data-cv-drag]'));

    if (tipo === 'campo') {
      cvPost(URL_BASE + '&action=campo_orden', {
        bloque: zona.getAttribute('data-bloque'),
        claves: filas.map(function (f) { return f.getAttribute('data-clave'); })
      }, function (j) { if (j && j.ok) { cvCfgPreview(); } else { cvCfgReload(); } });
    } else if (tipo === 'bloque') {
      cvPost(URL_BASE + '&action=bloque_orden', {
        pestana: zona.getAttribute('data-pestana'),
        claves: filas.map(function (f) { return f.getAttribute('data-clave'); })
      }, function (j) { if (j && j.ok) { cvCfgPreview(); } else { cvCfgReload(); } });
    } else if (tipo === 'opcion') {
      cvPost(URL_BASE + '&action=opcion_orden', {
        lista: zona.getAttribute('data-lista'),
        ids: filas.map(function (f) { return f.getAttribute('data-id'); })
      }, function (j) { if (!j || !j.ok) cvCfgReload(); });
    } else if (tipo === 'checklist') {
      cvPost(URL_BASE + '&action=checklist_save', {
        ids: filas.map(function (f) { return f.getAttribute('data-id'); })
      }, function (j) { if (!j || !j.ok) cvCfgReload(); });
    }
  });

  // ── Campos: ocultar / borrar ──────────────────────────────────────────────
  window.cvCfgCampoOculto = function (id, oculto, protegido) {
    if (protegido) {
      cvToast('Este campo es necesario para el control de duplicados y no se puede eliminar. Puedes renombrarlo.', 'error');
      return;
    }
    // El estado se guarda con el propio formulario del campo para no perder el resto.
    var form = document.querySelector('form[data-action$="campo_save"] input[name="id"][value="' + id + '"]');
    form = form ? form.closest('form') : null;
    if (form) {
      var chk = form.querySelector('input[name="oculto"]');
      if (chk) { chk.checked = !!oculto; cvCfgSubmit(form, null); return; }
    }
    cvPost(URL_BASE + '&action=campo_save', { id: id, oculto: oculto ? 1 : 0 }, function (j) { if (j && j.ok) cvCfgReload(); });
  };

  window.cvCfgCampoBorrar = function (id, etiqueta, clave, protegido, sistema) {
    if (protegido) {
      cvToast('Este campo es necesario para el control de duplicados y no se puede eliminar. Puedes renombrarlo.', 'error');
      return;
    }
    if (sistema) {
      cvToast('Los campos de sistema no se pueden eliminar: se volverían a crear solos. Ocúltalos si no quieres que se vean.', 'error');
      return;
    }
    var nombre = String(etiqueta).replace(/</g, '&lt;');
    cvConfirm('Vas a eliminar el campo <strong>' + nombre + '</strong> de la ficha.',
      function () {
        cvPost(URL_BASE + '&action=campo_delete', { id: id }, function (j) {
          if (!j) return;
          if (j.ok) { cvCfgReload(); return; }
          if (!j.requiere_confirmacion) return;
          var uso = j.uso || 0;
          var exportar = 'router.php?view=capt_config&action=config_export_datos&clave=' + encodeURIComponent(clave) + '&format=xls';
          var msg = uso > 0
            ? '<strong>' + uso + ' captación(es)</strong> tienen relleno el campo <strong>' + nombre + '</strong>. '
              + 'Si sigues, se borrarán esos datos y no se pueden recuperar.<br><br>'
              + '<a href="' + exportar + '" target="_blank" rel="noopener" style="color:#4f46e5;font-weight:600;text-decoration:underline">'
              + '⬇ Exportar esos datos a Excel primero</a><br><br>¿Eliminamos el campo de todas formas?'
            : 'Ninguna captación tiene datos en <strong>' + nombre + '</strong>. ¿Lo eliminamos definitivamente?';
          cvConfirm(msg, function () {
            cvPost(URL_BASE + '&action=campo_delete', { id: id, confirmar: 1 }, function (k) { if (k && k.ok) cvCfgReload(); });
          }, { okLabel: 'Sí, eliminar el campo', title: 'Confirmación definitiva' });
        });
      }, { okLabel: 'Continuar', title: '¿Eliminar el campo?' });
  };

  // ── Bloques y pestañas ────────────────────────────────────────────────────
  function pedirDestino(titulo, opciones, cb) {
    var ov = document.createElement('div');
    ov.className = 'fixed inset-0 flex items-center justify-center p-4';
    ov.style.cssText = 'position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:16px';
    var opts = opciones.map(function (o) { return '<option value="' + o.v + '">' + o.t + '</option>'; }).join('');
    ov.innerHTML = '<div style="background:#fff;border-radius:12px;max-width:420px;width:100%;padding:20px;box-shadow:0 20px 40px rgba(15,23,42,.28)">'
      + '<p style="font-size:13.5px;font-weight:700;color:#0f172a;margin:0 0 6px">' + titulo + '</p>'
      + '<select data-core-select data-destino class="<?= s(ui_field_classes('select', 'sm')) ?>">' + opts + '</select>'
      + '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">'
      + '<button type="button" data-cancel class="' + CV_CFG_BUTTON_SECONDARY + '">Cancelar</button>'
      + '<button type="button" data-ok class="' + CV_CFG_BUTTON_DANGER + '">Mover y eliminar</button>'
      + '</div></div>';
    document.body.appendChild(ov);
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(ov);
    ov.querySelector('[data-cancel]').onclick = function () { ov.remove(); };
    ov.querySelector('[data-ok]').onclick = function () {
      var v = ov.querySelector('[data-destino]').value;
      ov.remove();
      cb(v);
    };
  }

  window.cvCfgBloqueBorrar = function (id, nombre) {
    var n = String(nombre).replace(/</g, '&lt;');
    cvConfirm('Vas a eliminar el bloque <strong>' + n + '</strong>. Si tiene campos, se te pedirá a qué bloque moverlos.',
      function () {
        cvPost(URL_BASE + '&action=bloque_delete', { id: id }, function (j) {
          if (!j) return;
          if (j.ok) { cvCfgReload(); return; }
          if (!j.requiere_destino) return;
          var opts = [];
          document.querySelectorAll('[data-cv-drop="campos"]').forEach(function (z) {
            var clave = z.getAttribute('data-bloque');
            var cont = z.closest('[data-cv-drag="bloque"]');
            if (!cont || cont.getAttribute('data-clave') === null) return;
            if (cont.querySelector('input[name="id"][value="' + id + '"]')) return;
            opts.push({ v: clave, t: clave });
          });
          if (!opts.length) { cvToast('No hay otro bloque al que mover los campos.', 'error'); return; }
          pedirDestino('El bloque tiene ' + (j.campos || 0) + ' campo(s). ¿A qué bloque los movemos?', opts, function (destino) {
            cvPost(URL_BASE + '&action=bloque_delete', { id: id, destino: destino }, function (k) { if (k && k.ok) cvCfgReload(); });
          });
        });
      }, { okLabel: 'Continuar', title: '¿Eliminar el bloque?' });
  };

  window.cvCfgPestanaBorrar = function (id, nombre) {
    var n = String(nombre).replace(/</g, '&lt;');
    cvConfirm('Vas a eliminar la pestaña <strong>' + n + '</strong>. Si tiene bloques, se te pedirá a qué pestaña moverlos.',
      function () {
        cvPost(URL_BASE + '&action=pestana_delete', { id: id }, function (j) {
          if (!j) return;
          if (j.ok) { cvCfgReload(); return; }
          if (!j.requiere_destino) return;
          var opts = [];
          document.querySelectorAll('[data-cv-drop="bloques"]').forEach(function (z) {
            var clave = z.getAttribute('data-pestana');
            var form = z.parentNode.querySelector('input[name="id"]');
            if (form && form.value === String(id)) return;
            opts.push({ v: clave, t: clave });
          });
          if (!opts.length) { cvToast('No hay otra pestaña a la que mover los bloques.', 'error'); return; }
          pedirDestino('La pestaña tiene ' + (j.bloques || 0) + ' bloque(s). ¿A qué pestaña los movemos?', opts, function (destino) {
            cvPost(URL_BASE + '&action=pestana_delete', { id: id, destino: destino }, function (k) { if (k && k.ok) cvCfgReload(); });
          });
        });
      }, { okLabel: 'Continuar', title: '¿Eliminar la pestaña?' });
  };

  // ── Opciones y checklist ──────────────────────────────────────────────────
  window.cvCfgOpcionBorrar = function (id, etiqueta) {
    var n = String(etiqueta).replace(/</g, '&lt;');
    cvConfirm('Vas a eliminar la opción <strong>' + n + '</strong> del desplegable.',
      function () {
        cvPost(URL_BASE + '&action=opcion_delete', { id: id }, function (j) {
          if (!j) return;
          if (j.ok) { cvCfgReload(); return; }
          if (!j.requiere_confirmacion) return;
          cvConfirm('Hay <strong>' + (j.uso || 0) + ' registro(s)</strong> con esa opción. Conservarán la clave, pero se quedarán sin nombre ni color. ¿Seguimos?',
            function () {
              cvPost(URL_BASE + '&action=opcion_delete', { id: id, confirmar: 1 }, function (k) { if (k && k.ok) cvCfgReload(); });
            }, { okLabel: 'Sí, eliminar', title: 'Confirmación definitiva' });
        });
      }, { okLabel: 'Continuar', title: '¿Eliminar la opción?' });
  };

  window.cvCfgChecklistBorrar = function (id, nombre) {
    var n = String(nombre).replace(/</g, '&lt;');
    cvConfirm('Vas a eliminar <strong>' + n + '</strong> del checklist de documentación.',
      function () {
        cvPost(URL_BASE + '&action=checklist_delete', { id: id }, function (j) {
          if (!j) return;
          if (j.ok) { cvCfgReload(); return; }
          if (!j.requiere_confirmacion) return;
          cvConfirm('Hay <strong>' + (j.uso || 0) + ' captación(es)</strong> con ese documento registrado. Los adjuntos ya subidos se conservan. ¿Lo quitamos del checklist?',
            function () {
              cvPost(URL_BASE + '&action=checklist_delete', { id: id, confirmar: 1 }, function (k) { if (k && k.ok) cvCfgReload(); });
            }, { okLabel: 'Sí, eliminar', title: 'Confirmación definitiva' });
        });
      }, { okLabel: 'Continuar', title: '¿Eliminar el documento?' });
  };

  // ── Perfiles ──────────────────────────────────────────────────────────────
  window.cvCfgPerfilAplicar = function (id, nombre) {
    var n = String(nombre).replace(/</g, '&lt;');
    cvConfirm('Se aplicará el perfil <strong>' + n + '</strong> sobre la configuración actual: se actualiza lo que ya existe y se añade lo que falta. No se borra nada.',
      function () {
        cvPost(URL_BASE + '&action=perfil_aplicar', { id: id }, function (j) { if (j && j.ok) cvCfgReload(); });
      }, { danger: false, okLabel: 'Sí, aplicar', title: '¿Aplicar el perfil?' });
  };
  window.cvCfgPerfilBorrar = function (id, nombre) {
    var n = String(nombre).replace(/</g, '&lt;');
    cvConfirm('Vas a eliminar el perfil <strong>' + n + '</strong>. La configuración activa no cambia.',
      function () {
        cvPost(URL_BASE + '&action=perfil_delete', { id: id }, function (j) { if (j && j.ok) cvCfgReload(); });
      }, { okLabel: 'Sí, eliminar', title: '¿Eliminar el perfil?' });
  };
  window.cvCfgPerfilImportar = function (form, ev) {
    if (ev) ev.preventDefault();
    cvPost(URL_BASE + '&action=perfil_import', new FormData(form), function (j) { if (j && j.ok) cvCfgReload(); });
    return false;
  };

  // ── Restaurar configuración por defecto ───────────────────────────────────
  window.cvCfgRestaurar = function () {
    cvConfirm('Vas a <strong>borrar toda la configuración personalizada</strong> (campos, bloques, pestañas, desplegables, checklist y ajustes) y volver a los valores de fábrica.<br><br>Las captaciones, sus fotos, documentos e historial NO se tocan.',
      function () {
        cvPost(URL_BASE + '&action=config_restaurar', {}, function (j) {
          if (!j) return;
          if (j.ok) { cvCfgReload(); return; }
          if (!j.requiere_confirmacion) return;
          cvConfirm('Última confirmación: esto no se puede deshacer. ¿Restauramos la configuración de fábrica?',
            function () {
              cvPost(URL_BASE + '&action=config_restaurar', { confirmar: 1 }, function (k) { if (k && k.ok) cvCfgReload(); });
            }, { okLabel: 'Sí, restaurar', title: 'Restaurar configuración' });
        });
      }, { okLabel: 'Continuar', title: 'Restaurar por defecto' });
  };
})();
</script>
<script data-fragment-script="cv-config-scroll">
(function () {
  var sel = <?= json_encode('cv-bloque-' . $bloqueSel) ?>;
  var el = document.getElementById(sel);
  if (el && el.scrollIntoView) setTimeout(function () { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 120);
  if (window.cvIcons) window.cvIcons();
})();
</script>
