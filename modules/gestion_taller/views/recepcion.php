<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

gt_workshop_ensure_operational_schema($pdo);
$settings = gt_settings_get($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
}

$clients = [];
$vehicles = [];
$staffUsers = [];
try {
    $clientsStmt = $pdo->query("SELECT id, name, email FROM clients WHERE lifecycle_stage='cliente' ORDER BY name ASC LIMIT 500");
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    try {
        $vehiclesStmt = $pdo->query("SELECT v.id, v.client_id, v.plate, v.vin, v.brand, v.model, v.model_year, v.mileage, v.color, f.tipo FROM mod_gt_vehicles v LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = v.id ORDER BY v.created_at DESC LIMIT 300");
    } catch (Throwable $e) {
        $vehiclesStmt = $pdo->query("SELECT id, client_id, plate, vin, brand, model, model_year, mileage, color, NULL AS tipo FROM mod_gt_vehicles ORDER BY created_at DESC LIMIT 300");
    }
    $vehicles = $vehiclesStmt ? $vehiclesStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $staffUsers = gt_fetch_active_users_basic($pdo, 250);
} catch (Throwable $e) {
    $actionError = 'No se pudieron cargar clientes, vehículos o responsables.';
}

// Cliente preseleccionado aunque no sea de la etapa «cliente» (lo añade al desplegable).
$gtClienteEnLista = static function (int $id) use ($pdo, &$clients): bool {
    if ($id <= 0) {
        return false;
    }
    if (in_array($id, array_map('intval', array_column($clients, 'id')), true)) {
        return true;
    }
    try {
        $st = $pdo->prepare('SELECT id, name, email FROM clients WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        if ($fila = $st->fetch(PDO::FETCH_ASSOC)) {
            array_unshift($clients, $fila);

            return true;
        }
    } catch (Throwable $e) {
    }

    return false;
};
// Llegada desde la lista de espera (?lev_id=): persona, vehículo y motivo ya capturados.
// La entrada queda «En recepción» (fuera de la lista) mientras esta pantalla esté abierta;
// recargar con F5 la mantiene así. Cliente y vehículo se crean al guardar la orden.
$gtLev = null;
$gtLevAviso = '';
$gtLevClienteId = 0;
$gtLevExistente = '';
$gtLevCliNuevo = false;
$gtLevVehiculo = null;
if ((int) ($_GET['lev_id'] ?? 0) > 0 && is_file(__DIR__ . '/../lib/lista_espera.php')) {
    require_once __DIR__ . '/../lib/lista_espera.php';
    try {
        $gtLev = gtlev_obtener_entrada($pdo, (int) $_GET['lev_id']);
        if ($gtLev !== null && in_array((string) ($gtLev['estado'] ?? ''), ['en_taller', 'descartado'], true)) {
            // Ya tiene orden (o se descartó): no se vuelve a abrir su recepción.
            if ($actionOk !== true) {
                $gtLevAviso = (string) $gtLev['estado'] === 'en_taller'
                    ? 'Esta entrada de la lista de espera ya está en el taller con su orden de trabajo.'
                    : 'Esta entrada de la lista de espera está descartada.';
            }
            $gtLev = null;
        } elseif ($gtLev !== null) {
            gtlev_marcar_en_recepcion($pdo, (int) $gtLev['id']);
        }
    } catch (Throwable $e) {
        $gtLev = null;
    }
}
if ($gtLev !== null) {
    // Cliente: el ya vinculado («Convertir a cliente»), o el que ya exista con su DNI, teléfono o email; si no, «Cliente nuevo».
    $gtLevVinculado = (int) ($gtLev['cliente_id'] ?? 0);
    if ($gtLevVinculado > 0 && $gtClienteEnLista($gtLevVinculado)) {
        $gtLevClienteId = $gtLevVinculado;
    } else {
        $gtLevSchema = gtlev_clients_schema($pdo);
        $gtLevEx = $gtLevSchema !== [] ? gtlev_cliente_existente($pdo, $gtLevSchema, (string) ($gtLev['cli_telefono'] ?? ''), (string) ($gtLev['cli_email'] ?? ''), (string) ($gtLev['cli_nif'] ?? '')) : null;
        if ($gtLevEx !== null && $gtClienteEnLista((int) $gtLevEx['id'])) {
            $gtLevClienteId = (int) $gtLevEx['id'];
            $gtLevExistente = gtlev_cliente_nombre_fila($gtLevEx['fila']) . ' (' . (['dni' => 'mismo DNI/NIF', 'telefono' => 'mismo teléfono', 'email' => 'mismo email'][$gtLevEx['por']] ?? 'mismo contacto') . ')';
        } else {
            $gtLevCliNuevo = true;
        }
    }
    // Vehículo ya registrado con esa matrícula (o bastidor): preseleccionado si hay cliente.
    if ($gtLevClienteId > 0 && (int) ($_GET['vehicle_id'] ?? 0) <= 0) {
        $gtLevVehiculo = gtlev_vehiculo_de_entrada($pdo, $gtLev);
    }
}
$gtLevTipo = $gtLev !== null && function_exists('gtlev_tipo_taller') ? gtlev_tipo_taller((string) ($gtLev['veh_tipo'] ?? '')) : 'turismo';
// Llegada desde la ficha del vehículo (?vehicle_id=): cliente y vehículo preseleccionados.
$preVehicleId = (int) ($_GET['vehicle_id'] ?? 0);
if ($preVehicleId <= 0 && $gtLevVehiculo !== null) {
    $preVehicleId = (int) $gtLevVehiculo['id'];
}
$preClientId = 0;
if ($preVehicleId > 0) {
    try {
        $preStmt = $pdo->prepare('SELECT v.id, v.client_id, v.plate, v.vin, v.brand, v.model, v.model_year, v.mileage, v.color, f.tipo FROM mod_gt_vehicles v LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = v.id WHERE v.id = ? LIMIT 1');
        $preStmt->execute([$preVehicleId]);
        $preVehicle = $preStmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($preVehicle)) {
            $preClientId = (int) $preVehicle['client_id'];
            if (!in_array($preVehicleId, array_map('intval', array_column($vehicles, 'id')), true)) {
                array_unshift($vehicles, $preVehicle);
            }
            if (!in_array($preClientId, array_map('intval', array_column($clients, 'id')), true)) {
                $preClient = $pdo->prepare('SELECT id, name, email FROM clients WHERE id = ? LIMIT 1');
                $preClient->execute([$preClientId]);
                if ($preClientRow = $preClient->fetch(PDO::FETCH_ASSOC)) {
                    array_unshift($clients, $preClientRow);
                }
            }
        } else {
            $preVehicleId = 0;
        }
    } catch (Throwable $e) {
        $preVehicleId = 0;
    }
}

$orderTypeOptions = gt_order_type_options();
$priorityOptions = gt_priority_options();
$fuelLevelOptions = gt_fuel_level_options();
$intakeChecklistOptions = gt_intake_checklist_options();
$defaultVehicleColor = gt_vehicle_normalize_color('');
// Recepción según el tipo de vehículo (1.7.0): perfiles y checklist por familia.
require_once __DIR__ . '/../lib/tipos_taller.php';
$gtTipos = gt_tipos_vehiculo();
$gtPerfiles = [];
foreach (array_keys($gtTipos) as $gtTipoKey) {
    $gtPerfiles[$gtTipoKey] = gt_recepcion_perfil($gtTipoKey);
}
$gtPlantillas = gt_checklist_plantillas($pdo);
if ($gtLevClienteId > 0) {
    $preClientId = $gtLevClienteId;
} elseif ($gtLevCliNuevo) {
    $preClientId = 0; // «Cliente nuevo» con los datos de la persona: se da de alta al guardar.
}
// ?client_id= explícito: manda sobre el dueño del vehículo.
if ((int) ($_GET['client_id'] ?? 0) > 0 && $gtClienteEnLista((int) $_GET['client_id'])) {
    $preClientId = (int) $_GET['client_id'];
}
// Vehículo preseleccionado que figura a nombre de otro cliente: se usa igualmente (sin cambiar su propietario).
$gtPreAjeno = '';
if ($preVehicleId > 0 && $preClientId > 0 && isset($preVehicle) && is_array($preVehicle) && (int) $preVehicle['client_id'] !== $preClientId) {
    try {
        $st = $pdo->prepare('SELECT name FROM clients WHERE id = ? LIMIT 1');
        $st->execute([(int) $preVehicle['client_id']]);
        $gtPreAjeno = (string) ($st->fetchColumn() ?: ('cliente #' . (int) $preVehicle['client_id']));
    } catch (Throwable $e) {
        $gtPreAjeno = 'otro cliente';
    }
}
$gtLv = static fn (string $k): string => s((string) ($gtLev[$k] ?? ''));
// Prioridad heredada de la lista de espera (alta / neutra / baja → alta / media / baja).
$gtPrioridadInicial = 'media';
if ($gtLev !== null && function_exists('gtlev_prioridad_taller')) {
    $gtPrioridadInicial = gtlev_prioridad_taller((string) ($gtLev['prioridad'] ?? ''));
}
if (!array_key_exists($gtPrioridadInicial, $priorityOptions)) {
    $gtPrioridadInicial = 'media';
}
// Vehículos para el selector: el JS lista solo los del cliente elegido (y rellena la ficha con sus datos).
$gtVehiculosJs = [];
foreach ($vehicles as $v) {
    $gtVehAjeno = $gtPreAjeno !== '' && (int) $v['id'] === $preVehicleId;
    $gtVehiculosJs[] = [
        'id' => (int) $v['id'],
        'client_id' => $gtVehAjeno ? $preClientId : (int) ($v['client_id'] ?? 0),
        'label' => trim((string) ($v['plate'] ?? '') . ' · ' . trim((string) ($v['brand'] ?? '') . ' ' . (string) ($v['model'] ?? ''))) . ($gtVehAjeno ? ' · a nombre de ' . $gtPreAjeno : ''),
        'plate' => (string) ($v['plate'] ?? ''),
        'vin' => (string) ($v['vin'] ?? ''),
        'brand' => (string) ($v['brand'] ?? ''),
        'model' => (string) ($v['model'] ?? ''),
        'year' => (int) ($v['model_year'] ?? 0) > 0 ? (string) (int) $v['model_year'] : '',
        'mileage' => (string) ($v['mileage'] ?? ''),
        'color' => gt_vehicle_normalize_color((string) ($v['color'] ?? '')),
        'tipo' => (string) (($v['tipo'] ?? '') !== '' ? $v['tipo'] : 'turismo'),
    ];
}
?>

<div class="space-y-6" id="gt-recepcion-root"<?php echo $gtLev !== null ? ' data-gt-lev-id="' . (int) $gtLev['id'] . '"' : ''; ?> data-gt-perfiles="<?php echo s(json_encode($gtPerfiles, JSON_UNESCAPED_UNICODE)); ?>" data-gt-vehiculos="<?php echo s(json_encode($gtVehiculosJs, JSON_UNESCAPED_UNICODE)); ?>" data-gt-tipos-label="<?php echo s(json_encode(array_map(static fn ($t) => (string) ($t['label'] ?? ''), $gtTipos), JSON_UNESCAPED_UNICODE)); ?>">
    <?php if ($gtLev !== null): ?>
        <div class="flex flex-wrap items-center gap-3 rounded-md border border-tertiary/30 bg-tertiary/10 px-4 py-3 text-sm text-primary" data-gt-lev-aviso data-guia="recepcion-lev">
            <p class="flex-1">Recepción de la lista de espera: <?php echo s(trim((string) $gtLev['cli_nombre'] . ' ' . (string) ($gtLev['cli_apellidos'] ?? ''))); ?> · <?php echo s((string) ($gtLev['veh_matricula'] ?? '') !== '' ? (string) $gtLev['veh_matricula'] : (string) ($gtLev['veh_vin'] ?? '')); ?>. Revisa los datos, completa lo que falte y registra el ingreso.<?php
                $gtLevExtra = [];
                if ((string) ($gtLev['cita_fecha'] ?? '') !== '') { $gtLevExtra[] = 'Cita: ' . date('d/m/Y H:i', strtotime((string) $gtLev['cita_fecha'])); }
                if ((string) ($gtLev['plazo_fecha'] ?? '') !== '') { $gtLevExtra[] = 'Plazo: ' . date('d/m/Y', strtotime((string) $gtLev['plazo_fecha'])); }
                if (($gtLev['presupuesto_estimado'] ?? null) !== null) { $gtLevExtra[] = 'Presupuesto estimado: ' . number_format((float) $gtLev['presupuesto_estimado'], 2, ',', '.') . ' €'; }
                $gtLevNAdj = function_exists('gtlev_listar_adjuntos') ? count(gtlev_listar_adjuntos($pdo, (int) $gtLev['id'])) : 0;
                if ($gtLevNAdj > 0) { $gtLevExtra[] = $gtLevNAdj . ' archivo(s) adjunto(s) que pasarán a los documentos de la orden'; }
                echo $gtLevExtra !== [] ? ' <span class="block mt-1 text-xs text-secondary">' . s(implode(' · ', $gtLevExtra)) . '</span>' : '';
            ?><?php if ($gtLevCliNuevo): ?> El cliente se dará de alta en el CRM al guardar.<?php elseif ($gtLevExistente !== ''): ?> Ya existe en el CRM: se usa el cliente «<?php echo s($gtLevExistente); ?>».<?php endif; ?><?php if ($gtPreAjeno !== ''): ?> El vehículo figura a nombre de «<?php echo s($gtPreAjeno); ?>»: se usa sin cambiar su propietario.<?php endif; ?></p>
            <input type="hidden" form="gt-reception-form" name="lev_id" value="<?php echo (int) $gtLev['id']; ?>">
            <form hx-post="router.php?view=gtlev_lista&amp;action=lev_devolver" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtlev_lista" data-gt-lev-cancelar class="inline">
                <input type="hidden" name="id" value="<?php echo (int) $gtLev['id']; ?>">
                <button type="submit" id="gt-lev-cancelar" data-testid="gt-lev-cancelar" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Cancelar recepción</button>
            </form>
        </div>
    <?php elseif ($gtLevAviso !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/30 px-4 py-3 text-sm text-primary" data-gt-lev-aviso><?php echo s($gtLevAviso); ?></div>
    <?php endif; ?>
    <?php $gtTrasResguardo = ($module_action_result['origen'] ?? '') === 'resguardo' && (int) ($module_action_result['order_id'] ?? 0) > 0; ?>
    <?php if ($actionOk === true || $gtTrasResguardo): ?>
        <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Guardado correctamente.'); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Guardado correctamente.'); ?></p>
        </div>
        <?php endif; ?>
        <?php
        // Etiqueta QR del vehículo recién recibido (app móvil del taller).
        $gtEtqOrden = (int) ($module_action_result['order_id'] ?? 0);
        if ($gtEtqOrden > 0 && is_file(__DIR__ . '/../lib/movil.php')):
            require_once __DIR__ . '/../lib/movil.php';
            $gtEtqPuede = gt_perm_tiene($pdo, 'gtm_etiqueta.ver') && gtm_puede($pdo, 'etiqueta');
            $gtEtqAuto = $gtEtqPuede && gtm_etiqueta_ajustes($pdo)['auto_recepcion'];
            $gtEtqUrl = 'view=gtm_etiqueta&id=' . $gtEtqOrden;
            // Coche de sustitución pedido en la recepción: se ofrece darlo ya (y no se salta sola a la etiqueta).
            $gtSustPide = false;
            try {
                $gtSustSt = $pdo->prepare('SELECT necesita_sustitucion, client_id FROM mod_gt_work_orders WHERE id = ?');
                $gtSustSt->execute([$gtEtqOrden]);
                $gtSustRow = $gtSustSt->fetch(PDO::FETCH_ASSOC) ?: [];
                $gtSustPide = (int) ($gtSustRow['necesita_sustitucion'] ?? 0) === 1 && is_file(__DIR__ . '/gtsus_ficha.php');
            } catch (Throwable $e) {
            }
            // Ya no salta sola a la etiqueta: tapaba el resguardo de entrada recién firmado.
            // La etiqueta se imprime con su botón.
            $gtEtqAuto = false;
            ?>
            <?php require_once __DIR__ . '/../lib/resguardo.php'; $gtResDatos = gtres_datos($pdo, $gtEtqOrden); ?>
            <?php if ($gtResDatos !== null):
                $gtResPdf = 'router.php?view=gt_recepcion&action=resguardo_pdf&id=' . $gtEtqOrden;
                $gtResEnv = 'router.php?view=gt_recepcion&action=resguardo_enviar';
            ?>
            <section class="rounded-lg border-2 border-tertiary/40 bg-surface p-4 space-y-3 shadow-sm" data-gt-resguardo-opciones="1" data-guia="recepcion-resguardo">
                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Resguardo de entrada · <?php echo s($gtResDatos['numero']); ?></h3>
                    <p class="text-sm text-primary">Documento para el cliente con sus datos, los del vehículo, el estado de entrada, las condiciones y las firmas. Los datos del taller se añaden solos al documento.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" data-gt-imprimir-resguardo class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase inline-flex items-center gap-2"><i data-core-icon="printer" class="h-4 w-4"></i>Imprimir</button>
                    <a href="<?php echo s($gtResPdf); ?>" target="_blank" rel="noopener" hx-boost="false" data-gt-resguardo-pdf class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase inline-flex items-center gap-2"><i data-core-icon="download" class="h-4 w-4"></i>Ver / descargar PDF</a>
                    <button type="button" data-gt-imprimir-resguardo-firmar class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase inline-flex items-center gap-2" title="Sin la firma de la pantalla: con los huecos para que el cliente firme con bolígrafo"><i data-core-icon="pen-line" class="h-4 w-4"></i>Imprimir para firmar en papel</button>
                    <a href="<?php echo s($gtResPdf . '&firmar=1'); ?>" target="_blank" rel="noopener" hx-boost="false" data-gt-resguardo-pdf-firmar class="label-mono text-[10px] text-tertiary underline">PDF para firmar</a>
                </div>
                <form method="post" action="<?php echo s($gtResEnv); ?>" hx-post="<?php echo s($gtResEnv); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-disabled-elt="find button[type=submit]" class="flex flex-wrap items-end gap-2" data-gt-resguardo-correo>
                    <input type="hidden" name="work_order_id" value="<?php echo (int) $gtEtqOrden; ?>">
                    <label class="flex-1 min-w-[14rem]"><span class="label-mono text-[10px] text-secondary block mb-1">Enviar por correo a</span>
                        <input type="email" name="email" required value="<?php echo s($gtResDatos['cliente']['email']); ?>" placeholder="correo del cliente" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
                    <button type="submit" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase inline-flex items-center gap-2"><i data-core-icon="mail" class="h-4 w-4"></i>Enviar con el PDF</button>
                </form>
            </section>
            <template data-gt-resguardo><?php echo gtres_cuerpo($pdo, $gtEtqOrden); ?></template>
            <template data-gt-resguardo-firmar><?php echo gtres_cuerpo($pdo, $gtEtqOrden, true); ?></template>
            <script data-fragment-script="gt-recepcion-resguardo">
            (() => {
                // «Imprimir»: el resguardo de entrada en una ventana aparte, lista para imprimir o guardar en PDF.
                // «Imprimir»: con las firmas de la pantalla. «Imprimir para firmar en papel»: con los huecos vacíos.
                [['[data-gt-imprimir-resguardo]', 'template[data-gt-resguardo]'], ['[data-gt-imprimir-resguardo-firmar]', 'template[data-gt-resguardo-firmar]']].forEach(([selBoton, selPlantilla]) => {
                const b = document.querySelector(selBoton);
                if (!b || b.dataset.gtBound === '3') return;
                b.dataset.gtBound = '3';
                b.addEventListener('click', () => {
                    const tpl = document.querySelector(selPlantilla);
                    const w = window.open('', '_blank');
                    if (!tpl || !w) return;
                    w.document.write('<!doctype html><html lang="es"><head><meta charset="utf-8"></head><body style="margin:0">' + tpl.innerHTML + '</body></html>');
                    w.document.close();
                    w.document.title = 'Resguardo de entrada';
                    w.focus();
                    setTimeout(() => w.print(), 300);
                });
                });
            })();
            </script>
            <?php endif; ?>
            <div class="flex flex-wrap items-center gap-2 rounded-md border border-tertiary/30 bg-tertiary/10 px-4 py-3" data-gt-etiqueta-recepcion="<?php echo $gtEtqAuto ? '1' : '0'; ?>" data-guia="recepcion-tras">
                <span class="text-sm text-primary flex-1">Código del vehículo: <strong><?php echo s(gtm_codigo_mostrar(gtm_codigo_orden($pdo, $gtEtqOrden))); ?></strong>. Imprime la etiqueta y pégala en el vehículo.</span>
                <?php if ($gtEtqPuede): ?><a href="<?php echo s('admin.php?' . $gtEtqUrl); ?>" hx-get="<?php echo s('router.php?' . $gtEtqUrl . '&auto=1'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?' . $gtEtqUrl); ?>" data-gt-etiqueta-ir class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Imprimir etiqueta QR</a><?php endif; ?>
                <a href="<?php echo s('admin.php?view=gtot_orden&id=' . $gtEtqOrden); ?>" hx-get="<?php echo s('router.php?view=gtot_orden&id=' . $gtEtqOrden); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=gtot_orden&id=' . $gtEtqOrden); ?>" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Abrir la orden</a>
            </div>
            <?php
            if ($gtSustPide):
                $gtSustUrl = 'view=gtsus_ficha&work_order_id=' . $gtEtqOrden . '&client_id=' . (int) ($gtSustRow['client_id'] ?? 0);
                ?>
                <div class="flex flex-wrap items-center gap-2 rounded-md border border-amber-500/30 bg-amber-500/10 px-4 py-3" data-gt-sustitucion-recepcion="1">
                    <span class="text-sm text-primary flex-1">El cliente necesita <strong>coche de sustitución</strong>.</span>
                    <a href="<?php echo s('admin.php?' . $gtSustUrl); ?>" hx-get="<?php echo s('router.php?' . $gtSustUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?' . $gtSustUrl); ?>" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Dar coche de sustitución</a>
                </div>
            <?php endif; ?>

            <?php
            $gtPapel = false;
            try {
                $gtPapelSt = $pdo->prepare('SELECT firma_papel FROM mod_gt_work_orders WHERE id = ?');
                $gtPapelSt->execute([$gtEtqOrden]);
                $gtPapel = (int) $gtPapelSt->fetchColumn() === 1;
            } catch (Throwable $e) {
            }
            if ($gtPapel):
                $gtPapelUrl = 'router.php?view=gtot_orden&id=' . $gtEtqOrden . '&tab=documentos&action=ot_documento_subir';
            ?>
                <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-4 py-3 space-y-2" data-gt-firma-papel-pendiente="1">
                    <p class="text-sm text-primary"><b>Firma en papel:</b> 1) pulsa «Imprimir para firmar en papel» en el resguardo de entrada, 2) que el cliente lo firme con bolígrafo, 3) haz una foto del papel firmado y súbela aquí. También puedes subirla luego desde la orden.</p>
                    <form method="post" action="<?php echo s($gtPapelUrl); ?>" hx-post="<?php echo s($gtPapelUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=gtot_orden&id=' . $gtEtqOrden . '&tab=documentos'); ?>" hx-encoding="multipart/form-data" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $gtEtqOrden; ?>">
                        <input type="hidden" name="area" value="resguardo">
                        <input type="file" name="documento" accept="image/*,application/pdf" capture="environment" required class="text-sm">
                        <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Subir resguardo firmado</button>
                    </form>
                </div>
            <?php endif; ?>
            <div class="flex justify-end"><a href="admin.php?view=gt_recepcion" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_recepcion" data-gt-nueva-recepcion class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Nueva recepción</a></div>
            <?php if ($gtEtqAuto): ?><script data-fragment-script="gt-recepcion-etiqueta">(() => { const b = document.querySelector('[data-gt-etiqueta-recepcion="1"] [data-gt-etiqueta-ir]'); if (b) setTimeout(() => b.click(), 900); })();</script><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" hx-get="router.php?view=gt_activos" hx-target="#main-content" hx-push-url="admin.php?view=gt_activos" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Órdenes activas</button><button type="button" hx-get="router.php?view=gt_panel" hx-target="#main-content" hx-push-url="admin.php?view=gt_panel" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver al panel</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = (string) ($settings['texts']['reception_title'] ?? 'Recepción de Vehículos'); $moduleHeroDescription = 'Ficha de entrada operativa para abrir una orden con responsable, promesa de entrega, checklist y conformidad del cliente.'; require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_recepcion'); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

    <?php include __DIR__ . '/partials/gt_aviso_coincidencia.php'; ?>
    <?php $gtRecepcionHecha = ($actionOk === true || $gtTrasResguardo) && (int) ($module_action_result['order_id'] ?? 0) > 0; ?>
    <form id="gt-reception-form"<?php echo $gtRecepcionHecha ? ' hidden' : ''; ?> hx-post="<?php echo s('router.php?view=gt_recepcion&action=save_order' . ($gtLev !== null ? '&lev_id=' . (int) $gtLev['id'] : '')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" enctype="multipart/form-data" novalidate class="space-y-6">
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-gt-paso data-guia="recepcion-cliente">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Titular y unidad</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Cliente y vehículo</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 1</span>
            </div>
            <div data-gt-paso-error="1" hidden role="alert" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><ul class="label-mono text-[10px] text-red-700 space-y-1"></ul></div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="xl:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Cliente</label>
                    <select id="gt-client-id" name="client_id" required data-core-select data-core-select-placeholder="Selecciona cliente" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="">Selecciona cliente</option>
                        <?php if ($gtLevCliNuevo): ?><option value="nuevo" selected>Cliente nuevo · <?php echo s(trim((string) $gtLev['cli_nombre'] . ' ' . (string) ($gtLev['cli_apellidos'] ?? ''))); ?></option><?php endif; ?>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo $preClientId > 0 && (int) $c['id'] === $preClientId ? 'selected' : ''; ?>>
                                <?php echo s((string) $c['name']); ?><?php echo ($c['email'] ?? '') !== '' ? ' · ' . s((string) $c['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="xl:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Vehículo existente</label>
                    <select id="gt-vehicle-id" name="vehicle_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Crear nuevo o elegir existente" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="0">Crear nuevo</option>
                        <?php foreach ($vehicles as $v): if (!($gtPreAjeno !== '' && (int) $v['id'] === $preVehicleId) && ($preClientId <= 0 || (int) ($v['client_id'] ?? 0) !== $preClientId)) { continue; } ?>
                            <option
                                value="<?php echo (int) $v['id']; ?>"
                                data-client-id="<?php echo (int) ($v['client_id'] ?? 0); ?>"
                                data-plate="<?php echo s((string) ($v['plate'] ?? '')); ?>"
                                data-brand="<?php echo s((string) ($v['brand'] ?? '')); ?>"
                                data-model="<?php echo s((string) ($v['model'] ?? '')); ?>"
                                data-mileage="<?php echo s((string) ($v['mileage'] ?? '')); ?>"
                                data-year="<?php echo (int) ($v['model_year'] ?? 0) > 0 ? (int) $v['model_year'] : ''; ?>"
                                data-color="<?php echo s(gt_vehicle_normalize_color((string) ($v['color'] ?? ''))); ?>"
                                data-tipo="<?php echo s((string) (($v['tipo'] ?? '') !== '' ? $v['tipo'] : 'turismo')); ?>"
                            >
                                <?php echo s((string) $v['plate']); ?> · <?php echo s(trim((string) ($v['brand'] ?? '') . ' ' . (string) ($v['model'] ?? ''))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="label-mono text-[9px] text-secondary mt-1">Solo se listan vehículos del cliente seleccionado.</p>
                </div>
                <?php if ($gtLevCliNuevo): ?>
                <div class="md:col-span-2 xl:col-span-4 rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3" data-gt-cli-nuevo>
                    <p class="label-mono text-[10px] text-secondary">Cliente nuevo · datos de la lista de espera (se crea al guardar; si ya existe con el mismo DNI, teléfono o email, se usa ese)</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <?php foreach (['cli_nombre' => ['Nombre', 'text'], 'cli_apellidos' => ['Apellidos', 'text'], 'cli_telefono' => ['Teléfono', 'tel'], 'cli_email' => ['Email', 'email'], 'cli_nif' => ['DNI / NIF', 'text'], 'cli_direccion' => ['Dirección', 'text']] as $gtCnCampo => [$gtCnLabel, $gtCnTipo]): ?>
                            <div>
                                <label for="gt-<?php echo s(str_replace('_', '-', $gtCnCampo)); ?>" class="label-mono text-[10px] text-secondary block mb-2"><?php echo s($gtCnLabel); ?></label>
                                <input id="gt-<?php echo s(str_replace('_', '-', $gtCnCampo)); ?>" type="<?php echo s($gtCnTipo); ?>" name="<?php echo s($gtCnCampo); ?>" value="<?php echo $gtLv($gtCnCampo); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <div data-guia="recepcion-vehiculo">
                    <label for="gt-vehicle-tipo" class="label-mono text-[10px] text-secondary block mb-2">Tipo de vehículo</label>
                    <select id="gt-vehicle-tipo" name="vehicle_tipo" data-gt-tipo-select="1" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <?php foreach ($gtTipos as $gtTk => $gtTv): ?><option value="<?php echo s($gtTk); ?>" <?php echo $gtTk === $gtLevTipo ? 'selected' : ''; ?>><?php echo s((string) $gtTv['label']); ?></option><?php endforeach; ?>
                    </select>
                    <p class="label-mono text-[9px] text-secondary mt-1">Adapta la ficha de entrada, el checklist y el plano de diagnóstico.</p>
                </div>
                <label class="inline-flex items-center gap-2 self-end text-sm text-primary" data-gt-perfil="sinmatricula"><input type="checkbox" name="sin_matricula" value="1" class="rounded border-secondary/30"> Sin matrícula (se identifica por el nº de bastidor / cuadro / serie)</label>

                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Matrícula</label>
                    <input id="gt-plate" type="text" name="plate" value="<?php echo $gtLv('veh_matricula'); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 uppercase" placeholder="1234ABC">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2" data-gt-vin-label="1">VIN / bastidor</label>
                    <input id="gt-vin" type="text" name="vin" value="<?php echo $gtLv('veh_vin'); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 uppercase" placeholder="Número de bastidor, cuadro o serie">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Marca</label>
                    <input id="gt-brand" type="text" name="brand" value="<?php echo $gtLv('veh_marca'); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Modelo</label>
                    <input id="gt-model" type="text" name="model" value="<?php echo $gtLv('veh_modelo'); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label for="gt-color" class="label-mono text-[10px] text-secondary block mb-2">Color</label>
                    <div class="flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-2 py-2">
                        <?php $gtColorInicial = $gtLev !== null && function_exists('gtlev_color_hex') && gtlev_color_hex((string) ($gtLev['veh_color'] ?? '')) !== '' ? gtlev_color_hex((string) $gtLev['veh_color']) : $defaultVehicleColor; ?>
                        <input id="gt-color" type="color" name="color" value="<?php echo s($gtColorInicial); ?>" data-vehicle-color class="h-9 w-12 shrink-0 cursor-pointer rounded border-0 bg-transparent p-0">
                        <output for="gt-color" data-vehicle-color-value class="label-mono text-[10px] text-secondary"><?php echo s(strtoupper($gtColorInicial)); ?></output>
                    </div>
                    <p class="label-mono text-[9px] text-secondary mt-1">Se guarda en el vehículo y colorea su silueta en el plano de diagnóstico.</p>
                </div>

                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Año</label>
                    <input id="gt-model-year" type="number" min="1950" max="2100" name="model_year" value="<?php echo $gtLv('veh_anio'); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Kilometraje</label>
                    <input id="gt-mileage" type="number" min="0" name="mileage" value="<?php echo $gtLv('veh_km'); ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="0">
                </div>
                <div data-gt-perfil="bateria" hidden>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Nº de serie de la batería</label>
                    <input type="text" name="bateria_serie" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 uppercase">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Precinto / marca de identificación</label>
                    <input type="text" name="precinto" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Opcional">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Apellido seguridad</label>
                    <input id="gt-security-lastname" type="text" name="security_lastname" value="<?php echo $gtLev !== null && function_exists('gtlev_apellido_verificacion') ? s(gtlev_apellido_verificacion($gtLev)) : ''; ?>" required class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Apellido de verificación">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Tipo de orden</label>
                    <select name="order_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo de orden" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <?php foreach ($orderTypeOptions as $value => $label): ?>
                            <option value="<?php echo s($value); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-gt-paso data-guia="recepcion-planificacion">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Planificación</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Responsable y compromiso</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 2</span>
            </div>
            <div data-gt-paso-error="2" hidden role="alert" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><ul class="label-mono text-[10px] text-red-700 space-y-1"></ul></div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Responsable técnico</label>
                    <select name="assigned_user_id" data-core-select data-core-select-placeholder="Asignar responsable" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="">Sin asignar</option>
                        <?php foreach ($staffUsers as $staff): ?>
                            <option value="<?php echo (int) ($staff['id'] ?? 0); ?>"<?php echo $gtLev !== null && (int) ($gtLev['asignado_user_id'] ?? 0) > 0 && (int) ($gtLev['asignado_user_id'] ?? 0) === (int) ($staff['id'] ?? 0) ? ' selected' : ''; ?>>
                                <?php echo s((string) ($staff['name'] ?? 'Usuario')); ?><?php echo (($staff['email'] ?? '') !== '') ? ' · ' . s((string) $staff['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Prioridad</label>
                    <select name="priority" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <?php foreach ($priorityOptions as $value => $label): ?>
                            <option value="<?php echo s($value); ?>" <?php echo $value === $gtPrioridadInicial ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Entrega prometida</label>
                    <input type="text" name="promised_delivery_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Entrega prometida" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2" for="gt-tiempo-previsto">Tiempo previsto (h)</label>
                    <input type="text" id="gt-tiempo-previsto" name="tiempo_previsto_h" inputmode="decimal" placeholder="Horas de trabajo estimadas" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div data-gt-perfil="llaves">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Nº de llaves</label>
                    <input type="number" min="0" max="10" name="intake_key_count" value="1" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-gt-paso data-guia="recepcion-checklist">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Recepción física</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Checklist de entrada</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 3</span>
            </div>
            <div data-gt-paso-error="3" hidden role="alert" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><ul class="label-mono text-[10px] text-red-700 space-y-1"></ul></div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div data-gt-perfil="energia">
                    <label class="label-mono text-[10px] text-secondary block mb-2" data-gt-energia-label="1">Nivel de combustible</label>
                    <select name="intake_fuel_level" data-core-select data-core-select-search="false" data-core-select-placeholder="Nivel de combustible" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="">No indicado</option>
                        <?php foreach ($fuelLevelOptions as $value => $label): ?>
                            <option value="<?php echo s($value); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Testigos / avisos observados</label>
                    <input type="text" name="intake_warning_lights" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="ABS, motor, mantenimiento, airbag...">
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Accesorios entregados</label>
                    <textarea name="intake_accessories" rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Documentación, tornillo antirrobo, cargador, silla infantil, mando..."></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Daños visibles / observaciones de entrada</label>
                    <textarea name="intake_visible_damage" rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Golpe aleta delantera, rayas paragolpes, interior sucio..."></textarea>
                </div>
            </div>

            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">Confirmaciones de recepción</p>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?php foreach ($gtPlantillas as $gtFam => $gtOpts): ?>
                        <div data-gt-check-familia="<?php echo s($gtFam); ?>" class="contents" <?php echo $gtFam === gt_vehicle_family($gtLevTipo) ? '' : 'hidden'; ?>>
                        <?php foreach ($gtOpts as $checkKey => $checkLabel): ?>
                            <label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-surface px-3 py-2 text-sm text-primary">
                                <input type="checkbox" name="intake_checklist[<?php echo s($checkKey); ?>]" value="1" <?php echo $gtFam === gt_vehicle_family($gtLevTipo) ? '' : 'disabled'; ?> class="rounded border-secondary/30 text-tertiary focus:ring-tertiary/30">
                                <span><?php echo s($checkLabel); ?></span>
                            </label>
                        <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <?php require_once __DIR__ . '/../lib/recepcion_fotos.php'; ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-gt-fotos-seccion>
            <div>
                <p class="label-mono text-[10px] text-secondary">Estado de entrada</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Fotos del vehículo</h3>
            </div>
            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3" data-gt-fotos data-guia="recepcion-fotos">
                <p class="text-sm text-primary">Haz o elige varias fotos del vehículo tal y como entra. Al registrar la orden se guardan en sus <strong>Documentos</strong>.</p>
                <div class="rounded-lg border border-secondary/10 bg-surface p-4 space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex cursor-pointer items-center gap-2 px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase focus-within:ring-2 focus-within:ring-tertiary/40">
                            <i data-core-icon="camera" class="h-4 w-4"></i>Hacer foto
                            <input type="file" accept="image/*" capture="environment" data-gt-fotos-elegir class="sr-only">
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-2 px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase focus-within:ring-2 focus-within:ring-tertiary/40">
                            <i data-core-icon="image-plus" class="h-4 w-4"></i>Elegir fotos
                            <input type="file" accept="image/*" multiple data-gt-fotos-elegir class="sr-only">
                        </label>
                        <span class="label-mono text-[9px] text-secondary" data-gt-fotos-contador>Sin fotos</span>
                    </div>
                    <input type="file" name="recepcion_fotos[]" multiple accept="image/*" hidden data-gt-fotos-envio>
                    <p data-gt-fotos-aviso hidden role="alert" class="label-mono text-[10px] text-red-700"></p>
                    <ul data-gt-fotos-lista class="grid grid-cols-3 sm:grid-cols-4 gap-2"></ul>
                    <div>
                        <p class="label-mono text-[9px] text-secondary mb-1">Recomendado al registrar (hasta <?php echo (int) gt_recepcion_fotos_max(); ?> fotos; las grandes se reducen antes de enviar)</p>
                        <ul class="space-y-1 text-sm text-primary">
                            <li>• Foto frontal matrícula</li>
                            <li>• Foto de daños visibles</li>
                            <li>• Foto cuadro con kilometraje/testigos</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-gt-paso>
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Avería y conformidad</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Descripción y firma</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 4</span>
            </div>
            <div data-gt-paso-error="4" hidden role="alert" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><ul class="label-mono text-[10px] text-red-700 space-y-1"></ul></div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2" data-guia="recepcion-averia">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Motivo de avería</label>
                    <textarea id="gt-breakdown-reason" name="breakdown_reason" required rows="3" data-gt-lev-motivo="<?php echo $gtLev !== null ? s((string) $gtLev['motivo']) : ''; ?>" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Síntoma reportado por el cliente, cuándo ocurre y cualquier contexto útil"><?php echo s(mb_substr(trim((string) ($_GET['motivo'] ?? '')), 0, 2000)); ?></textarea>
                    <?php if ((int) ($_GET['recomendacion_id'] ?? 0) > 0): ?><input type="hidden" name="gtv_recomendacion_id" value="<?php echo (int) $_GET['recomendacion_id']; ?>"><p class="label-mono text-[9px] text-tertiary mt-1">Orden creada desde una recomendación del vehículo.</p><?php endif; ?>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Notas generales</label>
                    <textarea name="general_notes" rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Observaciones internas de recepción"><?php echo $gtLev !== null ? s((string) ($gtLev['notas'] ?? '')) : ''; ?></textarea>
                </div>
            </div>

            <?php require_once __DIR__ . '/../lib/tipos_taller.php'; require_once __DIR__ . '/../lib/recepcion_fotos.php'; ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-lg border border-secondary/15 bg-neutral/30 p-4" data-gt-presupuesto-opcion data-guia="recepcion-presupuesto">
                <fieldset class="space-y-2">
                    <legend class="label-mono text-[10px] text-secondary mb-1">Presupuesto previo</legend>
                    <?php foreach (gt_recepcion_presupuesto_opciones() as $k => $l): ?>
                        <label class="flex items-start gap-2 text-sm text-primary"><input type="radio" name="presupuesto_opcion" value="<?php echo s($k); ?>"<?php echo $k === 'solicita' ? ' checked' : ''; ?> class="mt-1"> <span><?php echo s($l); ?></span></label>
                    <?php endforeach; ?>
                    <div data-gt-presupuesto-limite hidden><label class="label-mono text-[10px] text-secondary block mb-1" for="gt-pres-limite">Importe autorizado (€, IVA incluido)</label><input id="gt-pres-limite" type="number" min="0" step="0.01" name="presupuesto_limite" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
                    <p class="label-mono text-[9px] text-secondary">El cliente tiene derecho a un presupuesto escrito (validez mínima de 12 días hábiles). Solo puede renunciar a él por escrito: su firma de abajo lo recoge en el resguardo.</p>
                </fieldset>
                <fieldset class="space-y-2">
                    <legend class="label-mono text-[10px] text-secondary mb-1">Piezas sustituidas</legend>
                    <?php foreach (gt_recepcion_piezas_opciones() as $k => $l): ?>
                        <label class="flex items-start gap-2 text-sm text-primary"><input type="radio" name="piezas_sustituidas" value="<?php echo s($k); ?>"<?php echo $k === 'entregar' ? ' checked' : ''; ?> class="mt-1"> <span><?php echo s($l); ?></span></label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="md:col-span-2 border-t border-secondary/10 pt-3" data-gt-sustitucion>
                    <label class="inline-flex items-center gap-2 text-sm text-primary font-semibold">
                        <input type="checkbox" name="necesita_sustitucion" value="1"<?php echo $gtLev !== null && (int) ($gtLev['necesita_sustitucion'] ?? 0) === 1 ? ' checked' : ''; ?>>
                        El cliente necesita coche de sustitución
                    </label>
                    <p class="label-mono text-[9px] text-secondary mt-1">Al registrar la entrada podrás darle el coche desde aquí (sección Sustitución coche).</p>
                </div>
                <fieldset class="md:col-span-2 space-y-2 border-t border-secondary/10 pt-3" data-gt-autorizaciones>
                    <legend class="label-mono text-[10px] text-secondary mb-1">Autorizaciones del cliente (marcar SÍ o NO)</legend>
                    <?php foreach (gt_recepcion_autorizaciones() as $k => $l): ?>
                        <div class="flex flex-wrap items-start gap-x-4 gap-y-1 text-sm text-primary">
                            <span class="inline-flex gap-3 shrink-0">
                                <label class="inline-flex items-center gap-1"><input type="radio" name="<?php echo s($k); ?>" value="si"> SÍ</label>
                                <label class="inline-flex items-center gap-1"><input type="radio" name="<?php echo s($k); ?>" value="no" checked> NO</label>
                            </span>
                            <span class="flex-1 min-w-[16rem]">
                                <?php if ($k === 'ocultos_opcion'): ?>
                                    Acepto reparar defectos ocultos hasta un <input type="text" name="ocultos_pct" inputmode="decimal" aria-label="Porcentaje sobre lo presupuestado" class="inline-block w-16 bg-neutral px-2 py-1 rounded-md text-sm border border-secondary/20"> % más de lo presupuestado.
                                <?php elseif ($k === 'piezas_usadas'): ?>
                                    Autorizo el empleo de piezas usadas, reconstruidas o reacondicionadas <input type="text" name="piezas_usadas_detalle" maxlength="190" placeholder="¿cuáles? (opcional)" aria-label="Piezas usadas autorizadas" class="inline-block w-56 bg-neutral px-2 py-1 rounded-md text-sm border border-secondary/20">.
                                <?php else: ?>
                                    <?php echo s($l); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <p class="label-mono text-[9px] text-secondary">Quedan en el resguardo de depósito que firma el cliente. Por defecto NO: el cliente tiene que aceptarlas de forma expresa.</p>
                </fieldset>
            </div>

            <div class="grid grid-cols-1 gap-4">
                <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3" data-guia="recepcion-firma">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Firma de recepción · obligatoria (en pantalla o en papel)</p>
                            <p class="text-sm text-primary">Conformidad del cliente con el resguardo de depósito, el estado de entrada y su elección sobre el presupuesto y las piezas.</p>
                        </div>
                        <button type="button" id="gt-signature-clear" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary transition-all">Limpiar</button>
                    </div>
                    <div class="rounded-lg border border-secondary/20 bg-white overflow-hidden">
                        <canvas id="gt-signature-pad" class="block w-full h-[180px]"></canvas>
                    </div>
                    <input type="hidden" name="intake_signature_data" id="gt-signature-data" value="">
                    <label class="flex items-start gap-2 rounded-md border border-secondary/15 bg-surface px-3 py-2 text-sm text-primary" data-gt-firma-papel-caja>
                        <input type="checkbox" name="firma_papel" value="1" data-gt-firma-papel class="mt-1">
                        <span><b>El cliente firma en papel</b><span class="block text-xs text-secondary">Sin tableta: al registrar, imprime el resguardo, que lo firme con bolígrafo y sube una foto del papel firmado. La orden avisará hasta que esté adjunta.</span></span>
                    </label>
                    <p class="label-mono text-[9px] text-secondary">Sin la firma del cliente (en pantalla o marcando «firma en papel») no se puede registrar la entrada. La firma queda asociada a la orden para consulta interna.</p>
                </div>

            </div>

            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3" data-gt-firma-taller>
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Firma del taller · opcional</p>
                        <p class="text-sm text-primary">Conforme el taller. Si se deja vacía, el resguardo sale con el hueco para firmar en papel.</p>
                    </div>
                    <button type="button" data-gt-firma-taller-limpiar class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary transition-all">Limpiar</button>
                </div>
                <div class="rounded-lg border border-secondary/20 bg-white overflow-hidden">
                    <canvas data-gt-firma-taller-canvas class="block w-full h-[140px] touch-none"></canvas>
                </div>
                <input type="hidden" name="intake_signature_taller" value="" data-gt-firma-taller-dato>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" data-guia="recepcion-registrar" class="px-6 py-2.5 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Registrar ingreso</button>
        </div>
    </form>
</div>

<script src="<?php echo s(app_path('assets/vendor/signature_pad/signature_pad.umd.min.js?v=1')); ?>"></script>
<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }

    const root = document.getElementById('gt-recepcion-root');
    const clientSelect = document.getElementById('gt-client-id');
    const vehicleSelect = document.getElementById('gt-vehicle-id');
    const plateInput = document.getElementById('gt-plate');
    const vinInput = document.getElementById('gt-vin');
    const brandInput = document.getElementById('gt-brand');
    const modelInput = document.getElementById('gt-model');
    const yearInput = document.getElementById('gt-model-year');
    const mileageInput = document.getElementById('gt-mileage');
    const colorInput = document.getElementById('gt-color');
    const colorValue = document.querySelector('[data-vehicle-color-value]');
    const defaultVehicleColor = <?php echo json_encode($defaultVehicleColor, JSON_UNESCAPED_SLASHES); ?>;
    let vehiculos = [];
    try { vehiculos = JSON.parse((root && root.getAttribute('data-gt-vehiculos')) || '[]'); } catch (e) { vehiculos = []; }
    const vehiculoPorId = (id) => vehiculos.find((v) => String(v.id) === String(id)) || null;

    const setVehicleColor = (value) => {
        const normalized = /^#[0-9a-f]{6}$/i.test(String(value || '')) ? String(value).toLowerCase() : defaultVehicleColor;
        if (colorInput) colorInput.value = normalized;
        if (colorValue) colorValue.textContent = normalized.toUpperCase();
    };

    // Al elegir un vehículo existente la ficha muestra SUS datos (matrícula, bastidor, marca, modelo, año).
    const hydrateVehicleFields = () => {
        if (!(vehicleSelect instanceof HTMLSelectElement)) return;
        const v = vehiculoPorId(vehicleSelect.value);
        if (!v) return;
        if (plateInput) plateInput.value = String(v.plate || '').trim().toUpperCase();
        if (vinInput) vinInput.value = String(v.vin || '').trim().toUpperCase();
        if (brandInput) brandInput.value = String(v.brand || '').trim();
        if (modelInput) modelInput.value = String(v.model || '').trim();
        if (yearInput) yearInput.value = String(v.year || '').trim();
        if (mileageInput && String(mileageInput.value || '').trim() === '') mileageInput.value = String(v.mileage || '').trim();
        setVehicleColor(v.color || defaultVehicleColor);
    };

    // El desplegable solo lista los vehículos del cliente elegido.
    const filterVehiclesByClient = (keepValue, inicial) => {
        if (!(clientSelect instanceof HTMLSelectElement) || !(vehicleSelect instanceof HTMLSelectElement)) return;
        const selectedClientId = String(clientSelect.value || '').trim();
        const propios = selectedClientId === '' ? [] : vehiculos.filter((v) => String(v.client_id) === selectedClientId);
        const opciones = [{ value: '0', label: 'Crear nuevo' }].concat(propios.map((v) => ({ value: String(v.id), label: v.label })));
        const valor = keepValue && opciones.some((o) => o.value === String(keepValue)) ? String(keepValue) : '0';
        vehicleSelect.innerHTML = '';
        opciones.forEach((o) => {
            const opt = document.createElement('option');
            opt.value = o.value;
            opt.textContent = o.label;
            vehicleSelect.appendChild(opt);
        });
        vehicleSelect.value = valor;
        if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
            try { window.CoreSelect.setOptions(vehicleSelect, opciones, valor); } catch (e) {}
        } else if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
            try { window.CoreSelect.sync(vehicleSelect.parentElement || document); } catch (e) {}
        }
        if (valor === '0' && !inicial) setVehicleColor(defaultVehicleColor);
        vehicleSelect.dispatchEvent(new CustomEvent('gt:vehiculos-filtrados', { bubbles: true }));
    };

    clientSelect?.addEventListener('change', () => {
        filterVehiclesByClient('0');
        vehicleSelect?.dispatchEvent(new Event('change', { bubbles: true }));
    });
    vehicleSelect?.addEventListener('change', hydrateVehicleFields);
    colorInput?.addEventListener('input', () => setVehicleColor(colorInput.value));
    [plateInput, vinInput].forEach((input) => {
        input?.addEventListener('input', () => {
            input.value = String(input.value || '').toUpperCase().replace(/\s+/g, '');
        });
    });

    const preVehicleId = <?php echo (int) $preVehicleId; ?>;
    filterVehiclesByClient(preVehicleId > 0 ? String(preVehicleId) : '0', true);
    if (preVehicleId > 0) {
        hydrateVehicleFields();
    }

    const canvas = document.getElementById('gt-signature-pad');
    const hidden = document.getElementById('gt-signature-data');
    const clearBtn = document.getElementById('gt-signature-clear');
    // La librería del recuadro (signature_pad) llega por <script src> y, al entrar navegando por el CRM (htmx),
    // puede tardar más que este script: se espera a que esté (hasta 15 s) antes de activar el recuadro.
    const conFirma = (cb) => { if (window.SignaturePad) { cb(); return; } let n = 0; const t = setInterval(() => { if (window.SignaturePad) { clearInterval(t); cb(); } else if (++n > 150) { clearInterval(t); } }, 100); };
    if (canvas instanceof HTMLCanvasElement && hidden instanceof HTMLInputElement) conFirma(() => {
        if (canvas.dataset.gtFirmaLista === '1') return;
        canvas.dataset.gtFirmaLista = '1';
        const resizeCanvas = () => {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            const rect = canvas.getBoundingClientRect();
            canvas.width = Math.max(1, Math.floor(rect.width * ratio));
            canvas.height = Math.max(1, Math.floor(rect.height * ratio));
            const ctx = canvas.getContext('2d');
            if (ctx) ctx.scale(ratio, ratio);
        };
        resizeCanvas();
        const signaturePad = new window.SignaturePad(canvas, {
            backgroundColor: 'rgb(255,255,255)',
            penColor: 'rgb(15,23,42)',
        });
        const syncSignature = () => {
            hidden.value = signaturePad.isEmpty() ? '' : signaturePad.toDataURL('image/png');
        };
        ['pointerup', 'mouseup', 'touchend', 'mouseleave'].forEach((eventName) => {
            canvas.addEventListener(eventName, () => {
                window.setTimeout(syncSignature, 0);
            });
        });
        clearBtn?.addEventListener('click', () => {
            signaturePad.clear();
            hidden.value = '';
        });
        window.addEventListener('resize', () => {
            const data = signaturePad.isEmpty() ? null : signaturePad.toData();
            resizeCanvas();
            signaturePad.clear();
            if (data) {
                signaturePad.fromData(data);
                syncSignature();
            }
        }, { passive: true });
    });
})();
</script>
<script data-fragment-script="gt-recepcion-tipo">
(() => {
    // Recepción según el tipo de vehículo: muestra lo que aplica y el checklist de su familia.
    const root = document.getElementById('gt-recepcion-root');
    if (!root || root.dataset.gtTipoBound === '1') return;
    root.dataset.gtTipoBound = '1';
    let perfiles = {};
    try { perfiles = JSON.parse(root.getAttribute('data-gt-perfiles') || '{}'); } catch (e) {}
    let vehiculos = [];
    try { vehiculos = JSON.parse(root.getAttribute('data-gt-vehiculos') || '[]'); } catch (e) {}
    const tipoSel = root.querySelector('[data-gt-tipo-select]');
    const vehSel = document.getElementById('gt-vehicle-id');
    const aplicar = () => {
        const opt = vehSel && vehSel.value && vehSel.value !== '0' ? (vehiculos.find((v) => String(v.id) === String(vehSel.value)) || null) : null;
        const tipo = (opt && opt.tipo) || (tipoSel ? tipoSel.value : 'turismo');
        if (opt && tipoSel && tipoSel.value !== tipo) tipoSel.value = tipo;
        if (tipoSel) tipoSel.disabled = !!opt;
        const p = perfiles[tipo] || perfiles.turismo || {};
        root.querySelectorAll('[data-gt-perfil]').forEach((el) => {
            const k = el.getAttribute('data-gt-perfil');
            const ver = k === 'sinmatricula' ? !opt : !!p[k];
            el.hidden = !ver;
            el.querySelectorAll('input, select, textarea').forEach((i) => { i.disabled = !ver; });
        });
        const vin = root.querySelector('[data-gt-vin-label]');
        if (vin) vin.textContent = p.vin_label || 'VIN / bastidor';
        const en = root.querySelector('[data-gt-energia-label]');
        if (en) en.textContent = p.energia_label || 'Nivel de combustible';
        root.querySelectorAll('[data-gt-check-familia]').forEach((g) => {
            const ver = g.getAttribute('data-gt-check-familia') === (p.familia || 'coche');
            g.hidden = !ver;
            g.querySelectorAll('input').forEach((i) => { i.disabled = !ver; });
        });
    };
    tipoSel?.addEventListener('change', aplicar);
    vehSel?.addEventListener('change', () => setTimeout(aplicar, 0));
    vehSel?.addEventListener('gt:vehiculos-filtrados', () => setTimeout(aplicar, 0));
    const motivo = root.querySelector('[data-gt-lev-motivo]');
    if (motivo && motivo.value.trim() === '' && motivo.getAttribute('data-gt-lev-motivo')) motivo.value = motivo.getAttribute('data-gt-lev-motivo');
    aplicar();
})();
</script>
<script data-fragment-script="gt-recepcion-lev">
(() => {
    // Recepción abierta desde la lista de espera (#gt-recepcion-root[data-gt-lev-id]).
    // - Latido (a los 2 s de abrirla y luego cada minuto): la entrada sigue «En recepción» (fuera de la lista).
    // - Salir a otra vista del CRM sin guardar (htmx): primero se devuelve la entrada a la lista y
    //   después se pide la vista nueva (htmx:confirm), así la lista ya la muestra.
    // - «Atrás» del historial htmx: se devuelve y se refresca la vista restaurada.
    // - Salir de la página (Atrás tras la recarga, otra web, cerrar pestaña): `sendBeacon` al ocultarse
    //   y marca en sessionStorage para que la lista / ficha de esta pestaña se refresquen ya devuelta.
    //   F5 también dispara el aviso, pero la recarga vuelve a marcarla «En recepción» al pintarse y con
    //   un latido inmediato, así que nunca se pierde. Sin aviso (cuelgue), la recupera la caducidad del latido.
    // - «Cliente nuevo»: su bloque solo se muestra (y se envía) con esa opción elegida.
    const CLAVE = 'gtlevRecepcionSalida';
    const raiz = () => document.querySelector('#gt-recepcion-root[data-gt-lev-id]');
    const clienteNuevo = () => {
        const sel = document.getElementById('gt-client-id');
        const box = document.querySelector('[data-gt-cli-nuevo]');
        if (!sel || !box) return;
        const ver = sel.value === 'nuevo';
        box.hidden = !ver;
        box.querySelectorAll('input').forEach((i) => { i.disabled = !ver; });
    };
    if (!window.__gtLevRecepcion) {
        const st = window.__gtLevRecepcion = { id: '', timer: null, guardando: false };
        const ruta = (accion) => 'router.php?view=gt_recepcion&action=' + accion + '&ajax=1';
        const datos = (id) => { const fd = new FormData(); fd.append('id', id); fd.append('ajax', '1'); return fd; };
        const enviar = (accion, id) => fetch(ruta(accion), { method: 'POST', body: datos(id), credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).catch(() => null);
        const parar = () => { if (st.timer) { clearInterval(st.timer); st.timer = null; } };
        const latido = () => { const r = raiz(); if (r && st.id && r.getAttribute('data-gt-lev-id') === st.id) enviar('lev_latido', st.id); };
        const devolver = () => { const id = st.id; st.id = ''; parar(); return id && !st.guardando ? enviar('lev_devolver', id) : Promise.resolve(null); };
        const refrescar = () => { if (window.htmx && /\/admin\.php$/.test(location.pathname) && location.search) window.htmx.ajax('GET', 'router.php' + location.search, { target: '#main-content', swap: 'innerHTML' }); };
        const sale = (e) => {
            // ¿Esta petición saca al usuario de la recepción (otra vista en #main-content)?
            if (!st.id || !raiz()) return false;
            const d = e.detail || {};
            const elt = d.elt;
            if (!d.target || d.target.id !== 'main-content') return false;
            if (elt && elt.closest && (elt.closest('#gt-reception-form') || elt.closest('[data-gt-lev-cancelar]'))) return false;
            const ruta = String(d.path || (d.requestConfig && d.requestConfig.path) || '');
            return !(/[?&]view=gt_recepcion(&|$)/.test(ruta) && new RegExp('[?&]lev_id=' + st.id + '(&|$)').test(ruta));
        };
        st.sync = () => {
            const r = raiz();
            const id = r ? String(r.getAttribute('data-gt-lev-id') || '') : '';
            if (st.id && st.id !== id) devolver();
            st.guardando = false;
            st.id = id;
            if (id && !st.timer) { st.timer = setInterval(latido, 60000); setTimeout(latido, 2000); }
            if (!id) parar();
            if (id) {
                // Recarga (F5) de esta misma recepción: anula el aviso de salida que acaba de mandar la página anterior.
                try { if (sessionStorage.getItem(CLAVE) === id) { sessionStorage.removeItem(CLAVE); latido(); } } catch (e) {}
            }
            clienteNuevo();
        };
        document.addEventListener('htmx:confirm', (e) => {
            if (!sale(e) || (e.detail && e.detail.question)) return;
            e.preventDefault();
            devolver().then(() => e.detail.issueRequest(true));
        });
        document.addEventListener('htmx:beforeRequest', (e) => {
            const elt = e.detail && e.detail.elt;
            if (elt && elt.closest && elt.closest('[data-gt-lev-cancelar]')) { st.id = ''; parar(); return; }
            if (sale(e)) devolver(); // p. ej. enlaces con hx-confirm, que no pasan por el desvío de arriba
        });
        document.addEventListener('htmx:afterRequest', (e) => {
            const elt = e.detail && e.detail.elt;
            // Orden enviada: la vista que llega ya no es «de la lista» y la entrada está «En taller».
            if (elt && elt.id === 'gt-reception-form' && e.detail && e.detail.successful) st.guardando = true;
        });
        document.addEventListener('htmx:afterSettle', () => st.sync());
        document.addEventListener('htmx:historyRestore', () => {
            if (st.id && !raiz()) { devolver().then(refrescar); return; }
            st.sync();
        });
        document.addEventListener('change', (e) => { if (e.target && e.target.id === 'gt-client-id') clienteNuevo(); });
        window.addEventListener('pagehide', () => {
            if (!st.id || st.guardando || !raiz()) return;
            try { sessionStorage.setItem(CLAVE, st.id); } catch (e) {}
            try { if (navigator.sendBeacon && navigator.sendBeacon(ruta('lev_devolver'), datos(st.id))) return; } catch (e) {}
            enviar('lev_devolver', st.id);
        });
        window.addEventListener('pageshow', (e) => { if (e.persisted && st.id && raiz()) { try { sessionStorage.removeItem(CLAVE); } catch (x) {} latido(); } });
    }
    window.__gtLevRecepcion.sync();
})();
</script>
<script data-fragment-script="gt-recepcion-presupuesto">
(() => {
    const box = document.querySelector('[data-gt-presupuesto-opcion]');
    if (!box) return;
    const lim = box.querySelector('[data-gt-presupuesto-limite]');
    const pinta = () => { const v = box.querySelector('input[name="presupuesto_opcion"]:checked'); if (lim) lim.hidden = !v || v.value !== 'limite'; };
    box.addEventListener('change', pinta);
    pinta();
})();
</script>
<script data-fragment-script="gt-recepcion-validacion">
(() => {
    // Validación paso a paso (las mismas reglas que save_order) y fotos del vehículo.
    // Delegación en document: se engancha una sola vez y siempre lee el formulario vivo.
    const MAX_FOTOS = <?php echo (int) gt_recepcion_fotos_max(); ?>;
    const LADO_MAX = 1920;
    const form = () => document.getElementById('gt-reception-form');
    const rootEl = () => document.getElementById('gt-recepcion-root');
    const json = (el, attr, def) => { try { return JSON.parse((el && el.getAttribute(attr)) || ''); } catch (e) { return def; } };
    const val = (f, name) => { const el = f.querySelector('[name="' + name + '"]'); return el && !el.disabled ? String(el.value || '').trim() : ''; };

    const reglas = (f) => {
        const root = rootEl();
        const perfiles = json(root, 'data-gt-perfiles', {});
        const tiposLabel = json(root, 'data-gt-tipos-label', {});
        const errores = { 1: [], 2: [], 3: [], 4: [] };
        const add = (paso, msg, campo) => errores[paso].push({ msg, campo });
        if (val(f, 'client_id') === '') add(1, 'Selecciona el cliente.', 'client_id');
        if (val(f, 'client_id') === 'nuevo') {
            if (val(f, 'cli_nombre') === '') add(1, 'Indica el nombre del cliente nuevo.', 'cli_nombre');
            if (val(f, 'cli_telefono') === '') add(1, 'Indica el teléfono del cliente nuevo.', 'cli_telefono');
        }
        const vehiculo = val(f, 'vehicle_id');
        if (vehiculo === '' || vehiculo === '0') {
            const tipoEl = f.querySelector('[name="vehicle_tipo"]');
            const tipo = tipoEl ? String(tipoEl.value || 'turismo') : 'turismo';
            const p = perfiles[tipo] || perfiles.turismo || {};
            const plate = val(f, 'plate');
            const vin = val(f, 'vin');
            const sinMarcado = !!f.querySelector('[name="sin_matricula"]:checked:not(:disabled)');
            const sinMatricula = sinMarcado || (plate === '' && !p.matricula);
            if (plate === '' && !sinMatricula) {
                add(1, 'La matrícula es obligatoria para un ' + String(tiposLabel[tipo] || 'vehículo').toLowerCase() + '. Si no tiene, marca «Sin matrícula».', 'plate');
            }
            if (sinMatricula && vin === '') {
                add(1, 'Sin matrícula, indica el ' + String(p.vin_label || 'nº de bastidor').replace(/^Nº/, 'nº') + ' para poder identificar el vehículo.', 'vin');
            }
        }
        if (val(f, 'security_lastname') === '') add(1, 'Indica el apellido de verificación.', 'security_lastname');
        if (val(f, 'breakdown_reason') === '') add(4, 'Describe el motivo de avería.', 'breakdown_reason');
        if (val(f, 'intake_signature_data') === '' && !f.querySelector('[name="firma_papel"]:checked')) add(4, 'Falta la firma del cliente: que firme en el recuadro o marca «El cliente firma en papel».', 'intake_signature_data');
        if ((f.__gtFotosPendientes || 0) > 0) add(4, 'Espera a que terminen de prepararse las fotos.', null);
        return errores;
    };

    const pintar = (f, errores, soloVisibles) => {
        const secciones = Array.from(f.querySelectorAll('[data-gt-paso]'));
        f.querySelectorAll('[aria-invalid="true"]').forEach((el) => el.removeAttribute('aria-invalid'));
        let primera = null;
        secciones.forEach((sec, idx) => {
            const n = idx + 1;
            const caja = sec.querySelector('[data-gt-paso-error]');
            if (!caja) return;
            if (soloVisibles && caja.hidden) return;
            const lista = errores[n] || [];
            const ul = caja.querySelector('ul');
            if (ul) {
                ul.innerHTML = '';
                lista.forEach((e) => { const li = document.createElement('li'); li.textContent = e.msg; ul.appendChild(li); });
            }
            caja.hidden = lista.length === 0;
            lista.forEach((e) => { const el = e.campo ? f.querySelector('[name="' + e.campo + '"]') : null; if (el) el.setAttribute('aria-invalid', 'true'); });
            if (!primera && lista.length > 0) primera = { sec, caja, campo: lista[0].campo };
        });
        return primera;
    };

    const validar = (f) => {
        const primera = pintar(f, reglas(f), false);
        if (!primera) return true;
        primera.caja.scrollIntoView({ behavior: 'smooth', block: 'center' });
        const el = primera.campo ? f.querySelector('[name="' + primera.campo + '"]') : null;
        if (el && el.type !== 'hidden' && !el.hidden && el.offsetParent !== null) {
            try { el.focus({ preventScroll: true }); } catch (e) {}
        }
        return false;
    };

    /* ---------- Fotos ---------- */
    const fotos = (f) => (f.__gtFotos = f.__gtFotos || []);
    const pintarFotos = (f) => {
        const box = f.querySelector('[data-gt-fotos]');
        if (!box) return;
        const lista = box.querySelector('[data-gt-fotos-lista]');
        const contador = box.querySelector('[data-gt-fotos-contador]');
        const arr = fotos(f);
        if (lista) {
            lista.innerHTML = '';
            arr.forEach((item, i) => {
                const li = document.createElement('li');
                li.className = 'relative overflow-hidden rounded-md border border-secondary/20 bg-neutral aspect-square';
                li.setAttribute('data-gt-foto', String(i));
                const img = document.createElement('img');
                img.alt = 'Foto ' + (i + 1) + ' del vehículo';
                img.className = 'h-full w-full object-cover';
                img.addEventListener('error', () => {
                    // Formato que el navegador no sabe pintar (p. ej. HEIC en Android): se sube igual.
                    const ph = document.createElement('div');
                    ph.className = 'flex h-full w-full flex-col items-center justify-center gap-1 p-2 text-center';
                    const t1 = document.createElement('span'); t1.className = 'label-mono text-[10px] text-primary'; t1.textContent = 'Foto lista';
                    const t2 = document.createElement('span'); t2.className = 'text-[10px] text-secondary break-all'; t2.textContent = String(item.file && item.file.name || '');
                    const t3 = document.createElement('span'); t3.className = 'text-[9px] text-secondary'; t3.textContent = 'sin vista previa';
                    ph.appendChild(t1); ph.appendChild(t2); ph.appendChild(t3);
                    img.replaceWith(ph);
                }, { once: true });
                img.src = item.url;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.setAttribute('data-gt-foto-quitar', String(i));
                btn.setAttribute('aria-label', 'Quitar la foto ' + (i + 1));
                btn.className = 'absolute right-1 top-1 rounded-md bg-surface/90 px-2 py-1 label-mono text-[10px] text-primary border border-secondary/20 hover:text-tertiary';
                btn.textContent = 'Quitar';
                li.appendChild(img);
                li.appendChild(btn);
                lista.appendChild(li);
            });
        }
        if (contador) {
            const pend = f.__gtFotosPendientes || 0;
            contador.textContent = (arr.length === 0 ? 'Sin fotos' : (arr.length === 1 ? '1 foto' : arr.length + ' fotos')) + (pend > 0 ? ' · preparando ' + pend + '…' : '');
        }
        // Las fotos pendientes viajan en el input real del formulario (multipart).
        const envio = box.querySelector('[data-gt-fotos-envio]');
        if (envio && typeof DataTransfer === 'function') {
            try {
                const dt = new DataTransfer();
                arr.forEach((item) => dt.items.add(item.file));
                envio.files = dt.files;
            } catch (e) {}
        }
    };
    const aviso = (f, msg) => {
        const p = f.querySelector('[data-gt-fotos-aviso]');
        if (!p) return;
        p.textContent = msg || '';
        p.hidden = !msg;
    };
    // Reduce en el navegador las fotos grandes (lado máximo 1920 px, JPEG 85 %).
    const comprimir = (file) => new Promise((resolve) => {
        // JPEG/PNG/WEBP pequeñas: tal cual. HEIC, sin tipo o grandes: se pasan a JPEG si el navegador
        // sabe leerlas (así hay vista previa y pesan menos); si no puede, se envían tal cual.
        const comun = /^image\/(jpeg|png|webp|gif)$/i.test(file.type || '');
        if (comun && file.size < 1.5 * 1024 * 1024) { resolve(file); return; }
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            try {
                const escala = Math.min(1, LADO_MAX / Math.max(img.naturalWidth, img.naturalHeight));
                const c = document.createElement('canvas');
                c.width = Math.max(1, Math.round(img.naturalWidth * escala));
                c.height = Math.max(1, Math.round(img.naturalHeight * escala));
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                c.toBlob((blob) => {
                    URL.revokeObjectURL(url);
                    if (!blob || (comun && blob.size >= file.size)) { resolve(file); return; }
                    const nombre = String(file.name || 'foto').replace(/\.[^.]*$/, '') + '.jpg';
                    try { resolve(new File([blob], nombre, { type: 'image/jpeg', lastModified: Date.now() })); } catch (e) { resolve(file); }
                }, 'image/jpeg', 0.85);
            } catch (e) { URL.revokeObjectURL(url); resolve(file); }
        };
        img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
        img.src = url;
    });
    const anadir = async (f, lista) => {
        const arr = fotos(f);
        let msg = '';
        const nuevas = [];
        Array.from(lista || []).forEach((file) => {
            // Desde la galería algunos móviles no indican el tipo (o el nombre no lleva extensión):
            // solo se rechaza lo que es claramente otra cosa; el servidor comprueba el contenido real.
            const tipo = String(file.type || '');
            const generico = tipo === '' || /^application\/octet-stream$/i.test(tipo);
            const noEsImagen = (!generico && !/^image\//i.test(tipo)) || /\.(pdf|docx?|xlsx?|txt|zip|mp4|mov)$/i.test(file.name || '');
            if (noEsImagen) { msg = '«' + file.name + '» no es una imagen: solo se admiten fotos.'; return; }
            if (arr.length + nuevas.length + (f.__gtFotosPendientes || 0) >= MAX_FOTOS) { msg = 'Como máximo ' + MAX_FOTOS + ' fotos por recepción.'; return; }
            nuevas.push(file);
        });
        aviso(f, msg);
        if (nuevas.length === 0) { pintarFotos(f); return; }
        f.__gtFotosPendientes = (f.__gtFotosPendientes || 0) + nuevas.length;
        pintarFotos(f);
        for (const file of nuevas) {
            const listo = await comprimir(file);
            if (listo.size > 15 * 1024 * 1024) {
                aviso(f, '«' + file.name + '» supera 15 MB.');
            } else {
                arr.push({ file: listo, url: URL.createObjectURL(listo) });
            }
            f.__gtFotosPendientes = Math.max(0, (f.__gtFotosPendientes || 0) - 1);
            pintarFotos(f);
        }
        revalidar(f);
    };
    const revalidar = (f) => { if (f && f.querySelector('[data-gt-paso-error]:not([hidden])')) pintar(f, reglas(f), true); };

    if (window.__gtRecepcionValidacion) return;
    window.__gtRecepcionValidacion = true;

    // Antes que htmx (captura en document): si falta algo, el envío no sale y el error se ve en su paso.
    document.addEventListener('submit', (ev) => {
        const f = ev.target;
        if (!(f instanceof HTMLFormElement) || f.id !== 'gt-reception-form') return;
        pintarFotos(f);
        if (!validar(f)) {
            ev.preventDefault();
            ev.stopImmediatePropagation();
        }
    }, true);
    document.addEventListener('htmx:beforeRequest', (ev) => {
        const f = ev.target;
        if (f instanceof HTMLFormElement && f.id === 'gt-reception-form' && !validar(f)) ev.preventDefault();
    });
    document.addEventListener('change', (ev) => {
        const t = ev.target;
        const f = t instanceof Element ? t.closest('#gt-reception-form') : null;
        if (!f) return;
        if (t instanceof HTMLInputElement && t.hasAttribute('data-gt-fotos-elegir')) {
            const lista = Array.from(t.files || []);
            t.value = '';
            anadir(f, lista);
            return;
        }
        revalidar(f);
    });
    document.addEventListener('input', (ev) => {
        const f = ev.target instanceof Element ? ev.target.closest('#gt-reception-form') : null;
        if (f) revalidar(f);
    });
    document.addEventListener('pointerup', (ev) => {
        const t = ev.target;
        if (t instanceof Element && (t.id === 'gt-signature-pad' || t.id === 'gt-signature-clear')) {
            const f = t.closest('#gt-reception-form');
            if (f) setTimeout(() => revalidar(f), 30);
        }
    });
    document.addEventListener('click', (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gt-foto-quitar]') : null;
        const f = b ? b.closest('#gt-reception-form') : null;
        if (!f) return;
        const arr = fotos(f);
        const i = parseInt(b.getAttribute('data-gt-foto-quitar') || '-1', 10);
        if (i >= 0 && i < arr.length) {
            try { URL.revokeObjectURL(arr[i].url); } catch (e) {}
            arr.splice(i, 1);
        }
        aviso(f, '');
        pintarFotos(f);
    });
})();
</script>
<script data-fragment-script="gt-recepcion-firma-taller">
(() => {
    // Firma opcional del taller en el resguardo de depósito (mismo componente que la del cliente).
    const box = document.querySelector('[data-gt-firma-taller]');
    if (!box || box.dataset.gtBound === '1') return;
    box.dataset.gtBound = '1';
    const conFirma = (cb) => { if (window.SignaturePad) { cb(); return; } let n = 0; const t = setInterval(() => { if (window.SignaturePad) { clearInterval(t); cb(); } else if (++n > 150) { clearInterval(t); } }, 100); };
    conFirma(() => {
    const canvas = box.querySelector('[data-gt-firma-taller-canvas]');
    const dato = box.querySelector('[data-gt-firma-taller-dato]');
    if (!(canvas instanceof HTMLCanvasElement) || !(dato instanceof HTMLInputElement)) return;
    const r = Math.max(window.devicePixelRatio || 1, 1);
    const rect = canvas.getBoundingClientRect();
    canvas.width = Math.max(1, Math.floor(rect.width * r));
    canvas.height = Math.max(1, Math.floor(rect.height * r));
    canvas.getContext('2d')?.scale(r, r);
    const pad = new window.SignaturePad(canvas, { backgroundColor: 'rgb(255,255,255)', penColor: 'rgb(15,23,42)' });
    const sync = () => { dato.value = pad.isEmpty() ? '' : pad.toDataURL('image/png'); };
    ['pointerup', 'mouseup', 'touchend', 'mouseleave'].forEach((t) => canvas.addEventListener(t, () => setTimeout(sync, 0)));
    box.querySelector('[data-gt-firma-taller-limpiar]')?.addEventListener('click', () => { pad.clear(); dato.value = ''; });
    const form = box.closest('form');
    form?.addEventListener('submit', sync, true);
    form?.addEventListener('htmx:configRequest', (ev) => { sync(); if (ev.detail && ev.detail.parameters) ev.detail.parameters[dato.name] = dato.value; });
    });
})();
</script>
