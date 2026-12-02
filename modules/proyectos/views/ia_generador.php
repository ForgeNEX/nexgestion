<?php
/**
 * PROYECTOS · views/ia_generador.php — vista proyectos_ia (⭐ FUNCIÓN PRINCIPAL).
 *
 * Generador de proyectos con IA en dos columnas:
 *  - IZQUIERDA: entrada/chat. Textarea «Describe el proyecto…» + params (plazo,
 *    equipo) → ia_generar. Con un borrador activo, historial de iteraciones +
 *    caja para iterar en lenguaje natural → ia_iterar.
 *  - DERECHA: previsualización EDITABLE del plan (Alpine, el draft JSON vive en
 *    x-data): resumen honesto (tipo, estimación, avisos, motor heurístico/LLM),
 *    iniciativas → listas → tareas con horas editables inline (añadir/quitar en
 *    cliente) e hitos. Acciones: [Confirmar y crear proyecto] (mini-form
 *    cliente+responsable+fecha → ia_confirmar con el draft editado en un hidden),
 *    [Guardar como plantilla] (ia_plantilla), [Descartar] (ia_descartar).
 *  - Lista de borradores anteriores del usuario (retomar/descartar).
 *
 * El draft activo puede venir por ?draft=N. Estado vacío elegante sin draft.
 * Contrato: fetch (pjPost) SIN cabecera HX-Request para recibir JSON; el
 * mini-form de confirmación se envía por HTMX para honrar el HX-Redirect.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/ai.php';
pj_require('ver');

$flash = $module_action_result ?? null;
$hoy   = date('Y-m-d');
$uid   = pj_current_user_id();

// ── Borrador activo (?draft=N) ──────────────────────────────────────────────
$activeId    = (int)($_GET['draft'] ?? 0);
$draftObj    = null;
$descripcion = '';
$historial   = [];
if ($activeId > 0) {
    $row = pj_fetch('pj_ia_drafts', $activeId);
    if ($row && ($row['estado'] ?? '') === 'borrador') {
        $dec = json_decode((string)($row['draft'] ?? ''), true);
        if (is_array($dec) && pj_ai_validar_estructura($dec)) {
            $draftObj    = $dec;
            $descripcion = (string)($row['descripcion'] ?? '');
            $params      = json_decode((string)($row['params'] ?? ''), true);
            if (is_array($params) && !empty($params['historial']) && is_array($params['historial'])) {
                $historial = array_values(array_map('strval', $params['historial']));
            }
        }
    }
    if ($draftObj === null) $activeId = 0; // el borrador no existe / no es válido
}

// ── Borradores anteriores del usuario (estado borrador) ─────────────────────
$prev = [];
try {
    $stP = $pdo->prepare("SELECT id, descripcion, motor, estado, updated_at FROM pj_ia_drafts
                          WHERE estado = 'borrador' AND (user_id = ? OR user_id IS NULL)
                          ORDER BY updated_at DESC, id DESC LIMIT 25");
    $stP->execute([$uid]);
    foreach ($stP->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((int)$r['id'] === $activeId) continue;
        $prev[] = $r;
    }
} catch (Throwable $e) { $prev = []; }

$aiOn     = pj_ai_available();
$clientes = pj_clients_options();
$usuarios = pj_users_options();

// ── Estado inicial del componente Alpine (JSON embebido; s() lo escapa) ─────
$draftJs     = $draftObj !== null ? json_encode($draftObj, JSON_UNESCAPED_UNICODE) : 'null';
$historialJs = json_encode($historial ?: [], JSON_UNESCAPED_UNICODE);

$xdata = '{'
    . 'draftId:' . ($activeId ?: 'null') . ','
    . 'draft:' . $draftJs . ','
    . 'historial:' . $historialJs . ','
    . 'aiAvailable:' . ($aiOn ? 'true' : 'false') . ','
    . "texto:'',plazo:'',devs:'',instruccion:'',"
    . 'generating:false,iterating:false,showConfirm:false,'
    . "confirmInicio:'" . $hoy . "',"
    . 'generar(){var t=this.texto.trim();if(!t){window.pjToast(\'Describe primero el proyecto que necesitas.\',\'error\');return;}this.generating=true;var s=this;'
    . 'window.pjPost(\'router.php?view=proyectos_ia&action=ia_generar\',{texto:t,plazo_semanas:this.plazo,devs:this.devs},function(j){s.generating=false;if(j&&j.ok){s.draft=j.draft;s.draftId=j.draft_id;s.historial=[\'Generación inicial desde la descripción.\'];try{history.replaceState({},\'\',\'router.php?view=proyectos_ia&draft=\'+j.draft_id);}catch(e){}}});},'
    . 'iterar(){var i=this.instruccion.trim();if(!i){window.pjToast(\'Escribe qué quieres cambiar.\',\'error\');return;}if(!this.draftId){window.pjToast(\'No hay borrador activo.\',\'error\');return;}this.iterating=true;var s=this;'
    . 'window.pjPost(\'router.php?view=proyectos_ia&action=ia_iterar\',{draft_id:this.draftId,instruccion:i,draft_json:JSON.stringify(this.draft)},function(j){s.iterating=false;if(j&&j.ok){s.draft=j.draft;s.historial.push(i+(j.mensaje?\' — \'+j.mensaje:\'\'));s.instruccion=\'\';}});},'
    . 'addTarea(l){l.tareas.push({titulo:\'Nueva tarea\',horas:2,offset_dias:0,duracion_dias:1,depende_de:[],subtareas:[]});},'
    . 'addIniciativa(){this.draft.iniciativas.push({nombre:\'Nueva fase\',color:\'slate\',listas:[{nombre:\'Tareas\',tareas:[]}]});},'
    . 'totalHoras(){var n=0;if(!this.draft)return 0;this.draft.iniciativas.forEach(function(x){(x.listas||[]).forEach(function(l){(l.tareas||[]).forEach(function(t){n+=parseFloat(t.horas)||0;});});});return Math.round(n*10)/10;},'
    . 'nTareas(){var n=0;if(!this.draft)return 0;this.draft.iniciativas.forEach(function(x){(x.listas||[]).forEach(function(l){n+=(l.tareas||[]).length;});});return n;},'
    . 'tipoLabel(){var m={web:\'Web\',ecommerce:\'Tienda online\',crm:\'Implantación CRM\',automatizacion:\'Automatización de procesos\',app:\'App móvil\',marketing:\'Campaña de marketing\',general:\'Proyecto\'};return (this.draft&&m[this.draft.tipo])||\'Proyecto\';},'
    . 'motorLabel(){return (this.draft&&this.draft.motor===\'llm\')?\'generado por IA (DeepSeek)\':\'planificador heurístico\';},'
    . 'openConfirm(){if(!this.draft)return;this.confirmInicio=(this.draft&&this.draft.fecha_inicio)||\'' . $hoy . '\';this.showConfirm=true;},'
    . 'guardarPlantilla(){if(!this.draft)return;window.pjPost(\'router.php?view=proyectos_ia&action=ia_plantilla\',{draft_id:this.draftId,draft_json:JSON.stringify(this.draft),nombre:(this.draft.titulo_sugerido||\'\')},function(j){});},'
    . 'descartar(id,activo){var s=this;window.pjConfirm(\'Se descartará este borrador de plan. Esta acción no se puede deshacer.\',function(){window.pjPost(\'router.php?view=proyectos_ia&action=ia_descartar\',{draft_id:id},function(j){if(j&&j.ok){if(activo){s.draft=null;s.draftId=null;s.historial=[];try{history.replaceState({},\'\',\'router.php?view=proyectos_ia\');}catch(e){}}else{var el=document.getElementById(\'pj-draft-\'+id);if(el)el.remove();}}});},{title:\'Descartar borrador\',okLabel:\'Sí, descartar\'});}'
    . '}';
?>
<div data-module-root="proyectos" x-data="<?= s($xdata) ?>">
  <style>[x-cloak]{display:none!important}</style>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>

  <?= pj_page_header('sparkles', 'Generador de proyectos con IA',
        'Describe el proyecto en lenguaje natural y obtén un plan completo, editable y listo para crear',
        '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold border '
        . ($aiOn ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-amber-50 text-amber-700 border-amber-200') . '">'
        . '<i data-lucide="' . ($aiOn ? 'sparkles' : 'cpu') . '" class="w-3.5 h-3.5"></i>'
        . ($aiOn ? 'IA generativa (DeepSeek)' : 'Modo heurístico') . '</span>'
        . pj_guide_button('ia_generador')) ?>

  <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">
    <!-- ══ IZQUIERDA · entrada + iteraciones ═══════════════════════════════ -->
    <div class="lg:col-span-2 space-y-4">
      <!-- Entrada / generación -->
          <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Equipo (devs)</label>
            <input type="number" x-model="devs" min="1" step="1" placeholder="auto"
                   class="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px] focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400">
          </div>
          <button type="button" @click="generar()" :disabled="generating"
                  class="ml-auto inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 disabled:opacity-60">
            <i data-lucide="sparkles" class="w-3.5 h-3.5" x-show="!generating"></i>
            <svg x-show="generating" x-cloak class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"/><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span x-text="generating ? 'Generando…' : 'Generar plan'"></span>
          </button>
        </div>
        <p class="text-[11px] text-secondary mt-2 leading-snug">
          <span x-show="aiAvailable">El plan se genera con IA y puedes iterarlo en lenguaje natural. </span>
          <span x-show="!aiAvailable" x-cloak>Sin clave de IA se usa el planificador heurístico interno (offline y siempre disponible). </span>
          El motor detecta el tipo de proyecto, el plazo y el equipo del propio texto.
        </p>
      </div>

      <?php if ($descripcion !== ''): ?>
      <div class="bg-slate-50 rounded-xl border border-slate-200 p-4" x-show="draft">
        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1">Descripción original</p>
        <p class="text-[12.5px] text-secondary leading-snug"><?= s($descripcion) ?></p>
      </div>
      <?php endif; ?>

      <!-- Iteración en lenguaje natural -->
      <div id="pj-guide-iterar" class="bg-surface rounded-xl border border-slate-200 p-4" x-show="draft" x-cloak>
        <h2 class="text-[13px] font-bold text-primary flex items-center gap-2 mb-2">
          <i data-lucide="messages-square" class="w-4 h-4 text-indigo-600"></i>Ajusta el plan hablando</h2>

        <div class="space-y-1.5 mb-3 max-h-56 overflow-y-auto pr-1">
          <template x-for="(h,hi) in historial" :key="hi">
            <div class="flex items-start gap-2 text-[12px]">
              <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> w-5 h-5 flex justify-center shrink-0 mt-0.5">
                <i data-lucide="corner-down-right" class="w-3 h-3 text-indigo-500"></i></span>
              <p class="text-secondary leading-snug" x-text="h"></p>
            </div>
          </template>
          <p x-show="!historial.length" class="text-[11.5px] text-slate-400">Aún no has iterado este plan.</p>
        </div>

        <div class="flex items-end gap-2">
          <textarea x-model="instruccion" rows="2" @keydown.enter.meta.prevent="iterar()"
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-[12.5px] focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400"
                    placeholder="Ej.: añade una fase de pruebas · acórtalo a 4 semanas · quita el blog · añade 1 desarrollador"></textarea>
          <button type="button" @click="iterar()" :disabled="iterating"
                  class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 text-[12.5px] font-semibold text-primary hover:bg-slate-50 disabled:opacity-60">
            <i data-lucide="send" class="w-3.5 h-3.5" x-show="!iterating"></i>
            <svg x-show="iterating" x-cloak class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"/><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span x-text="iterating ? '…' : 'Enviar'"></span>
          </button>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-1.5">Ctrl/Cmd + Enter para enviar. Entiende: añadir/quitar fases, acortar/alargar plazo, cambiar el equipo, renombrar y detallar.</p>
      </div>

      <!-- Borradores anteriores -->
      <?php if ($prev): ?>
      <div id="pj-guide-borradores" class="bg-surface rounded-xl border border-slate-200 p-4">
        <h2 class="text-[13px] font-bold text-primary flex items-center gap-2 mb-2">
          <i data-lucide="history" class="w-4 h-4 text-indigo-600"></i>Borradores anteriores</h2>
        <ul class="space-y-2">
          <?php foreach ($prev as $r):
              $rid = (int)$r['id'];
              $mot = ($r['motor'] ?? 'heuristico') === 'llm' ? 'IA' : 'Heurístico';
              $desc = mb_strlen((string)$r['descripcion']) > 110 ? mb_substr((string)$r['descripcion'], 0, 110) . '…' : (string)$r['descripcion'];
          ?>
          <li id="pj-draft-<?= $rid ?>" class="flex items-start gap-2 rounded-lg border border-slate-200 p-2.5 hover:border-indigo-300 transition-colors">
            <div class="flex-1 min-w-0">
              <p class="text-[12px] text-primary leading-snug"><?= s($desc) ?></p>
              <p class="text-[10.5px] text-slate-400 mt-0.5">
                <span class="inline-flex items-center gap-1"><i data-lucide="cpu" class="w-3 h-3"></i><?= s($mot) ?></span>
                · <?= s(pj_date_es(substr((string)$r['updated_at'], 0, 10))) ?></p>
            </div>
            <div class="flex items-center gap-1 shrink-0">
              <a href="router.php?view=proyectos_ia&draft=<?= $rid ?>" hx-get="router.php?view=proyectos_ia&draft=<?= $rid ?>"
                 hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-indigo-50 hover:text-indigo-600" title="Retomar este borrador">
                <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i></a>
              <button type="button" @click="descartar(<?= $rid ?>,false)"
                      class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-red-50 hover:text-red-600" title="Descartar borrador">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>
    </div>

    <!-- ══ DERECHA · previsualización editable ══════════════════════════════ -->
    <div class="lg:col-span-3">
      <!-- Estado vacío -->
      <div x-show="!draft" class="bg-surface rounded-xl border border-dashed border-slate-300 p-10 text-center">
        <span class="w-14 h-14 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center mx-auto mb-3">
          <i data-lucide="wand-sparkles" class="w-6 h-6 text-indigo-500"></i></span>
        <h3 class="text-[15px] font-bold text-primary">Tu plan aparecerá aquí</h3>
        <p class="text-[12.5px] text-secondary mt-1.5 max-w-md mx-auto leading-snug">
          Describe el proyecto a la izquierda y pulsa <span class="font-semibold text-primary">Generar plan</span>.
          Obtendrás iniciativas, tareas con horas, dependencias e hitos que podrás editar aquí mismo antes de crear el proyecto.</p>
        <div class="flex flex-wrap items-center justify-center gap-2 mt-4 text-[11.5px]">
          <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">web · tienda · CRM · app · automatización · marketing</span>
        </div>
      </div>

      <!-- Preview del plan -->
      <div x-show="draft" x-cloak class="space-y-4">
        <!-- Resumen -->
        <div id="pj-guide-resumen" class="bg-surface rounded-xl border border-slate-200 p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre del proyecto</label>
              <input x-model="draft.titulo_sugerido" maxlength="150"
                     class="w-full text-[15px] font-bold text-primary rounded-lg border border-transparent hover:border-slate-200 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 px-2 py-1 -ml-2 focus:outline-hidden">
              <div class="flex flex-wrap items-center gap-2 mt-1.5">
                <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="shapes" class="w-3 h-3"></i><span x-text="tipoLabel()"></span></span>
                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="clock" class="w-3 h-3"></i><span x-text="draft.estimacion_semanas"></span> sem. estimadas</span>
                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="users" class="w-3 h-3"></i><span x-text="draft.devs"></span> <span x-text="draft.devs==1?'dev':'devs'"></span></span>
                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="hourglass" class="w-3 h-3"></i><span x-text="totalHoras()"></span> h · <span x-text="nTareas()"></span> tareas</span>
              </div>
            </div>
          </div>

          <!-- Motor (honestidad) -->
          <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1">
            <i data-lucide="info" class="w-3 h-3"></i>Plan <span x-text="motorLabel()"></span>.
          </p>

          <!-- Objetivo -->
          <div class="mt-3">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Objetivo</label>
            <textarea x-model="draft.objetivo" rows="2"
                      class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-[12.5px] text-secondary focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400"></textarea>
          </div>

          <!-- Avisos -->
          <template x-if="draft.avisos && draft.avisos.length">
            <div class="mt-3 space-y-1.5">
              <template x-for="(a,ai) in draft.avisos" :key="ai">
                <div class="flex items-start gap-2 rounded-lg bg-red-50 border border-red-200 px-2.5 py-2">
                  <i data-lucide="triangle-alert" class="w-3.5 h-3.5 text-red-600 shrink-0 mt-0.5"></i>
                  <p class="text-[12px] text-red-700 leading-snug" x-text="a"></p>
                </div>
              </template>
            </div>
          </template>
        </div>

        <!-- Iniciativas / listas / tareas -->
        <div id="pj-guide-editor" class="space-y-3">
          <template x-for="(ini,ii) in draft.iniciativas" :key="ii">
            <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
              <div class="flex items-center gap-2 px-3 py-2 bg-slate-50 border-b border-slate-200">
                <span class="w-2.5 h-2.5 rounded-full shrink-0"
                      :class="{'bg-indigo-500':ini.color=='indigo','bg-emerald-500':ini.color=='emerald','bg-amber-500':ini.color=='amber','bg-rose-500':ini.color=='rose','bg-sky-500':ini.color=='sky','bg-violet-500':ini.color=='violet','bg-slate-500':ini.color=='slate'}"></span>
                <input x-model="ini.nombre" maxlength="150"
                       class="flex-1 text-[13px] font-bold text-primary bg-transparent rounded border border-transparent hover:border-slate-200 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 px-1.5 py-0.5 focus:outline-hidden">
                <select x-model="ini.color" class="text-[11px] rounded border border-slate-200 bg-white px-1 py-0.5 text-slate-500">
                  <option value="indigo">Índigo</option><option value="emerald">Esmeralda</option><option value="amber">Ámbar</option>
                  <option value="rose">Rosa</option><option value="sky">Cielo</option><option value="violet">Violeta</option><option value="slate">Gris</option>
                </select>
                <button type="button" @click="draft.iniciativas.splice(ii,1)"
                        class="inline-flex items-center justify-center w-6 h-6 rounded-md text-slate-400 hover:bg-red-50 hover:text-red-600" title="Quitar iniciativa">
                  <i data-lucide="x" class="w-3.5 h-3.5"></i></button>
              </div>

              <div class="p-3 space-y-3">
                <template x-for="(lista,li) in ini.listas" :key="li">
                  <div>
                    <div class="flex items-center gap-1.5 mb-1.5">
                      <i data-lucide="list" class="w-3 h-3 text-slate-400"></i>
                      <input x-model="lista.nombre" maxlength="150"
                             class="text-[11.5px] font-semibold text-slate-500 bg-transparent rounded border border-transparent hover:border-slate-200 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-100 px-1 py-0.5 focus:outline-hidden">
                    </div>
                    <div class="space-y-1.5">
                      <template x-for="(t,ti) in lista.tareas" :key="ti">
                        <div class="flex items-center gap-2">
                          <i data-lucide="grip-vertical" class="w-3 h-3 text-slate-300 shrink-0"></i>
                          <input x-model="t.titulo" maxlength="200"
                                 class="flex-1 text-[12.5px] text-primary rounded-lg border border-slate-200 px-2 py-1 focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400">
                          <div class="relative shrink-0">
                            <input type="number" x-model.number="t.horas" min="0.5" step="0.5"
                                   class="w-20 text-[12px] text-right rounded-lg border border-slate-200 px-2 py-1 focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400" style="padding-right:20px">
                            <span class="absolute text-[10px] text-slate-400" style="right:7px;top:50%;transform:translateY(-50%)">h</span>
                          </div>
                          <button type="button" @click="lista.tareas.splice(ti,1)"
                                  class="inline-flex items-center justify-center w-6 h-6 rounded-md text-slate-400 hover:bg-red-50 hover:text-red-600 shrink-0" title="Quitar tarea">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i></button>
                        </div>
                      </template>
                    </div>
                    <button type="button" @click="addTarea(lista)"
                            class="mt-1.5 inline-flex items-center gap-1 text-[11.5px] font-semibold text-indigo-600 hover:text-indigo-700">
                      <i data-lucide="plus" class="w-3 h-3"></i>Añadir tarea</button>
                  </div>
                </template>
              </div>
            </div>
          </template>

          <button type="button" @click="addIniciativa()"
                  class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-dashed border-slate-300 text-[12.5px] font-semibold text-slate-500 hover:border-indigo-300 hover:text-indigo-600">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir iniciativa</button>
        </div>

        <!-- Hitos -->
        <div id="pj-guide-hitos" class="bg-surface rounded-xl border border-slate-200 p-4">
          <h3 class="text-[12.5px] font-bold text-primary flex items-center gap-2 mb-2">
            <i data-lucide="flag" class="w-3.5 h-3.5 text-indigo-600"></i>Hitos y entregas</h3>
          <div class="flex flex-wrap gap-2">
            <template x-for="(h,hi) in draft.hitos" :key="hi">
              <span class="inline-flex items-center gap-1.5 pl-2 pr-1 py-1 rounded-full border text-[11.5px]"
                    :class="h.tipo=='entrega' ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-700'">
                <span x-text="h.tipo=='entrega' ? '◆' : '◇'"></span>
                <span class="font-medium" x-text="h.nombre"></span>
                <button type="button" @click="draft.hitos.splice(hi,1)" class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-white/60" title="Quitar hito">✕</button>
              </span>
            </template>
            <span x-show="!draft.hitos || !draft.hitos.length" class="text-[11.5px] text-slate-400">Sin hitos.</span>
          </div>
        </div>

        <!-- Acciones -->
        <div id="pj-guide-acciones" class="flex flex-wrap items-center gap-2 sticky bottom-0 bg-gradient-to-t from-white via-white/95 to-transparent pt-3 pb-1">
          <button type="button" @click="openConfirm()"
                  class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
            <i data-lucide="rocket" class="w-3.5 h-3.5"></i>Confirmar y crear proyecto</button>
          <button type="button" @click="guardarPlantilla()"
                  class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 text-[12.5px] font-semibold text-primary hover:bg-slate-50">
            <i data-lucide="copy" class="w-3.5 h-3.5"></i>Guardar como plantilla</button>
          <button type="button" @click="descartar(draftId,true)"
                  class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 text-[12.5px] font-semibold text-red-600 hover:bg-red-50 ml-auto">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Descartar</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ══ Modal: confirmar y crear proyecto (form HTMX → HX-Redirect) ═══════ -->
  <div x-show="showConfirm" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4"
       @click.self="showConfirm=false">
    <form method="POST" action="router.php?view=proyectos_ia&action=ia_confirmar"
          hx-post="router.php?view=proyectos_ia&action=ia_confirmar" hx-target="#main-content" hx-swap="innerHTML"
          @submit="showConfirm=false"
          class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">
      <input type="hidden" name="draft_id" :value="draftId">
      <input type="hidden" name="draft_json" :value="JSON.stringify(draft)">
      <h3 class="text-[14px] font-bold text-primary flex items-center gap-2 mb-1">
        <i data-lucide="rocket" class="w-4 h-4 text-indigo-600"></i>Crear el proyecto</h3>
      <p class="text-[12px] text-secondary mb-4">Se creará el proyecto «<span class="font-semibold text-primary" x-text="draft ? draft.titulo_sugerido : ''"></span>» con todas sus iniciativas, tareas e hitos, con las fechas repartidas desde el inicio que elijas.</p>

      <div class="space-y-3">
        <div>
          <?= pj_label('Cliente', true) ?>
          <select name="client_id" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px] bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400">
            <option value="">— Selecciona un cliente —</option>
            <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>"><?= s($cn) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (!$clientes): ?><p class="text-[11px] text-amber-600 mt-1">No hay clientes en el CRM: crea uno antes de continuar.</p><?php endif; ?>
        </div>
        <div>
          <?= pj_label('Responsable', true) ?>
          <select name="responsable_user_id" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px] bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400">
            <option value="">— Selecciona un responsable —</option>
            <?php foreach ($usuarios as $uid2 => $un): ?>
              <option value="<?= (int)$uid2 ?>" <?= (int)$uid2 === (int)$uid ? 'selected' : '' ?>><?= s($un) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= pj_label('Fecha de inicio', true) ?>
          <input type="date" name="fecha_inicio" x-model="confirmInicio" required
                 class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px] bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400">
        </div>
      </div>

      <div class="flex justify-end gap-2 mt-5">
        <button type="button" @click="showConfirm=false"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="submit"
                class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
          <i data-lucide="check" class="w-3.5 h-3.5"></i>Crear proyecto</button>
      </div>
    </form>
  </div>

  <script data-fragment-script="pj-ia">
  (function () {
    if (window.__pjIaInit) { if (window.pjIcons) window.pjIcons(); return; }
    window.__pjIaInit = true;
    // Re-inyecta iconos tras los swaps de HTMX del generador (idempotente).
    document.addEventListener('htmx:afterSwap', function () { if (window.pjIcons) window.pjIcons(); });
  })();
  </script>
</div>
<script data-fragment-script="pj-guide-steps-ia_generador">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.ia_generador = [
  { sel: null, title: 'Generador de proyectos con IA', text: 'Describe un proyecto en lenguaje natural y obtén un plan completo (iniciativas, tareas con horas, dependencias e hitos), totalmente editable, listo para convertirse en un proyecto real.' },
  { sel: '#pj-guide-entrada', title: 'Describe el proyecto', text: 'Escribe en una frase qué necesitas — el motor detecta solo el tipo de proyecto, el plazo y el equipo a partir del propio texto. Los campos «Plazo» y «Equipo» son opcionales, para forzar esos valores si no quieres que se adivinen.' },
  { sel: '#pj-guide-iterar', title: 'Ajusta el plan hablando', text: 'Una vez generado el plan, pide cambios en lenguaje natural («añade una fase de pruebas», «acórtalo a 4 semanas», «quita el blog»): cada iteración queda registrada en el historial de abajo.' },
  { sel: '#pj-guide-borradores', title: 'Borradores anteriores', text: 'Los planes generados que aún no has confirmado como proyecto quedan guardados aquí: retómalos donde los dejaste o descártalos.' },
  { sel: '#pj-guide-resumen', title: 'Resumen del plan', text: 'El nombre, el objetivo y las etiquetas (tipo, semanas estimadas, nº de desarrolladores, horas y tareas totales) son editables directamente aquí. El aviso de abajo indica honestamente si el plan lo generó la IA o el planificador heurístico interno (offline), y muestra cualquier aviso relevante (por ejemplo, un plazo poco realista).' },
  { sel: '#pj-guide-editor', title: 'Iniciativas, listas y tareas', text: 'Edita el nombre y color de cada iniciativa, renombra sus tareas y ajusta las horas de cada una directamente en el propio plan, o añade/quita tareas e iniciativas enteras antes de crear el proyecto.' },
  { sel: '#pj-guide-hitos', title: 'Hitos y entregas', text: 'Los hitos (◆ entrega, ◇ hito interno) que el plan propone. Quítalos con la ✕ si no aplican a tu proyecto.' },
  { sel: '#pj-guide-acciones', title: 'Confirmar, plantilla o descartar', text: '«Confirmar y crear proyecto» pide cliente, responsable y fecha de inicio, y crea el proyecto real con todo lo del plan (las fechas se reparten desde esa fecha de inicio). «Guardar como plantilla» congela esta estructura para reutilizarla. «Descartar» elimina el borrador sin crear nada.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
