<?php
/**
 * Ficha de una entrada de la lista de espera: detalle completo, adjuntos y las
 * acciones que la mueven fuera del módulo (Convertir a cliente / enviar a Taller).
 *
 * La vista compone; `lib.php` lee y normaliza. No comprueba permisos (el router
 * ya resolvió `views[].permissions`). El feedback es el toast global.
 */

require_once __DIR__ . '/../lib/lista_espera.php';

$gtlevResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$gtlevOk = ($gtlevResultado['ok'] ?? null) === true;
$gtlevError = (string) ($gtlevResultado['error'] ?? '');
$gtlevMensaje = (string) ($gtlevResultado['message'] ?? '');

$gtlevVista = 'gtlev_ficha';
$gtlevRouteUrl = 'router.php?view=' . $gtlevVista;
$gtlevListaAdminUrl = 'admin.php?view=gtlev_lista';
$gtlevListaRouteUrl = 'router.php?view=gtlev_lista';

$gtlevId = (int) ($_GET['id'] ?? 0);
// Recepciones abandonadas sin guardar vuelven a la lista antes de pintar.
gtlev_devolver_caducadas($pdo);
$gtlevEntradaRaw = gtlev_obtener_entrada($pdo, $gtlevId);
// ¿Ya se convirtió en orden de trabajo? Entonces su estado es «En taller», diga lo que diga la entrada.
$gtlevOrden = $gtlevEntradaRaw !== null ? gtlev_orden_de_entrada($pdo, $gtlevEntradaRaw) : null;
$gtlevOrdenNum = '';
if ($gtlevOrden !== null) {
    $gtlevOrdenNum = (string) $gtlevOrden['public_code'];
    if (is_file(__DIR__ . '/../lib/facturacion.php')) {
        require_once __DIR__ . '/../lib/facturacion.php';
        $gtlevOrdenNum = gtf_numero($pdo, (int) $gtlevOrden['id']);
    }
}
if ($gtlevOrden !== null && !in_array((string) ($gtlevEntradaRaw['estado'] ?? ''), ['en_taller', 'descartado'], true)) {
    gtlev_vincular_orden($pdo, $gtlevId, $gtlevOrden['created_at'], 0, $gtlevOrden['id']);
    $gtlevEntradaRaw = gtlev_obtener_entrada($pdo, $gtlevId);
}
$gtlevVolverFicha = '&volver=ficha&id=' . $gtlevId;
$gtlevEntrada = $gtlevEntradaRaw !== null ? gtlev_preparar_filas([$gtlevEntradaRaw])[0] : null;
$gtlevFichaAdminUrl = 'admin.php?view=' . $gtlevVista . '&id=' . $gtlevId;
$gtlevFichaRouteUrl = $gtlevRouteUrl . '&id=' . $gtlevId;
?>
<?php
    $moduleHeroTitle = $gtlevEntrada !== null ? (string) $gtlevEntrada['cli_label'] : 'Entrada no encontrada';
    $moduleHeroDescription = $gtlevEntrada !== null
        ? trim(((string) $gtlevEntrada['veh_desc']) . ' · ' . ((string) $gtlevEntrada['veh_ident']))
        : 'La entrada solicitada no existe o fue eliminada.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $gtlevSectionActive = 'gtlev_lista';
    ob_start();
    include __DIR__ . '/partials/gtlev_section_nav.php';
    ?>
        <a href="<?php echo s($gtlevListaAdminUrl); ?>"
           hx-get="<?php echo s($gtlevListaRouteUrl); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($gtlevListaAdminUrl); ?>"
           id="gtlev-ficha-volver" data-testid="gtlev-ficha-volver" data-guia="levficha-volver"
           class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Volver a la lista</a>
        <?php if ($gtlevEntrada !== null): ?>
        <a href="<?php echo s($gtlevListaAdminUrl . '&open_edit=' . $gtlevId); ?>"
           hx-get="<?php echo s($gtlevListaRouteUrl . '&open_edit=' . $gtlevId); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($gtlevListaAdminUrl . '&open_edit=' . $gtlevId); ?>"
           id="gtlev-ficha-editar" data-testid="gtlev-ficha-editar" data-guia="levficha-editar"
           class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Editar</a>
        <?php endif; ?>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtlev_ficha'); include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6">

    <?php if ($gtlevOk || $gtlevError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $gtlevOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($gtlevOk ? ($gtlevMensaje !== '' ? $gtlevMensaje : 'Hecho.') : $gtlevError); ?>"
             hidden></div>
    <?php endif; ?>

    <?php if ($gtlevEntrada === null): ?>
        <section class="rounded-2xl border border-secondary/20 bg-surface p-8 text-center">
            <p class="text-sm text-secondary">La entrada no existe o fue eliminada de la lista de espera.</p>
        </section>
    <?php else:
        $gtlevClienteId = (int) ($gtlevEntrada['cliente_id'] ?? 0);
        $gtlevClienteNombre = $gtlevClienteId > 0 ? gtlev_cliente_nombre($pdo, $gtlevClienteId) : '';
        // Vinculada a un cliente que sigue existiendo: «Ver cliente en el CRM».
        $gtlevCliCreado = $gtlevClienteId > 0 && $gtlevClienteNombre !== '';
        $gtlevEnRecepcion = (bool) $gtlevEntrada['en_recepcion'];
        $gtlevEstadoEnTaller = (string) ($gtlevEntrada['estado'] ?? '') === 'en_taller';
        // Enviada a Taller pero aún sin orden: se continúa en la misma Recepción (misma URL que recarga con F5).
        $gtlevRecepcionAdmin = 'admin.php?view=gt_recepcion&lev_id=' . $gtlevId;
        $gtlevRecepcionRoute = 'router.php?view=gt_recepcion&lev_id=' . $gtlevId;
        $gtlevAdjuntos = gtlev_listar_adjuntos($pdo, $gtlevId);

        $gtlevDato = static function (string $campo, string $vacio = '—') use ($gtlevEntrada): string {
            $valor = trim((string) ($gtlevEntrada[$campo] ?? ''));

            return $valor !== '' ? $valor : $vacio;
        };
    ?>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Acciones: huecos fijos (cliente · taller · descartar · eliminar).
             Cada hueco conserva su sitio y su anchura aunque cambie lo que contiene,
             para que los botones no se desplacen tras «Convertir a cliente» o «Enviar a Taller». -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5 lg:col-span-3" id="gtlev-ficha-acciones" data-testid="gtlev-ficha-acciones">
            <div class="flex flex-wrap items-center gap-3">
                <div data-testid="gtlev-hueco-cliente" data-guia="levficha-cliente" style="min-width:14rem">
                <?php if (!$gtlevCliCreado): ?>
                    <form method="post"
                          action="<?php echo s($gtlevListaRouteUrl . '&action=pasar_a_cliente' . $gtlevVolverFicha); ?>"
                          hx-post="<?php echo s($gtlevListaRouteUrl . '&action=pasar_a_cliente' . $gtlevVolverFicha); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($gtlevFichaAdminUrl); ?>"
                          hx-disabled-elt="find button[type=submit]"
                          data-gtlev-form="pasar_a_cliente">
                        <input type="hidden" name="id" value="<?php echo $gtlevId; ?>">
                        <button type="submit" id="gtlev-accion-pasar-cliente" data-testid="gtlev-accion-pasar-cliente" data-gtlev-busy="Convirtiendo…" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex w-full justify-center">
                            <i data-core-icon="user-plus" class="mr-2 h-4 w-4"></i>Convertir a cliente
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?php echo s(gtlev_cliente_url($gtlevClienteId)); ?>"
                       hx-get="<?php echo s(gtlev_cliente_url($gtlevClienteId, 'router.php')); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s(gtlev_cliente_url($gtlevClienteId)); ?>"
                       id="gtlev-accion-ver-cliente" data-testid="gtlev-accion-ver-cliente"
                       title="<?php echo s('Cliente del CRM · ' . $gtlevClienteNombre); ?>"
                       style="max-width:14rem"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex w-full justify-center">
                        <i data-core-icon="user-check" class="mr-2 h-4 w-4 shrink-0"></i><span class="truncate">Ver cliente en el CRM</span>
                    </a>
                <?php endif; ?>
                </div>

                <div data-testid="gtlev-hueco-taller" data-guia="levficha-taller" style="min-width:14rem">
                <?php if ($gtlevOrden !== null): ?>
                    <a href="<?php echo s('admin.php?view=gtot_orden&id=' . (int) $gtlevOrden['id']); ?>"
                       hx-get="<?php echo s('router.php?view=gtot_orden&id=' . (int) $gtlevOrden['id']); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s('admin.php?view=gtot_orden&id=' . (int) $gtlevOrden['id']); ?>"
                       id="gtlev-accion-ver-orden" data-testid="gtlev-accion-ver-orden"
                       title="<?php echo s('Convertida en orden de trabajo ' . $gtlevOrdenNum); ?>"
                       style="max-width:14rem"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex w-full justify-center">
                        <i data-core-icon="clipboard-list" class="mr-2 h-4 w-4 shrink-0"></i><span class="truncate">Ver orden <?php echo s($gtlevOrdenNum); ?></span>
                    </a>
                    <?php $gtlevVehOrden = (int) ($gtlevOrden['vehicle_id'] ?? 0); if ($gtlevVehOrden > 0 && is_file(__DIR__ . '/gtv_ficha.php')): ?>
                    <a href="<?php echo s('admin.php?view=gtv_ficha&id=' . $gtlevVehOrden); ?>"
                       hx-get="<?php echo s('router.php?view=gtv_ficha&id=' . $gtlevVehOrden); ?>"
                       hx-target="#main-content" hx-swap="innerHTML"
                       hx-push-url="<?php echo s('admin.php?view=gtv_ficha&id=' . $gtlevVehOrden); ?>"
                       data-testid="gtlev-accion-ver-vehiculo" style="max-width:14rem"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex w-full justify-center mt-2">
                        <i data-core-icon="car" class="mr-2 h-4 w-4 shrink-0"></i><span class="truncate">Ver vehículo</span>
                    </a>
                    <?php endif; ?>
                <?php elseif ($gtlevEnRecepcion): ?>
                    <a href="<?php echo s($gtlevRecepcionAdmin); ?>"
                       hx-get="<?php echo s($gtlevRecepcionRoute); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s($gtlevRecepcionAdmin); ?>"
                       id="gtlev-accion-continuar-recepcion" data-testid="gtlev-accion-continuar-recepcion"
                       title="Enviada a Taller: falta completar y guardar la recepción"
                       style="max-width:14rem"
                       class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex w-full justify-center">
                        <i data-core-icon="wrench" class="mr-2 h-4 w-4 shrink-0"></i><span class="truncate">Continuar en Recepción</span>
                    </a>
                <?php elseif (!$gtlevEstadoEnTaller): ?>
                    <form method="post"
                          action="<?php echo s($gtlevListaRouteUrl . '&action=marcar_taller' . $gtlevVolverFicha); ?>"
                          hx-post="<?php echo s($gtlevListaRouteUrl . '&action=marcar_taller' . $gtlevVolverFicha); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($gtlevFichaAdminUrl); ?>"
                          hx-disabled-elt="find button[type=submit]"
                          data-gtlev-form="marcar_taller">
                        <input type="hidden" name="id" value="<?php echo $gtlevId; ?>">
                        <button type="submit" id="gtlev-accion-enviar-taller" data-testid="gtlev-accion-enviar-taller" data-gtlev-busy="Enviando…" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex w-full justify-center">
                            <i data-core-icon="wrench" class="mr-2 h-4 w-4"></i>Enviar a Taller
                        </button>
                    </form>
                <?php else: ?>
                    <span id="gtlev-accion-enviada-taller" data-testid="gtlev-accion-enviada-taller" class="<?php echo s(ui_badge_classes('success')); ?> inline-flex items-center gap-1">
                        <i data-core-icon="check" class="h-3 w-3"></i>Enviada a Taller
                    </span>
                <?php endif; ?>
                </div>

                <?php $gtlevPuedeDescartar = $gtlevOrden === null && !$gtlevEstadoEnTaller && !$gtlevEnRecepcion && (string) ($gtlevEntrada['estado'] ?? '') !== 'descartado'; ?>
                <button type="button"
                        id="gtlev-accion-descartar" data-testid="gtlev-accion-descartar" data-guia="levficha-descartar"
                        <?php if ($gtlevPuedeDescartar): ?>data-gtlev-toggle="gtlev-descarte-panel" aria-controls="gtlev-descarte-panel" aria-expanded="false"<?php else: ?>disabled aria-disabled="true" title="<?php echo s($gtlevOrden !== null || $gtlevEstadoEnTaller ? 'Ya está en el taller' : ($gtlevEnRecepcion ? 'Está en la recepción del taller' : 'Ya está descartada')); ?>"<?php endif; ?>
                        class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex<?php echo $gtlevPuedeDescartar ? '' : ' opacity-50 cursor-not-allowed'; ?>">Descartar</button>

                <form method="post"
                      action="<?php echo s($gtlevListaRouteUrl . '&action=entrada_eliminar'); ?>"
                      hx-post="<?php echo s($gtlevListaRouteUrl . '&action=entrada_eliminar'); ?>"
                      hx-target="#main-content"
                      hx-swap="innerHTML"
                      hx-push-url="<?php echo s($gtlevListaAdminUrl); ?>"
                      hx-confirm="¿Eliminar esta entrada? Se borra sin dejar rastro. Si el cliente no va a venir, usa «Descartar», que guarda el motivo."
                      hx-disabled-elt="find button[type=submit]"
                      data-gtlev-form="entrada_eliminar"
                      class="ml-auto inline">
                    <input type="hidden" name="id" value="<?php echo $gtlevId; ?>">
                    <?php $gtlevPuedeEliminar = $gtlevOrden === null && !$gtlevEstadoEnTaller && !$gtlevEnRecepcion; ?>
                    <button type="submit" id="gtlev-accion-eliminar" data-testid="gtlev-accion-eliminar" data-guia="levficha-eliminar" data-gtlev-busy="Eliminando…"<?php echo $gtlevPuedeEliminar ? '' : ' disabled aria-disabled="true" title="Ya está en recepción o en el taller: no se puede eliminar"'; ?> class="<?php echo s(ui_button_classes('danger', 'md')); ?> inline-flex<?php echo $gtlevPuedeEliminar ? '' : ' opacity-50 cursor-not-allowed'; ?>">
                        <i data-core-icon="trash-2" class="mr-2 h-4 w-4"></i>Eliminar
                    </button>
                </form>
            </div>

            <?php if ($gtlevPuedeDescartar): ?>
            <!-- Motivo del descarte: panel propio bajo la barra (abrirlo no mueve ningún botón). -->
            <div id="gtlev-descarte-panel" data-testid="gtlev-descarte-panel" hidden class="mt-3">
                <form method="post"
                      action="<?php echo s($gtlevListaRouteUrl . '&action=entrada_descartar' . $gtlevVolverFicha); ?>"
                      hx-post="<?php echo s($gtlevListaRouteUrl . '&action=entrada_descartar' . $gtlevVolverFicha); ?>"
                      hx-target="#main-content"
                      hx-swap="innerHTML"
                      hx-push-url="<?php echo s($gtlevFichaAdminUrl); ?>"
                      hx-disabled-elt="find button[type=submit]"
                      data-gtlev-form="entrada_descartar"
                      class="flex flex-wrap items-end gap-2">
                    <input type="hidden" name="id" value="<?php echo $gtlevId; ?>">
                    <input type="text" id="gtlev-descarte-motivo" name="motivo" required maxlength="500" placeholder="Motivo: no localizable, lo lleva a otro taller…" aria-label="Motivo del descarte" class="<?php echo s(ui_field_classes('text')); ?>">
                    <button type="submit" id="gtlev-accion-confirmar-descarte" data-testid="gtlev-accion-confirmar-descarte" data-gtlev-busy="Descartando…" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Confirmar descarte</button>
                </form>
            </div>
            <?php endif; ?>
        </section>
        <!-- Posible cliente -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5" data-guia="levficha-datos">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-secondary">Posible cliente</h3>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs text-secondary">Nombre</dt><dd class="font-semibold text-primary"><?php echo s((string) $gtlevEntrada['cli_label']); ?></dd></div>
                <div><dt class="text-xs text-secondary">Teléfono</dt><dd class="text-primary"><?php echo s($gtlevDato('cli_telefono')); ?></dd></div>
                <div><dt class="text-xs text-secondary">Email</dt><dd class="text-primary"><?php echo s($gtlevDato('cli_email')); ?></dd></div>
                <div><dt class="text-xs text-secondary">DNI / NIF</dt><dd class="text-primary"><?php echo s($gtlevDato('cli_nif')); ?></dd></div>
                <div><dt class="text-xs text-secondary">Dirección</dt><dd class="text-primary"><?php echo s($gtlevDato('cli_direccion')); ?></dd></div>
            </dl>
        </section>

        <!-- Vehículo -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5">
            <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-secondary">
                <i data-core-icon="<?php echo s((string) $gtlevEntrada['tipo_icono']); ?>" class="h-4 w-4"></i><?php echo s((string) $gtlevEntrada['tipo_label']); ?>
            </h3>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs text-secondary">Matrícula / ident.</dt><dd class="font-semibold text-primary"><?php echo s((string) $gtlevEntrada['veh_ident']); ?></dd></div>
                <div><dt class="text-xs text-secondary">Marca y modelo</dt><dd class="text-primary"><?php echo s($gtlevDato('veh_marca') . ' ' . $gtlevDato('veh_modelo', '')); ?></dd></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><dt class="text-xs text-secondary">Año</dt><dd class="text-primary"><?php echo (int) ($gtlevEntrada['veh_anio'] ?? 0) > 0 ? (int) $gtlevEntrada['veh_anio'] : '—'; ?></dd></div>
                    <div><dt class="text-xs text-secondary">Kilómetros</dt><dd class="text-primary"><?php echo (int) ($gtlevEntrada['veh_km'] ?? 0) > 0 ? number_format((int) $gtlevEntrada['veh_km'], 0, ',', '.') : '—'; ?></dd></div>
                </div>
                <div><dt class="text-xs text-secondary">Bastidor / VIN</dt><dd class="text-primary"><?php echo s($gtlevDato('veh_vin')); ?></dd></div>
                <div><dt class="text-xs text-secondary">Color</dt><dd class="text-primary"><?php echo s($gtlevDato('veh_color')); ?></dd></div>
            </dl>
        </section>

        <!-- Seguimiento -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5" data-guia="levficha-seguimiento">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-secondary">Seguimiento</h3>
            <div class="mb-4 flex flex-wrap gap-2">
                <span class="<?php echo s(ui_badge_classes((string) $gtlevEntrada['prioridad_tono'])); ?> inline-flex"><?php echo s((string) $gtlevEntrada['prioridad_label']); ?></span>
                <span class="<?php echo s(ui_badge_classes((string) $gtlevEntrada['estado_tono'])); ?> inline-flex"><?php echo s((string) $gtlevEntrada['estado_label']); ?></span>
                <span class="<?php echo s(ui_badge_classes((string) $gtlevEntrada['plazo_tono'])); ?> inline-flex"><?php echo s((string) $gtlevEntrada['plazo_label']); ?></span>
            </div>
            <dl class="space-y-3 text-sm">
                <?php if ($gtlevOrden !== null): ?>
                <div><dt class="text-xs text-secondary">Orden de trabajo</dt><dd class="text-primary" data-testid="gtlev-ficha-orden">Convertida en orden <?php echo s($gtlevOrdenNum); ?></dd></div>
                <?php endif; ?>
                <div><dt class="text-xs text-secondary">Origen</dt><dd class="text-primary"><?php echo s((string) (gtlev_origenes()[(string) ($gtlevEntrada['origen'] ?? '')] ?? $gtlevDato('origen'))); ?></dd></div>
                <div><dt class="text-xs text-secondary">Cita</dt><dd class="text-primary"><?php echo $gtlevDato('cita_fecha') !== '—' ? s(date('d/m/Y H:i', strtotime((string) $gtlevEntrada['cita_fecha']))) : '—'; ?></dd></div>
                <div><dt class="text-xs text-secondary">Coche de sustitución</dt><dd class="text-primary" data-testid="gtlev-ficha-sustitucion"><?php echo (int) ($gtlevEntrada['necesita_sustitucion'] ?? 0) === 1 ? '<span class="' . s(ui_badge_classes('warning')) . ' inline-flex">Necesita coche de sustitución</span>' : 'No lo necesita'; ?></dd></div>
                <div><dt class="text-xs text-secondary">Presupuesto estimado</dt><dd class="text-primary"><?php echo ($gtlevEntrada['presupuesto_estimado'] ?? null) !== null ? s(number_format((float) $gtlevEntrada['presupuesto_estimado'], 2, ',', '.')) . ' €' : '—'; ?></dd></div>
                <div><dt class="text-xs text-secondary">Alta</dt><dd class="text-primary"><?php echo $gtlevDato('created_at') !== '—' ? s(date('d/m/Y H:i', strtotime((string) $gtlevEntrada['created_at']))) : '—'; ?></dd></div>
            </dl>
        </section>

        <!-- Motivo y notas -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5 lg:col-span-2" data-guia="levficha-motivo">
            <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-secondary">Motivo / avería</h3>
            <p class="whitespace-pre-line text-sm text-primary"><?php echo s($gtlevDato('motivo')); ?></p>
            <?php if ($gtlevDato('notas') !== '—'): ?>
                <h3 class="mb-3 mt-5 text-sm font-semibold uppercase tracking-wide text-secondary">Notas internas</h3>
                <p class="whitespace-pre-line text-sm text-secondary"><?php echo s($gtlevDato('notas')); ?></p>
            <?php endif; ?>
        </section>

        <!-- Adjuntos -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5" data-guia="levficha-adjuntos">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-secondary">Adjuntos</h3>

            <form method="post"
                  enctype="multipart/form-data"
                  action="<?php echo s($gtlevFichaRouteUrl . '&action=adjunto_subir'); ?>"
                  hx-post="<?php echo s($gtlevFichaRouteUrl . '&action=adjunto_subir'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($gtlevFichaAdminUrl); ?>"
                  hx-encoding="multipart/form-data"
                  hx-disabled-elt="find button[type=submit]"
                  data-gtlev-form="adjunto_subir"
                  class="mb-4 space-y-2">
                <input type="hidden" name="entrada_id" value="<?php echo $gtlevId; ?>">
                <label for="gtlev-adjunto" class="<?php echo s(ui_field_label_classes('sm')); ?>">Foto o documento</label>
                <input id="gtlev-adjunto" type="file" name="adjunto" accept="image/*,.jpg,.jpeg,.png,.webp,.gif,.pdf,.heic,.heif" required
                       data-gtlev-adjunto-input="1"
                       class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
                <div data-gtlev-adjunto-previa="1" style="display:none" class="flex items-center gap-3 rounded-md border border-secondary/15 bg-neutral/30 p-2">
                    <img alt="Vista previa del archivo elegido" class="h-16 w-16 rounded object-cover border border-secondary/20 bg-white">
                    <span class="text-xs text-secondary" data-gtlev-adjunto-previa-nombre="1"></span>
                </div>
                <button type="submit" id="gtlev-accion-subir-adjunto" data-testid="gtlev-accion-subir-adjunto" data-gtlev-busy="Subiendo…" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Subir adjunto</button>
            </form>

            <?php if ($gtlevAdjuntos === []): ?>
                <p class="text-xs text-secondary">Sin adjuntos todavía.</p>
            <?php else: ?>
                <ul class="space-y-2" data-gtlev-adjuntos-lista="1">
                    <?php foreach ($gtlevAdjuntos as $gtlevAdj):
                        $gtlevAdjUrl = app_path((string) ($gtlevAdj['ruta'] ?? ''));
                        $gtlevAdjImg = (str_starts_with((string) ($gtlevAdj['mime'] ?? ''), 'image/') && !preg_match('#image/hei[cf]#i', (string) ($gtlevAdj['mime'] ?? '')))
                            || preg_match('/\.(jpe?g|png|webp|gif)$/i', (string) ($gtlevAdj['ruta'] ?? ''));
                    ?>
                        <li class="flex items-center justify-between gap-2 rounded-md border border-secondary/10 bg-neutral/30 p-2">
                            <a href="<?php echo s($gtlevAdjUrl); ?>" target="_blank" rel="noopener" hx-boost="false"
                               class="flex min-w-0 items-center gap-3 text-xs font-semibold text-tertiary hover:underline" title="Abrir en grande">
                                <?php if ($gtlevAdjImg): ?>
                                    <img src="<?php echo s($gtlevAdjUrl); ?>" alt="<?php echo s((string) ($gtlevAdj['nombre'] ?? 'Foto')); ?>" loading="lazy" class="h-16 w-16 shrink-0 rounded object-cover border border-secondary/20 bg-white">
                                <?php else: ?>
                                    <span class="inline-flex h-16 w-16 shrink-0 items-center justify-center rounded border border-secondary/20 bg-white text-secondary"><i data-core-icon="file-text" class="h-6 w-6"></i></span>
                                <?php endif; ?>
                                <span class="truncate"><?php echo s((string) ($gtlevAdj['nombre'] ?? 'adjunto')); ?></span>
                            </a>
                            <form method="post"
                                  action="<?php echo s($gtlevFichaRouteUrl . '&action=adjunto_eliminar'); ?>"
                                  hx-post="<?php echo s($gtlevFichaRouteUrl . '&action=adjunto_eliminar'); ?>"
                                  hx-target="#main-content"
                                  hx-swap="innerHTML"
                                  hx-push-url="<?php echo s($gtlevFichaAdminUrl); ?>"
                                  hx-confirm="¿Eliminar este adjunto?"
                                  class="inline">
                                <input type="hidden" name="adjunto_id" value="<?php echo (int) ($gtlevAdj['id'] ?? 0); ?>">
                                <button type="submit" class="text-secondary hover:text-red-500" aria-label="Eliminar adjunto">
                                    <i data-core-icon="trash-2" class="h-4 w-4"></i>
                                </button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
    <?php endif; ?>
</div>
<script data-fragment-script="gtlev-adjunto-previa">
(() => {
    // Vista previa pequeña del archivo elegido, antes de subirlo.
    const input = document.querySelector('[data-gtlev-adjunto-input]');
    const caja = document.querySelector('[data-gtlev-adjunto-previa]');
    if (!input || !caja || input.dataset.gtlevBound === '1') return;
    input.dataset.gtlevBound = '1';
    const img = caja.querySelector('img');
    const nombre = caja.querySelector('[data-gtlev-adjunto-previa-nombre]');
    let url = '';
    input.addEventListener('change', () => {
        if (url) { URL.revokeObjectURL(url); url = ''; }
        const f = input.files && input.files[0];
        if (!f) { caja.style.display = 'none'; return; }
        nombre.textContent = f.name + ' · pulsa «Subir adjunto» para guardarlo';
        const esImg = /^image\//i.test(f.type || '') || /\.(jpe?g|png|webp|gif|heic|heif)$/i.test(f.name || '');
        img.style.display = esImg ? '' : 'none';
        if (esImg) {
            url = URL.createObjectURL(f);
            img.onerror = () => { img.style.display = 'none'; };
            img.src = url;
        }
        caja.style.display = 'flex';
    });
})();
</script>
<?php include __DIR__ . '/partials/gtlev_acciones_js.php'; ?>
