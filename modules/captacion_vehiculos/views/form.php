<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Formulario de alta y edición (capt_form, ?id=N).
 *
 * Todo lo que se pinta sale del motor de campos: `cv_bloques_visibles()` da las
 * secciones colapsables en el orden configurado y `cv_bloque_form()` los campos
 * de cada una (con su tabindex encadenado, sus condicionales y sus opciones de
 * `cv_opciones`). Aquí NO hay ni una lista de opciones ni un input escrito a
 * mano: si el administrador renombra, oculta o reordena algo en capt_config,
 * este formulario cambia solo.
 *
 * En el ALTA (sin ?id) hay un PASO PREVIO OBLIGATORIO (1.5.2): lo primero y lo
 * único que se ve son el nombre del propietario y su teléfono principal con un
 * botón Comprobar. Hasta que no se comprueba contra `dup_check`, el resto del
 * formulario ni siquiera se muestra (el servidor lo manda con `hidden`, sin
 * parpadeo y sin depender de que Alpine haya arrancado). Si está libre se abre
 * el formulario con esos dos datos ya puestos; si ya está registrado sale el
 * panel rojo con el comercial que lo gestiona, desde cuándo, el vehículo, la
 * plataforma, el estado, el alta y el último contacto. En EDICIÓN no hay paso
 * previo: se abre el formulario completo.
 *
 * Lo importante de la pantalla es el PANEL DE DUPLICADOS EN VIVO (BUILD_SPEC
 * §3.2): al terminar de escribir el teléfono principal, el secundario o la
 * matrícula —y también con bastidor, email, nombre o URL si están rellenos— se
 * consulta `dup_check` con 400 ms de espera, sin bloquear la escritura, y se
 * pinta encima del formulario un panel distinto por nivel:
 *   rojo (bloqueo)  → Guardar deshabilitado; ver ficha, solicitar traspaso y,
 *                     si eres administrador, forzar la creación (dup_forzar);
 *   ámbar (aviso)   → Guardar deshabilitado hasta marcar «No es la misma
 *                     persona ni el mismo vehículo» (dup_confirmar);
 *   azul (archivo)  → no bloquea: reactivar y asignármela, o ver la ficha
 *                     archivada, con el resumen de los últimos contactos;
 *   gris (libre)    → reclamar la captación liberada.
 * Y, aparte, el aviso de que ese teléfono ya existe en Clientes.
 *
 * Extras de calle: borrador automático en localStorage + `borrador_guardar`
 * (sobrevive a cambiar de equipo), Enter salta al campo siguiente, los campos
 * obligatorios reabren su sección si el navegador no puede enfocarlos, y una
 * sola columna en móvil.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/campos.php';
cv_require('ver');

$flash = $module_action_result ?? null;
echo cv_flash_toast($flash) . cv_saved_toast() . cv_shared_js();

$errors  = is_array($flash) ? (array)($flash['errors'] ?? []) : [];
$oldPost = is_array($flash) ? (array)($flash['old'] ?? []) : [];

$pdo     = $GLOBALS['pdo'];
$esAdmin = cv_es_admin();

$id        = (int)($oldPost['id'] ?? ($_GET['id'] ?? 0));
$captacion = $id > 0 ? cv_captacion($id) : null;

if ($id > 0 && !$captacion) { ?>
<div data-module-root="captacion_vehiculos" class="max-w-lg mx-auto mt-12 text-center bg-surface rounded-xl border border-secondary/15 p-8">
  <i data-lucide="file-x" data-ds-component="icon-tile" data-ds-accent="neutral" data-ds-accent-role="icon" class="w-8 h-8 mx-auto mb-3"></i>
  <p class="text-[14px] font-semibold text-primary">Captación no encontrada</p>
  <p class="text-[12px] text-secondary mt-1 mb-4">La captación que intentas editar no existe o fue eliminada.</p>
  <?php echo cv_btn('router.php?view=capt_panel', 'arrow-left', 'Volver a captaciones'); ?>
</div>
<?php return; }

$isEdit = $captacion !== null;

// El bloqueo de captación manda: si la lleva otro comercial, aquí no se edita.
if ($isEdit && !cv_puede_editar($captacion)) {
    $comercial = (string)($captacion['comercial_nombre'] ?: 'otro comercial');
    $desde     = cv_date_es((string)($captacion['asignado_en'] ?: $captacion['created_at'])); ?>
<div data-module-root="captacion_vehiculos" data-ds-tone="warning" class="max-w-lg mx-auto mt-12 text-center bg-surface rounded-xl border border-secondary/15 p-8">
  <i data-lucide="lock-keyhole" data-ds-component="icon-tile" data-ds-accent="warning" data-ds-accent-role="icon" class="w-8 h-8 mx-auto mb-3"></i>
  <p class="text-[14px] font-semibold text-primary">La lleva <?php echo s($comercial); ?> desde <?php echo s($desde); ?></p>
  <p class="text-[12px] text-secondary mt-1 mb-4">Puedes ver la ficha completa, pero para editarla tienes que pedir el traspaso.</p>
  <div class="flex flex-wrap items-center justify-center gap-2">
    <?php echo cv_btn('router.php?view=capt_ficha&id=' . $id, 'eye', 'Ver la ficha'); ?>
    <?php echo cv_btn('router.php?view=capt_panel', 'arrow-left', 'Volver a captaciones', 'ghost'); ?>
  </div>
</div>
<?php return; }

// ── Valores del formulario: POST fallido > BD > valores por defecto ─────────
/** Clave marcada explícitamente como defecto en una lista ('' si ninguna). */
$defectoDe = function (?string $lista): string {
    if ($lista === null || $lista === '') return '';
    foreach (cv_opciones($lista) as $k => $o) {
        if ((int)($o['es_defecto'] ?? 0) === 1) return (string)$k;
    }
    return '';
};

$valores = $isEdit ? $captacion : [];
$valores['campos'] = cv_valores_de($id);

if (!$isEdit) {
    // Precarga de alta: el comercial es quien está dando de alta y la fecha de
    // detección es hoy. `asignado_en` NO se toca aquí: lo sella captacion_save.
    $valores['comercial_id']    = cv_current_user_id();
    $valores['fecha_deteccion'] = cv_today();
    foreach (cv_campos() as $clave => $campo) {
        if ((int)$campo['es_sistema'] !== 1) continue;
        if (!empty($valores[$clave])) continue;
        if ((string)$campo['valor_defecto'] !== '' && $campo['valor_defecto'] !== null) {
            $valores[$clave] = (string)$campo['valor_defecto'];
            continue;
        }
        if (in_array((string)$campo['tipo'], ['select', 'multiselect'], true)) {
            $d = $defectoDe($campo['lista'] ?? null);
            if ($d !== '') $valores[$clave] = $d;
        }
    }
}
if ($oldPost) $valores = array_merge($valores, $oldPost);

// ── Bloques en el orden configurado (pestaña → bloque), sin los vacíos ──────
// El bloque de `cv_form_bloque_primero` abre el formulario: lo mínimo para dar
// de alta un lead es el nombre y el teléfono del propietario, así que se piden
// antes que nada. Vaciando el ajuste se vuelve al orden puro de configuración.
$primerBloque = trim((string)cv_setting_get('cv_form_bloque_primero', 'propietario'));
$ordenBloques = cv_bloques_orden();
$bloques = cv_bloques_visibles();
uasort($bloques, function ($a, $b) use ($ordenBloques, $primerBloque) {
    $pa = ((string)$a['clave'] === $primerBloque) ? 0 : 1;
    $pb = ((string)$b['clave'] === $primerBloque) ? 0 : 1;
    $oa = $ordenBloques[(string)$a['clave']] ?? [999, (int)$a['orden']];
    $ob = $ordenBloques[(string)$b['clave']] ?? [999, (int)$b['orden']];
    return [$pa, $oa[0], $oa[1], (int)$a['id']] <=> [$pb, $ob[0], $ob[1], (int)$b['id']];
});

$actionUrl = 'router.php?view=capt_form&action=captacion_save' . ($isEdit ? '&id=' . $id : '');
$cancelUrl = $isEdit ? 'router.php?view=capt_ficha&id=' . $id : 'router.php?view=capt_panel';

// Borrador guardado en servidor (solo se ofrece en altas nuevas).
$borradorServidor = null;
if (!$isEdit) {
    $raw = cv_setting_get('cv_borrador_' . cv_current_user_id(), '');
    $dec = $raw ? json_decode((string)$raw, true) : null;
    if (is_array($dec) && !empty($dec['campos']) && is_array($dec['campos'])) {
        $borradorServidor = [
            'campos'      => $dec['campos'],
            'guardado_en' => cv_datetime_es((string)($dec['guardado_en'] ?? '')),
        ];
    }
}

$cfg = [
    'id'        => $id,
    'esNuevo'   => !$isEdit,
    'esAdmin'   => $esAdmin,
    'urls'      => [
        'dupCheck'    => 'router.php?view=capt_form&action=dup_check',
        'dupConfirmar'=> 'router.php?view=capt_form&action=dup_confirmar',
        'dupForzar'   => 'router.php?view=capt_form&action=dup_forzar',
        'borrador'    => 'router.php?view=capt_form&action=borrador_guardar',
        'traspaso'    => 'router.php?view=capt_ficha&action=traspaso_solicitar',
        'reactivar'   => 'router.php?view=capt_archivo&action=captacion_reactivar',
        'reclamar'    => 'router.php?view=capt_panel&action=captacion_reclamar',
        'clienteVincular' => 'router.php?view=capt_ficha&action=cliente_vincular',
        'clienteConvertir'=> 'router.php?view=capt_ficha&action=cliente_convertir',
    ],
    'ui' => [
        'buttonPrimarySm' => ui_button_classes('primary', 'sm'),
        'buttonSecondarySm' => ui_button_classes('secondary', 'sm'),
        'buttonDangerSm' => ui_button_classes('danger', 'sm'),
        'buttonGhostSm' => ui_button_classes('ghost', 'sm'),
        'buttonPrimaryMd' => ui_button_classes('primary', 'md'),
        'buttonSecondaryMd' => ui_button_classes('secondary', 'md'),
        'buttonDangerMd' => ui_button_classes('danger', 'md'),
        'fieldChoice' => ui_field_classes('choice', 'md', 'auto'),
    ],
    'borrador'  => $borradorServidor,
];
?>
<div data-module-root="captacion_vehiculos" id="cv-form-root" class="max-w-6xl mx-auto"
     data-cv-cfg="<?php echo s(json_encode($cfg, JSON_UNESCAPED_UNICODE)); ?>">

  <?php echo cv_page_header(
      $isEdit ? 'file-pen-line' : 'plus',
      $isEdit
        ? 'Editar captación <span class="text-secondary font-normal">· ' . s(cv_captacion_label($captacion)) . '</span>'
        : 'Nueva captación',
      $isEdit
        ? 'Cada cambio queda en el historial de la ficha.'
        : 'Rellena lo que sepas ahora: lo demás se completa desde la ficha.',
      cv_guide_button('form'),
      $cancelUrl,
      $isEdit ? 'Volver a la ficha' : 'Volver a captaciones'
  ); ?>

  <?php if (!$isEdit): ?>
  <!-- ── Paso previo OBLIGATORIO del alta (1.5.2) ────────────────────────────
       Antes de enseñar un solo campo más se comprueba el propietario contra el
       motor de duplicados: quién lo tiene, desde cuándo y en qué estado. El
       resto del formulario se sirve oculto (`hidden` puesto por el servidor:
       sin parpadeo y sin depender de que Alpine haya arrancado) y solo se abre
       tras comprobar. Si el guardado falló y la vista se repinta con `old`, los
       dos campos vuelven rellenos: se comprueba otra vez de un clic, sin
       teclearlos de nuevo. -->
  <div id="cv-preflight" class="bg-surface rounded-xl border border-secondary/15 p-4 max-w-3xl"<?php
        echo $errors ? ' data-cv-comprobado="1"' : ''; ?>>
    <div class="flex items-start gap-2.5">
      <span data-ds-component="icon-tile" data-ds-accent="primary" data-ds-accent-role="icon" class="inline-flex items-center justify-center w-8 h-8 rounded-lg shrink-0">
        <i data-lucide="user-search" class="w-4 h-4"></i>
      </span>
      <div class="min-w-0">
        <p class="text-[14px] font-semibold text-primary">Paso 1 de 2 · Comprobar el teléfono</p>
        <p class="text-[12.5px] text-secondary mt-0.5">
          Antes de rellenar nada, comprueba si ese número ya está registrado:
          así nadie pisa el lead de otro compañero ni se llama dos veces al mismo propietario.
        </p>
      </div>
    </div>

    <div class="mt-3.5 max-w-sm">
      <label for="cv-pf-tel" class="<?php echo s(ui_field_label_classes()); ?>">
        Teléfono del propietario <span data-ds-accent="danger" data-ds-accent-role="text">*</span>
        <input type="tel" id="cv-pf-tel" inputmode="tel" autocomplete="off" placeholder="600 000 000"
               value="<?php echo s((string)($oldPost['prop_tel1'] ?? '')); ?>"
               class="<?php echo s(ui_field_classes('text')); ?>">
      </label>
    </div>

    <p id="cv-pf-error" hidden role="alert" data-ds-tone="danger"
       class="mt-2 text-[12px] font-semibold bg-surface border border-secondary/15 rounded-lg px-2.5 py-1.5 flex items-start gap-1.5">
      <i data-lucide="alert-circle" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i><span id="cv-pf-error-txt"></span>
    </p>

    <div class="mt-3 flex flex-wrap items-center gap-2">
      <button type="button" id="cv-pf-comprobar"
              class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex disabled:cursor-not-allowed">
        <i data-lucide="search-check" class="w-4 h-4"></i>Comprobar
      </button>
      <span id="cv-pf-estado" class="text-[11.5px] text-secondary"></span>
    </div>

    <!-- Resultado de la comprobación (verde libre / rojo ya registrado) -->
    <div id="cv-pf-resultado" class="mt-3 space-y-3"></div>
  </div>
  <?php endif; ?>

  <!-- Cuerpo del formulario: en el alta nace oculto hasta comprobar (paso 2) -->
  <?php /* Con errores de validación el cuerpo NACE ABIERTO: los mensajes van
           junto a cada campo y esconderlos hacía que el alta pareciera perderse
           en silencio (volvía al paso 1 sin explicar nada). */ ?>
  <div id="cv-form-cuerpo"<?php echo ($isEdit || $errors) ? '' : ' hidden'; ?>>

  <?php if ($errors): /* Resumen de lo que falta, arriba del todo y con enlace a
        cada campo: sin él los errores podían quedar dentro de un bloque plegado
        y la pantalla parecía no decir nada. */ ?>
  <div id="cv-form-errores" role="alert" data-ds-tone="danger" class="mb-3 rounded-xl border border-secondary/15 bg-surface px-3.5 py-3">
    <p data-ds-accent="danger" data-ds-accent-role="text" class="text-[13px] font-bold flex items-center gap-2">
      <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0"></i>
      No se ha guardado: revisa <?php echo count($errors) === 1 ? 'este dato' : 'estos ' . count($errors) . ' datos'; ?>
    </p>
    <p class="text-[12px] text-secondary mt-1">Lo que ya has escrito sigue aquí: corrige y vuelve a pulsar «<?php echo $isEdit ? 'Guardar cambios' : 'Crear captación'; ?>».</p>
    <ul class="mt-2 space-y-1">
      <?php foreach ($errors as $campoErr => $msgErr): ?>
      <li data-ds-accent="danger" data-ds-accent-role="text" class="text-[12.5px] flex items-start gap-1.5">
        <i data-lucide="dot" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i>
        <a href="#" data-cv-ir-campo="<?php echo s((string)$campoErr); ?>" class="underline underline-offset-2 text-left"><?php echo s((string)$msgErr); ?></a>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <!-- Barra de borrador recuperable (solo en altas nuevas) -->
  <div id="cv-borrador-bar" hidden
       data-ds-tone="special" class="mb-3 rounded-xl border border-secondary/15 bg-surface px-3.5 py-2.5 flex flex-wrap items-center gap-2">
    <i data-lucide="history" data-ds-component="icon-tile" data-ds-accent="special" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>
    <p data-ds-accent="special" data-ds-accent-role="text" class="text-[12.5px] flex-1 min-w-0">
      Tienes una captación a medio rellenar <span id="cv-borrador-cuando" class="font-semibold"></span>.
      ¿Quieres seguir donde lo dejaste?
    </p>
    <button type="button" id="cv-borrador-restaurar"
            class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Restaurar</button>
    <button type="button" id="cv-borrador-descartar"
            class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Descartar</button>
  </div>

  <!-- Panel de duplicados en vivo (lo rellena dup_check) -->
  <div id="cv-dup-panel" class="space-y-3"></div>

  <form class="cv-form" method="POST" action="<?php echo s($actionUrl); ?>"
        hx-post="<?php echo s($actionUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"
        enctype="multipart/form-data" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
    <input type="hidden" name="dup_token" id="cv-dup-token" value="">
    <input type="hidden" name="dup_forzar_token" id="cv-dup-forzar-token" value="">

    <?php
    $tabindex = 0;                       // cv_bloque_form lo encadena campo a campo
    foreach ($bloques as $clave => $bloque) {
        if (!cv_campos_bloque((string)$clave)) continue;   // bloques sin campos propios
        echo cv_bloque_form($bloque, $valores, $errors, $tabindex);
    }
    ?>

    <!-- Botonera estática al final del formulario (sticky tapaba campos en el shell del core) -->
    <div class="bg-surface rounded-xl border border-secondary/15 px-3.5 py-3 mt-3">
      <p id="cv-guardar-aviso" hidden role="alert" data-ds-tone="danger"
         class="mb-2 text-[12px] font-semibold bg-surface border border-secondary/15 rounded-lg px-2.5 py-1.5 flex items-start gap-1.5">
        <i data-lucide="shield-alert" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i><span id="cv-guardar-aviso-txt"></span>
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <button type="submit" id="cv-guardar"
                class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex disabled:cursor-not-allowed">
          <i data-lucide="save" class="w-4 h-4"></i><?php echo $isEdit ? 'Guardar cambios' : 'Crear captación'; ?>
        </button>
        <a href="<?php echo s($cancelUrl); ?>" hx-get="<?php echo s($cancelUrl); ?>" hx-target="#main-content"
           hx-swap="innerHTML" hx-push-url="false"
           class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a>
        <span id="cv-borrador-estado" class="text-[11px] text-secondary ml-auto"></span>
      </div>
    </div>
  </form>
  </div><!-- /#cv-form-cuerpo -->
</div>

<?php echo cv_campos_js(); ?>

<script data-fragment-script="cv-form">
(function () {
  // ── Estado por instancia del formulario ───────────────────────────────────
  // Los handlers se registran UNA vez (delegación en document, guards con
  // window.__cv*Init) y leen la configuración del DOM en cada uso, así el
  // formulario sobrevive a cualquier swap de HTMX.
  var LS_KEY = 'cvBorradorCaptacion';

  function root() { return document.getElementById('cv-form-root'); }
  function cfg() {
    var r = root();
    if (!r) return null;
    try { return JSON.parse(r.getAttribute('data-cv-cfg') || 'null'); } catch (e) { return null; }
  }
  function form() { return document.querySelector('form.cv-form'); }
  function esc(v) {
    return String(v === null || v === undefined ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function campo(nombre) {
    var f = form();
    if (!f) return null;
    var els = f.querySelectorAll('[name="' + nombre + '"]');
    for (var i = 0; i < els.length; i++) if (els[i].type !== 'hidden') return els[i];
    return els.length ? els[0] : null;
  }
  function valorDe(nombre) {
    var el = campo(nombre);
    return el ? String(el.value || '').trim() : '';
  }

  // Nombre de columna en el formulario → parámetro que espera dup_check
  var MAPA = {
    prop_tel1: 'tel1', prop_tel2: 'tel2', matricula: 'matricula', vin: 'vin',
    prop_email: 'email', prop_nombre: 'nombre', poblacion: 'poblacion', anuncio_url: 'url'
  };
  // Los que disparan la comprobación al terminar de escribir
  var DISPARAN = ['prop_tel1', 'prop_tel2', 'matricula', 'vin', 'prop_email', 'prop_nombre', 'anuncio_url'];

  function datosDup() {
    var d = {};
    Object.keys(MAPA).forEach(function (k) { d[MAPA[k]] = valorDe(k); });
    return d;
  }
  function hayAlgoQueComprobar(d) {
    return !!(d.tel1 || d.tel2 || d.matricula || d.vin || d.email || d.url ||
              (d.nombre && d.nombre.length >= 4));
  }

  // ── Estado del control de duplicados ──────────────────────────────────────
  // Vive en `window` a propósito: este script se vuelve a ejecutar en cada swap
  // de HTMX, pero los manejadores quedan registrados UNA sola vez (guards
  // window.__cv*Init) y siguen apuntando al primer cierre. Con el estado
  // compartido, el paso previo, el panel en vivo y los botones ven siempre lo
  // mismo, se haya recargado el fragmento las veces que sea.
  var st = window.__cvDupSt || (window.__cvDupSt = {
    bloqueo: [], aviso: [], archivo: [], libre: [], cliente: null, clienteBuscado: false, confirmado: '', forzado: '',
    // Coincidencias por las que ya se ha enseñado el pop-up (1.5.9): evita que
    // vuelva a salir en cada pulsación de tecla con la misma coincidencia.
    popupFirma: ''
  });

  function actualizarGuardar() {
    var btn = document.getElementById('cv-guardar');
    var box = document.getElementById('cv-guardar-aviso');
    var txt = document.getElementById('cv-guardar-aviso-txt');
    if (!btn) return;
    var bloqueado = st.bloqueo.length > 0 && !st.forzado;
    var falta     = st.aviso.length > 0 && !st.confirmado && !st.forzado;
    btn.disabled = bloqueado || falta;
    var msg = '';
    if (bloqueado) {
      msg = 'No puedes guardar: esta captación ya la está trabajando otro comercial. Abre su ficha o solicita el traspaso.';
    } else if (falta) {
      msg = 'Marca «No es la misma persona ni el mismo vehículo» en el aviso de arriba para poder guardar.';
    }
    if (box && txt) {
      txt.textContent = msg;
      if (msg) box.removeAttribute('hidden'); else box.setAttribute('hidden', 'hidden');
    }
  }

  function tarjetaCandidato(c) {
    var veh = [c.marca, c.modelo].filter(Boolean).join(' ') || 'Vehículo sin identificar';
    return '' +
      '<div class="rounded-lg bg-surface border border-secondary/15 px-2.5 py-2 text-[12px] text-secondary">' +
        '<div class="flex flex-wrap items-center gap-x-3 gap-y-1">' +
          '<span class="font-semibold text-primary">' + esc(c.matricula || 'Sin matrícula') + '</span>' +
          '<span>' + esc(veh) + (c.anio ? ' · ' + esc(c.anio) : '') + '</span>' +
          '<span class="text-secondary">Origen: ' + esc(c.plataforma_label) + '</span>' +
          '<span class="text-secondary">Estado: ' + esc(c.estado_label) + '</span>' +
          '<span class="text-secondary">Último contacto: ' + esc(c.ultimo_contacto) + '</span>' +
        '</div>' +
        '<p class="mt-1 text-[11px] text-secondary">Coincidencia ' + esc(c.pct) + '% · ' + esc(c.motivo) + '</p>' +
      '</div>';
  }

  function contactosHtml(c) {
    if (!c.contactos || !c.contactos.length) {
      return '<p class="mt-1.5 text-[11.5px] text-secondary">No hay contactos registrados: empieza de cero con tu propio enfoque.</p>';
    }
    var h = '<p class="mt-2 text-[11.5px] font-semibold text-primary">Últimos contactos registrados</p><ul class="mt-1 space-y-1">';
    c.contactos.forEach(function (ct) {
      h += '<li class="text-[11.5px] text-secondary flex gap-1.5">' +
             '<span aria-hidden="true">•</span><span>' + esc(ct.fecha) + ' · ' + esc(ct.tipo) + ' · ' +
             esc(ct.resultado) + (ct.notas ? ' — ' + esc(ct.notas) : '') + '</span></li>';
    });
    return h + '</ul>';
  }

  function botonesJson(lista) {
    return esc(JSON.stringify(lista.map(function (c) { return { id: c.id, campo: c.campo, pct: c.pct }; })));
  }

  // ── Pop-up de duplicado (1.5.9) ───────────────────────────────────────────
  // El panel rojo sigue estando (no se sustituye): el pop-up es ADICIONAL,
  // porque el panel se pintaba abajo y el comercial seguía escribiendo sin
  // verlo. Traduce un candidato de `dup_check` al formato que pinta
  // cvDupPopup().
  var NIVEL_TXT = {
    bloqueo: 'Se está trabajando ahora',
    aviso:   'Posible duplicado',
    archivo: 'Existe archivada',
    libre:   'Existe liberada'
  };
  function dupItem(c, tel) {
    return {
      registrado: true,
      telefono: tel || valorDe('prop_tel1') || valorDe('prop_tel2') || '',
      nivel: c.nivel,
      nivel_label: NIVEL_TXT[c.nivel] || 'Ya registrado',
      comercial: c.tiene_comercial ? c.comercial : '',
      desde: c.asignado_en_label || c.asignado_en || c.alta || '',
      estado_label: c.estado_label || '—',
      vehiculo: c.vehiculo || '',
      matricula: c.matricula || '',
      plataforma_label: c.plataforma_label || '—',
      ultimo_contacto: (c.ultimo_contacto && c.ultimo_contacto !== '—')
        ? (c.ultimo_contacto + ' · ' + (c.ultimo_contacto_resultado || 'sin registrar'))
        : 'sin registrar',
      ficha_url: c.ficha_url || ''
    };
  }
  /**
   * Enseña el pop-up con las coincidencias encontradas.
   *  - nivel `bloqueo`: NO se ofrece continuar (solo Ver ficha / Cancelar). El
   *    servidor sigue bloqueando el alta igual; aquí no se relaja nada.
   *  - `aviso` / `archivo` / `libre`: se ofrece continuar, y continuar ejecuta
   *    el flujo de siempre (dup_confirmar) a través de `alContinuar`.
   */
  function dupPopupDesde(cands, alContinuar, tel) {
    if (!window.cvDupPopup || !cands || !cands.length) return;
    var hayBloqueo = false;
    for (var i = 0; i < cands.length; i++) if (cands[i].nivel === 'bloqueo') hayBloqueo = true;
    window.cvDupPopup(cands.map(function (c) { return dupItem(c, tel); }), {
      titulo: hayBloqueo ? 'Este propietario ya lo está trabajando otro comercial'
                         : 'Este propietario ya está registrado',
      intro: hayBloqueo
        ? 'No puedes dar de alta esta captación: ya hay una viva con ese teléfono. Abre su ficha o solicita el traspaso.'
        : 'Hay coincidencias con ese teléfono o esa matrícula. Revísalas antes de seguir con el alta.',
      permitirContinuar: !hayBloqueo && typeof alContinuar === 'function',
      okLabel: 'Continuar de todas formas',
      onContinuar: alContinuar
    });
  }
  // Firma de lo ya avisado: la comprobación en vivo se dispara en cada tecla y
  // el pop-up solo debe salir cuando APARECE una coincidencia nueva.
  function dupFirma(cands) {
    return (cands || []).map(function (c) { return c.nivel + ':' + c.id; }).sort().join('|');
  }

  function pintarPanel(j) {
    var cont = document.getElementById('cv-dup-panel');
    if (!cont) return;
    var c = cfg() || { esAdmin: false, urls: {}, ui: {} };
    c.ui = c.ui || {};
    var h = '';

    // ── BLOQUEO · rojo ──────────────────────────────────────────────────────
    if (st.bloqueo.length) {
      var b0 = st.bloqueo[0];
      h += '<div data-ds-tone="danger" class="rounded-xl border border-secondary/15 bg-surface p-3.5">' +
             '<p data-ds-accent="danger" data-ds-accent-role="text" class="text-[13px] font-bold">⚠️ Esta captación ya la está trabajando ' +
               esc(b0.comercial) + ' desde ' + esc(b0.asignado_en) + '</p>' +
             '<div class="mt-2 space-y-2">' + st.bloqueo.map(tarjetaCandidato).join('') + '</div>' +
             '<p class="mt-2 text-[11.5px] text-secondary">Mientras exista esta coincidencia el botón Guardar está deshabilitado.</p>' +
             '<div class="mt-2.5 flex flex-wrap gap-2">' +
               '<button type="button" data-cv-nav="' + esc(b0.ficha_url) + '" ' +
                 'class="' + c.ui.buttonDangerSm + '">' +
                 '<i data-lucide="eye" class="w-3.5 h-3.5"></i>Ver ficha existente</button>' +
               '<button type="button" data-cv-traspaso="' + b0.id + '" ' +
                 'class="' + c.ui.buttonDangerSm + '">' +
                 '<i data-lucide="git-pull-request-arrow" class="w-3.5 h-3.5"></i>Solicitar traspaso</button>' +
               (c.esAdmin
                 ? '<button type="button" data-cv-forzar="' + botonesJson(st.bloqueo) + '" ' +
                   'class="' + c.ui.buttonSecondarySm + '">' +
                   '<i data-lucide="shield-check" class="w-3.5 h-3.5"></i>Forzar creación (administrador)</button>'
                 : '') +
             '</div>' +
           '</div>';
    }

    // ── AVISO · ámbar ───────────────────────────────────────────────────────
    if (st.aviso.length) {
      h += '<div data-ds-tone="warning" class="rounded-xl border border-secondary/15 bg-surface p-3.5">' +
             '<p data-ds-accent="warning" data-ds-accent-role="text" class="text-[13px] font-bold">Posible duplicado: revísalo antes de seguir</p>' +
             '<div class="mt-2 space-y-2">' +
               st.aviso.map(function (a) {
                 return '<div class="rounded-lg bg-surface border border-secondary/15 px-2.5 py-2">' +
                          '<p data-ds-accent="warning" data-ds-accent-role="text" class="text-[12px] font-semibold">' + esc(a.pct) + '% · ' + esc(a.motivo) + '</p>' +
                          tarjetaCandidato(a) +
                          '<button type="button" data-cv-nav="' + esc(a.ficha_url) + '" ' +
                            'class="' + c.ui.buttonGhostSm + ' mt-1.5">' +
                            '<i data-lucide="external-link" class="w-3 h-3"></i>Ver esa captación</button>' +
                        '</div>';
               }).join('') +
             '</div>' +
             '<label class="mt-2.5 flex items-start gap-2 cursor-pointer select-none" style="min-height:40px">' +
               '<input type="checkbox" id="cv-dup-distinto"' + (st.confirmado ? ' checked' : '') +
                 ' class="' + c.ui.fieldChoice + ' mt-0.5">' +
             '<span class="text-[12.5px] font-semibold text-primary">No es la misma persona ni el mismo vehículo</span>' +
           '</label>' +
             '<p class="text-[11px] text-secondary">Al marcarlo queda registrado con tu nombre en el historial.</p>' +
           '</div>';
    }

    // ── ARCHIVO · azul (no bloquea) ─────────────────────────────────────────
    st.archivo.forEach(function (a) {
      h += '<div data-ds-tone="info" class="rounded-xl border border-secondary/15 bg-surface p-3.5">' +
             '<p data-ds-accent="info" data-ds-accent-role="text" class="text-[13px] font-bold">📁 Esta captación existe en el archivo. La trabajó ' +
               esc(a.comercial) + ' entre ' + esc(a.alta) + ' y ' + esc(a.archivado_en) +
               ', y se archivó por inactividad. Último contacto: ' + esc(a.ultimo_contacto) +
               ' — resultado: ' + esc(a.ultimo_contacto_resultado) + '.</p>' +
             '<div class="mt-2">' + tarjetaCandidato(a) + '</div>' +
             contactosHtml(a) +
             '<div class="mt-2.5 flex flex-wrap gap-2">' +
               '<button type="button" data-cv-reactivar="' + a.id + '" ' +
                 'class="' + c.ui.buttonPrimarySm + '">' +
                 '<i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>Reactivar y asignármela</button>' +
               '<button type="button" data-cv-nav="' + esc(a.ficha_url) + '" ' +
                 'class="' + c.ui.buttonSecondarySm + '">' +
                 '<i data-lucide="eye" class="w-3.5 h-3.5"></i>Ver ficha archivada</button>' +
             '</div>' +
             '<p class="mt-2 text-[11.5px] text-secondary">Si de verdad es otro vehículo u otra persona, puedes seguir y crear una captación nueva.</p>' +
           '</div>';
    });

    // ── LIBRE · gris ────────────────────────────────────────────────────────
    st.libre.forEach(function (l) {
      h += '<div data-ds-tone="neutral" class="rounded-xl border border-secondary/15 bg-surface p-3.5">' +
             '<p class="text-[13px] font-bold text-primary">Existe una captación liberada que coincide</p>' +
             '<div class="mt-2">' + tarjetaCandidato(l) + '</div>' +
             '<div class="mt-2.5 flex flex-wrap gap-2">' +
               '<button type="button" data-cv-reclamar="' + l.id + '" ' +
                 'class="' + c.ui.buttonPrimarySm + '">' +
                 '<i data-lucide="unlock" class="w-3.5 h-3.5"></i>Reclamar</button>' +
               '<button type="button" data-cv-nav="' + esc(l.ficha_url) + '" ' +
                 'class="' + c.ui.buttonSecondarySm + '">' +
                 '<i data-lucide="eye" class="w-3.5 h-3.5"></i>Ver ficha</button>' +
             '</div>' +
           '</div>';
    });

    // ── Ya es cliente del CRM ───────────────────────────────────────────────
    if (st.cliente) {
      h += '<div data-ds-tone="special" class="rounded-xl border border-secondary/15 bg-surface p-3.5 flex flex-wrap items-center gap-2">' +
             '<i data-lucide="user-check" data-ds-component="icon-tile" data-ds-accent="special" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>' +
             '<p data-ds-accent="special" data-ds-accent-role="text" class="text-[12.5px] font-semibold flex-1 min-w-0">Este contacto ya existe en Clientes: ' +
               esc(st.cliente.nombre) + '</p>' +
             '<button type="button" data-cv-nav="' + esc(st.cliente.url) + '" ' +
               'class="' + c.ui.buttonSecondarySm + '">Ver su ficha</button>' +
             '<button type="button" data-cv-cliente="' + st.cliente.id + '" ' +
               'class="' + c.ui.buttonPrimarySm + '">Vincular a este cliente</button>' +
           '</div>';
    } else if (st.clienteBuscado && valorDe('prop_nombre')) {
      // ── Todavía NO está en Clientes: se puede crear desde aquí ────────────
      var cCfg = cfg() || {};
      h += '<div data-ds-tone="special" class="rounded-xl border border-secondary/15 bg-surface p-3.5 flex flex-wrap items-center gap-2">' +
             '<i data-lucide="user-plus" data-ds-component="icon-tile" data-ds-accent="special" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>' +
             '<p data-ds-accent="special" data-ds-accent-role="text" class="text-[12.5px] flex-1 min-w-0"><strong>' + esc(valorDe('prop_nombre')) +
               '</strong> todavía no está en Clientes.' +
               (cCfg.id > 0
                 ? ' Puedes darlo de alta ahora con estos mismos datos.'
                 : ' Guarda la captación y podrás crearlo con un clic desde su ficha.') + '</p>' +
             (cCfg.id > 0
               ? '<button type="button" data-cv-cliente-crear="1" ' +
                   'class="' + cCfg.ui.buttonPrimarySm + '">' +
                   'Crear cliente con estos datos</button>'
               : '<span class="px-2 py-1 rounded-lg border border-secondary/15 bg-surface text-secondary text-[11.5px] font-semibold">' +
                   'Se creará desde la ficha, tras guardar</span>') +
           '</div>';
    }

    cont.innerHTML = h;
    if (window.lucide && typeof lucide.createIcons === 'function') { try { lucide.createIcons(); } catch (e) {} }
    actualizarGuardar();
  }

  // ── Consulta a dup_check (asíncrona: nunca bloquea la escritura) ──────────
  var timer = null, ultimaFirma = '';
  function comprobar(forzar) {
    var c = cfg();
    if (!c) return;
    var d = datosDup();
    var firma = JSON.stringify(d);
    if (!forzar && firma === ultimaFirma) return;
    ultimaFirma = firma;

    if (!hayAlgoQueComprobar(d)) {
      st.bloqueo = []; st.aviso = []; st.archivo = []; st.libre = []; st.cliente = null;
      st.clienteBuscado = false;
      st.confirmado = ''; st.forzado = '';
      var t1 = document.getElementById('cv-dup-token'); if (t1) t1.value = '';
      var t2 = document.getElementById('cv-dup-forzar-token'); if (t2) t2.value = '';
      pintarPanel(null);
      return;
    }
    d.id = c.id || 0;
    window.cvPost(c.urls.dupCheck, d, function (j) {
      // Igual que en el paso previo: sin lista de candidatos no se toca el
      // estado. Vaciarlo con una respuesta a medias levantaría un bloqueo que
      // sigue vigente.
      if (!j || j.ok === false || !Array.isArray(j.candidatos)) return;
      if (JSON.stringify(datosDup()) !== firma) return;   // respuesta obsoleta
      st.bloqueo = []; st.aviso = []; st.archivo = []; st.libre = [];
      (j.candidatos || []).forEach(function (cand) {
        if (st[cand.nivel]) st[cand.nivel].push(cand);
      });
      st.cliente = j.cliente || null;
      st.clienteBuscado = !!j.cliente_buscado;
      // Los datos han cambiado: cualquier confirmación anterior deja de valer
      // (el servidor la invalida igual, porque la huella ya no cuadra).
      st.confirmado = ''; st.forzado = '';
      var a = document.getElementById('cv-dup-token'); if (a) a.value = '';
      var b = document.getElementById('cv-dup-forzar-token'); if (b) b.value = '';
      pintarPanel(j);

      // Pop-up al detectar la coincidencia mientras se teclea. Solo cuando la
      // lista de coincidencias CAMBIA: si no, saldría en cada pulsación.
      var cands = j.candidatos || [];
      var firmaPop = dupFirma(cands);
      if (cands.length && firmaPop !== st.popupFirma) {
        st.popupFirma = firmaPop;
        dupPopupDesde(cands, function () {
          // «Continuar de todas formas» = el flujo de siempre (dup_confirmar):
          // marca la casilla del panel, que ya pide el token al servidor.
          var chk = document.getElementById('cv-dup-distinto');
          if (chk && !chk.disabled) { chk.checked = true;
            try { chk.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {} }
        });
      } else if (!cands.length) {
        st.popupFirma = '';
      }
    });
  }

  // ══════════════════════════════════════════════════════════════════════════
  // PASO PREVIO OBLIGATORIO DEL ALTA (1.5.2)
  // Nada de rellenar un formulario entero para descubrir al guardar que el lead
  // ya lo trabaja otro: primero el nombre y el teléfono del propietario, se
  // consulta dup_check, y solo entonces se abre el resto.
  // ══════════════════════════════════════════════════════════════════════════
  function cuerpo()    { return document.getElementById('cv-form-cuerpo'); }
  function preflight() { return document.getElementById('cv-preflight'); }

  function pfDatos() {
    // El paso previo solo pide el teléfono: es la clave con la que se compara
    // contra captaciones y clientes. El nombre se rellena ya en el formulario.
    var t = document.getElementById('cv-pf-tel');
    return { nombre: '', tel: t ? String(t.value || '').trim() : '' };
  }
  function pfError(msg) {
    var box = document.getElementById('cv-pf-error');
    var txt = document.getElementById('cv-pf-error-txt');
    if (!box || !txt) return;
    txt.textContent = msg || '';
    if (msg) box.removeAttribute('hidden'); else box.setAttribute('hidden', 'hidden');
  }

  /**
   * Deja un valor en el formulario aunque el campo no esté pintado: si el
   * administrador ha ocultado prop_nombre o prop_tel1 del bloque, lo comprobado
   * se perdería EN SILENCIO y el alta moriría en la validación del servidor.
   * Con el respaldo oculto, lo tecleado en el paso previo siempre viaja.
   */
  function ponerEnFormulario(nombre, valor) {
    if (!valor) return null;
    var el = campo(nombre);
    if (el) { el.value = valor; return el; }
    var f = form();
    if (!f) return null;
    var h = f.querySelector('input[type="hidden"][name="' + nombre + '"][data-cv-pf-respaldo]');
    if (!h) {
      h = document.createElement('input');
      h.type = 'hidden'; h.name = nombre;
      h.setAttribute('data-cv-pf-respaldo', '1');
      f.appendChild(h);
    }
    h.value = valor;
    return null;                       // no es enfocable: no sirve de ancla
  }

  /** Vuelca lo comprobado en el formulario, lo abre y deja el foco donde toca. */
  function abrirFormulario(nombre, tel) {
    var b = cuerpo();
    if (!b) return;
    var n = ponerEnFormulario('prop_nombre', nombre);
    var t = ponerEnFormulario('prop_tel1', tel);
    b.removeAttribute('hidden');
    var p = preflight(); if (p) p.setAttribute('data-cv-comprobado', '1');
    // El panel en vivo arranca ya con lo que acaba de decir el servidor; la
    // firma queda marcada como vista para no repetir la consulta al instante.
    ultimaFirma = JSON.stringify(datosDup());
    pintarPanel(null);
    if (window.cvCamposCond) window.cvCamposCond();
    if (window.lucide && typeof lucide.createIcons === 'function') { try { lucide.createIcons(); } catch (e) {} }
    setTimeout(function () {
      var f = form(); if (!f) return;
      // El paso previo ya no pide el nombre: si el campo existe, el foco va ahí
      // (es lo primero que queda por rellenar); si no, al siguiente utilizable.
      var nom = campo('prop_nombre');
      if (nom && nom.offsetParent !== null && !nom.disabled && !nom.readOnly) {
        try { nom.focus(); return; } catch (e) {}
      }
      var els = Array.prototype.slice.call(f.querySelectorAll('input, select, textarea'));
      var i0 = t ? els.indexOf(t) : -1;
      for (var i = i0 + 1; i < els.length; i++) {
        var el = els[i];
        if (el.disabled || el.readOnly || (el.type || '') === 'hidden') continue;
        if (el.closest('[hidden]')) continue;
        if (el.offsetParent === null) continue;
        try { el.focus(); } catch (e) {}
        return;
      }
      if (t) { try { t.focus(); } catch (e) {} }
    }, 30);
  }

  /** Tarjeta de un candidato en el paso previo: quién lo lleva y desde cuándo. */
  function tonoNivel(nivel) {
    return ({ bloqueo: 'danger', aviso: 'warning', archivo: 'info', libre: 'neutral' })[nivel] || 'neutral';
  }

  function pfTarjeta(c) {
    var ui = (cfg() || {}).ui || {};
    var tono = tonoNivel(c.nivel);
    var veh   = [c.marca, c.modelo].filter(Boolean).join(' ') || 'Vehículo sin identificar';
    var com   = c.comercial_label || c.comercial || 'Sin asignar';
    var desde = c.asignado_en_label || c.asignado_en || '—';
    var dato  = function (et, val) {
      return '<div class="flex gap-1.5 min-w-0"><span class="text-secondary shrink-0">' + esc(et) + ':</span>' +
             '<span class="text-primary min-w-0">' + val + '</span></div>';
    };
    var literal = '';
    if (c.nivel === 'bloqueo') {
      literal = '<p data-ds-accent="' + tono + '" data-ds-accent-role="text" class="text-[12.5px] font-bold">⚠️ Esta captación ya la está trabajando ' +
                esc(com) + ' desde ' + esc(desde) + '</p>';
    } else if (c.nivel === 'archivo') {
      literal = '<p data-ds-accent="' + tono + '" data-ds-accent-role="text" class="text-[12.5px] font-bold">📁 Esta captación existe en el archivo. La trabajó ' +
                esc(com) + ' entre ' + esc(c.alta) + ' y ' + esc(c.archivado_en) +
                ', y se archivó por inactividad. Último contacto: ' + esc(c.ultimo_contacto) +
                ' — resultado: ' + esc(c.ultimo_contacto_resultado) + '.</p>';
    } else if (c.nivel === 'libre') {
      literal = '<p data-ds-accent="' + tono + '" data-ds-accent-role="text" class="text-[12.5px] font-bold">Existe una captación liberada de ' + esc(com) +
                ' (asignada desde ' + esc(desde) + ').</p>';
    } else {
      literal = '<p data-ds-accent="' + tono + '" data-ds-accent-role="text" class="text-[12.5px] font-bold">Posible duplicado (' + esc(c.pct) +
                '%): la gestiona ' + esc(com) + ' desde ' + esc(desde) + '</p>';
    }
    return '' +
      '<div data-ds-tone="' + tono + '" class="rounded-lg bg-surface border border-secondary/15 px-3 py-2.5">' +
        literal +
        '<div class="mt-1.5 grid gap-x-4 gap-y-1 sm:grid-cols-2 text-[11.5px] text-secondary">' +
          dato('Comercial', '<strong class="text-primary">' + esc(com) + '</strong>') +
          dato('Desde', esc(desde)) +
          dato('Vehículo', esc((c.matricula || 'Sin matrícula') + ' · ' + veh + (c.anio ? ' · ' + c.anio : ''))) +
          dato('Plataforma', esc(c.plataforma_label)) +
          dato('Estado', c.estado_badge || esc(c.estado_label)) +
          dato('Alta', esc(c.alta)) +
          dato('Último contacto', esc(c.ultimo_contacto) + ' · ' + esc(c.ultimo_contacto_resultado)) +
          dato('Coincidencia', esc(c.pct) + '% · ' + esc(c.motivo)) +
        '</div>' +
        '<div class="mt-2 flex flex-wrap gap-2">' +
          '<button type="button" data-cv-nav="' + esc(c.ficha_url) + '" ' +
            'class="' + ui.buttonDangerSm + '" style="min-height:40px">' +
            '<i data-lucide="eye" class="w-3.5 h-3.5"></i>Ver ficha existente</button>' +
          '<button type="button" data-cv-traspaso="' + esc(c.id) + '" ' +
            'class="' + ui.buttonDangerSm + '" style="min-height:40px">' +
            '<i data-lucide="git-pull-request-arrow" class="w-3.5 h-3.5"></i>Solicitar traspaso</button>' +
        '</div>' +
      '</div>';
  }

  /** Pinta el resultado del paso previo (verde libre / rojo ya registrado). */
  function pfPintar(j) {
    var cont = document.getElementById('cv-pf-resultado');
    if (!cont) return;
    var c     = cfg() || { esAdmin: false, urls: {} };
    var cands = (j && j.candidatos) || [];
    var h     = '';

    if (!cands.length) {
      h += '<div data-ds-tone="success" class="rounded-xl border border-secondary/15 bg-surface p-3.5 flex flex-wrap items-center gap-2">' +
             '<i data-lucide="shield-check" data-ds-component="icon-tile" data-ds-accent="success" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>' +
             '<p data-ds-accent="success" data-ds-accent-role="text" class="text-[13px] font-bold flex-1 min-w-0">Libre: nadie lo está trabajando</p>' +
             '<span class="text-[11.5px] text-secondary">Sigue con el resto del formulario.</span>' +
           '</div>';
      if (j && j.cliente) {
        h += '<div data-ds-tone="special" class="rounded-xl border border-secondary/15 bg-surface p-3 flex flex-wrap items-center gap-2">' +
               '<i data-lucide="user-check" data-ds-component="icon-tile" data-ds-accent="special" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>' +
               '<p data-ds-accent="special" data-ds-accent-role="text" class="text-[12.5px] flex-1 min-w-0">No hay ninguna captación con ese teléfono, pero ' +
                 esc(j.cliente.nombre) + ' ya está en Clientes.</p>' +
             '</div>';
      }
    } else {
      var hayBloqueo = false;
      for (var i = 0; i < cands.length; i++) if (cands[i].nivel === 'bloqueo') hayBloqueo = true;
      h += '<div data-ds-tone="' + (hayBloqueo ? 'danger' : 'warning') + '" class="rounded-xl border-2 border-secondary/15 bg-surface p-3.5">' +
             '<div class="flex items-start gap-2">' +
               '<i data-lucide="alert-triangle" data-ds-component="icon-tile" data-ds-accent="' + (hayBloqueo ? 'danger' : 'warning') + '" data-ds-accent-role="icon" class="w-5 h-5 shrink-0 mt-0.5"></i>' +
               '<div class="min-w-0">' +
                 '<p data-ds-accent="' + (hayBloqueo ? 'danger' : 'warning') + '" data-ds-accent-role="text" class="text-[14px] font-bold">Este propietario ya está registrado</p>' +
                 '<p class="text-[12px] text-secondary mt-0.5">' + esc(cands.length) +
                   (cands.length === 1 ? ' coincidencia encontrada' : ' coincidencias encontradas') +
                   ' con ese nombre o ese teléfono.</p>' +
               '</div>' +
             '</div>' +
             '<div class="mt-2.5 space-y-2">' + cands.map(pfTarjeta).join('') + '</div>';
      if (hayBloqueo) {
        h += '<p data-ds-accent="danger" data-ds-accent-role="text" class="mt-2.5 text-[12px] font-semibold">No puedes dar de alta esta captación: ' +
               'ya la está trabajando otro comercial. Abre su ficha o solicita el traspaso.</p>' +
             (c.esAdmin
               ? '<div class="mt-2"><button type="button" data-cv-pf-forzar="1" ' +
                   'class="' + c.ui.buttonSecondarySm + '" style="min-height:40px">' +
                   '<i data-lucide="shield-check" class="w-3.5 h-3.5"></i>Forzar creación (administrador)</button></div>'
               : '');
      } else {
        h += '<div class="mt-2.5 flex flex-wrap items-center gap-2">' +
               '<button type="button" data-cv-pf-continuar="1" ' +
                 'class="' + c.ui.buttonDangerMd + '" style="min-height:40px">' +
                 '<i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>Continuar de todas formas</button>' +
               '<span class="text-[11.5px] text-secondary">Quedará registrado con tu nombre que has confirmado que no es la misma persona.</span>' +
             '</div>';
      }
      h += '</div>';
    }

    cont.innerHTML = h;
    if (window.lucide && typeof lucide.createIcons === 'function') { try { lucide.createIcons(); } catch (e) {} }
  }

  if (!window.__cvPreflightInit) {
    window.__cvPreflightInit = true;
    var pfCargando = false;

    function pfFin(btn, est) {
      pfCargando = false;
      if (btn) btn.disabled = false;
      if (est) est.textContent = '';
    }

    function pfComprobar() {
      var c = cfg();
      if (!c || !c.esNuevo || pfCargando) return;      // sin reenvíos concurrentes
      var d = pfDatos();
      var digitos = d.tel.replace(/\D/g, '');
      var internacional = /^\s*(\+|00\d)/.test(d.tel);
      if (/[^\d\s+().\-]/.test(d.tel)) {
        pfError('Un teléfono son solo números: quita las letras (puedes usar prefijo, espacios o guiones).');
        var tL = document.getElementById('cv-pf-tel'); if (tL) tL.focus();
        return;
      }
      if (digitos.length < (internacional ? 6 : 9)) {
        pfError(digitos.length
          ? 'Faltan dígitos: escribe el teléfono completo (9 cifras). Es lo que se compara con las captaciones y con Clientes.'
          : 'Escribe el teléfono: es lo que se compara con las captaciones y con Clientes.');
        var t0 = document.getElementById('cv-pf-tel'); if (t0) t0.focus();
        return;
      }
      pfError('');
      pfCargando = true;
      var btn = document.getElementById('cv-pf-comprobar');
      var est = document.getElementById('cv-pf-estado');
      if (btn) btn.disabled = true;
      if (est) est.textContent = 'Comprobando…';

      window.cvPost(c.urls.dupCheck, { tel1: d.tel, nombre: d.nombre, id: 0 }, function (j) {
        // Sin una lista de candidatos DE VERDAD no se puede afirmar que el
        // teléfono esté libre: una respuesta a medias diría «no hay nada» y
        // dejaría pasar justo el duplicado que este paso existe para evitar.
        if (!j || j.ok === false || !Array.isArray(j.candidatos)) {
          pfError('No se ha podido comprobar el teléfono, así que no se puede asegurar que esté libre. '
            + 'Vuelve a intentarlo antes de seguir.');
          return;
        }
        st.bloqueo = []; st.aviso = []; st.archivo = []; st.libre = [];
        (j.candidatos || []).forEach(function (cand) { if (st[cand.nivel]) st[cand.nivel].push(cand); });
        st.cliente        = j.cliente || null;
        st.clienteBuscado = !!j.cliente_buscado;
        st.confirmado = ''; st.forzado = '';
        var a = document.getElementById('cv-dup-token');        if (a) a.value = '';
        var b = document.getElementById('cv-dup-forzar-token'); if (b) b.value = '';
        pfPintar(j);
        var cands = j.candidatos || [];
        if (!cands.length) { st.popupFirma = ''; abrirFormulario(d.nombre, d.tel); return; }
        // Coincidencia en el paso previo: pop-up ADEMÁS del panel rojo. Con
        // `bloqueo` no ofrece continuar; con aviso/archivo/libre, «Continuar de
        // todas formas» dispara el mismo botón del panel (flujo dup_confirmar).
        st.popupFirma = dupFirma(cands);
        dupPopupDesde(cands, function () {
          var b2 = document.querySelector('[data-cv-pf-continuar]');
          if (b2) b2.click();
        }, d.tel);
      }, {
        // Si la petición no llega a responder, el paso previo NO abre el
        // formulario: mejor repetir la comprobación que dar por libre un
        // teléfono que no se ha podido comprobar.
        onFail: function () {
          pfError('No se ha podido comprobar el teléfono, así que no se puede asegurar que esté libre. '
            + 'Vuelve a intentarlo antes de seguir.');
        }
      }).then(function () { pfFin(btn, est); });
    }

    document.addEventListener('click', function (e) {
      var el = e.target && e.target.closest
        ? e.target.closest('#cv-pf-comprobar,[data-cv-pf-continuar],[data-cv-pf-forzar]') : null;
      if (!el) return;
      e.preventDefault();
      var c = cfg(); if (!c) return;
      var d = pfDatos();

      if (el.id === 'cv-pf-comprobar') { pfComprobar(); return; }

      // Continuar de todas formas: no hay bloqueo, pero sí aviso/archivo/libre.
      // Se pasa por el flujo de siempre (dup_confirmar) para que quede el token
      // y la constancia con nombre y apellidos en el historial.
      if (el.getAttribute('data-cv-pf-continuar')) {
        var ids = [].concat(st.aviso, st.archivo, st.libre).map(function (x) { return x.id; });
        var uno = st.aviso[0] || st.archivo[0] || st.libre[0] || null;
        el.disabled = true;
        window.cvPost(c.urls.dupConfirmar, {
          tel1: d.tel, nombre: d.nombre, ids: ids,
          campo: uno ? uno.campo : 'prop_tel1', pct: uno ? uno.pct : 0
        }, function (j) {
          if (!j || !j.token) { el.disabled = false; return; }
          st.confirmado = j.token;
          var t = document.getElementById('cv-dup-token'); if (t) t.value = j.token;
          abrirFormulario(d.nombre, d.tel);
        }).then(function () { el.disabled = false; });
        return;
      }

      // Bloqueo + administrador: forzar (dup_forzar). El servidor vuelve a
      // validar el token en captacion_save, aquí solo se abre el formulario.
      if (el.getAttribute('data-cv-pf-forzar')) {
        window.cvConfirm('Vas a crear una captación duplicada de una que ya está viva. Quedará registrado en el historial con tu nombre.', function () {
          var lista = st.bloqueo;
          window.cvPost(c.urls.dupForzar, {
            tel1: d.tel, nombre: d.nombre,
            ids: lista.map(function (x) { return x.id; }),
            campo: lista.length ? lista[0].campo : 'prop_tel1',
            pct: lista.length ? lista[0].pct : 100
          }, function (j) {
            if (!j || !j.token) return;
            st.forzado = j.token;
            var t = document.getElementById('cv-dup-forzar-token'); if (t) t.value = j.token;
            abrirFormulario(d.nombre, d.tel);
          });
        }, { title: '¿Forzar la creación?', okLabel: 'Sí, forzarla' });
        return;
      }
    });

    // Enter en cualquiera de los dos campos = pulsar Comprobar.
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = e.target;
      if (!t || t.id !== 'cv-pf-tel') return;
      e.preventDefault();
      pfComprobar();
    });

    // Si se cambia lo comprobado, el resultado deja de valer: hay que repetirlo.
    document.addEventListener('input', function (e) {
      var t = e.target;
      if (!t || t.id !== 'cv-pf-tel') return;
      pfError('');
      var b = cuerpo(), p = preflight();
      if (!p || p.getAttribute('data-cv-comprobado') !== '1') return;
      p.removeAttribute('data-cv-comprobado');
      if (b) b.setAttribute('hidden', 'hidden');
      var r = document.getElementById('cv-pf-resultado'); if (r) r.innerHTML = '';
      st.confirmado = ''; st.forzado = '';
      var a = document.getElementById('cv-dup-token');        if (a) a.value = '';
      var f2 = document.getElementById('cv-dup-forzar-token'); if (f2) f2.value = '';
    });
  }

  if (!window.__cvDupInit) {
    window.__cvDupInit = true;

    function esDisparador(el) {
      if (!el || !el.name) return false;
      if (!el.form || !el.form.classList || !el.form.classList.contains('cv-form')) return false;
      return DISPARAN.indexOf(el.name) !== -1;
    }
    document.addEventListener('input', function (e) {
      if (!esDisparador(e.target)) return;
      clearTimeout(timer);
      timer = setTimeout(function () { comprobar(false); }, 400);
    });
    document.addEventListener('change', function (e) {
      if (!esDisparador(e.target)) return;
      clearTimeout(timer);
      timer = setTimeout(function () { comprobar(false); }, 100);
    });

    // Casilla «No es la misma persona ni el mismo vehículo»
    document.addEventListener('change', function (e) {
      if (!e.target || e.target.id !== 'cv-dup-distinto') return;
      var c = cfg(); if (!c) return;
      var chk = e.target;
      if (!chk.checked) {
        st.confirmado = '';
        var t = document.getElementById('cv-dup-token'); if (t) t.value = '';
        actualizarGuardar();
        return;
      }
      var d = datosDup();
      d.ids = st.aviso.map(function (a) { return a.id; });
      d.campo = st.aviso.length ? st.aviso[0].campo : '';
      d.pct   = st.aviso.length ? st.aviso[0].pct : 0;
      window.cvPost(c.urls.dupConfirmar, d, function (j) {
        if (!j || !j.token) { chk.checked = false; actualizarGuardar(); return; }
        st.confirmado = j.token;
        var t = document.getElementById('cv-dup-token'); if (t) t.value = j.token;
        actualizarGuardar();
      });
    });

    // ── Traer al formulario los datos que Clientes ya tiene ─────────────────
    // Al vincular con un contacto existente, el propietario ES ese cliente: sus
    // datos (nombre, teléfonos, email, NIF, dirección, población, provincia,
    // CP) se vuelcan en el bloque Propietario en vez de hacerlos teclear otra
    // vez. Regla: lo VACÍO se rellena sin preguntar; lo que ya está escrito y
    // NO coincide no se pisa a la brava — se enseña la diferencia y decide el
    // comercial (puede que en Clientes esté el dato viejo).
    function etiquetaDe(nombre) {
      var el = campo(nombre);
      if (!el) return nombre;
      var lab = el.id ? document.querySelector('label[for="' + el.id + '"]') : null;
      if (!lab && el.closest) lab = el.closest('label');
      var t = lab ? String(lab.textContent || '').replace(/\s+/g, ' ').trim().replace(/\s*\*$/, '') : '';
      return t || nombre;
    }
    function ponerCampo(el, valor) {
      el.value = valor;
      try { el.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
      try { el.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {}
    }
    // ¿Es el mismo dato aunque esté escrito distinto? El teléfono que disparó la
    // coincidencia SIEMPRE va a diferir en formato («+34 600 11 22 33» frente a
    // «600112233») y sería absurdo presentarlo como discrepancia; con el NIF y
    // el código postal pasa igual (puntos, guiones, mayúsculas).
    function mismoDato(nombre, a, b) {
      if (/^prop_tel/.test(nombre)) {
        var soloDig = function (s) { return String(s).replace(/\D+/g, '').replace(/^0+/, '').replace(/^34(?=\d{9}$)/, ''); };
        return soloDig(a) === soloDig(b);
      }
      var norm = function (s) { return String(s).replace(/\s+/g, ' ').trim().toLowerCase(); };
      if (nombre === 'prop_nif' || nombre === 'codigo_postal') {
        return norm(a).replace(/[.\-\s]/g, '') === norm(b).replace(/[.\-\s]/g, '');
      }
      return norm(a) === norm(b);
    }
    function volcarCliente(datos, nombreCliente) {
      datos = datos || {};
      var puestos = [], choques = [];
      Object.keys(datos).forEach(function (k) {
        var el = campo(k);
        if (!el || el.type === 'hidden') return;           // el admin puede haber ocultado el campo
        var nuevo = String(datos[k] === null || datos[k] === undefined ? '' : datos[k]).trim();
        if (nuevo === '') return;
        var actual = String(el.value || '').trim();
        if (actual === '') { ponerCampo(el, nuevo); puestos.push(etiquetaDe(k)); return; }
        if (!mismoDato(k, actual, nuevo)) {
          choques.push({ el: el, etiqueta: etiquetaDe(k), actual: actual, nuevo: nuevo });
        }
      });
      if (window.cvCamposCond) { try { window.cvCamposCond(); } catch (e) {} }

      var quien = nombreCliente ? '«' + nombreCliente + '»' : 'la ficha de Clientes';
      if (puestos.length) {
        window.cvToast('Datos del propietario traídos de ' + quien + ': ' + puestos.join(', ') + '.', 'success');
      }
      if (!choques.length) {
        if (!puestos.length) window.cvToast('Vinculado. Los datos del propietario ya coincidían con ' + quien + '.', 'success');
        return;
      }
      var lista = choques.map(function (ch) {
        return '<li class="mt-1"><strong>' + esc(ch.etiqueta) + '</strong>: tienes «' + esc(ch.actual) +
               '» y en Clientes consta «' + esc(ch.nuevo) + '».</li>';
      }).join('');
      window.cvConfirm(
        'Estos datos no coinciden con ' + esc(quien) + ':<ul class="mt-1 list-disc pl-4">' + lista + '</ul>' +
        '<span class="block mt-2">¿Los sustituyo por los de Clientes? Lo que has escrito se perderá.</span>',
        function () {
          choques.forEach(function (ch) { ponerCampo(ch.el, ch.nuevo); });
          if (window.cvCamposCond) { try { window.cvCamposCond(); } catch (e) {} }
          window.cvToast('Datos sustituidos por los de ' + quien + '.', 'success');
        },
        { title: 'Datos distintos a los de Clientes', danger: false, okLabel: 'Sí, usar los de Clientes' }
      );
    }

    // Botones del panel (delegación: el panel se repinta constantemente)
    document.addEventListener('click', function (e) {
      var el = e.target && e.target.closest ? e.target.closest('[data-cv-nav],[data-cv-traspaso],[data-cv-forzar],[data-cv-reactivar],[data-cv-reclamar],[data-cv-cliente],[data-cv-cliente-crear]') : null;
      if (!el) return;
      var c = cfg(); if (!c) return;
      e.preventDefault();

      var url = el.getAttribute('data-cv-nav');
      if (url) {
        // Solo las vistas del propio módulo (router.php) se cargan por HTMX.
        // Las páginas completas del core (admin.php, p. ej. la ficha del
        // cliente) van con navegación real: metidas en #main-content
        // reinyectan los <script data-fragment-script="captacion-vehiculos-form-1"> del layout y provocan el error
        // «handleSidebarRevalidate has already been declared».
        if (url.indexOf('router.php') === 0 && window.htmx) {
          htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
        } else {
          window.location.href = url;
        }
        return;
      }
      var tras = el.getAttribute('data-cv-traspaso');
      if (tras) {
        window.cvConfirm('Se avisará al comercial que la lleva y al administrador para que decidan.', function () {
          window.cvPost(c.urls.traspaso, { id: tras, motivo: 'Solicitado desde el alta de una captación duplicada.' });
        }, { title: '¿Solicitar el traspaso?', danger: false, okLabel: 'Sí, solicitarlo' });
        return;
      }
      var forz = el.getAttribute('data-cv-forzar');
      if (forz) {
        window.cvConfirm('Vas a crear una captación duplicada de una que ya está viva. Quedará registrado en el historial con tu nombre.', function () {
          var d = datosDup();
          var lista = [];
          try { lista = JSON.parse(forz) || []; } catch (err) { lista = []; }
          d.ids = lista.map(function (x) { return x.id; });
          d.campo = lista.length ? lista[0].campo : '';
          d.pct   = lista.length ? lista[0].pct : 100;
          window.cvPost(c.urls.dupForzar, d, function (j) {
            if (!j || !j.token) return;
            st.forzado = j.token;
            var t = document.getElementById('cv-dup-forzar-token'); if (t) t.value = j.token;
            actualizarGuardar();
          });
        }, { title: '¿Forzar la creación?', okLabel: 'Sí, forzarla' });
        return;
      }
      var rea = el.getAttribute('data-cv-reactivar');
      if (rea) {
        window.cvConfirm('La captación archivada volverá al pipeline asignada a ti.', function () {
          window.cvPost(c.urls.reactivar, { id: rea, destino: 'previo' }, function (j) {
            if (j && j.ok !== false && window.htmx) {
              htmx.ajax('GET', 'router.php?view=capt_ficha&id=' + rea, { target: '#main-content', swap: 'innerHTML' });
            }
          });
        }, { title: '¿Reactivar y asignártela?', danger: false, okLabel: 'Sí, reactivarla' });
        return;
      }
      var rec = el.getAttribute('data-cv-reclamar');
      if (rec) {
        window.cvConfirm('La captación liberada pasará a ser tuya.', function () {
          window.cvPost(c.urls.reclamar, { id: rec }, function (j) {
            if (j && j.ok !== false && window.htmx) {
              htmx.ajax('GET', 'router.php?view=capt_ficha&id=' + rec, { target: '#main-content', swap: 'innerHTML' });
            }
          });
        }, { title: '¿Reclamar esta captación?', danger: false, okLabel: 'Sí, reclamarla' });
        return;
      }
      // Crear el contacto en Clientes con los datos ya tecleados. Solo tiene
      // sentido con la captación guardada: cliente_convertir lee la ficha.
      if (el.getAttribute('data-cv-cliente-crear')) {
        if (!(c.id > 0)) {
          window.cvToast('Guarda primero la captación: el contacto se crea desde su ficha con estos mismos datos.', 'info');
          return;
        }
        el.disabled = true;
        window.cvPost(c.urls.clienteConvertir, { id: c.id, captacion_id: c.id }, function (j) {
          el.disabled = false;
          if (!j || j.ok !== true) return;                 // cvPost ya muestra el error real
          // La URL de la ficha del cliente la da el servidor (cv_cliente_url):
          // la vista de detalle del core necesita `modo=detalle`, sin él se abre
          // el listado. Se deja un respaldo por si una respuesta antigua no la trae.
          st.cliente = { id: j.cliente_id, nombre: j.cliente_nombre || valorDe('prop_nombre'),
                         url: j.cliente_url || ('admin.php?view=clientes&modo=detalle&id=' + j.cliente_id + '&tab=vista_general') };
          var sel = campo('cliente_id');
          if (sel) { sel.value = j.cliente_id; sel.dispatchEvent(new Event('change', { bubbles: true })); }
          pintarPanel(null);
          window.cvToast(j.msg || 'Contacto creado en Clientes.', 'success');
        });
        return;
      }
      var cli = el.getAttribute('data-cv-cliente');
      if (cli) {
        var sel = campo('cliente_id');
        if (sel) { sel.value = cli; sel.dispatchEvent(new Event('change', { bubbles: true })); }
        var nombreCli = (st.cliente && st.cliente.nombre) ? st.cliente.nombre : '';
        if (c.id > 0) {
          // Con la captación guardada manda el servidor: devuelve los datos del
          // cliente recién leídos de su ficha (más fiables que los que trajo la
          // comprobación de duplicados, que pueden ser de hace un rato).
          window.cvPost(c.urls.clienteVincular, { id: c.id, cliente_id: cli }, function (j) {
            if (!j || j.ok === false) return;
            volcarCliente(j.datos || (st.cliente && st.cliente.datos), j.cliente_nombre || nombreCli);
          });
        } else {
          // Alta nueva: la captación aún no existe, así que el vínculo viaja en
          // el formulario y los datos son los que ya trajo `dup_check`.
          window.cvToast('Cliente vinculado en el formulario. Se guardará con la captación.', 'success');
          volcarCliente(st.cliente && st.cliente.datos, nombreCli);
        }
        return;
      }
    });
  }

  // ── Errores del servidor: llevar al campo y abrir su sección ──────────────
  //    Los bloques son <details>; si el campo con error está en uno cerrado, el
  //    mensaje inline no se ve y el alta parece haberse perdido sin motivo.
  if (!window.__cvIrCampoInit) {
    window.__cvIrCampoInit = true;
    function irACampo(nombre) {
      var el = campo(nombre);
      if (!el) return;
      var det = el.closest ? el.closest('details') : null;
      if (det && !det.open) det.open = true;
      var cuerpo = document.getElementById('cv-form-cuerpo');
      if (cuerpo) cuerpo.removeAttribute('hidden');
      try { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
      setTimeout(function () { try { el.focus(); } catch (e) {} }, 180);
    }
    document.addEventListener('click', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('[data-cv-ir-campo]') : null;
      if (!a) return;
      e.preventDefault();
      irACampo(a.getAttribute('data-cv-ir-campo'));
    });
    // Al repintar con errores, abrir la sección del primero y llevar el foco.
    (function () {
      var caja = document.getElementById('cv-form-errores');
      if (!caja) return;
      var primero = caja.querySelector('[data-cv-ir-campo]');
      if (primero) setTimeout(function () { irACampo(primero.getAttribute('data-cv-ir-campo')); }, 60);
    })();
  }

  // ── Campos obligatorios dentro de una sección cerrada ─────────────────────
  //    Los bloques son <details>: si el usuario cierra el que contiene un campo
  //    vacío con *, el navegador no puede enfocarlo y el envío se quedaría
  //    bloqueado EN SILENCIO. Al primer «invalid» (fase de captura, síncrono)
  //    se reabre la sección.
  if (!window.__cvRequiredSectionInit) {
    window.__cvRequiredSectionInit = true;
    document.addEventListener('invalid', function (e) {
      var el = e.target;
      if (!el || !el.form || !el.form.classList || !el.form.classList.contains('cv-form')) return;
      var det = el.closest ? el.closest('details') : null;
      if (det && !det.open) det.open = true;
    }, true);
  }

  // ── Enter → siguiente campo (solo dentro de form.cv-form) ─────────────────
  if (!window.__cvEnterNextInit) {
    window.__cvEnterNextInit = true;
    var MOVIBLES = ['text', 'number', 'email', 'tel', 'url', 'search', 'date', 'time', 'datetime-local'];

    function campos(f) {
      return Array.prototype.slice.call(f.querySelectorAll('input, select, textarea, button')).filter(function (el) {
        if (el.disabled || el.readOnly) return false;
        if (el.type === 'hidden') return false;
        if (el.closest('[hidden]')) return false;
        if (el.tabIndex < 0) return false;
        if (el.offsetParent === null && el.type !== 'date') return false;
        return true;
      });
    }

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = e.target;
      if (!t || !t.form || !t.form.classList || !t.form.classList.contains('cv-form')) return;
      var f = t.form, tag = (t.tagName || '').toUpperCase();

      if (tag === 'TEXTAREA') {
        if (e.ctrlKey || e.metaKey) { e.preventDefault(); f.requestSubmit ? f.requestSubmit() : f.submit(); }
        return;                                  // Enter normal: salto de línea
      }
      var movible = tag === 'INPUT' && MOVIBLES.indexOf((t.type || 'text').toLowerCase()) !== -1;
      if (tag !== 'SELECT' && !movible) return;

      e.preventDefault();
      var fs = campos(f), idx = fs.indexOf(t);
      if (idx === -1) return;
      for (var i = idx + 1; i < fs.length; i++) {
        var next = fs[i], nt = (next.tagName || '').toUpperCase();
        if (nt === 'BUTTON') {
          if (next.type === 'submit' && !next.disabled) { f.requestSubmit ? f.requestSubmit(next) : f.submit(); return; }
          continue;
        }
        next.focus();
        if (nt === 'INPUT' && typeof next.select === 'function') next.select();
        return;
      }
      if (!f.querySelector('#cv-guardar[disabled]')) { f.requestSubmit ? f.requestSubmit() : f.submit(); }
    }, true);
  }

  // ── Borrador automático ───────────────────────────────────────────────────
  function serializar(f) {
    var out = {};
    Array.prototype.slice.call(f.elements).forEach(function (el) {
      var n = el.name;
      if (!n || n === 'dup_token' || n === 'dup_forzar_token' || n === 'id') return;
      if (n.slice(-2) === '[]') return;                       // multiselect/galería
      var t = (el.type || '').toLowerCase();
      if (t === 'file' || t === 'submit' || t === 'button') return;
      if (t === 'checkbox') { out[n] = el.checked ? (el.value || '1') : '0'; return; }
      if (t === 'radio') { if (el.checked) out[n] = el.value; return; }
      if (t === 'hidden' && Object.prototype.hasOwnProperty.call(out, n)) return;
      out[n] = el.value;
    });
    return out;
  }
  function rellenar(f, datos) {
    Object.keys(datos || {}).forEach(function (n) {
      var els = f.querySelectorAll('[name="' + n.replace(/"/g, '\\"') + '"]');
      for (var i = 0; i < els.length; i++) {
        var el = els[i], t = (el.type || '').toLowerCase();
        if (t === 'file') continue;
        if (t === 'checkbox') { el.checked = String(datos[n]) !== '0' && String(datos[n]) !== ''; continue; }
        if (t === 'radio') { el.checked = String(el.value) === String(datos[n]); continue; }
        if (t === 'hidden') continue;
        el.value = datos[n];
      }
    });
    if (window.cvCamposCond) window.cvCamposCond();
  }
  function marcarEstado(txt) {
    var e = document.getElementById('cv-borrador-estado');
    if (e) e.textContent = txt || '';
  }
  function guardarBorrador(remoto) {
    var c = cfg(), f = form();
    if (!c || !f || !c.esNuevo) return;
    var datos = serializar(f);
    var vacio = Object.keys(datos).every(function (k) { return !datos[k] || datos[k] === '0'; });
    if (vacio) return;
    var sobre = { guardado_en: new Date().toISOString(), campos: datos };
    try { window.localStorage.setItem(LS_KEY, JSON.stringify(sobre)); } catch (e) {}
    marcarEstado('Borrador guardado en este equipo');
    if (remoto) {
      // `silent`: el borrador se guarda solo cada pocos segundos y no debe
      // hablar por pantalla, ni para bien ni para mal. Si el servidor falla, la
      // copia de este equipo sigue estando y el estado lo refleja.
      window.cvPost(c.urls.borrador, { payload: JSON.stringify(datos), captacion_id: 0 }, function (j) {
        marcarEstado(j && j.ok !== false
          ? 'Borrador guardado también en el servidor'
          : 'Borrador guardado en este equipo');
      }, { silent: true, aceptaVistaHtml: true });
    }
  }
  function borrarBorrador() {
    var c = cfg();
    try { window.localStorage.removeItem(LS_KEY); } catch (e) {}
    if (c) window.cvPost(c.urls.borrador, { vaciar: 1 }, null, { silent: true, aceptaVistaHtml: true });
    marcarEstado('');
  }

  if (!window.__cvBorradorInit) {
    window.__cvBorradorInit = true;
    var dirty = false;
    document.addEventListener('input', function (e) {
      if (e.target && e.target.form && e.target.form.classList && e.target.form.classList.contains('cv-form')) dirty = true;
    });
    setInterval(function () {
      if (!dirty || !form()) return;
      dirty = false;
      guardarBorrador(true);
    }, 15000);
    window.addEventListener('beforeunload', function () {
      if (!form()) return;
      guardarBorrador(false);
      var c = cfg();
      if (c && c.esNuevo && navigator.sendBeacon) {
        try {
          var fd = new FormData();
          fd.append('payload', JSON.stringify(serializar(form())));
          navigator.sendBeacon(c.urls.borrador + '&ajax=1', fd);
        } catch (e) {}
      }
    });
    // Al enviar, el borrador ha cumplido: si el servidor devuelve errores, la
    // vista se repinta con `old` y no se pierde nada.
    document.addEventListener('submit', function (e) {
      if (e.target && e.target.classList && e.target.classList.contains('cv-form')) borrarBorrador();
    });
    document.addEventListener('click', function (e) {
      var el = e.target && e.target.closest ? e.target.closest('#cv-borrador-restaurar, #cv-borrador-descartar') : null;
      if (!el) return;
      e.preventDefault();
      var bar = document.getElementById('cv-borrador-bar');
      if (el.id === 'cv-borrador-restaurar') {
        var datos = window.__cvBorradorPendiente || null;
        if (datos && form()) rellenar(form(), datos);
        window.cvToast('Borrador restaurado.', 'success');
        setTimeout(function () { comprobar(true); }, 50);
      } else {
        borrarBorrador();
        window.cvToast('Borrador descartado.', 'success');
      }
      window.__cvBorradorPendiente = null;
      if (bar) bar.setAttribute('hidden', 'hidden');
    });
  }

  // ── Arranque por instancia (sobrevive a los swaps de HTMX) ────────────────
  function iniciar() {
    var r = root(), f = form();
    if (!r || !f || r.getAttribute('data-cv-listo') === '1') return;
    r.setAttribute('data-cv-listo', '1');

    var c = cfg() || {};
    if (c.esNuevo) {
      var local = null, cuando = '';
      try {
        var raw = window.localStorage.getItem(LS_KEY);
        if (raw) {
          var sobre = JSON.parse(raw);
          if (sobre && sobre.campos) {
            local = sobre.campos;
            cuando = sobre.guardado_en ? 'de ' + new Date(sobre.guardado_en).toLocaleString('es-ES') : '';
          }
        }
      } catch (e) { local = null; }
      if (!local && c.borrador && c.borrador.campos) {
        local = c.borrador.campos;
        cuando = c.borrador.guardado_en ? 'de ' + c.borrador.guardado_en + ' (guardado en el servidor)' : '';
      }
      if (local) {
        window.__cvBorradorPendiente = local;
        var bar = document.getElementById('cv-borrador-bar');
        var cnd = document.getElementById('cv-borrador-cuando');
        if (cnd) cnd.textContent = cuando;
        if (bar) bar.removeAttribute('hidden');
      }
    }
    // Primera comprobación: en edición ya hay datos en pantalla.
    setTimeout(function () { comprobar(true); }, 150);
  }

  if (!window.__cvFormBootInit) {
    window.__cvFormBootInit = true;
    document.addEventListener('htmx:afterSwap', function () { setTimeout(iniciar, 0); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
  else iniciar();
})();
</script>

<script data-fragment-script="cv-guide-steps-form">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.form = [
<?php if (!$isEdit): /* el paso previo solo existe en el alta */ ?>
  { sel: '#cv-preflight', title: 'Primero: comprobar el teléfono', text: 'Al pulsar Nueva captación no se abre el formulario entero: lo primero y lo único que se pide es el teléfono del propietario, con el botón Comprobar (o pulsando Enter en el campo). Es obligatorio: hasta que no compruebas, el resto del formulario no aparece. Así nadie se pasa media hora rellenando un lead que ya está trabajando un compañero.' },
  { sel: '#cv-pf-resultado', title: 'Qué te dice la comprobación', text: 'Verde «Libre: nadie lo está trabajando»: se abre el resto del formulario con el teléfono ya puesto y el foco en el nombre del propietario. Rojo «Este propietario ya está registrado»: verás por cada coincidencia qué comercial la gestiona y desde qué fecha, el vehículo, la plataforma de origen, el estado actual, la fecha de alta y el último contacto con su resultado, con botones para ver la ficha existente o solicitar el traspaso. Si la coincidencia no es un bloqueo (archivada, liberada o posible duplicado) puedes «Continuar de todas formas», y esa confirmación queda registrada con tu nombre. Si sí es un bloqueo, solo el administrador puede forzarla. Si cambias el teléfono después de comprobar, el formulario se vuelve a cerrar: hay que comprobar de nuevo.' },
<?php endif; ?>
  { sel: null, title: 'Alta y edición de una captación', text: 'Aquí se registra una oportunidad de compra. Los campos y su orden salen de Configuración → Campos y bloques, así que si tu concesionario añade o quita campos, este formulario cambia solo. No hace falta rellenarlo todo de golpe: lo mínimo son el nombre y el teléfono del propietario, que es lo primero que se pide; matrícula, plataforma y el resto se completan después desde la ficha, bloque a bloque (la matrícula sí hará falta para pasar el vehículo a inventario).' },
  { sel: '#cv-dup-panel', title: 'Control de duplicados en vivo', text: 'Al terminar de escribir el teléfono o la matrícula se comprueba al instante si esa oportunidad ya la lleva alguien, sin esperar a guardar. Reconoce el mismo teléfono con o sin prefijo, con espacios, puntos o guiones, y la misma matrícula escrita distinto o con caracteres que se confunden al teclear (0 y O, 1 e I, 8 y B, 5 y S, 2 y Z).' },
  { sel: '#cv-dup-panel', title: 'Qué significa cada aviso', text: 'Rojo: ya la trabaja otro comercial desde una fecha concreta. No se puede guardar; puedes abrir su ficha o pedir el traspaso. Ámbar: posible duplicado con su porcentaje de coincidencia; tienes que confirmar expresamente que no es la misma persona ni el mismo vehículo, y esa confirmación queda registrada con tu nombre. Azul: existe en el archivo, con el resumen de lo que ya se habló, para reactivarla en vez de empezar de cero. Gris: está liberada y puedes reclamarla.' },
  { sel: '#cv-dup-panel', title: 'El propietario y Clientes', text: 'Mientras escribes el teléfono se comprueba también si esa persona ya está en el módulo de Clientes. Si está, puedes vincularla a la captación con un clic. Si no está, aparece «Crear cliente con estos datos» para darla de alta con el nombre, los teléfonos, el email, el NIF y la dirección ya rellenos, sin teclearlo dos veces.' },
  { sel: '#cv-borrador-bar', title: 'Borrador automático', text: 'Lo que escribes se guarda solo cada pocos segundos, en este equipo y también en el servidor. Si cierras sin querer o se va la conexión, al volver te ofrece recuperar lo que tenías a medias.' },
  { sel: '#cv-guardar', title: 'Guardar', text: 'Los campos obligatorios llevan asterisco; si falta alguno, se abre la sección donde está y se marca en rojo. El botón se queda bloqueado mientras haya un duplicado que impida guardar. Al crear la captación se te asigna a ti, se genera la tarea de primer contacto y todo cambio posterior queda en el historial.' }
];
</script>
<?= cv_guide_engine_js() ?>
