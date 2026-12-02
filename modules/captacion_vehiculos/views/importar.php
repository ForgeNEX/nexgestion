<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Importación masiva (capt_importar) — 3 pasos.
 *
 *  1) Plantilla CSV descargable (import_template: BOM UTF-8, separador «;»,
 *     las 20 cabeceras EXACTAS del scrapper — único formato que ofrece esta
 *     vista; `import_template&formato=completa` sigue existiendo en el
 *     backend para quien importe fuera de esta pantalla) + subida del fichero
 *     (.csv nativo; .xls/.xlsx se acepta y se procesa como CSV, avisando si el
 *     formato no es legible).
 *  2) Previsualización (import_preview, multipart por cvPost): filas válidas,
 *     filas descartadas por duplicado (motor cv_dup_buscar: porcentaje, nivel y
 *     comercial que ya la lleva) y filas con error, con el motivo por fila.
 *     Resumen «Se importarán N captaciones; se descartan M por duplicado».
 *     Los datos ya validados viajan al paso 3 en un hidden JSON.
 *  3) Confirmación (import_commit): resultado con enlace a cada ficha creada.
 *
 * Estado local con Alpine. Los arrays constantes (indicador de pasos) se
 * renderizan en PHP: un <template x-for> sobre ellos se duplicaría al
 * reinicializarse Alpine tras un swap de HTMX (BUILD_SPEC §1.6).
 *
 * v1.5.0 — el importador también acepta el CSV del scrapper TAL CUAL
 * (detección automática por cabeceras): badge «Formato scrapper detectado»,
 * chips de sincronización (nuevas / actualizadas / sin cambios / ya
 * gestionadas / retiradas previstas / republicadas / errores), columna
 * Sincronización en la tabla, checkbox de retiradas (sync_retiradas) e
 * historial de los últimos 10 lotes (cv_import_lotes) con detalle por lote
 * (acción lote_detalle).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/campos.php';
cv_require('ver');

$flash = $module_action_result ?? null;
echo cv_flash_toast($flash) . cv_saved_toast() . cv_shared_js();

$pdo = $GLOBALS['pdo'];

$templateUrl = 'router.php?view=capt_importar&action=import_template';   // plantilla del scrapper (único formato ofrecido)
// Cabeceras EXACTAS del robot: se pintan en la vista para que se vean sin descargar.
$colsScrapper = ['Portal', 'ID Anuncio', 'Título', 'Enlace', 'Marca', 'Modelo', 'Año', 'Kilómetros',
                 'Combustible', 'Cambio', 'Potencia (CV)', 'Precio (€)', 'Precio Formato', 'Precio Anterior',
                 'Ratio €/Km', 'Ciudad', 'Provincia', 'Tipo Vendedor', 'Nombre Vendedor', 'Numero'];

// Historial de lotes de importación (v1.5.0): últimos 10 con sus contadores.
$lotes = [];
try {
    $lotes = $pdo->query('SELECT * FROM cv_import_lotes ORDER BY id DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $lotes = []; }
?>
<div data-module-root="captacion_vehiculos">
  <style>[x-cloak]{display:none !important}</style>
  <?= cv_page_header('cloud-upload', 'Importar captaciones',
        'Alta masiva desde CSV con validación fila a fila y control de duplicados antes de guardar nada',
        cv_btn('router.php?view=capt_panel', 'clipboard-list', 'Ir a captaciones', 'secondary') . cv_guide_button('importar'),
        'router.php?view=capt_panel', 'Captaciones') ?>

  <div x-data="cvImportWizard()" class="max-w-6xl">

    <!-- ── Indicador de pasos (renderizado en PHP, sin x-for) ─────────────── -->
    <div class="flex flex-wrap items-center gap-2 mb-5">
      <?php foreach ([1 => 'Plantilla y fichero', 2 => 'Previsualización', 3 => 'Resultado'] as $n => $t): ?>
      <div class="flex items-center gap-2">
        <span data-ds-component="badge" :data-ds-accent="paso >= <?= (int)$n ?> ? 'primary' : 'neutral'" data-ds-accent-role="badge"
              class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?> w-7 h-7 justify-center p-0 text-[12px] font-bold"><?= (int)$n ?></span>
        <span class="text-[12px] font-semibold" :data-ds-accent="paso >= <?= (int)$n ?> ? 'primary' : 'neutral'" data-ds-accent-role="text"><?= s($t) ?></span>
        <?php if ($n < 3): ?><span class="w-8 h-px bg-neutral"></span><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- ── Paso 1 · plantilla + subida ────────────────────────────────────── -->
    <div id="cv-guide-import-paso1" x-show="paso === 1" class="grid md:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-secondary/15 p-5">
        <p class="text-[13px] font-bold text-primary flex items-center gap-2 mb-2">
          <span data-ds-component="icon-tile" data-ds-accent="primary" data-ds-accent-role="icon" class="w-7 h-7 rounded-lg flex items-center justify-center"><i data-lucide="file-down" class="w-3.5 h-3.5"></i></span>
          1 · Descarga la plantilla</p>
        <p class="text-[12px] text-secondary leading-relaxed mb-3">
          CSV separado por punto y coma con las <strong><?= count($colsScrapper) ?> columnas del scrapper</strong>
          (Portal … Numero) y una fila de ejemplo. Es el mismo formato que saca el robot de los portales: si ya tienes
          su fichero, súbelo tal cual sin tocar nada.
          <br>Lo importado entra en <strong>Scrapeados</strong> sin comercial asignado, para repartirlo desde allí.
          <br>Los desplegables se aceptan por etiqueta o por clave (sin distinguir mayúsculas ni acentos); lo desconocido cae en
          el valor por defecto de la lista y se avisa en el informe.
        </p>
        <div class="flex flex-wrap items-center gap-2">
          <a href="<?= s($templateUrl) ?>" hx-boost="false" target="_blank"
             class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex">
            <i data-lucide="download" class="w-3.5 h-3.5"></i>Descargar plantilla del scrapper</a>
        </div>

        <details class="mt-3" open>
          <summary data-ds-accent="primary" data-ds-accent-role="text" class="text-[11.5px] font-semibold cursor-pointer select-none">Ver las columnas del scrapper</summary>
          <div class="mt-2 flex flex-wrap gap-1">
            <?php foreach ($colsScrapper as $col): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= s($col) ?></span>
            <?php endforeach; ?>
          </div>
        </details>
      </div>

      <div class="bg-surface rounded-xl border border-secondary/15 p-5">
        <p class="text-[13px] font-bold text-primary flex items-center gap-2 mb-2">
          <span data-ds-component="icon-tile" data-ds-accent="primary" data-ds-accent-role="icon" class="w-7 h-7 rounded-lg flex items-center justify-center"><i data-lucide="file-up" class="w-3.5 h-3.5"></i></span>
          2 · Sube el fichero relleno</p>
        <p class="text-[12px] text-secondary leading-relaxed mb-3">
          Acepta <strong>dos formatos</strong>: la plantilla del módulo o el <strong>CSV del scrapper tal cual</strong>
          (Milanuncios, Wallapop, coches.net) — el formato se detecta solo por las cabeceras. En modo scrapper cada anuncio
          se sincroniza con las captaciones existentes: nuevas, cambios de precio, retiradas y republicaciones.
          Separador «;» o «,». Se admite .xls/.xlsx, pero se procesa como CSV: si es un Excel binario de verdad,
          te pediremos que lo guardes como CSV y lo vuelvas a subir.
        </p>
        <label class="block border-2 border-dashed border-secondary/20 rounded-xl p-5 text-center cursor-pointer hover:border-tertiary hover:bg-neutral/30 transition-colors">
          <input type="file" x-ref="fichero" accept=".csv,.txt,.xls,.xlsx" class="hidden <?= s(ui_field_classes('file', 'sm', 'auto')) ?>"
                 @change="nombreFichero = $refs.fichero.files.length ? $refs.fichero.files[0].name : ''">
          <i data-lucide="file-spreadsheet" class="w-6 h-6 mx-auto mb-1.5 text-tertiary"></i>
          <p class="text-[12.5px] font-semibold text-primary" x-text="nombreFichero || 'Haz clic para elegir el fichero…'"></p>
          <p class="text-[11px] text-secondary mt-0.5">CSV · máx. 10 MB</p>
        </label>
        <button type="button" @click="previsualizar()" :disabled="cargando" style="min-height:40px"
                class="<?= s(ui_button_classes('primary', 'md')) ?> mt-3 w-full justify-center disabled:opacity-50">
          <i data-lucide="scan-search" class="w-3.5 h-3.5"></i>
          <span x-text="cargando ? 'Analizando fichero…' : 'Previsualizar importación'"></span>
        </button>
      </div>
    </div>

    <!-- ── Historial de lotes (últimos 10) bajo el paso 1 ─────────────────── -->
    <div id="cv-guide-import-lotes" x-show="paso === 1" class="mt-4">
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/60">
          <p class="text-[13px] font-bold text-primary flex items-center gap-2">
            <i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Últimas importaciones</p>
          <p class="text-[11.5px] text-secondary mt-0.5">Cada importación queda registrada como un lote: sirve para auditar
            qué cambió y para detectar anuncios retirados por ausencia en lotes consecutivos.</p>
        </div>
        <?php if (!$lotes): ?>
        <div class="px-4 py-6 text-center text-secondary text-[12.5px]">Todavía no se ha importado ningún fichero.</div>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr>
                <?= cv_th_plain('Lote') ?>
                <?= cv_th_plain('Fecha') ?>
                <?= cv_th_plain('Fichero') ?>
                <?= cv_th_plain('Modo') ?>
                <?= cv_th_plain('Resultado') ?>
                <?= cv_th_plain('Usuario') ?>
                <?= cv_th_plain('', 'right') ?>
              </tr>
            </thead>
            <tbody class="divide-y divide-secondary/10">
            <?php foreach ($lotes as $l): ?>
              <tr class="hover:bg-neutral/30">
                <td class="px-3 py-1.5 font-mono font-bold text-primary">#<?= (int)$l['id'] ?></td>
                <td class="px-3 py-1.5 text-secondary whitespace-nowrap"><?= s(cv_datetime_es((string)$l['created_at'])) ?></td>
                <td class="px-3 py-1.5 text-primary" style="max-width:12rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= s((string)($l['fichero'] ?: '—')) ?></td>
                <td class="px-3 py-1.5">
                  <?php $modeTone = (string)$l['modo'] === 'scrapper' ? 'info' : 'neutral'; ?>
                  <span data-ds-component="badge" data-ds-accent="<?= s($modeTone) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($modeTone, 'soft', 'sm')) ?>">
                    <?= (string)$l['modo'] === 'scrapper' ? 'Scrapper' : 'Plantilla' ?></span>
                </td>
                <td class="px-3 py-1.5 text-[11.5px] text-secondary whitespace-nowrap">
                  <span data-ds-accent="success" data-ds-accent-role="value" class="font-semibold"><?= (int)$l['nuevas'] ?></span> nuevas ·
                  <span data-ds-accent="info" data-ds-accent-role="value" class="font-semibold"><?= (int)$l['actualizadas'] ?></span> act. ·
                  <span class="font-semibold text-secondary"><?= (int)$l['sin_cambios'] ?></span> sin cambios
                  <?php if ((int)$l['retiradas'] > 0): ?> · <span data-ds-accent="warning" data-ds-accent-role="value" class="font-semibold"><?= (int)$l['retiradas'] ?></span> retiradas<?php endif; ?>
                  <?php if ((int)$l['republicadas'] > 0): ?> · <span data-ds-accent="warning" data-ds-accent-role="value" class="font-semibold"><?= (int)$l['republicadas'] ?></span> republicadas<?php endif; ?>
                  <?php if ((int)$l['duplicadas'] > 0): ?> · <span data-ds-accent="warning" data-ds-accent-role="value" class="font-semibold"><?= (int)$l['duplicadas'] ?></span> dup.<?php endif; ?>
                  <?php if ((int)$l['errores'] > 0): ?> · <span data-ds-accent="danger" data-ds-accent-role="value" class="font-semibold"><?= (int)$l['errores'] ?></span> err.<?php endif; ?>
                </td>
                <td class="px-3 py-1.5 text-secondary whitespace-nowrap"><?= s((string)($l['usuario'] ?: '—')) ?></td>
                <td class="px-3 py-1.5 text-right">
                  <button type="button"
                          hx-get="router.php?view=capt_importar&action=lote_detalle&id=<?= (int)$l['id'] ?>"
                          hx-target="#cv-lote-detalle" hx-swap="innerHTML"
                          class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                    <i data-lucide="list-tree" class="w-3 h-3"></i>Detalle</button>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
      <div id="cv-lote-detalle" class="mt-3"></div>
    </div>

    <!-- ── Paso 2 · previsualización ──────────────────────────────────────── -->
    <div id="cv-guide-import-paso2" x-show="paso === 2" x-cloak>
      <!-- Datos ya validados que viajan al paso 3 (hidden JSON) -->
      <input type="hidden" x-ref="payloadValidas" name="rows" :value="JSON.stringify(validas)">
      <input type="hidden" x-ref="payloadDescartadas" name="descartadas" :value="JSON.stringify(descartadas)">

      <!-- Badge + chips de sincronización del scrapper (v1.5.0) -->
      <div x-show="modo === 'scrapper'" x-cloak class="mb-4">
        <div class="flex flex-wrap items-center gap-2 mb-2.5">
          <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="bot" class="w-3.5 h-3.5"></i>Formato scrapper detectado
            <span class="font-medium" x-show="portales" x-text="'(Portal: ' + portales + ')'"></span>
          </span>
          <span class="text-[11.5px] text-secondary" x-text="fichero"></span>
        </div>
        <div class="flex flex-wrap gap-2">
          <span data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('success', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="stats.nuevas || 0"></span><span>nuevas</span></span>
          <span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('info', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="stats.actualizadas || 0"></span><span>actualizadas</span></span>
          <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>"><span class="font-bold" x-text="stats.sin_cambios || 0"></span><span>sin cambios</span></span>
          <span data-ds-component="badge" data-ds-accent="special" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('special', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="stats.ya_gestionadas || 0"></span><span>ya gestionadas</span></span>
          <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="stats.retiradas_previstas || 0"></span><span>retiradas previstas</span></span>
          <span data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('warning', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="stats.republicadas || 0"></span><span>republicadas</span></span>
          <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="errores.length"></span><span>errores</span></span>
        </div>
      </div>

      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
        <div class="cv-kpi-card p-3.5"><p class="text-[11px] text-secondary">Filas leídas</p>
          <p class="text-xl font-bold text-primary mt-0.5" x-text="total"></p></div>
        <div class="cv-kpi-card p-3.5"><p class="text-[11px] text-secondary">Se importarán</p>
          <p class="text-xl font-bold mt-0.5" data-ds-accent="success" data-ds-accent-role="value" x-text="validas.length"></p></div>
        <div class="cv-kpi-card p-3.5"><p class="text-[11px] text-secondary">Descartadas por duplicado</p>
          <p class="text-xl font-bold mt-0.5" :data-ds-accent="descartadas.length ? 'warning' : 'neutral'" data-ds-accent-role="value" x-text="descartadas.length"></p></div>
        <div class="cv-kpi-card p-3.5"><p class="text-[11px] text-secondary">Con errores</p>
          <p class="text-xl font-bold mt-0.5" :data-ds-accent="errores.length ? 'danger' : 'neutral'" data-ds-accent-role="value" x-text="errores.length"></p></div>
      </div>

      <p class="text-[12.5px] font-semibold text-primary mb-3" x-text="resumen"></p>

      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden mb-4">
        <div class="overflow-x-auto" style="max-height:26rem;overflow-y:auto">
          <table class="w-full text-[12.5px]">
            <thead class="sticky top-0">
              <tr>
                <?= cv_th_plain('Fila') ?>
                <?= cv_th_plain('Resultado') ?>
                <?= cv_th_plain('Sincronización') ?>
                <?= cv_th_plain('Matrícula / ID') ?>
                <?= cv_th_plain('Vehículo') ?>
                <?= cv_th_plain('Propietario') ?>
                <?= cv_th_plain('Teléfono') ?>
                <?= cv_th_plain('Estado') ?>
                <?= cv_th_plain('Motivo / avisos') ?>
              </tr>
            </thead>
            <tbody>
              <template x-for="v in validas" :key="'v' + v.fila">
                <tr class="border-b border-secondary/10">
                  <td class="px-3 py-1.5 text-secondary" x-text="v.fila"></td>
                  <td class="px-3 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>" x-text="modo === 'scrapper' ? '✓ Se procesa' : '✓ Se importa'"></span></td>
                  <td class="px-3 py-1.5"><span data-ds-component="badge" :data-ds-accent="tipoInfo(v.tipo)[0]" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>" x-text="tipoInfo(v.tipo)[1]"></span></td>
                  <td class="px-3 py-1.5 font-mono font-bold text-primary" x-text="v.matricula"></td>
                  <td class="px-3 py-1.5 text-primary" x-text="v.vehiculo"></td>
                  <td class="px-3 py-1.5 text-primary" x-text="v.propietario"></td>
                  <td class="px-3 py-1.5 text-secondary whitespace-nowrap" x-text="v.telefono"></td>
                  <td class="px-3 py-1.5 text-secondary" x-text="v.estado"></td>
                  <td class="px-3 py-1.5 text-[11px]"><span class="text-secondary" x-text="v.motivo || ''"></span><span data-ds-accent="warning" data-ds-accent-role="text" x-text="((v.motivo && (v.avisos || []).length) ? ' · ' : '') + (v.avisos || []).join(' · ')"></span></td>
                </tr>
              </template>
              <template x-for="d in descartadas" :key="'d' + d.fila">
                <tr class="border-b border-secondary/10">
                  <td class="px-3 py-1.5 text-secondary" x-text="d.fila"></td>
                  <td class="px-3 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>">⚠ Duplicado</span></td>
                  <td class="px-3 py-1.5 text-secondary">—</td>
                  <td class="px-3 py-1.5 font-mono text-primary" x-text="d.matricula"></td>
                  <td class="px-3 py-1.5 text-primary" x-text="d.vehiculo"></td>
                  <td class="px-3 py-1.5 text-primary" x-text="d.propietario"></td>
                  <td class="px-3 py-1.5 text-secondary whitespace-nowrap" x-text="d.telefono"></td>
                  <td class="px-3 py-1.5 text-secondary">—</td>
                  <td class="px-3 py-1.5 text-[11px] font-medium" data-ds-accent="warning" data-ds-accent-role="text" x-text="d.motivo"></td>
                </tr>
              </template>
              <template x-for="er in errores" :key="'e' + er.fila">
                <tr class="border-b border-secondary/10">
                  <td class="px-3 py-1.5 text-secondary" x-text="er.fila"></td>
                  <td class="px-3 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?>">✕ Error</span></td>
                  <td class="px-3 py-1.5 text-secondary">—</td>
                  <td class="px-3 py-1.5 font-mono text-primary" x-text="er.matricula"></td>
                  <td class="px-3 py-1.5 text-secondary" x-text="er.vehiculo"></td>
                  <td class="px-3 py-1.5 text-secondary" x-text="er.propietario"></td>
                  <td class="px-3 py-1.5 text-secondary" x-text="er.telefono"></td>
                  <td class="px-3 py-1.5 text-secondary">—</td>
                  <td class="px-3 py-1.5 text-[11px] font-medium" data-ds-accent="danger" data-ds-accent-role="text" x-text="er.motivo"></td>
                </tr>
              </template>
              <tr x-show="!validas.length && !descartadas.length && !errores.length">
                <td colspan="9" class="px-4 py-8 text-center text-secondary text-[12.5px]">El fichero no tenía filas que analizar.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Sincronización de retiradas (solo modo scrapper) -->
      <div x-show="modo === 'scrapper'" x-cloak class="mb-4">
        <label class="flex items-start gap-2.5 bg-surface rounded-xl border border-secondary/15 p-3.5 cursor-pointer hover:border-tertiary">
          <input type="checkbox" x-model="syncRetiradas" class="mt-0.5 <?= s(ui_field_classes('choice', 'sm', 'auto')) ?>">
          <span>
            <span class="block text-[12.5px] font-semibold text-primary">El fichero contiene todos los anuncios activos de sus portales</span>
            <span class="block text-[11.5px] text-secondary mt-0.5">
              Si lo marcas, los anuncios activos de esos portales que lleven varios lotes seguidos sin aparecer se marcarán
              como <strong>retirados</strong> (posible vendido) y se avisará a su comercial. Nunca cambia el estado comercial
              de la captación. Previstas ahora: <strong x-text="stats.retiradas_previstas || 0"></strong>.
            </span>
          </span>
        </label>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2">
        <button type="button" @click="volver()" style="min-height:40px"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
          <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Elegir otro fichero</button>
        <div class="flex items-center gap-3">
          <p x-show="!validas.length" data-ds-accent="danger" data-ds-accent-role="text" class="text-[12px] font-medium">No hay filas que importar: corrige el fichero y vuelve a subirlo.</p>
          <button type="button" x-show="validas.length > 0" @click="confirmar()" :disabled="cargando" style="min-height:40px"
                  class="<?= s(ui_button_classes('primary', 'md')) ?> disabled:opacity-50">
            <i data-lucide="check-check" class="w-3.5 h-3.5"></i>
            <span x-text="cargando ? (modo === 'scrapper' ? 'Sincronizando…' : 'Importando…')
                                   : (modo === 'scrapper' ? ('Confirmar y sincronizar ' + validas.length + ' fila' + (validas.length === 1 ? '' : 's'))
                                                          : ('Confirmar e importar ' + validas.length + ' captaci' + (validas.length === 1 ? 'ón' : 'ones')))"></span>
          </button>
        </div>
      </div>
    </div>

    <!-- ── Paso 3 · resultado ─────────────────────────────────────────────── -->
    <div id="cv-guide-import-paso3" x-show="paso === 3" x-cloak class="max-w-3xl mx-auto">
      <div class="bg-surface rounded-xl border border-secondary/15 p-6 text-center">
        <span data-ds-component="icon-tile" :data-ds-accent="exito() ? 'success' : 'danger'" data-ds-accent-role="icon" class="w-12 h-12 rounded-full mx-auto mb-3 flex items-center justify-center">
          <i data-lucide="circle-check-big" class="w-6 h-6" x-show="exito()"></i>
          <i data-lucide="circle-alert" class="w-6 h-6" x-show="!exito()"></i>
        </span>
        <p class="text-[15px] font-bold text-primary mb-1" x-text="modo === 'scrapper' ? 'Sincronización finalizada' : 'Importación finalizada'"></p>
        <p class="text-[13px] text-secondary mb-4" x-text="resultado ? resultado.msg : ''"></p>
        <div class="flex items-center justify-center gap-6 mb-5" x-show="modo !== 'scrapper'">
          <div><p class="text-2xl font-bold" data-ds-accent="success" data-ds-accent-role="value" x-text="resultado ? resultado.insertadas : 0"></p><p class="text-[11px] text-secondary">creadas</p></div>
          <div><p class="text-2xl font-bold" data-ds-accent="warning" data-ds-accent-role="value" x-text="resultado ? resultado.duplicadas : 0"></p><p class="text-[11px] text-secondary">descartadas por duplicado</p></div>
          <div><p class="text-2xl font-bold text-secondary" x-text="resultado ? resultado.omitidas : 0"></p><p class="text-[11px] text-secondary">omitidas</p></div>
        </div>

        <!-- Resultado de la sincronización del scrapper (v1.5.0) -->
        <div x-show="modo === 'scrapper' && resultado && resultado.stats" x-cloak class="mb-5">
          <div class="flex flex-wrap items-center justify-center gap-2 mb-3">
            <span data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('success', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="resultado && resultado.stats ? resultado.stats.nuevas : 0"></span><span>nuevas</span></span>
            <span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('info', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="resultado && resultado.stats ? resultado.stats.actualizadas : 0"></span><span>actualizadas</span></span>
            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>"><span class="font-bold" x-text="resultado && resultado.stats ? resultado.stats.sin_cambios : 0"></span><span>sin cambios</span></span>
            <span data-ds-component="badge" data-ds-accent="special" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('special', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="resultado && resultado.stats ? resultado.stats.ya_gestionadas : 0"></span><span>ya gestionadas</span></span>
            <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="resultado && resultado.stats ? resultado.stats.retiradas : 0"></span><span>retiradas</span></span>
            <span data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('warning', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="resultado && resultado.stats ? resultado.stats.republicadas : 0"></span><span>republicadas</span></span>
            <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'sm')) ?>"><span class="font-bold" data-ds-accent-role="value" x-text="resultado && resultado.stats ? resultado.stats.errores : 0"></span><span>errores</span></span>
          </div>
          <button type="button" x-show="resultado && resultado.lote_id" @click="verLote(resultado.lote_id)"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
            <i data-lucide="list-tree" class="w-3.5 h-3.5"></i>
            <span x-text="'Ver el detalle del lote #' + (resultado ? resultado.lote_id : '')"></span>
          </button>
          <div id="cv-lote-detalle-res" class="mt-3 text-left"></div>
        </div>

        <div x-show="resultado && resultado.creadas && resultado.creadas.length" class="text-left mb-5">
          <p class="text-[12px] font-semibold text-primary mb-1.5">Fichas creadas</p>
          <div class="rounded-lg border border-secondary/15 overflow-hidden" style="max-height:16rem;overflow-y:auto">
            <template x-for="c in (resultado && resultado.creadas ? resultado.creadas : [])" :key="'c' + c.id">
              <a :href="c.url" @click.prevent="irAFicha(c.url)"
                 class="flex items-center justify-between gap-3 px-3 py-2 border-b border-secondary/10 hover:bg-neutral/30">
                <span data-ds-accent="primary" data-ds-accent-role="text" class="text-[12.5px] font-semibold" x-text="c.titulo"></span>
                <span class="text-[11px] text-secondary" x-text="'Fila ' + c.fila + ' · #' + c.id"></span>
              </a>
            </template>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-center gap-2">
          <a href="router.php?view=capt_panel" hx-get="router.php?view=capt_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
             class="<?= s(ui_button_classes('primary', 'md')) ?>">
            <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>Ver las captaciones</a>
          <button type="button" @click="reiniciar()"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>Importar otro fichero</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script data-fragment-script="cv-guide-steps-importar">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.importar = [
  { sel: null, title: 'Importar captaciones', text: 'Asistente de 3 pasos para dar de alta muchas captaciones desde un CSV. Acepta dos formatos: la plantilla del módulo y el CSV del scrapper de portales (Milanuncios, Wallapop, coches.net) tal cual, con detección automática por cabeceras.' },
  { sel: '#cv-guide-import-paso1', title: 'Paso 1 · Plantilla y fichero', text: 'Descarga la plantilla (sus columnas siguen a la configuración del módulo) o sube directamente el CSV del scrapper sin tocarlo. Un Excel de verdad debe guardarse antes como CSV.' },
  { sel: '#cv-guide-import-lotes', title: 'Historial de lotes', text: 'Cada importación queda registrada como un lote con sus contadores (nuevas, actualizadas, retiradas…). El botón «Detalle» abre los eventos del lote: altas, bajadas de precio, retiradas y republicaciones.' },
  { sel: '#cv-guide-import-paso2', title: 'Paso 2 · Previsualización', text: 'Con la plantilla se validan las filas y los duplicados. Con el scrapper, además, cada anuncio se clasifica contra la base de datos: nueva, actualizada (cambia precio, km, fotos…), sin cambios, ya gestionada (solo se refrescan los datos del anuncio, nunca el estado ni el comercial) o republicada. Todavía no se ha escrito nada.' },
  { sel: '#cv-guide-import-paso2', title: 'Retiradas (modo scrapper)', text: 'Si el fichero contiene TODOS los anuncios activos de sus portales, marca la casilla de retiradas: los anuncios que lleven varios lotes seguidos sin aparecer se marcarán como retirados (posible vendido) y se avisará a su comercial.' },
  { sel: '#cv-guide-import-paso3', title: 'Paso 3 · Resultado', text: 'Resumen final con las captaciones creadas, los contadores de sincronización y el enlace al detalle del lote registrado. Las descartadas por duplicado quedan en el panel de duplicados del administrador.' }
];
</script>
<?= cv_guide_engine_js() ?>
<script data-fragment-script="cv-importar">
(function () {
  var factory = function () {
    return {
      paso: 1,
      cargando: false,
      nombreFichero: '',
      validas: [],
      descartadas: [],
      errores: [],
      total: 0,
      resumen: '',
      resultado: null,
      modo: 'plantilla',            // plantilla | scrapper (lo decide import_preview)
      fichero: '',
      portales: '',
      stats: {},                    // contadores de sincronización del scrapper
      syncRetiradas: false,

      tipoInfo: function (t) {
        var m = {
          nueva:         ['success', 'Nueva'],
          actualizada:   ['info', 'Se actualiza'],
          sin_cambios:   ['neutral', 'Sin cambios'],
          ya_gestionada: ['special', 'Ya gestionada'],
          republicada:   ['warning', 'Republicada'],
          comprada:      ['neutral', 'Comprada · no se toca']
        };
        return m[t] || ['success', '—'];
      },

      exito: function () {
        if (!this.resultado) return false;
        if (this.modo === 'scrapper') return this.resultado.ok !== false;
        return (this.resultado.insertadas || 0) > 0;
      },

      verLote: function (id) {
        if (!id || !window.htmx) return;
        htmx.ajax('GET', 'router.php?view=capt_importar&action=lote_detalle&id=' + id,
                  { target: '#cv-lote-detalle-res', swap: 'innerHTML' });
      },

      previsualizar: function () {
        if (this.cargando) return;                       // evita el doble envío
        var input = this.$refs.fichero;
        if (!input || !input.files.length) { cvToast('Selecciona primero un fichero CSV.', 'error'); return; }
        var file = input.files[0];
        if (file.size > 10 * 1024 * 1024) { cvToast('El fichero supera el máximo de 10 MB.', 'error'); return; }
        var self = this;
        var fd = new FormData();
        fd.append('fichero', file);                      // multipart: import_preview lee $_FILES['fichero']
        self.cargando = true;
        cvPost('router.php?view=capt_importar&action=import_preview', fd, function (j) {
          self.cargando = false;
          if (!j || j.ok === false) return;              // cvPost ya mostró el toast
          self.validas     = j.validas || [];
          self.descartadas = j.descartadas || [];
          self.errores     = j.errores || [];
          self.total       = j.total || 0;
          self.resumen     = j.resumen || '';
          self.modo        = j.modo || 'plantilla';
          self.fichero     = j.fichero || (file ? file.name : '');
          self.portales    = j.portales || '';
          self.stats       = j.stats || {};
          self.syncRetiradas = false;
          self.paso = 2;
          if (window.cvIcons) cvIcons();
        }).then(function () { self.cargando = false; });
      },

      confirmar: function () {
        if (!this.validas.length || this.cargando) return;
        var self = this;
        self.cargando = true;
        // Los datos ya validados viajan en los hidden JSON del paso 2.
        cvPost('router.php?view=capt_importar&action=import_commit', {
          rows: self.$refs.payloadValidas.value,
          descartadas: self.$refs.payloadDescartadas.value,
          modo: self.modo,
          fichero: self.fichero,
          portales: self.portales,
          sync_retiradas: self.syncRetiradas ? 1 : 0
        }, function (j) {
          self.cargando = false;
          if (!j) return;
          self.resultado = j;
          self.paso = 3;
          if (window.cvIcons) cvIcons();
        }).then(function () { self.cargando = false; });
      },

      irAFicha: function (url) {
        if (window.htmx) {
          htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
          if (window.history && history.pushState) history.pushState({}, '', url);
        } else {
          window.location.href = url;
        }
      },

      volver: function () { this.paso = 1; },

      reiniciar: function () {
        this.paso = 1; this.validas = []; this.descartadas = []; this.errores = [];
        this.total = 0; this.resumen = ''; this.resultado = null; this.nombreFichero = '';
        this.modo = 'plantilla'; this.fichero = ''; this.portales = ''; this.stats = {}; this.syncRetiradas = false;
        if (this.$refs.fichero) this.$refs.fichero.value = '';
      }
    };
  };
  window.cvImportWizard = factory;
  window.crmAlpineFactory('cvImportWizard', factory);
})();
</script>
