<?php
/**
 * tec_mi_jornada — «Mi jornada»: la app móvil del técnico dentro del CRM (390 px).
 * Lo primero y lo más fácil: (1) Producción = ID de orden + tipo; (2) Material = mi furgoneta,
 * pasar a un compañero y bandeja de lo que me quieren pasar. Secundario: órdenes de hoy, parte
 * de reformas (visita, fotos, firma, materiales), furgoneta (km, repostaje), fichaje del core
 * (solo enlace: aquí NO se ficha) y envío periódico de la posición GPS.
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_mi_jornada.php';
require_once __DIR__ . '/../includes/tec_mi_jornada_ui.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$mjGestor = tec_puede('tec_tecnicos.gestionar');
$mjTec = tec_tecnico_contexto($pdo);
$mjPropio = tec_tecnico_actual($pdo);
$mjSuplanta = $mjGestor && $mjTec && (!$mjPropio || (int) $mjPropio['id'] !== (int) $mjTec['id']);
$mjParams = $mjSuplanta ? ['tecnico_id' => (int) $mjTec['id']] : [];
$mjAu = static fn(string $a): string => tec_action_url('tec_mi_jornada', $a, $mjParams);

$mjDesc = $mjTec ? tec_tecnico_nombre($mjTec) . ' · ' . tec_dia_semana(tec_today()) . ' ' . tec_fecha_humana(tec_today()) : 'App del técnico';
tec_shell_open('tec_mi_jornada', 'Mi jornada', $mjDesc, '', $module_action_result ?? null);

/** Selector de técnico (solo gestores). */
$mjSelector = static function () use ($pdo, $mjGestor, $mjTec): void {
    if (!$mjGestor) {
        return;
    }
    echo '<div class="tec-card tec-mj-gestor"><label class="' . s(tec_label('sm')) . '" for="mj-sel-tec">Ver la app como (gestor)</label>';
    echo '<select id="mj-sel-tec" data-mj-sel-tec class="' . s(tec_field('select')) . '"><option value="">— Mi usuario —</option>';
    foreach (tec_tecnicos($pdo) as $id => $t) {
        echo '<option value="' . (int) $id . '"' . ($mjTec && (int) $mjTec['id'] === (int) $id ? ' selected' : '') . '>' . s(tec_tecnico_nombre($t)) . ' · ' . s(tec_lineas()[$t['linea']] ?? $t['linea']) . '</option>';
    }
    echo '</select><p class="' . s(tec_help('sm')) . '">Solo lo ves porque puedes gestionar técnicos. Lo que guardes quedará a nombre del técnico elegido.</p></div>';
};

if (!$mjTec) {
    $mjSelector();
    ?>
    <div class="tec-card tec-mj-vacio">
        <div class="tec-mj-vacio__ico"><?= tec_icon('user', 'tec-ico tec-mj-ico-xl') ?></div>
        <h2>Tu usuario aún no está vinculado a un técnico</h2>
        <p>Mi jornada es la app de los técnicos de campo: aquí registras tu producción (ID de orden + tipo), ves el material de tu furgoneta y se lo pasas a un compañero.</p>
        <p>Pide a la oficina que abra <strong>Técnicos</strong>, edite tu ficha y elija tu usuario del CRM en «Usuario vinculado». En cuanto lo hagan, esta pantalla mostrará tu jornada.</p>
    </div>
    <?php
    tec_mj_vista_estilos(false);
    tec_mj_vista_script(false);
    tec_shell_close();
    return;
}

$tecId = (int) $mjTec['id'];
$hoy = tec_today();
[$mjHoja, $mjResto] = tec_mj_actividades($pdo, $mjTec);
if (!$mjHoja && $mjResto) { // técnicos de reformas: sin hoja física, sus tipos pasan a ser los botones
    foreach ($mjResto as $id => $a) {
        $a['columna_hoja'] = mb_strtoupper((string) $a['descripcion']);
        $mjHoja[$id] = $a;
    }
    $mjResto = [];
}
$mjDatos = tec_mj_datos($pdo, $mjTec);
$mjOrdenes = tec_mj_ordenes($pdo, $tecId);
$mjFurgo = tec_mj_furgoneta($pdo, $mjTec);
$mjEntrantes = tec_mj_traspasos($pdo, $tecId, true);
$mjSalientes = tec_mj_traspasos($pdo, $tecId, false);
$mjVeh = tec_mj_vehiculo($pdo, $mjTec);
$mjJor = $mjVeh ? tec_mj_vehiculo_jornada($pdo, (int) $mjVeh['id'], $tecId, $hoy) : null;
$mjCompas = array_filter(tec_tecnicos($pdo), static fn($t) => (int) $t['id'] !== $tecId);
$mjFichActivo = tec_fichador_activo($pdo);
$mjFichUrl = tec_fichador_url($pdo);
$mjFich = $mjDatos['fichaje'];
$estados = tec_estados_orden();
$mjArtEquipo = [];
foreach ($pdo->query("SELECT id, nombre FROM tec_articulos WHERE serializado = 1 AND activo = 1 AND categoria = 'equipo' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC) as $a) {
    $mjArtEquipo[(int) $a['id']] = (string) $a['nombre'];
}
// ¿Qué IDs de hoy ya tienen producción mía? (para sugerir solo las pendientes de registrar)
$mjRegistrados = [];
$codsHoy = array_values(array_unique(array_map(static fn($o) => (string) $o['codigo_externo'], array_filter($mjOrdenes, static fn($o) => $o['linea'] === 'fibra'))));
if ($codsHoy !== []) {
    $ph = [];
    $pp = [':t' => $tecId];
    foreach ($codsHoy as $i => $c) {
        $ph[] = ':c' . $i;
        $pp[':c' . $i] = $c;
    }
    $st = $pdo->prepare('SELECT DISTINCT codigo_orden FROM tec_produccion WHERE tecnico_id = :t AND codigo_orden IN (' . implode(',', $ph) . ')');
    $st->execute($pp);
    $mjRegistrados = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
}
$mjTab = in_array((string) ($_GET['tab'] ?? ''), ['produccion', 'material', 'hoy', 'mas'], true) ? (string) $_GET['tab'] : '';
$segCls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
$chipCls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('chip') : 'tec-seg';
$mjGeoActivo = !$mjSuplanta && (int) ($mjTec['user_id'] ?? 0) > 0 && (int) $mjTec['user_id'] === tec_user_id();

$mjSelector();
?>
<div class="tec-mj" data-mj-root data-mj-tab-inicial="<?= s($mjTab) ?>" data-mj-geo="<?= $mjGeoActivo ? '1' : '0' ?>"
     data-mj-url-datos="<?= s($mjAu('mj_datos')) ?>" data-mj-url-posicion="<?= s($mjAu('mj_posicion')) ?>"
     data-mj-url-prod="<?= s($mjAu('mj_produccion')) ?>" data-mj-url-borrar="<?= s($mjAu('mj_produccion_borrar')) ?>"
     data-mj-url-responder="<?= s($mjAu('mj_traspaso_responder')) ?>" data-mj-url-estado="<?= s($mjAu('mj_orden_estado')) ?>">

    <!-- Cabecera: fichaje del core + puntos del día -->
    <section class="tec-card tec-mj-head">
        <div class="tec-mj-head__row">
            <div class="tec-mj-head__who">
                <span class="tec-dot" style="background:<?= s($mjTec['color'] ?: '#64748b') ?>"></span>
                <strong><?= s(tec_tecnico_nombre($mjTec)) ?></strong>
                <?php if ($mjSuplanta): ?><?= tec_badge('Vista de gestor', 'special') ?><?php endif; ?>
            </div>
            <span data-mj-fichaje><?= tec_badge($mjFich['label'] . ($mjFich['entrada'] ? ' · ' . $mjFich['entrada'] : ''), $mjFich['tone']) ?></span>
        </div>
        <div class="tec-mj-puntos">
            <div class="tec-mj-puntos__txt"><span data-mj-puntos><?= s(tec_fmt_num($mjDatos['puntos'])) ?></span> puntos hoy<?php if ($mjDatos['objetivo'] > 0): ?> <span class="tec-muted">/ objetivo <?= s(tec_fmt_num($mjDatos['objetivo'])) ?></span><?php endif; ?>
                · <span data-mj-nreg><?= count($mjDatos['produccion']) ?></span> registros</div>
            <?php if ($mjDatos['objetivo'] > 0): ?>
                <div class="tec-mj-bar" role="progressbar" aria-label="Puntos sobre el objetivo" aria-valuemin="0" aria-valuemax="100" data-mj-objetivo="<?= s((string) $mjDatos['objetivo']) ?>"><span data-mj-bar style="width:<?= min(100, (int) round($mjDatos['puntos'] / $mjDatos['objetivo'] * 100)) ?>%"></span></div>
            <?php endif; ?>
        </div>
        <?php if ($mjFichActivo && !$mjSuplanta && $mjFich['estado'] !== 'trabajando'): ?>
            <a <?= tec_nav_attrs($mjFichUrl) ?> class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg tec-mj-full"><?= tec_icon('clock') ?> Fichar</a>
        <?php endif; ?>
    </section>

    <!-- Pestañas fijas -->
    <nav class="tec-mj-tabs" role="tablist" aria-label="Secciones de mi jornada">
        <?php foreach (['produccion' => ['Producción', 'check'], 'material' => ['Material', 'box'], 'hoy' => ['Hoy', 'pin'], 'mas' => ['Más', 'truck']] as $k => [$lbl, $ico]): ?>
            <button type="button" role="tab" id="mj-tab-<?= $k ?>" aria-controls="mj-panel-<?= $k ?>" data-mj-tab="<?= $k ?>" class="<?= s($segCls) ?> tec-mj-tab" <?= $k === 'produccion' ? 'aria-selected="true"' : 'aria-selected="false"' ?>>
                <?= tec_icon($ico, 'tec-ico tec-mj-tab__ico') ?><span><?= s($lbl) ?></span>
                <?php if ($k === 'material'): ?><span class="tec-mj-tab__n" data-mj-entrantes-n <?= count($mjEntrantes) ? '' : 'hidden' ?>><?= count($mjEntrantes) ?></span><?php endif; ?>
                <?php if ($k === 'hoy'): ?><span class="tec-mj-tab__n tec-mj-tab__n--soft"><?= count($mjOrdenes) ?></span><?php endif; ?>
            </button>
        <?php endforeach; ?>
    </nav>

    <!-- ═════════════ 1. PRODUCCIÓN ═════════════ -->
    <section id="mj-panel-produccion" role="tabpanel" aria-labelledby="mj-tab-produccion" data-mj-panel="produccion" class="tec-mj-panel">
        <form class="tec-card tec-mj-prod" data-mj-prod-form hx-boost="false" method="post" action="<?= s($mjAu('mj_produccion')) ?>" autocomplete="off">
            <label class="<?= s(tec_label()) ?> tec-mj-step" for="mj-codigo"><span class="tec-mj-step__n">1</span> ID de la orden</label>
            <div class="tec-mj-idrow">
                <input id="mj-codigo" name="codigo_orden" list="mj-codigos-hoy" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?> tec-mj-big" placeholder="PP80062623231"
                       autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="done" maxlength="80" required>
                <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-paste hidden title="Pegar del portapapeles">Pegar</button>
            </div>
            <datalist id="mj-codigos-hoy">
                <?php foreach ($mjOrdenes as $o): ?><option value="<?= s($o['codigo_externo']) ?>"><?= s(($o['franja_inicio'] ?: '') . ' ' . ($o['marca'] ?: '')) ?></option><?php endforeach; ?>
            </datalist>
            <?php $pend = array_filter($mjOrdenes, static fn($o) => $o['linea'] === 'fibra' && !isset($mjRegistrados[$o['codigo_externo']]) && !in_array($o['estado'], ['cancelada'], true)); ?>
            <?php if ($pend): ?>
                <div class="tec-mj-sug">
                    <span class="tec-muted">Tus órdenes de hoy sin registrar:</span>
                    <div class="tec-mj-chips">
                        <?php foreach ($pend as $o): ?>
                            <button type="button" class="<?= s($chipCls) ?> tec-mj-chip" style="--tec-orden-color:<?= s($o['com_color'] ?: '#64748b') ?>"
                                    data-mj-usar="<?= s($o['codigo_externo']) ?>" data-mj-act="<?= (int) $o['actividad_id'] ?>">
                                <span class="tec-mj-chip__cod"><?= s($o['codigo_externo']) ?></span>
                                <span class="tec-mj-chip__sub"><?= s(trim(($o['franja_inicio'] ?: '') . ' · ' . ($o['marca'] ?: $o['com_nombre'] ?? ''), ' ·')) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="tec-mj-step <?= s(tec_label()) ?>"><span class="tec-mj-step__n">2</span> Tipo de trabajo</div>
            <input type="hidden" name="actividad_id" value="" data-mj-actividad>
            <div class="tec-mj-tipos" role="radiogroup" aria-label="Tipo de trabajo">
                <?php foreach ($mjHoja as $id => $a): ?>
                    <button type="button" role="radio" aria-checked="false" class="<?= s($chipCls) ?> tec-mj-tipo" data-mj-tipo="<?= (int) $id ?>" title="<?= s($a['codigo'] . ' · ' . $a['descripcion']) ?>">
                        <span class="tec-mj-tipo__lbl"><?= s($a['columna_hoja']) ?></span>
                        <span class="tec-mj-tipo__sub"><?= s($a['codigo']) ?><?= (float) $a['puntos'] > 0 ? ' · ' . s(tec_fmt_num((float) $a['puntos'])) . ' pt' : '' ?></span>
                    </button>
                <?php endforeach; ?>
                <?php if ($mjResto): ?>
                    <button type="button" role="radio" aria-checked="false" class="<?= s($chipCls) ?> tec-mj-tipo tec-mj-tipo--otros" data-mj-otros>
                        <span class="tec-mj-tipo__lbl">OTROS</span><span class="tec-mj-tipo__sub">más tipos…</span>
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($mjResto): ?>
                <div data-mj-otros-box hidden class="tec-mj-otros">
                    <label class="<?= s(tec_label('sm')) ?>" for="mj-otro">Otro tipo</label>
                    <select id="mj-otro" data-mj-otro class="<?= s(tec_field('select')) ?> tec-mj-big">
                        <option value="">Elige…</option>
                        <?php foreach ($mjResto as $id => $a): ?><option value="<?= (int) $id ?>"><?= s($a['codigo'] . ' · ' . $a['descripcion']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?php if (!$mjHoja && !$mjResto): ?>
                <p class="tec-muted">No hay tipos de trabajo activos en el baremo. Avisa a la oficina (Ajustes → Baremo).</p>
            <?php endif; ?>

            <details class="tec-mj-mas">
                <summary>Cantidad, festivo o día <span class="tec-muted" data-mj-mas-resumen></span></summary>
                <div class="tec-mj-mas__body">
                    <div>
                        <label class="<?= s(tec_label('sm')) ?>" for="mj-cant">Cantidad</label>
                        <div class="tec-mj-stepper">
                            <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-step="-1" aria-label="Menos">−</button>
                            <input id="mj-cant" name="cantidad" type="number" inputmode="decimal" min="1" max="999" step="1" value="1" class="<?= s(tec_field('number')) ?> tec-mj-big tec-mj-center">
                            <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-step="1" aria-label="Más">+</button>
                        </div>
                    </div>
                    <label class="tec-mj-check"><input type="checkbox" name="festivo" value="1" class="<?= s(tec_field('choice')) ?>" <?= tec_es_festivo($hoy) ? 'checked' : '' ?>> Festivo / fin de semana</label>
                    <div class="tec-mj-dia" role="radiogroup" aria-label="Día">
                        <label class="tec-mj-check"><input type="radio" name="dia" value="hoy" checked class="<?= s(tec_field('choice')) ?>"> Hoy</label>
                        <label class="tec-mj-check"><input type="radio" name="dia" value="ayer" class="<?= s(tec_field('choice')) ?>"> Ayer (se me olvidó)</label>
                    </div>
                </div>
            </details>

            <button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-xl tec-mj-full" data-mj-guardar><?= tec_icon('check') ?> Guardar producción</button>
        </form>

        <div class="tec-card">
            <div class="tec-card__title"><?= tec_icon('clock') ?> Registrado hoy</div>
            <ul class="tec-mj-list" data-mj-prod-list></ul>
            <p class="tec-muted" data-mj-prod-vacio hidden>Aún no has registrado nada hoy.</p>
            <p class="tec-help tec-muted">Puedes borrar lo que registres hoy mientras la oficina no lo valide.</p>
        </div>
    </section>

    <!-- ═════════════ 2. MATERIAL ═════════════ -->
    <section id="mj-panel-material" role="tabpanel" aria-labelledby="mj-tab-material" data-mj-panel="material" class="tec-mj-panel" hidden>
        <div class="tec-mj-sub ui-selectable-track" role="tablist" aria-label="Material">
            <button type="button" role="tab" class="<?= s($segCls) ?> tec-mj-subtab" data-mj-sub="furgo" aria-selected="true">Mi furgoneta</button>
            <button type="button" role="tab" class="<?= s($segCls) ?> tec-mj-subtab" data-mj-sub="pasar" aria-selected="false">Pasar</button>
            <button type="button" role="tab" class="<?= s($segCls) ?> tec-mj-subtab" data-mj-sub="recibir" aria-selected="false">Recibir<?php if ($mjEntrantes): ?> <span class="tec-mj-tab__n"><?= count($mjEntrantes) ?></span><?php endif; ?></button>
        </div>

        <?php if (!$mjFurgo['almacen_id']): ?>
            <div class="tec-card tec-empty">No tienes furgoneta asignada. La oficina la asigna en Vehículos / Almacén.</div>
        <?php endif; ?>

        <!-- Mi furgoneta -->
        <div data-mj-subpanel="furgo" class="tec-mj-panel">
            <div class="tec-card">
                <div class="tec-card__title"><?= tec_icon('box') ?> Equipos <span class="tec-muted">(<?= count($mjFurgo['equipos']) ?>)</span></div>
                <div class="tec-mj-idrow">
                    <input type="search" class="<?= s(tec_field('search', 'md', 'block', 'mono')) ?> tec-mj-big" placeholder="Buscar nº de serie" data-mj-filtro="furgo" id="mj-buscar-furgo" aria-label="Buscar nº de serie" autocapitalize="characters" autocorrect="off" spellcheck="false">
                    <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-scan="mj-buscar-furgo" hidden aria-label="Escanear código"><?= tec_icon('barcode') ?></button>
                </div>
                <?php if (!$mjFurgo['equipos']): ?>
                    <p class="tec-empty">No llevas equipos con nº de serie.</p>
                <?php else: ?>
                    <ul class="tec-mj-list" data-mj-lista="furgo">
                        <?php foreach ($mjFurgo['equipos'] as $e): $est = tec_equipo_estados()[$e['estado']] ?? ['label' => $e['estado'], 'tone' => 'neutral']; ?>
                            <li class="tec-mj-item" data-mj-serie="<?= s(mb_strtoupper($e['numero_serie'] . ' ' . $e['articulo'])) ?>">
                                <div class="tec-mj-item__main">
                                    <div class="tec-mj-mono"><?= s($e['numero_serie']) ?></div>
                                    <div class="tec-muted"><?= s($e['articulo']) ?></div>
                                </div>
                                <?php if ($e['estado'] !== 'en_furgoneta'): ?><?= tec_badge($est['label'], $est['tone']) ?><?php endif; ?>
                                <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-equipo="<?= (int) $e['id'] ?>" data-mj-equipo-serie="<?= s($e['numero_serie']) ?>" data-mj-equipo-estado="<?= s($e['estado']) ?>">Usar</button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg tec-mj-full" data-tec-open="m-mj-retirar"><?= tec_icon('swap') ?> Retiré un equipo de un cliente</button>
            </div>
            <div class="tec-card">
                <div class="tec-card__title"><?= tec_icon('wrench') ?> Material</div>
                <?php if (!$mjFurgo['fungibles']): ?>
                    <p class="tec-empty">Sin material fungible en la furgoneta.</p>
                <?php else: ?>
                    <ul class="tec-mj-list">
                        <?php foreach ($mjFurgo['fungibles'] as $f): ?>
                            <li class="tec-mj-item"><div class="tec-mj-item__main"><div><?= s($f['nombre']) ?></div><div class="tec-muted"><?= s($f['codigo']) ?></div></div>
                                <strong class="tec-mj-qty"><?= s(tec_fmt_num((float) $f['cantidad'])) ?> <span class="tec-muted"><?= s($f['unidad']) ?></span></strong></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pasar a un compañero -->
        <div data-mj-subpanel="pasar" class="tec-mj-panel" hidden>
            <form class="tec-card tec-mj-form" data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_traspaso')) ?>" data-mj-traspaso-form>
                <div class="tec-card__title"><?= tec_icon('swap') ?> Pasar a un compañero</div>
                <label class="<?= s(tec_label()) ?>" for="mj-dest">Compañero</label>
                <select id="mj-dest" name="destino_id" required class="<?= s(tec_field('select')) ?> tec-mj-big">
                    <option value="">Elige compañero…</option>
                    <?php foreach ($mjCompas as $id => $t): ?><option value="<?= (int) $id ?>"><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?>
                </select>

                <div class="<?= s(tec_label()) ?> tec-mj-mt">Equipos <span class="tec-muted" data-mj-sel-n>(0 elegidos)</span></div>
                <?php if ($mjFurgo['equipos']): ?>
                    <div class="tec-mj-idrow">
                        <input type="search" id="mj-buscar-pasar" class="<?= s(tec_field('search', 'md', 'block', 'mono')) ?> tec-mj-big" placeholder="Buscar o escanear nº de serie" data-mj-filtro="pasar" aria-label="Buscar nº de serie" autocapitalize="characters" autocorrect="off" spellcheck="false">
                        <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-scan="mj-buscar-pasar" data-mj-scan-marcar="1" hidden aria-label="Escanear código"><?= tec_icon('barcode') ?></button>
                    </div>
                    <ul class="tec-mj-list tec-mj-checklist" data-mj-lista="pasar">
                        <?php foreach ($mjFurgo['equipos'] as $e): if ($e['estado'] !== 'en_furgoneta') { continue; } ?>
                            <li data-mj-serie="<?= s(mb_strtoupper($e['numero_serie'] . ' ' . $e['articulo'])) ?>" data-mj-serie-exacta="<?= s(mb_strtoupper($e['numero_serie'])) ?>">
                                <label class="tec-mj-item tec-mj-item--check">
                                    <input type="checkbox" name="equipos[]" value="<?= (int) $e['id'] ?>" class="<?= s(tec_field('choice')) ?> tec-mj-cb">
                                    <span class="tec-mj-item__main"><span class="tec-mj-mono"><?= s($e['numero_serie']) ?></span><span class="tec-muted"><?= s($e['articulo']) ?></span></span>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="tec-muted">No llevas equipos con nº de serie.</p>
                <?php endif; ?>

                <div class="<?= s(tec_label()) ?> tec-mj-mt">Material</div>
                <?php if ($mjFurgo['fungibles']): ?>
                    <ul class="tec-mj-list">
                        <?php foreach ($mjFurgo['fungibles'] as $f): ?>
                            <li class="tec-mj-item">
                                <div class="tec-mj-item__main"><div><?= s($f['nombre']) ?></div><div class="tec-muted">Tienes <?= s(tec_fmt_num((float) $f['cantidad'])) ?> <?= s($f['unidad']) ?></div></div>
                                <div class="tec-mj-stepper tec-mj-stepper--sm">
                                    <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-step="-1" aria-label="Menos">−</button>
                                    <input type="number" name="fungible[<?= (int) $f['articulo_id'] ?>]" value="0" min="0" max="<?= s((string) (float) $f['cantidad']) ?>" step="1" inputmode="decimal" class="<?= s(tec_field('number')) ?> tec-mj-center" aria-label="Cantidad de <?= s($f['nombre']) ?>">
                                    <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-step="1" aria-label="Más">+</button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="tec-muted">Sin material fungible.</p>
                <?php endif; ?>
                <label class="<?= s(tec_label('sm')) ?> tec-mj-mt" for="mj-tr-notas">Nota (opcional)</label>
                <input id="mj-tr-notas" name="notas" maxlength="255" class="<?= s(tec_field('text')) ?>" placeholder="Ej.: para la orden de la tarde">
                <button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-xl tec-mj-full tec-mj-mt" <?= !$mjFurgo['almacen_id'] ? 'disabled' : '' ?>><?= tec_icon('swap') ?> Pasar al compañero</button>
                <?php if (tec_ajuste($pdo, 'traspaso_requiere_aceptacion', '1') === '1'): ?>
                    <p class="<?= s(tec_help('sm')) ?>">Tu compañero lo acepta en su app; hasta entonces el material queda «en traspaso».</p>
                <?php endif; ?>
            </form>
            <?php if ($mjSalientes): ?>
                <div class="tec-card">
                    <div class="tec-card__title"><?= tec_icon('clock') ?> Enviados, pendientes de aceptar</div>
                    <ul class="tec-mj-list">
                        <?php foreach ($mjSalientes as $m): ?>
                            <li class="tec-mj-item"><div class="tec-mj-item__main"><div><?= $m['numero_serie'] ? '<span class="tec-mj-mono">' . s($m['numero_serie']) . '</span> · ' : s(tec_fmt_num((float) $m['cantidad'])) . ' ' . s($m['unidad']) . ' · ' ?><?= s($m['articulo']) ?></div>
                                <div class="tec-muted">Para <?= s(trim($m['otro_nombre'] . ' ' . $m['otro_apellidos'])) ?> · <?= s(tec_fecha_humana($m['created_at'])) ?></div></div><?= tec_badge('Pendiente', 'warning') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>

        <!-- Te quieren pasar -->
        <div data-mj-subpanel="recibir" class="tec-mj-panel" hidden>
            <div class="tec-card">
                <div class="tec-card__title"><?= tec_icon('download') ?> Te quieren pasar</div>
                <?php if (!$mjEntrantes): ?>
                    <p class="tec-empty">Nadie te está pasando material ahora mismo.</p>
                <?php else: ?>
                    <ul class="tec-mj-list">
                        <?php foreach ($mjEntrantes as $m): ?>
                            <li class="tec-mj-item tec-mj-item--col">
                                <div class="tec-mj-item__main">
                                    <div><?= $m['numero_serie'] ? '<span class="tec-mj-mono">' . s($m['numero_serie']) . '</span>' : '<strong>' . s(tec_fmt_num((float) $m['cantidad'])) . ' ' . s($m['unidad']) . '</strong>' ?> · <?= s($m['articulo']) ?></div>
                                    <div class="tec-muted">De <?= s(trim($m['otro_nombre'] . ' ' . $m['otro_apellidos'])) ?> · <?= s(tec_fecha_humana($m['created_at'])) ?><?= $m['notas'] ? ' · ' . s($m['notas']) : '' ?></div>
                                </div>
                                <div class="tec-mj-2btn">
                                    <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-responder="rechazar" data-mj-ids="<?= (int) $m['id'] ?>"><?= tec_icon('x') ?> Rechazar</button>
                                    <button type="button" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg" data-mj-responder="aceptar" data-mj-ids="<?= (int) $m['id'] ?>"><?= tec_icon('check') ?> Aceptar</button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (count($mjEntrantes) > 1): ?>
                        <button type="button" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-xl tec-mj-full" data-mj-responder="aceptar" data-mj-ids="<?= s(implode(',', array_map(static fn($m) => (int) $m['id'], $mjEntrantes))) ?>"><?= tec_icon('check') ?> Aceptar todo (<?= count($mjEntrantes) ?>)</button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ═════════════ 3. HOY: órdenes ═════════════ -->
    <section id="mj-panel-hoy" role="tabpanel" aria-labelledby="mj-tab-hoy" data-mj-panel="hoy" class="tec-mj-panel" hidden>
        <?php if (!$mjOrdenes): ?>
            <div class="tec-card tec-empty">No tienes órdenes asignadas para hoy. Si la operadora te asigna alguna aparecerá aquí.</div>
        <?php endif; ?>
        <?php foreach ($mjOrdenes as $o):
            $est = $estados[$o['estado']] ?? ['label' => $o['estado'], 'tone' => 'neutral', 'cerrada' => false];
            $esRef = $o['linea'] === 'reformas';
            $color = $o['com_color'] ?: ($esRef ? '#0ea5e9' : '#f59e0b');
            $franja = $o['franja_inicio'] ? $o['franja_inicio'] . ' (' . $o['franja_inicio'] . ($o['franja_fin'] ? ' - ' . $o['franja_fin'] : '') . ')' : ($o['cita_at'] ? 'Cita ' . tec_fecha_humana($o['cita_at']) : 'Sin franja');
            $marca = $o['marca'] ?: ($o['com_nombre'] ?: $o['op_nombre']);
            $dir = trim($o['direccion'] . ', ' . trim($o['codigo_postal'] . ' ' . $o['poblacion']), ' ,');
            $dest = ($o['lat'] !== null && (float) $o['lat'] != 0.0) ? $o['lat'] . ',' . $o['lng'] : $dir;
            $porApi = tec_mj_orden_por_api($o, (string) $o['op_conector']);
            $tel = preg_replace('/[^0-9+]/', '', (string) $o['telefono']);
            ?>
            <article class="tec-orden tec-mj-orden" style="--tec-orden-color:<?= s($color) ?>" data-mj-orden="<?= (int) $o['id'] ?>">
                <div class="tec-orden__linea"><?= s($franja) ?> › <span class="tec-mj-mono"><?= s($o['codigo_externo']) ?></span> › <?= s(mb_strtoupper((string) $marca)) ?></div>
                <div class="tec-mj-orden__top">
                    <div class="tec-orden__cliente"><?= s($o['cliente_nombre'] ?: 'Cliente sin nombre') ?></div>
                    <span data-mj-orden-estado><?= tec_badge($est['label'], $est['tone']) ?></span>
                </div>
                <div class="tec-orden__meta">
                    <?= s($dir ?: 'Sin dirección') ?><br>
                    <?= s($o['tipo_trabajo'] ?: '') ?><?= $o['act_hoja'] ? ' · <strong>' . s($o['act_hoja']) . '</strong>' : '' ?>
                    <?php if ($esRef): $sla = tec_orden_sla($o); ?>
                        <div class="tec-mj-badges"><?= tec_badge(tec_prioridades()[$o['prioridad']]['label'] ?? $o['prioridad'], tec_prioridades()[$o['prioridad']]['tone'] ?? 'neutral') ?> <?= tec_badge($sla['label'], $sla['tone']) ?> <?= $o['gremio'] ? tec_badge(tec_gremios()[$o['gremio']] ?? $o['gremio'], 'info') : '' ?></div>
                    <?php endif; ?>
                    <?php if ($o['observaciones']): ?><div class="tec-mj-obs"><?= s($o['observaciones']) ?></div><?php endif; ?>
                </div>
                <div class="tec-mj-acts">
                    <?php if ($dest !== ''): ?>
                        <a class="<?= s(tec_btn('secondary')) ?> tec-mj-actbtn" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= s(rawurlencode($dest)) ?>" target="_blank" rel="noopener" hx-boost="false"><?= tec_icon('map') ?> Maps</a>
                        <a class="<?= s(tec_btn('secondary')) ?> tec-mj-actbtn" href="<?= s(($o['lat'] !== null && (float) $o['lat'] != 0.0) ? 'https://waze.com/ul?ll=' . rawurlencode($o['lat'] . ',' . $o['lng']) . '&navigate=yes' : 'https://waze.com/ul?q=' . rawurlencode($dir) . '&navigate=yes') ?>" target="_blank" rel="noopener" hx-boost="false"><?= tec_icon('pin') ?> Waze</a>
                    <?php endif; ?>
                    <?php if ($tel !== ''): ?>
                        <a class="<?= s(tec_btn('secondary')) ?> tec-mj-actbtn" href="tel:<?= s($tel) ?>" hx-boost="false"><?= tec_icon('phone') ?> Llamar</a>
                    <?php endif; ?>
                    <?php if (!$esRef): ?>
                        <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-actbtn" data-mj-prod-orden="<?= s($o['codigo_externo']) ?>" data-mj-act="<?= (int) $o['actividad_id'] ?>"><?= tec_icon('check') ?> Producción</button>
                    <?php endif; ?>
                </div>
                <?php if ($porApi): ?>
                    <p class="tec-muted tec-mj-mt">El estado lo actualiza la operadora automáticamente.</p>
                <?php elseif (!in_array($o['estado'], ['certificada', 'cancelada'], true)): ?>
                    <div class="tec-mj-estados">
                        <?php foreach (['en_curso' => 'En curso', 'realizado' => 'Realizada', 'ausente' => 'Ausente'] as $k => $lbl): ?>
                            <button type="button" class="<?= s($segCls) ?> tec-mj-estado-btn" data-mj-estado="<?= $k ?>" data-mj-orden-id="<?= (int) $o['id'] ?>" <?= $o['estado'] === $k ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>><?= s($lbl) ?></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($esRef): ?>
                    <details class="tec-mj-parte">
                        <summary><?= tec_icon('edit') ?> Parte de trabajo<?= $o['firma_path'] ? ' · firmado' : '' ?></summary>
                        <div class="tec-mj-parte__body">
                            <form class="tec-mj-form" data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_visita')) ?>" data-mj-geo-form>
                                <input type="hidden" name="orden_id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="lat" value=""><input type="hidden" name="lng" value="">
                                <div class="tec-mj-sub2"><?= tec_icon('clock') ?> Visita</div>
                                <div class="tec-mj-2col">
                                    <div><label class="<?= s(tec_label('sm')) ?>">Llegada</label><input type="time" name="hora_inicio" required class="<?= s(tec_field('time')) ?> tec-mj-big" data-mj-ahora></div>
                                    <div><label class="<?= s(tec_label('sm')) ?>">Salida</label><input type="time" name="hora_fin" class="<?= s(tec_field('time')) ?> tec-mj-big"></div>
                                </div>
                                <label class="<?= s(tec_label('sm')) ?>">Resultado</label>
                                <select name="resultado" class="<?= s(tec_field('select')) ?> tec-mj-big"><option value="">—</option><?php foreach (tec_visita_resultados() as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?></select>
                                <label class="<?= s(tec_label('sm')) ?>">Qué has hecho</label>
                                <textarea name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"></textarea>
                                <button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg tec-mj-full">Guardar visita</button>
                            </form>
                            <form class="tec-mj-form" data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s($mjAu('mj_adjunto')) ?>">
                                <input type="hidden" name="orden_id" value="<?= (int) $o['id'] ?>">
                                <div class="tec-mj-sub2"><?= tec_icon('camera') ?> Fotos</div>
                                <select name="tipo" class="<?= s(tec_field('select')) ?>"><option value="foto_antes">Antes</option><option value="foto_despues" selected>Después</option><option value="parte">Parte en papel</option><option value="otro">Otra</option></select>
                                <label class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg tec-mj-full tec-mj-filebtn"><?= tec_icon('camera') ?> <span data-mj-file-name>Hacer o elegir foto</span><input type="file" name="foto" accept="image/*" capture="environment" required></label>
                                <button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg tec-mj-full"><?= tec_icon('upload') ?> Subir foto</button>
                            </form>
                            <form class="tec-mj-form" data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_partida')) ?>">
                                <input type="hidden" name="orden_id" value="<?= (int) $o['id'] ?>">
                                <div class="tec-mj-sub2"><?= tec_icon('wrench') ?> Material usado</div>
                                <select name="articulo_id" class="<?= s(tec_field('select')) ?>"><option value="">Material de fuera de la furgoneta…</option><?php foreach ($mjFurgo['fungibles'] as $f): ?><option value="<?= (int) $f['articulo_id'] ?>"><?= s($f['nombre']) ?> (<?= s(tec_fmt_num((float) $f['cantidad'])) ?> <?= s($f['unidad']) ?>)</option><?php endforeach; ?></select>
                                <div class="tec-mj-2col">
                                    <input name="descripcion" maxlength="255" placeholder="Descripción" class="<?= s(tec_field('text')) ?>">
                                    <input name="cantidad" type="number" inputmode="decimal" min="0" step="any" value="1" class="<?= s(tec_field('number')) ?>" aria-label="Cantidad">
                                </div>
                                <input type="hidden" name="tipo" value="material">
                                <button type="submit" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg tec-mj-full"><?= tec_icon('plus') ?> Apuntar material</button>
                            </form>
                            <button type="button" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg tec-mj-full" data-mj-firmar="<?= (int) $o['id'] ?>" data-mj-firmar-cod="<?= s($o['codigo_externo']) ?>"><?= tec_icon('signature') ?> <?= $o['firma_path'] ? 'Volver a firmar' : 'Firma del cliente' ?></button>
                        </div>
                    </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>

    <!-- ═════════════ 4. MÁS: fichaje, furgoneta, ubicación ═════════════ -->
    <section id="mj-panel-mas" role="tabpanel" aria-labelledby="mj-tab-mas" data-mj-panel="mas" class="tec-mj-panel" hidden>
        <div class="tec-card">
            <div class="tec-card__title"><?= tec_icon('clock') ?> Fichaje</div>
            <?php if (!$mjFichActivo): ?>
                <p class="tec-muted">El fichador del CRM no está activo.</p>
            <?php else: ?>
                <p><span data-mj-fichaje><?= tec_badge($mjFich['label'] . ($mjFich['entrada'] ? ' · ' . $mjFich['entrada'] : ''), $mjFich['tone']) ?></span></p>
                <p class="<?= s(tec_help('sm')) ?>">Se ficha en el fichador del CRM (entrada, pausas y salida con tu ubicación).</p>
                <?php if (!$mjSuplanta): ?><a <?= tec_nav_attrs($mjFichUrl) ?> class="<?= s(tec_btn('primary')) ?> tec-mj-btn-xl tec-mj-full"><?= tec_icon('clock') ?> Ir a fichar</a><?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="tec-card">
            <div class="tec-card__title"><?= tec_icon('truck') ?> Mi furgoneta <?= $mjVeh ? '<span class="tec-muted">' . s($mjVeh['matricula'] . ($mjVeh['nombre'] ? ' · ' . $mjVeh['nombre'] : '')) . '</span>' : '' ?></div>
            <?php if (!$mjVeh): ?>
                <p class="tec-muted">No tienes vehículo asignado hoy.</p>
            <?php else: ?>
                <form class="tec-mj-form" data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_vehiculo_jornada')) ?>">
                    <div class="tec-mj-2col">
                        <div><label class="<?= s(tec_label('sm')) ?>" for="mj-kmi">Km al salir</label>
                            <input id="mj-kmi" name="km_inicio" inputmode="numeric" pattern="[0-9.]*" class="<?= s(tec_field('text')) ?> tec-mj-big" value="<?= $mjJor && $mjJor['km_inicio'] !== null ? (int) $mjJor['km_inicio'] : '' ?>" placeholder="<?= (int) $mjVeh['km_actual'] ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>" for="mj-kmf">Km al volver</label>
                            <input id="mj-kmf" name="km_fin" inputmode="numeric" pattern="[0-9.]*" class="<?= s(tec_field('text')) ?> tec-mj-big" value="<?= $mjJor && $mjJor['km_fin'] !== null ? (int) $mjJor['km_fin'] : '' ?>"></div>
                    </div>
                    <label class="<?= s(tec_label('sm')) ?>" for="mj-inc">Incidencias del vehículo</label>
                    <input id="mj-inc" name="incidencias" maxlength="500" class="<?= s(tec_field('text')) ?>" value="<?= s($mjJor['incidencias'] ?? '') ?>" placeholder="Golpe, testigo encendido…">
                    <button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg tec-mj-full">Guardar parte del día</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($mjVeh): ?>
            <form class="tec-card tec-mj-form" data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s($mjAu('mj_combustible')) ?>">
                <div class="tec-card__title"><?= tec_icon('fuel') ?> Repostaje</div>
                <div class="tec-mj-2col">
                    <div><label class="<?= s(tec_label('sm')) ?>" for="mj-imp">Importe €</label><input id="mj-imp" name="importe" inputmode="decimal" required class="<?= s(tec_field('text')) ?> tec-mj-big" placeholder="65,40"></div>
                    <div><label class="<?= s(tec_label('sm')) ?>" for="mj-lit">Litros</label><input id="mj-lit" name="litros" inputmode="decimal" class="<?= s(tec_field('text')) ?> tec-mj-big" placeholder="42,5"></div>
                </div>
                <div class="tec-mj-2col">
                    <div><label class="<?= s(tec_label('sm')) ?>" for="mj-ckm">Km</label><input id="mj-ckm" name="km" inputmode="numeric" class="<?= s(tec_field('text')) ?>"></div>
                    <div><label class="<?= s(tec_label('sm')) ?>" for="mj-est">Gasolinera</label><input id="mj-est" name="estacion" maxlength="120" class="<?= s(tec_field('text')) ?>"></div>
                </div>
                <label class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg tec-mj-full tec-mj-filebtn"><?= tec_icon('camera') ?> <span data-mj-file-name>Foto del ticket</span><input id="mj-ticket" type="file" name="ticket" accept="image/*,application/pdf" capture="environment"></label>
                <button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg tec-mj-full"><?= tec_icon('fuel') ?> Guardar repostaje</button>
            </form>
        <?php endif; ?>

        <div class="tec-card">
            <div class="tec-card__title"><?= tec_icon('pin') ?> Ubicación</div>
            <p data-mj-geo-estado class="tec-mj-geo"><?= $mjGeoActivo ? 'Comprobando el GPS…' : ($mjSuplanta ? 'Vista de gestor: no se envía tu ubicación como si fueras el técnico.' : 'Sin usuario vinculado: no se envía la ubicación.') ?></p>
            <p class="<?= s(tec_help('sm')) ?>">Mientras tengas esta pantalla abierta, la oficina ve en el mapa dónde estás (cada 2 minutos como mucho).</p>
        </div>
    </section>

    <!-- Modal: usar un equipo de la furgoneta -->
    <div class="tec-modal" id="m-mj-equipo" hidden role="dialog" aria-modal="true" aria-labelledby="m-mj-equipo-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_equipo')) ?>" class="tec-mj-form">
                <div class="tec-modal__head"><strong id="m-mj-equipo-t">Equipo <span class="tec-mj-mono" data-mj-eq-serie></span></strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body tec-mj-form">
                    <input type="hidden" name="equipo_id" value="" data-mj-eq-id>
                    <div class="tec-mj-2btn" role="radiogroup" aria-label="Qué ha pasado">
                        <label class="tec-mj-radio"><input type="radio" name="op" value="instalar" checked class="<?= s(tec_field('choice')) ?>"> Instalado en cliente</label>
                        <label class="tec-mj-radio"><input type="radio" name="op" value="averiado" class="<?= s(tec_field('choice')) ?>"> Está averiado</label>
                    </div>
                    <div data-mj-eq-orden>
                        <label class="<?= s(tec_label('sm')) ?>" for="mj-eq-cod">ID de la orden</label>
                        <input id="mj-eq-cod" name="codigo_orden" list="mj-codigos-hoy" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?> tec-mj-big" autocapitalize="characters" autocorrect="off" spellcheck="false" placeholder="PP80062623231">
                    </div>
                    <label class="<?= s(tec_label('sm')) ?>" for="mj-eq-notas">Nota</label>
                    <input id="mj-eq-notas" name="notas" maxlength="255" class="<?= s(tec_field('text')) ?>">
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg">Guardar</button></div>
            </form>
        </div>
    </div>

    <!-- Modal: equipo retirado de un cliente -->
    <div class="tec-modal" id="m-mj-retirar" hidden role="dialog" aria-modal="true" aria-labelledby="m-mj-retirar-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_equipo')) ?>" class="tec-mj-form">
                <input type="hidden" name="op" value="retirar">
                <div class="tec-modal__head"><strong id="m-mj-retirar-t">Equipo retirado de un cliente</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body tec-mj-form">
                    <label class="<?= s(tec_label('sm')) ?>" for="mj-ret-serie">Nº de serie</label>
                    <div class="tec-mj-idrow">
                        <input id="mj-ret-serie" name="numero_serie" required class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?> tec-mj-big" autocapitalize="characters" autocorrect="off" spellcheck="false">
                        <button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-mj-scan="mj-ret-serie" hidden aria-label="Escanear código"><?= tec_icon('barcode') ?></button>
                    </div>
                    <label class="<?= s(tec_label('sm')) ?>" for="mj-ret-art">Tipo de equipo (si es nuevo en el sistema)</label>
                    <select id="mj-ret-art" name="articulo_id" class="<?= s(tec_field('select')) ?>"><option value="">—</option><?php foreach ($mjArtEquipo as $id => $n): ?><option value="<?= (int) $id ?>"><?= s($n) ?></option><?php endforeach; ?></select>
                    <label class="<?= s(tec_label('sm')) ?>" for="mj-ret-cod">ID de la orden</label>
                    <input id="mj-ret-cod" name="codigo_orden" list="mj-codigos-hoy" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" autocapitalize="characters">
                    <label class="tec-mj-check"><input type="checkbox" name="averiado" value="1" class="<?= s(tec_field('choice')) ?>"> Está averiado</label>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg">Cargar en mi furgoneta</button></div>
            </form>
        </div>
    </div>

    <!-- Modal: firma del cliente -->
    <div class="tec-modal" id="m-mj-firma" hidden role="dialog" aria-modal="true" aria-labelledby="m-mj-firma-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($mjAu('mj_firma')) ?>" class="tec-mj-form" data-mj-firma-form>
                <div class="tec-modal__head"><strong id="m-mj-firma-t">Firma de conformidad · <span class="tec-mj-mono" data-mj-firma-cod></span></strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body tec-mj-form">
                    <input type="hidden" name="orden_id" value="" data-mj-firma-orden>
                    <input type="hidden" name="firma" value="" data-mj-firma-data>
                    <p class="tec-muted">El cliente firma con el dedo en el recuadro.</p>
                    <canvas class="tec-mj-canvas" data-mj-canvas width="600" height="260" aria-label="Recuadro de firma"></canvas>
                    <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-mj-firma-borrar>Borrar firma</button>
                    <div class="tec-mj-2col">
                        <div><label class="<?= s(tec_label('sm')) ?>">Nombre</label><input name="conforme_nombre" required maxlength="160" class="<?= s(tec_field('text')) ?> tec-mj-big"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">DNI</label><input name="conforme_dni" maxlength="20" autocapitalize="characters" class="<?= s(tec_field('text')) ?> tec-mj-big"></div>
                    </div>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?> tec-mj-btn-lg" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?> tec-mj-btn-lg">Guardar firma</button></div>
            </form>
        </div>
    </div>

    <!-- Modal: escáner de códigos (BarcodeDetector) -->
    <div class="tec-modal" id="m-mj-scan" hidden role="dialog" aria-modal="true" aria-label="Escanear código">
        <div class="tec-modal__dialog">
            <div class="tec-modal__head"><strong>Apunta al código de barras</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close data-mj-scan-cerrar aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body"><video class="tec-mj-video" data-mj-video playsinline muted></video><p class="tec-muted" data-mj-scan-msg>Buscando código…</p></div>
        </div>
    </div>

    <script type="application/json" data-mj-datos><?= json_encode($mjDatos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
<?php
tec_mj_vista_estilos(!$mjGestor);
tec_mj_vista_script(true);
tec_shell_close();
