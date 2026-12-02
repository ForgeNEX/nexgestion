<?php
/**
 * Ficha de una entrada de la lista de espera: detalle completo, adjuntos y las
 * acciones que la mueven fuera del módulo (Pasar a cliente / enviar a Taller).
 *
 * La vista compone; `lib.php` lee y normaliza. No comprueba permisos (el router
 * ya resolvió `views[].permissions`). El feedback es el toast global.
 */

require_once __DIR__ . '/../lib.php';

$levResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$levOk = ($levResultado['ok'] ?? null) === true;
$levError = (string) ($levResultado['error'] ?? '');
$levMensaje = (string) ($levResultado['message'] ?? '');

$levVista = 'lev_ficha';
$levRouteUrl = 'router.php?view=' . $levVista;
$levListaAdminUrl = 'admin.php?view=lev_lista';
$levListaRouteUrl = 'router.php?view=lev_lista';

$levId = (int) ($_GET['id'] ?? 0);
$levEntradaRaw = lev_obtener_entrada($pdo, $levId);
$levEntrada = $levEntradaRaw !== null ? lev_preparar_filas([$levEntradaRaw])[0] : null;
$levFichaAdminUrl = 'admin.php?view=' . $levVista . '&id=' . $levId;
$levFichaRouteUrl = $levRouteUrl . '&id=' . $levId;
?>
<?php
    $moduleHeroTitle = $levEntrada !== null ? (string) $levEntrada['cli_label'] : 'Entrada no encontrada';
    $moduleHeroDescription = $levEntrada !== null
        ? trim(((string) $levEntrada['veh_desc']) . ' · ' . ((string) $levEntrada['veh_ident']))
        : 'La entrada solicitada no existe o fue eliminada.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $levSectionActive = 'lev_lista';
    ob_start();
    include __DIR__ . '/partials/section_nav.php';
    ?>
        <a href="<?php echo s($levListaAdminUrl); ?>"
           hx-get="<?php echo s($levListaRouteUrl); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($levListaAdminUrl); ?>"
           class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Volver a la lista</a>
        <?php if ($levEntrada !== null): ?>
        <a href="<?php echo s($levListaAdminUrl . '&open_edit=' . $levId); ?>"
           hx-get="<?php echo s($levListaRouteUrl . '&open_edit=' . $levId); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($levListaAdminUrl . '&open_edit=' . $levId); ?>"
           class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Editar</a>
        <?php endif; ?>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6">

    <?php if ($levOk || $levError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $levOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($levOk ? ($levMensaje !== '' ? $levMensaje : 'Hecho.') : $levError); ?>"
             hidden></div>
    <?php endif; ?>

    <?php if ($levEntrada === null): ?>
        <section class="rounded-2xl border border-secondary/20 bg-surface p-8 text-center">
            <p class="text-sm text-secondary">La entrada no existe o fue eliminada de la lista de espera.</p>
        </section>
    <?php else:
        $levCliCreado = (bool) $levEntrada['cliente_creado'];
        $levEnTaller = (bool) $levEntrada['en_taller'];
        $levClienteId = (int) ($levEntrada['cliente_id'] ?? 0);
        $levAdjuntos = lev_listar_adjuntos($pdo, $levId);

        $levDato = static function (string $campo, string $vacio = '—') use ($levEntrada): string {
            $valor = trim((string) ($levEntrada[$campo] ?? ''));

            return $valor !== '' ? $valor : $vacio;
        };
    ?>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Acciones -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5 lg:col-span-3">
            <div class="flex flex-wrap items-center gap-3">
                <?php if (!$levCliCreado): ?>
                    <form method="post"
                          action="<?php echo s($levListaRouteUrl . '&action=pasar_a_cliente'); ?>"
                          hx-post="<?php echo s($levListaRouteUrl . '&action=pasar_a_cliente'); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($levListaAdminUrl); ?>"
                          class="inline">
                        <input type="hidden" name="id" value="<?php echo $levId; ?>">
                        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">
                            <i data-core-icon="user-plus" class="mr-2 h-4 w-4"></i>Pasar a cliente
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?php echo s(lev_cliente_url($levClienteId)); ?>"
                       hx-get="<?php echo s('router.php?view=clientes&modo=detalle&id=' . $levClienteId . '&tab=vista_general'); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s(lev_cliente_url($levClienteId)); ?>"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">
                        <i data-core-icon="user-check" class="mr-2 h-4 w-4"></i>Ver cliente en el CRM
                    </a>
                <?php endif; ?>

                <?php if (!$levEnTaller): ?>
                    <form method="post"
                          action="<?php echo s($levListaRouteUrl . '&action=marcar_taller'); ?>"
                          hx-post="<?php echo s($levListaRouteUrl . '&action=marcar_taller'); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($levListaAdminUrl); ?>"
                          class="inline">
                        <input type="hidden" name="id" value="<?php echo $levId; ?>">
                        <input type="hidden" name="client_id" value="<?php echo $levClienteId; ?>">
                        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">
                            <i data-core-icon="wrench" class="mr-2 h-4 w-4"></i>Enviar a Taller
                        </button>
                    </form>
                <?php else: ?>
                    <span class="<?php echo s(ui_badge_classes('success')); ?> inline-flex items-center gap-1">
                        <i data-core-icon="check" class="h-3 w-3"></i>Enviada a Taller
                    </span>
                <?php endif; ?>

                <a href="<?php echo s('admin.php?view=tr_recepcion'); ?>"
                   hx-get="<?php echo s('router.php?view=tr_recepcion'); ?>"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   hx-push-url="<?php echo s('admin.php?view=tr_recepcion'); ?>"
                   class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">
                    <i data-core-icon="arrow-right" class="mr-2 h-4 w-4"></i>Abrir Recepción del Taller
                </a>

                <form method="post"
                      action="<?php echo s($levListaRouteUrl . '&action=entrada_eliminar'); ?>"
                      hx-post="<?php echo s($levListaRouteUrl . '&action=entrada_eliminar'); ?>"
                      hx-target="#main-content"
                      hx-swap="innerHTML"
                      hx-push-url="<?php echo s($levListaAdminUrl); ?>"
                      hx-confirm="¿Eliminar esta entrada de la lista de espera?"
                      class="ml-auto inline">
                    <input type="hidden" name="id" value="<?php echo $levId; ?>">
                    <button type="submit" class="<?php echo s(ui_button_classes('danger', 'md')); ?> inline-flex">
                        <i data-core-icon="trash-2" class="mr-2 h-4 w-4"></i>Eliminar
                    </button>
                </form>
            </div>
        </section>

        <!-- Posible cliente -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-secondary">Posible cliente</h3>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs text-secondary">Nombre</dt><dd class="font-semibold text-primary"><?php echo s((string) $levEntrada['cli_label']); ?></dd></div>
                <div><dt class="text-xs text-secondary">Teléfono</dt><dd class="text-primary"><?php echo s($levDato('cli_telefono')); ?></dd></div>
                <div><dt class="text-xs text-secondary">Email</dt><dd class="text-primary"><?php echo s($levDato('cli_email')); ?></dd></div>
                <div><dt class="text-xs text-secondary">DNI / NIF</dt><dd class="text-primary"><?php echo s($levDato('cli_nif')); ?></dd></div>
                <div><dt class="text-xs text-secondary">Dirección</dt><dd class="text-primary"><?php echo s($levDato('cli_direccion')); ?></dd></div>
            </dl>
        </section>

        <!-- Vehículo -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5">
            <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-secondary">
                <i data-core-icon="<?php echo s((string) $levEntrada['tipo_icono']); ?>" class="h-4 w-4"></i><?php echo s((string) $levEntrada['tipo_label']); ?>
            </h3>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs text-secondary">Matrícula / ident.</dt><dd class="font-semibold text-primary"><?php echo s((string) $levEntrada['veh_ident']); ?></dd></div>
                <div><dt class="text-xs text-secondary">Marca y modelo</dt><dd class="text-primary"><?php echo s($levDato('veh_marca') . ' ' . $levDato('veh_modelo', '')); ?></dd></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><dt class="text-xs text-secondary">Año</dt><dd class="text-primary"><?php echo (int) ($levEntrada['veh_anio'] ?? 0) > 0 ? (int) $levEntrada['veh_anio'] : '—'; ?></dd></div>
                    <div><dt class="text-xs text-secondary">Kilómetros</dt><dd class="text-primary"><?php echo (int) ($levEntrada['veh_km'] ?? 0) > 0 ? number_format((int) $levEntrada['veh_km'], 0, ',', '.') : '—'; ?></dd></div>
                </div>
                <div><dt class="text-xs text-secondary">Bastidor / VIN</dt><dd class="text-primary"><?php echo s($levDato('veh_vin')); ?></dd></div>
                <div><dt class="text-xs text-secondary">Color</dt><dd class="text-primary"><?php echo s($levDato('veh_color')); ?></dd></div>
            </dl>
        </section>

        <!-- Seguimiento -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-secondary">Seguimiento</h3>
            <div class="mb-4 flex flex-wrap gap-2">
                <span class="<?php echo s(ui_badge_classes((string) $levEntrada['prioridad_tono'])); ?> inline-flex"><?php echo s((string) $levEntrada['prioridad_label']); ?></span>
                <span class="<?php echo s(ui_badge_classes((string) $levEntrada['estado_tono'])); ?> inline-flex"><?php echo s((string) $levEntrada['estado_label']); ?></span>
                <span class="<?php echo s(ui_badge_classes((string) $levEntrada['plazo_tono'])); ?> inline-flex"><?php echo s((string) $levEntrada['plazo_label']); ?></span>
            </div>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-xs text-secondary">Origen</dt><dd class="text-primary"><?php echo s((string) (lev_origenes()[(string) ($levEntrada['origen'] ?? '')] ?? $levDato('origen'))); ?></dd></div>
                <div><dt class="text-xs text-secondary">Cita</dt><dd class="text-primary"><?php echo $levDato('cita_fecha') !== '—' ? s(date('d/m/Y H:i', strtotime((string) $levEntrada['cita_fecha']))) : '—'; ?></dd></div>
                <div><dt class="text-xs text-secondary">Presupuesto estimado</dt><dd class="text-primary"><?php echo ($levEntrada['presupuesto_estimado'] ?? null) !== null ? s(number_format((float) $levEntrada['presupuesto_estimado'], 2, ',', '.')) . ' €' : '—'; ?></dd></div>
                <div><dt class="text-xs text-secondary">Alta</dt><dd class="text-primary"><?php echo $levDato('created_at') !== '—' ? s(date('d/m/Y H:i', strtotime((string) $levEntrada['created_at']))) : '—'; ?></dd></div>
            </dl>
        </section>

        <!-- Motivo y notas -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5 lg:col-span-2">
            <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-secondary">Motivo / avería</h3>
            <p class="whitespace-pre-line text-sm text-primary"><?php echo s($levDato('motivo')); ?></p>
            <?php if ($levDato('notas') !== '—'): ?>
                <h3 class="mb-3 mt-5 text-sm font-semibold uppercase tracking-wide text-secondary">Notas internas</h3>
                <p class="whitespace-pre-line text-sm text-secondary"><?php echo s($levDato('notas')); ?></p>
            <?php endif; ?>
        </section>

        <!-- Adjuntos -->
        <section class="rounded-2xl border border-secondary/20 bg-surface p-5">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-secondary">Adjuntos</h3>

            <form method="post"
                  enctype="multipart/form-data"
                  action="<?php echo s($levFichaRouteUrl . '&action=adjunto_subir'); ?>"
                  hx-post="<?php echo s($levFichaRouteUrl . '&action=adjunto_subir'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($levFichaAdminUrl); ?>"
                  hx-encoding="multipart/form-data"
                  class="mb-4 space-y-2">
                <input type="hidden" name="entrada_id" value="<?php echo $levId; ?>">
                <label for="lev-adjunto" class="<?php echo s(ui_field_label_classes('sm')); ?>">Foto o documento</label>
                <input id="lev-adjunto" type="file" name="adjunto" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.heic" required
                       class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
                <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Subir adjunto</button>
            </form>

            <?php if ($levAdjuntos === []): ?>
                <p class="text-xs text-secondary">Sin adjuntos todavía.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($levAdjuntos as $levAdj): ?>
                        <li class="flex items-center justify-between gap-2 rounded-md border border-secondary/10 bg-neutral/30 p-2">
                            <a href="<?php echo s(app_path((string) ($levAdj['ruta'] ?? ''))); ?>" target="_blank" rel="noopener"
                               class="truncate text-xs font-semibold text-tertiary hover:underline"><?php echo s((string) ($levAdj['nombre'] ?? 'adjunto')); ?></a>
                            <form method="post"
                                  action="<?php echo s($levFichaRouteUrl . '&action=adjunto_eliminar'); ?>"
                                  hx-post="<?php echo s($levFichaRouteUrl . '&action=adjunto_eliminar'); ?>"
                                  hx-target="#main-content"
                                  hx-swap="innerHTML"
                                  hx-push-url="<?php echo s($levFichaAdminUrl); ?>"
                                  hx-confirm="¿Eliminar este adjunto?"
                                  class="inline">
                                <input type="hidden" name="adjunto_id" value="<?php echo (int) ($levAdj['id'] ?? 0); ?>">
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
