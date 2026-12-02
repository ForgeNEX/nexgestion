<?php
/**
 * tec_ajustes — «Ajustes técnicos»: operadoras y su conector, comercializadoras, baremo,
 * mapeo de tipos, zonas, parámetros e integraciones (webhook / cron).
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_ajustes.php';
if (is_file(__DIR__ . '/../includes/tec_conectores.php')) {
    require_once __DIR__ . '/../includes/tec_conectores.php';
}
require_once __DIR__ . '/../includes/hue_demo.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$ajPuede = tec_puede('tec_ajustes.gestionar');
$ajAu = static fn(string $a): string => tec_action_url('tec_ajustes', $a);
$ajOps = tec_operadoras($pdo, false);
$ajComs = tec_comercializadoras($pdo, false);
$ajActs = tec_actividades($pdo, '', false);
$ajZonas = tec_zonas($pdo, false);
$ajAjustes = tec_ajustes($pdo);
$ajMapeos = $pdo->query('SELECT m.*, a.codigo AS act_codigo, a.descripcion AS act_desc, o.nombre AS op_nombre FROM tec_mapeo_tipos m LEFT JOIN tec_actividades a ON a.id = m.actividad_id LEFT JOIN tec_operadoras o ON o.id = m.operadora_id ORDER BY m.texto_origen')->fetchAll(PDO::FETCH_ASSOC);
$ajUso = [];
foreach ($pdo->query('SELECT actividad_id, COUNT(*) AS n FROM tec_produccion GROUP BY actividad_id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $ajUso[(int) $r['actividad_id']] = (int) $r['n'];
}
$ajZonaTec = [];
foreach ($pdo->query("SELECT zona_id, COUNT(*) AS n FROM tec_tecnicos WHERE estado <> 'baja' AND zona_id IS NOT NULL GROUP BY zona_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $ajZonaTec[(int) $r['zona_id']] = (int) $r['n'];
}
$ajWebTok = tec_token($pdo, 'webhook_token');
$ajCronTok = tec_token($pdo, 'cron_token');
$ajPub = static function (string $alias, array $p) {
    return function_exists('app_public_url') ? (string) app_public_url($alias, $p) : 'public.php?alias=' . rawurlencode($alias) . '&' . http_build_query($p);
};
$ajUrlWebhook = $ajPub('huerta/webhook', ['token' => $ajWebTok]);
$ajUrlCron = $ajPub('huerta/cron', ['token' => $ajCronTok]);
$ajMapeoEj = function_exists('tec_conector_mapeo_ejemplo') ? tec_conector_mapeo_ejemplo() : '{"lista":"data.orders","campos":{"codigo_externo":"id","estado":"status"}}';
$ajDemo = hue_demo_estado($pdo);
$ajDemoEtq = hue_demo_tablas_etiquetas();
$segCls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
$ro = $ajPuede ? '' : ' disabled';

$ajTabs = ['operadoras' => 'Operadoras', 'comercializadoras' => 'Comercializadoras', 'baremo' => 'Baremo', 'mapeo' => 'Mapeo de tipos', 'zonas' => 'Zonas', 'parametros' => 'Parámetros', 'integraciones' => 'Integraciones', 'demo' => 'Demostración'];

tec_shell_open('tec_ajustes', 'Ajustes técnicos', 'Operadoras y conectores, baremo de producción, zonas, parámetros e integraciones.', '', $module_action_result ?? null);

/** Botón eliminar como mini-formulario AJAX con confirmación. */
$ajDel = static function (string $accion, int $id, string $msg) use ($ajAu, $ajPuede): string {
    if (!$ajPuede) {
        return '';
    }
    return '<form data-tec-ajax hx-boost="false" method="post" action="' . s($ajAu($accion)) . '" data-tec-confirm="' . s($msg) . '" class="tec-aj-inline">'
        . '<input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . s(tec_btn('ghost', 'sm', true)) . '" aria-label="Eliminar" title="Eliminar">' . tec_icon('trash') . '</button></form>';
};
$ajEdit = static function (string $modal, array $datos, string $titulo) use ($ajPuede): string {
    if (!$ajPuede) {
        return '';
    }
    return '<button type="button" class="' . s(tec_btn('ghost', 'sm', true)) . '" data-aj-edit="' . s(tec_json($datos)) . '" data-aj-modal="' . s($modal) . '" data-aj-titulo="' . s($titulo) . '" aria-label="Editar" title="Editar">' . tec_icon('edit') . '</button>';
};
$chk = static fn(string $name, string $label, string $help = '') => '<label class="tec-aj-check"><input type="checkbox" name="' . s($name) . '" value="1" class="' . s(tec_field('choice')) . '"> <span>' . s($label) . ($help !== '' ? '<span class="tec-muted"> — ' . s($help) . '</span>' : '') . '</span></label>';
?>
<?php if (!$ajPuede): ?>
    <div class="tec-card tec-muted">Solo lectura: necesitas el permiso «Ajustes técnicos · gestionar» para cambiar la configuración.</div>
<?php endif; ?>

<div class="tec-aj" data-aj-root>
    <nav class="ui-selectable-track tec-aj-tabs" role="tablist" aria-label="Apartados de ajustes">
        <?php foreach ($ajTabs as $k => $l): ?>
            <button type="button" role="tab" class="<?= s($segCls) ?> tec-aj-tab" data-aj-tab="<?= $k ?>" aria-selected="<?= $k === 'operadoras' ? 'true' : 'false' ?>"><?= s($l) ?></button>
        <?php endforeach; ?>
    </nav>

    <!-- ── Operadoras ── -->
    <section data-aj-panel="operadoras" class="tec-aj-panel">
        <div class="tec-card">
            <div class="tec-aj-head"><div><div class="tec-card__title"><?= tec_icon('key') ?> Operadoras y conectores</div>
                <p class="tec-muted">Quién asigna las órdenes (Teleco, Obremo, Endesa…) y cómo llegan: a mano, Excel (plan B), API o webhook.</p></div>
                <?php if ($ajPuede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-aj-edit="<?= s(tec_json(['activo' => 1, 'linea' => 'fibra', 'conector' => 'excel', 'api_auth' => 'none', 'sync_cada_min' => 15, 'color' => '#2563eb'])) ?>" data-aj-modal="m-aj-op" data-aj-titulo="Nueva operadora"><?= tec_icon('plus') ?> Nueva operadora</button><?php endif; ?></div>
            <div class="tec-table-wrap"><table class="tec-table">
                <thead><tr><th>Operadora</th><th>Línea</th><th>Conector</th><th>Portal</th><th>Última sincronización</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ajOps as $o):
                    $datos = $o;
                    unset($datos['api_secreto_enc'], $datos['ultima_sync_msg'], $datos['created_at'], $datos['updated_at']);
                    $datos['secreto_guardado'] = (string) ($o['api_secreto_enc'] ?? '') !== '' ? 1 : 0;
                    ?>
                    <tr>
                        <td><span class="tec-dot" style="background:<?= s($o['color'] ?: '#64748b') ?>"></span> <strong><?= s($o['nombre']) ?></strong> <span class="tec-muted"><?= s($o['codigo']) ?></span></td>
                        <td><?= s(tec_lineas()[$o['linea']] ?? $o['linea']) ?></td>
                        <td><?= tec_badge(explode(' (', tec_conectores()[$o['conector']] ?? $o['conector'])[0], $o['conector'] === 'api_rest' || $o['conector'] === 'webhook' ? 'info' : 'neutral') ?><?= (int) $o['api_por_tecnico'] === 1 ? ' ' . tec_badge('por técnico', 'special') : '' ?></td>
                        <td><?= $o['portal_url'] ? '<a href="' . s($o['portal_url']) . '" target="_blank" rel="noopener" hx-boost="false" class="tec-aj-link">Abrir portal</a>' : '<span class="tec-muted">—</span>' ?></td>
                        <td><?= $o['ultima_sync_at'] ? s(tec_fecha_humana($o['ultima_sync_at'])) . ' ' . tec_badge((string) $o['ultima_sync_estado'], $o['ultima_sync_estado'] === 'ok' ? 'success' : 'danger') : '<span class="tec-muted">Nunca</span>' ?>
                            <?php if ($o['ultima_sync_msg']): ?><div class="tec-muted tec-aj-clip" title="<?= s($o['ultima_sync_msg']) ?>"><?= s($o['ultima_sync_msg']) ?></div><?php endif; ?></td>
                        <td><?= (int) $o['activo'] === 1 ? tec_badge('Activa', 'success') : tec_badge('Inactiva', 'neutral') ?></td>
                        <td class="num"><?= $ajEdit('m-aj-op', $datos, 'Editar ' . $o['nombre']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$ajOps): ?><tr><td colspan="7" class="tec-empty">Sin operadoras.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </section>

    <!-- ── Comercializadoras ── -->
    <section data-aj-panel="comercializadoras" class="tec-aj-panel" hidden>
        <div class="tec-card">
            <div class="tec-aj-head"><div><div class="tec-card__title">Comercializadoras</div>
                <p class="tec-muted">Marca final de la orden (Pepephone, Yoigo, Marblanca…). Los prefijos del ID permiten detectarla sola: <code>PP80062623231</code> → Pepephone.</p></div>
                <?php if ($ajPuede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-aj-edit="<?= s(tec_json(['activo' => 1, 'color' => '#64748b', 'color_texto' => '#ffffff', 'orden' => (count($ajComs) + 1) * 10])) ?>" data-aj-modal="m-aj-com" data-aj-titulo="Nueva comercializadora"><?= tec_icon('plus') ?> Nueva</button><?php endif; ?></div>
            <div class="tec-table-wrap"><table class="tec-table">
                <thead><tr><th>Marca</th><th>Código</th><th>Grupo</th><th>Prefijos del ID</th><th class="num">Orden</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ajComs as $c): ?>
                    <tr>
                        <td><span class="tec-brand" style="background:<?= s($c['color'] ?: '#64748b') ?>;color:<?= s($c['color_texto'] ?: '#fff') ?>"><?= s($c['nombre']) ?></span></td>
                        <td><?= s($c['codigo']) ?></td><td><?= s($c['grupo']) ?></td>
                        <td class="tec-aj-mono"><?= $c['prefijos'] !== '' && $c['prefijos'] !== null ? s($c['prefijos']) : '<span class="tec-muted">—</span>' ?></td>
                        <td class="num"><?= (int) $c['orden'] ?></td>
                        <td><?= (int) $c['activo'] === 1 ? tec_badge('Activa', 'success') : tec_badge('Inactiva', 'neutral') ?></td>
                        <td class="num tec-aj-acc"><?= $ajEdit('m-aj-com', $c, 'Editar ' . $c['nombre']) ?><?= $ajDel('comercializadora_eliminar', (int) $c['id'], '¿Eliminar ' . $c['nombre'] . '? Si tiene órdenes solo se desactiva.') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </section>

    <!-- ── Baremo ── -->
    <section data-aj-panel="baremo" class="tec-aj-panel" hidden>
        <div class="tec-card">
            <div class="tec-aj-head"><div><div class="tec-card__title"><?= tec_icon('euro') ?> Baremo de producción</div>
                <p class="tec-muted">Tipos de trabajo con sus puntos, lo que paga la operadora y lo que cobra el técnico. La «columna de la hoja» es el botón que ve el técnico en Mi jornada (ALTA, ALTA 80, MONT…).</p></div>
                <div class="tec-aj-headacts">
                    <div class="ui-selectable-track tec-aj-seg" role="group" aria-label="Línea">
                        <?php foreach (['fibra' => 'Fibra', 'reformas' => 'Reformas', '' => 'Todas'] as $k => $l): ?>
                            <button type="button" class="<?= s($segCls) ?> tec-aj-segbtn" data-aj-linea="<?= $k ?>" aria-pressed="<?= $k === 'fibra' ? 'true' : 'false' ?>"><?= s($l) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($ajPuede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-aj-edit="<?= s(tec_json(['activo' => 1, 'linea' => 'fibra', 'grupo' => 'alta', 'unidad' => 'ud', 'puntos' => '0', 'orden' => 0])) ?>" data-aj-modal="m-aj-act" data-aj-titulo="Nueva actividad"><?= tec_icon('plus') ?> Nueva actividad</button><?php endif; ?>
                </div></div>
            <div class="tec-table-wrap"><table class="tec-table">
                <thead><tr><th>Código</th><th>Descripción</th><th>Grupo</th><th>Columna hoja</th><th class="num">Puntos</th><th class="num">Precio operadora</th><th class="num">Festivo</th><th class="num">Pago técnico</th><th class="num">Uso</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ajActs as $a):
                    $datos = $a;
                    $datos['precio'] = tec_fmt_num((int) $a['precio_cents'] / 100);
                    $datos['precio_festivo'] = tec_fmt_num((int) $a['precio_festivo_cents'] / 100);
                    $datos['pago_tecnico'] = tec_fmt_num((int) $a['pago_tecnico_cents'] / 100);
                    $datos['puntos'] = tec_fmt_num((float) $a['puntos'], 3);
                    $uso = $ajUso[(int) $a['id']] ?? 0;
                    ?>
                    <tr data-aj-linea-fila="<?= s($a['linea']) ?>">
                        <td class="tec-aj-mono"><strong><?= s($a['codigo']) ?></strong><?= $a['operadora_id'] ? '<div class="tec-muted">' . s($ajOps[(int) $a['operadora_id']]['nombre'] ?? '') . '</div>' : '' ?></td>
                        <td><?= s($a['descripcion']) ?></td>
                        <td><?= s($a['grupo']) ?></td>
                        <td><?= $a['columna_hoja'] ? tec_badge($a['columna_hoja'], 'info') : '<span class="tec-muted">—</span>' ?></td>
                        <td class="num"><?= s(tec_fmt_num((float) $a['puntos'], 3)) ?></td>
                        <td class="num"><?= s(tec_money((int) $a['precio_cents'])) ?></td>
                        <td class="num"><?= (int) $a['precio_festivo_cents'] > 0 ? s(tec_money((int) $a['precio_festivo_cents'])) : '<span class="tec-muted">—</span>' ?></td>
                        <td class="num"><?= s(tec_money((int) $a['pago_tecnico_cents'])) ?></td>
                        <td class="num"><?= $uso ?></td>
                        <td><?= (int) $a['activo'] === 1 ? tec_badge('Activa', 'success') : tec_badge('Inactiva', 'neutral') ?></td>
                        <td class="num tec-aj-acc"><?= $ajEdit('m-aj-act', $datos, 'Editar ' . $a['codigo']) ?><?= $uso === 0 ? $ajDel('actividad_eliminar', (int) $a['id'], '¿Eliminar la actividad ' . $a['codigo'] . '?') : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="<?= s(tec_help('sm')) ?>">Los importes se guardan en cada línea de producción al registrarla: cambiar un precio no altera la producción ya registrada. Una actividad con producción no se borra: desactívala.</p>
        </div>
    </section>

    <!-- ── Mapeo de tipos ── -->
    <section data-aj-panel="mapeo" class="tec-aj-panel" hidden>
        <div class="tec-card">
            <div class="tec-card__title"><?= tec_icon('swap') ?> Mapeo de tipos de la operadora</div>
            <p class="tec-muted">Texto que trae la orden («Alta Solo Datos», «Averia»…) → actividad del baremo. Así la orden sabe qué producción genera al cerrarse.</p>
            <?php if ($ajPuede): ?>
                <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('mapeo_guardar')) ?>" class="tec-aj-inlineform">
                    <div><label class="<?= s(tec_label('sm')) ?>" for="aj-map-txt">Texto de la operadora</label><input id="aj-map-txt" name="texto_origen" required maxlength="160" class="<?= s(tec_field('text')) ?>" placeholder="Alta Solo Datos"></div>
                    <div><label class="<?= s(tec_label('sm')) ?>" for="aj-map-op">Operadora</label><select id="aj-map-op" name="operadora_id" class="<?= s(tec_field('select')) ?>"><option value="">Todas</option><?php foreach ($ajOps as $o): ?><option value="<?= (int) $o['id'] ?>"><?= s($o['nombre']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="<?= s(tec_label('sm')) ?>" for="aj-map-act">Actividad</label><select id="aj-map-act" name="actividad_id" required class="<?= s(tec_field('select')) ?>"><option value="">Elige…</option><?php foreach ($ajActs as $a): ?><option value="<?= (int) $a['id'] ?>"><?= s($a['codigo'] . ' · ' . $a['descripcion']) ?></option><?php endforeach; ?></select></div>
                    <button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('plus') ?> Añadir</button>
                </form>
            <?php endif; ?>
            <div class="tec-table-wrap tec-aj-mt"><table class="tec-table">
                <thead><tr><th>Texto de la operadora</th><th>Operadora</th><th>Actividad</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ajMapeos as $m): ?>
                    <tr><td><strong><?= s($m['texto_origen']) ?></strong></td><td><?= $m['op_nombre'] ? s($m['op_nombre']) : '<span class="tec-muted">Todas</span>' ?></td>
                        <td><span class="tec-aj-mono"><?= s($m['act_codigo'] ?? '¿?') ?></span> · <?= s($m['act_desc'] ?? 'actividad eliminada') ?></td>
                        <td class="num"><?= $ajDel('mapeo_eliminar', (int) $m['id'], '¿Quitar el mapeo «' . $m['texto_origen'] . '»?') ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$ajMapeos): ?><tr><td colspan="4" class="tec-empty">Sin mapeos. Añade los textos de tipo que usan Teleco y Obremo.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </section>

    <!-- ── Zonas ── -->
    <section data-aj-panel="zonas" class="tec-aj-panel" hidden>
        <div class="tec-card">
            <div class="tec-aj-head"><div><div class="tec-card__title"><?= tec_icon('map') ?> Zonas</div>
                <p class="tec-muted">Cada orden cae en una zona por su código postal (<code>43001</code> exacto o <code>432*</code> para todos los que empiezan por 432).</p></div>
                <?php if ($ajPuede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-aj-edit="<?= s(tec_json(['activo' => 1, 'color' => '#2563eb'])) ?>" data-aj-modal="m-aj-zona" data-aj-titulo="Nueva zona"><?= tec_icon('plus') ?> Nueva zona</button><?php endif; ?></div>
            <div class="tec-table-wrap"><table class="tec-table">
                <thead><tr><th>Zona</th><th>Códigos postales</th><th>Centro</th><th class="num">Técnicos</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ajZonas as $z): ?>
                    <tr>
                        <td><span class="tec-dot" style="background:<?= s($z['color'] ?: '#64748b') ?>"></span> <strong><?= s($z['nombre']) ?></strong></td>
                        <td class="tec-aj-mono tec-aj-clip" title="<?= s($z['codigos_postales']) ?>"><?= s(str_replace(',', ', ', (string) $z['codigos_postales'])) ?></td>
                        <td class="tec-aj-mono"><?= $z['centro_lat'] !== null ? s(round((float) $z['centro_lat'], 4) . ', ' . round((float) $z['centro_lng'], 4)) : '<span class="tec-muted">—</span>' ?></td>
                        <td class="num"><?= $ajZonaTec[(int) $z['id']] ?? 0 ?></td>
                        <td><?= (int) $z['activo'] === 1 ? tec_badge('Activa', 'success') : tec_badge('Inactiva', 'neutral') ?></td>
                        <td class="num tec-aj-acc"><?= $ajEdit('m-aj-zona', $z, 'Editar ' . $z['nombre']) ?><?= $ajDel('zona_eliminar', (int) $z['id'], '¿Eliminar la zona ' . $z['nombre'] . '? Sus técnicos y órdenes quedarán sin zona.') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$ajZonas): ?><tr><td colspan="6" class="tec-empty">Sin zonas.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </section>

    <!-- ── Parámetros ── -->
    <section data-aj-panel="parametros" class="tec-aj-panel" hidden>
        <form class="tec-card" data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('ajustes_guardar')) ?>">
            <input type="hidden" name="_parametros" value="1">
            <div class="tec-card__title">Parámetros generales</div>
            <?php $grupos = [];
            foreach (tec_aj_parametros() as $k => $p) {
                $grupos[$p[3]][$k] = $p;
            } ?>
            <div class="tec-aj-grupos">
                <?php foreach ($grupos as $g => $ps): ?>
                    <fieldset class="tec-aj-grupo"><legend><?= s($g) ?></legend>
                        <?php foreach ($ps as $k => [$lbl, $tipo, $help]): $v = (string) ($ajAjustes[$k] ?? ''); ?>
                            <?php if ($tipo === 'bool'): ?>
                                <label class="tec-aj-check"><input type="checkbox" name="<?= s($k) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?> class="<?= s(tec_field('choice')) ?>"<?= $ro ?>> <span><?= s($lbl) ?><?php if ($help): ?><span class="<?= s(tec_help('sm')) ?> tec-aj-block"><?= s($help) ?></span><?php endif; ?></span></label>
                            <?php else: ?>
                                <div><label class="<?= s(tec_label('sm')) ?>" for="aj-p-<?= s($k) ?>"><?= s($lbl) ?></label>
                                    <input id="aj-p-<?= s($k) ?>" name="<?= s($k) ?>" value="<?= s($v) ?>" class="<?= s(tec_field('text')) ?>" <?= $tipo === 'time' ? 'type="time"' : (str_starts_with($tipo, 'int') ? 'type="number" inputmode="numeric" min="' . s(explode(':', $tipo)[1]) . '" max="' . s(explode(':', $tipo)[2]) . '"' : 'type="text"') ?><?= $ro ?>>
                                    <?php if ($help): ?><p class="<?= s(tec_help('sm')) ?>"><?= s($help) ?></p><?php endif; ?></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <?php if ($ajPuede): ?><div class="tec-aj-foot"><button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('check') ?> Guardar parámetros</button></div><?php endif; ?>
        </form>
    </section>

    <!-- ── Integraciones ── -->
    <section data-aj-panel="integraciones" class="tec-aj-panel" hidden>
        <div class="tec-aj-2col">
            <div class="tec-card">
                <div class="tec-card__title"><?= tec_icon('download') ?> Webhook de órdenes</div>
                <p class="tec-muted">Dáselo a la operadora que pueda EMPUJAR sus órdenes (POST JSON). Cada llamada da de alta o actualiza órdenes y, si vienen cerradas, genera la producción.</p>
                <label class="<?= s(tec_label('sm')) ?>">URL</label>
                <div class="tec-aj-copy"><input readonly class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" value="<?= s($ajUrlWebhook) ?>" data-aj-abs><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-aj-copiar>Copiar</button></div>
                <p class="<?= s(tec_help('sm')) ?>">También admite el token en la cabecera <code>X-Huerta-Token</code> o la firma <code>X-Huerta-Signature: sha256=HMAC</code> con el secreto de la operadora.</p>
                <?php if ($ajPuede): ?>
                    <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('token_regenerar')) ?>" data-tec-confirm="¿Regenerar el token del webhook? La URL anterior dejará de funcionar." class="tec-aj-mt">
                        <input type="hidden" name="clave" value="webhook_token"><button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('refresh') ?> Regenerar token</button></form>
                <?php endif; ?>
                <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Ejemplo de cuerpo</label>
                <pre class="tec-aj-pre"><?= s((string) json_encode(['operadora' => 'OBREMO', 'ordenes' => [[
                    'id' => 'PP80062623231', 'comercializadora' => 'PEPEPHONE', 'tipo' => 'Alta Solo Datos', 'estado' => 'Realizado', 'fecha' => tec_today(),
                    'franja' => '09:00 (09:00 - 12:00)', 'cliente' => 'Nombre Apellidos', 'direccion' => 'Rambla Nova, 12', 'cp' => '43001', 'poblacion' => 'Tarragona',
                    'telefono' => '600000000', 'tecnico' => 'T01']]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
                <label class="<?= s(tec_label('sm')) ?>">Prueba desde el servidor</label>
                <pre class="tec-aj-pre" data-aj-curl="<?= s($ajUrlWebhook) ?>">curl -X POST -H "Content-Type: application/json" -d @orden.json "<span data-aj-abs-txt><?= s($ajUrlWebhook) ?></span>"</pre>
            </div>
            <div class="tec-card">
                <div class="tec-card__title"><?= tec_icon('clock') ?> Sincronización programada (cron)</div>
                <p class="tec-muted">Descarga las órdenes de las operadoras con conector API respetando «cada cuántos minutos» de cada una. Prográmalo en el servidor.</p>
                <label class="<?= s(tec_label('sm')) ?>">URL</label>
                <div class="tec-aj-copy"><input readonly class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" value="<?= s($ajUrlCron) ?>" data-aj-abs><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-aj-copiar>Copiar</button></div>
                <?php if ($ajPuede): ?>
                    <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('token_regenerar')) ?>" data-tec-confirm="¿Regenerar el token del cron? Tendrás que actualizar el crontab del servidor." class="tec-aj-mt">
                        <input type="hidden" name="clave" value="cron_token"><button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('refresh') ?> Regenerar token</button></form>
                <?php endif; ?>
                <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Crontab (cada 5 min de 7:00 a 21:59)</label>
                <pre class="tec-aj-pre">*/5 7-21 * * * curl -fsS "<span data-aj-abs-txt><?= s($ajUrlCron) ?></span>" &gt;/dev/null</pre>
                <p class="<?= s(tec_help('sm')) ?>">Respuesta JSON con las órdenes nuevas, actualizadas y cerradas por operadora. Las ejecuciones quedan en el registro de sincronización.</p>
                <div class="tec-card__title tec-aj-mt"><?= tec_icon('alert') ?> Plan B sin API</div>
                <p class="tec-muted">Mientras Teleco y Obremo no den API, pon su conector en «Excel / CSV» y vuelca el fichero que envían por correo desde Órdenes fibra → Importar.</p>
            </div>
        </div>
    </section>

    <!-- ── Demostración ── -->
    <section data-aj-panel="demo" class="tec-aj-panel" hidden>
        <div class="tec-card">
            <div class="tec-aj-head"><div><div class="tec-card__title"><?= tec_icon('box') ?> Datos de demostración</div>
                <p class="tec-muted">Llena todas las pantallas (Fibra, Reformas, Administración, Almacén y vehículos, Contabilidad, Cobros y Rentabilidad) con una operación realista de Grupo Huerta en Tarragona: los tres últimos meses, hoy y los próximos días. Cada fila queda registrada y «Borrar» la elimina sin dejar rastro.</p></div>
                <div class="tec-aj-headacts"><?= $ajDemo['cargada'] !== '' ? tec_badge('Cargada el ' . tec_fecha_humana(substr($ajDemo['cargada'], 0, 10)) . ' ' . substr($ajDemo['cargada'], 11, 5), 'success') : tec_badge('Sin datos de demostración', 'neutral') ?></div></div>
            <div class="tec-kpis">
                <div class="tec-kpi"><div class="tec-kpi__label">Filas de demostración</div><div class="tec-kpi__value"><?= s(number_format($ajDemo['total'], 0, ',', '.')) ?></div><div class="tec-kpi__sub"><?= count($ajDemo['por_tabla']) ?> tablas</div></div>
                <div class="tec-kpi"><div class="tec-kpi__label">Órdenes</div><div class="tec-kpi__value"><?= s(number_format($ajDemo['por_tabla']['tec_ordenes'] ?? 0, 0, ',', '.')) ?></div><div class="tec-kpi__sub">fibra y reformas</div></div>
                <div class="tec-kpi"><div class="tec-kpi__label">Técnicos</div><div class="tec-kpi__value"><?= (int) ($ajDemo['por_tabla']['tec_tecnicos'] ?? 0) ?></div><div class="tec-kpi__sub">sin usuario del CRM</div></div>
                <div class="tec-kpi"><div class="tec-kpi__label">Obras</div><div class="tec-kpi__value"><?= (int) ($ajDemo['por_tabla']['hue_obras'] ?? 0) ?></div><div class="tec-kpi__sub">con presupuestos y cobros</div></div>
            </div>
            <?php if ($ajDemo['reales'] !== []): ?>
                <p class="tec-aj-mt"><?= tec_badge('Aviso', 'warning') ?> <span class="tec-muted">El módulo tiene datos reales (<?php $ajR = []; foreach ($ajDemo['reales'] as $l => $n) { $ajR[] = number_format($n, 0, ',', '.') . ' ' . $l; } echo s(implode(', ', $ajR)); ?>). La demostración se mezclaría con ellos en las pantallas; al borrarla, los datos reales no se tocan.</span></p>
            <?php endif; ?>
            <?php if ($ajPuede): ?>
                <div class="tec-aj-probar tec-aj-mt">
                    <?php if ($ajDemo['total'] === 0 && $ajDemo['cargada'] === ''): ?>
                        <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('demo_cargar')) ?>" data-tec-confirm-tone="info" data-tec-confirm="¿Cargar los datos de demostración? Se crearán técnicos, órdenes, obras, nóminas y movimientos de ejemplo (tarda unos segundos)." class="tec-aj-inline">
                            <button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('download') ?> Cargar datos de demostración</button></form>
                    <?php else: ?>
                        <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('demo_borrar')) ?>" data-tec-confirm="¿Borrar todos los datos de demostración? Se eliminan exactamente las filas cargadas (y lo que cuelgue de ellas); los datos reales no se tocan." class="tec-aj-inline">
                            <button type="submit" class="<?= s(tec_btn('danger')) ?>"><?= tec_icon('trash') ?> Borrar datos de demostración</button></form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($ajDemo['por_tabla'] !== []): ?>
            <div class="tec-card">
                <div class="tec-card__title">Filas de demostración por tabla</div>
                <div class="tec-table-wrap"><table class="tec-table">
                    <thead><tr><th>Contenido</th><th>Tabla</th><th class="tec-aj-num">Filas</th></tr></thead>
                    <tbody>
                    <?php foreach ($ajDemo['por_tabla'] as $t => $n): ?>
                        <tr><td><?= s($ajDemoEtq[$t] ?? $t) ?></td><td class="tec-aj-mono"><?= s($t) ?></td><td class="tec-aj-num"><?= s(number_format($n, 0, ',', '.')) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <p class="<?= s(tec_help('sm')) ?>">«Baremo (precios)» y «Numeración» son valores modificados, no filas nuevas: al borrar vuelven a su valor anterior si nadie los ha cambiado durante la demostración.</p>
            </div>
        <?php endif; ?>
    </section>

    <!-- Modal operadora -->
    <div class="tec-modal" id="m-aj-op" hidden role="dialog" aria-modal="true" aria-labelledby="m-aj-op-t">
        <div class="tec-modal__dialog tec-modal__dialog--wide">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('operadora_guardar')) ?>" data-aj-form>
                <div class="tec-modal__head"><strong id="m-aj-op-t" data-aj-titulo-dest>Operadora</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label('sm')) ?>">Nombre</label><input name="nombre" required maxlength="120" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Código</label><input name="codigo" maxlength="40" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="OBREMO"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Línea</label><select name="linea" class="<?= s(tec_field('select')) ?>"><?php foreach (tec_lineas() as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?></select></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Color</label><input name="color" type="color" class="<?= s(tec_field('text')) ?> tec-aj-color"></div>
                        <div class="tec-aj-span2"><label class="<?= s(tec_label('sm')) ?>">URL del portal de la operadora</label><input name="portal_url" type="url" maxlength="255" class="<?= s(tec_field('text')) ?>" placeholder="https://planificacion.operadora.es"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Conector</label><select name="conector" class="<?= s(tec_field('select')) ?>" data-aj-conector><?php foreach (tec_conectores() as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?></select></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Sincronizar cada (min)</label><input name="sync_cada_min" type="number" min="1" max="1440" class="<?= s(tec_field('number')) ?>"></div>
                    </div>
                    <fieldset class="tec-aj-grupo tec-aj-mt" data-aj-api>
                        <legend>API REST</legend>
                        <div class="tec-form-grid">
                            <div class="tec-aj-span2"><label class="<?= s(tec_label('sm')) ?>">URL base</label><input name="api_base_url" maxlength="255" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="https://api.operadora.es/v1"></div>
                            <div class="tec-aj-span2"><label class="<?= s(tec_label('sm')) ?>">Endpoint de órdenes</label><input name="api_endpoint_ordenes" maxlength="255" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="/tecnicos/{usuario}/ordenes?fecha={fecha}"></div>
                            <div class="tec-aj-span2"><label class="<?= s(tec_label('sm')) ?>">Endpoint de cerradas (opcional)</label><input name="api_endpoint_cerradas" maxlength="255" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="/ordenes/cerradas?desde={fecha}"></div>
                            <div><label class="<?= s(tec_label('sm')) ?>">Autenticación</label><select name="api_auth" class="<?= s(tec_field('select')) ?>"><?php foreach (tec_aj_auth_tipos() as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?></select></div>
                            <div><label class="<?= s(tec_label('sm')) ?>">Usuario</label><input name="api_usuario" maxlength="160" autocomplete="off" class="<?= s(tec_field('text')) ?>"></div>
                            <div><label class="<?= s(tec_label('sm')) ?>">Secreto (token / contraseña / API key)</label><input name="api_secreto" type="password" autocomplete="new-password" class="<?= s(tec_field('text')) ?>" placeholder="Vacío = conservar el guardado"><p class="<?= s(tec_help('sm')) ?>" data-aj-secreto-info></p></div>
                            <div><label class="<?= s(tec_label('sm')) ?>">Secreto del webhook (HMAC)</label><input name="webhook_secret" maxlength="128" autocomplete="off" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
                        </div>
                        <?= $chk('api_por_tecnico', 'Una llamada por técnico con SU usuario', 'usa las credenciales de cada técnico (Técnicos → credenciales)') ?>
                        <?= $chk('api_secreto_borrar', 'Borrar el secreto guardado') ?>
                        <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Mapeo JSON de la respuesta <span class="tec-muted">(placeholders: {fecha} {fecha_dmy} {usuario} {id_externo})</span></label>
                        <textarea name="api_mapeo_json" rows="8" class="<?= s(tec_field('textarea', 'md', 'block', 'mono')) ?>" spellcheck="false" placeholder="<?= s($ajMapeoEj) ?>"></textarea>
                        <div class="tec-aj-probar">
                            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-aj-ejemplo><?= tec_icon('edit') ?> Pegar ejemplo de mapeo</button>
                            <input type="date" name="fecha_prueba" value="<?= s(tec_today()) ?>" class="<?= s(tec_field('text', 'sm', 'inline')) ?>" aria-label="Fecha de prueba">
                            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-aj-probar="<?= s($ajAu('operadora_probar')) ?>"><?= tec_icon('refresh') ?> Probar conexión</button>
                        </div>
                        <pre class="tec-aj-pre" data-aj-probar-out hidden></pre>
                        <template data-aj-ejemplo-json><?= s($ajMapeoEj) ?></template>
                    </fieldset>
                    <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Notas</label>
                    <textarea name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"></textarea>
                    <?= $chk('activo', 'Activa') ?>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>

    <!-- Modal comercializadora -->
    <div class="tec-modal" id="m-aj-com" hidden role="dialog" aria-modal="true" aria-labelledby="m-aj-com-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('comercializadora_guardar')) ?>" data-aj-form>
                <div class="tec-modal__head"><strong id="m-aj-com-t" data-aj-titulo-dest>Comercializadora</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label('sm')) ?>">Nombre</label><input name="nombre" required maxlength="120" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Código</label><input name="codigo" maxlength="40" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="PEPEPHONE"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Grupo</label><input name="grupo" maxlength="80" class="<?= s(tec_field('text')) ?>" placeholder="MasOrange"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Prefijos del ID</label><input name="prefijos" maxlength="255" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="PP, ATC-"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Color</label><input name="color" type="color" class="<?= s(tec_field('text')) ?> tec-aj-color"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Color del texto</label><input name="color_texto" type="color" class="<?= s(tec_field('text')) ?> tec-aj-color"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Orden</label><input name="orden" type="number" class="<?= s(tec_field('number')) ?>"></div>
                    </div>
                    <?= $chk('activo', 'Activa') ?>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>

    <!-- Modal actividad -->
    <div class="tec-modal" id="m-aj-act" hidden role="dialog" aria-modal="true" aria-labelledby="m-aj-act-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('actividad_guardar')) ?>" data-aj-form>
                <div class="tec-modal__head"><strong id="m-aj-act-t" data-aj-titulo-dest>Actividad</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label('sm')) ?>">Código</label><input name="codigo" required maxlength="40" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="MOI01"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Línea</label><select name="linea" class="<?= s(tec_field('select')) ?>"><option value="fibra">Fibra</option><option value="reformas">Reformas / averías</option></select></div>
                        <div class="tec-aj-span2"><label class="<?= s(tec_label('sm')) ?>">Descripción</label><input name="descripcion" required maxlength="255" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Grupo</label><input name="grupo" maxlength="40" list="aj-grupos" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Columna de la hoja física</label><input name="columna_hoja" maxlength="40" class="<?= s(tec_field('text')) ?>" placeholder="ALTA 80"><p class="<?= s(tec_help('sm')) ?>">Vacío = sale en «Otros» de la app.</p></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Operadora</label><select name="operadora_id" class="<?= s(tec_field('select')) ?>"><option value="">Todas</option><?php foreach ($ajOps as $o): ?><option value="<?= (int) $o['id'] ?>"><?= s($o['nombre']) ?></option><?php endforeach; ?></select></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Unidad</label><input name="unidad" maxlength="20" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Puntos</label><input name="puntos" inputmode="decimal" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Precio operadora (€)</label><input name="precio" inputmode="decimal" class="<?= s(tec_field('text')) ?>" placeholder="45,00"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Precio festivo (€)</label><input name="precio_festivo" inputmode="decimal" class="<?= s(tec_field('text')) ?>" placeholder="0 = igual"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Pago al técnico (€)</label><input name="pago_tecnico" inputmode="decimal" class="<?= s(tec_field('text')) ?>"></div>
                        <div><label class="<?= s(tec_label('sm')) ?>">Orden</label><input name="orden" type="number" class="<?= s(tec_field('number')) ?>"></div>
                    </div>
                    <datalist id="aj-grupos"><?php foreach (array_unique(array_column($ajActs, 'grupo')) as $g): ?><option value="<?= s($g) ?>"></option><?php endforeach; ?></datalist>
                    <?= $chk('activo', 'Activa') ?>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>

    <!-- Modal zona -->
    <div class="tec-modal" id="m-aj-zona" hidden role="dialog" aria-modal="true" aria-labelledby="m-aj-zona-t">
        <div class="tec-modal__dialog tec-modal__dialog--wide">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($ajAu('zona_guardar')) ?>" data-aj-form>
                <div class="tec-modal__head"><strong id="m-aj-zona-t" data-aj-titulo-dest>Zona</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body tec-aj-zona">
                    <div>
                        <input type="hidden" name="id">
                        <label class="<?= s(tec_label('sm')) ?>">Nombre</label><input name="nombre" required maxlength="120" class="<?= s(tec_field('text')) ?>">
                        <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Color</label><input name="color" type="color" class="<?= s(tec_field('text')) ?> tec-aj-color">
                        <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Códigos postales</label>
                        <textarea name="codigos_postales" rows="4" class="<?= s(tec_field('textarea', 'md', 'block', 'mono')) ?>" placeholder="43001, 43002, 432*"></textarea>
                        <div class="tec-aj-2col tec-aj-mt">
                            <div><label class="<?= s(tec_label('sm')) ?>">Centro · latitud</label><input name="centro_lat" inputmode="decimal" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" data-aj-lat></div>
                            <div><label class="<?= s(tec_label('sm')) ?>">Centro · longitud</label><input name="centro_lng" inputmode="decimal" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" data-aj-lng></div>
                        </div>
                        <label class="<?= s(tec_label('sm')) ?> tec-aj-mt">Notas</label><textarea name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"></textarea>
                        <?= $chk('activo', 'Activa') ?>
                    </div>
                    <div><div class="tec-aj-map" data-aj-map data-lat="<?= s($ajAjustes['mapa_lat']) ?>" data-lng="<?= s($ajAjustes['mapa_lng']) ?>" data-zoom="<?= s($ajAjustes['mapa_zoom']) ?>"></div>
                        <p class="<?= s(tec_help('sm')) ?>">Haz clic en el mapa para fijar el centro de la zona.</p></div>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>
</div>

<style>
[data-module-root="huerta_erp"] .tec-aj{display:flex;flex-direction:column;gap:14px}
[data-module-root="huerta_erp"] .tec-aj-tabs{display:flex;flex-wrap:wrap;gap:4px;padding:4px;border-radius:12px;align-self:flex-start;max-width:100%}
[data-module-root="huerta_erp"] .tec-aj-tab{min-height:38px;padding:0 14px;border-radius:9px;font-size:13px;font-weight:700}
[data-module-root="huerta_erp"] .tec-aj-tab[aria-selected="true"]{background:var(--color-surface,#fff);box-shadow:0 1px 3px rgba(0,0,0,.12)}
[data-module-root="huerta_erp"] .tec-aj-panel{display:flex;flex-direction:column;gap:14px}
[data-module-root="huerta_erp"] .tec-aj-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:10px}
[data-module-root="huerta_erp"] .tec-aj-head p{margin:0;max-width:760px}
[data-module-root="huerta_erp"] .tec-aj-headacts{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-aj-seg{display:inline-flex;gap:2px;padding:3px;border-radius:9px}
[data-module-root="huerta_erp"] .tec-aj-segbtn{min-height:30px;padding:0 12px;border-radius:7px;font-size:12px;font-weight:700}
[data-module-root="huerta_erp"] .tec-aj-segbtn[aria-pressed="true"]{background:var(--color-surface,#fff);box-shadow:0 1px 3px rgba(0,0,0,.12)}
[data-module-root="huerta_erp"] .tec-aj-mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px}
[data-module-root="huerta_erp"] .tec-aj-clip{max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-aj-acc{white-space:nowrap}
[data-module-root="huerta_erp"] .tec-aj table.tec-table td{vertical-align:middle}
[data-module-root="huerta_erp"] .tec-aj-inline{display:inline}
[data-module-root="huerta_erp"] .tec-aj-link{text-decoration:underline;font-size:12px}
[data-module-root="huerta_erp"] .tec-aj-mt{margin-top:12px}
[data-module-root="huerta_erp"] .tec-aj-block{display:block}
[data-module-root="huerta_erp"] .tec-aj-check{display:flex;align-items:flex-start;gap:8px;font-size:13px;margin-top:10px}
[data-module-root="huerta_erp"] .tec-aj-check input{margin-top:2px}
[data-module-root="huerta_erp"] .tec-aj-inlineform{display:grid;grid-template-columns:2fr 1fr 2fr auto;gap:10px;align-items:end}
[data-module-root="huerta_erp"] .tec-aj-grupos{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(300px,1fr))}
[data-module-root="huerta_erp"] .tec-aj-grupo{border:1px solid rgba(100,116,139,.2);border-radius:12px;padding:10px 14px 14px;display:flex;flex-direction:column;gap:10px;min-width:0}
[data-module-root="huerta_erp"] .tec-aj-grupo legend{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;opacity:.7;padding:0 6px}
[data-module-root="huerta_erp"] .tec-aj-foot{display:flex;justify-content:flex-end;margin-top:14px}
[data-module-root="huerta_erp"] .tec-aj-2col{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}
[data-module-root="huerta_erp"] .tec-aj-copy{display:flex;gap:8px}
[data-module-root="huerta_erp"] .tec-aj-copy input{flex:1;min-width:0;font-size:12px}
[data-module-root="huerta_erp"] .tec-aj-pre{background:#0f172a;color:#e2e8f0;border-radius:10px;padding:10px 12px;font-size:12px;line-height:1.45;overflow:auto;max-height:320px;white-space:pre;margin:4px 0 8px}
[data-module-root="huerta_erp"] .tec-aj-span2{grid-column:span 2}
[data-module-root="huerta_erp"] .tec-aj-color{padding:2px 4px;height:40px}
[data-module-root="huerta_erp"] .tec-aj-probar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:8px}
[data-module-root="huerta_erp"] .tec-aj-zona{display:grid;gap:16px;grid-template-columns:minmax(260px,1fr) minmax(300px,1.4fr)}
[data-module-root="huerta_erp"] .tec-aj-num{text-align:right;font-variant-numeric:tabular-nums}
[data-module-root="huerta_erp"] .tec-aj-map{height:380px;border-radius:12px;border:1px solid rgba(100,116,139,.25);background:rgba(100,116,139,.08)}
@media (max-width:760px){
  [data-module-root="huerta_erp"] .tec-aj-inlineform,[data-module-root="huerta_erp"] .tec-aj-zona{grid-template-columns:1fr}
  [data-module-root="huerta_erp"] .tec-aj-span2{grid-column:auto}
  [data-module-root="huerta_erp"] .tec-aj-map{height:260px}
}
</style>
<script data-fragment-script="huerta-tec_ajustes">
(function () {
    var root = document.querySelector('[data-aj-root]');
    if (!root || root.dataset.init === '1') { return; }
    root.dataset.init = '1';
    function $$(s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); }
    var KEY = 'tecAjTab';
    function tab(k) {
        $$('[data-aj-tab]').forEach(function (b) { b.setAttribute('aria-selected', b.dataset.ajTab === k ? 'true' : 'false'); });
        $$('[data-aj-panel]').forEach(function (p) { p.hidden = p.dataset.ajPanel !== k; });
        try { sessionStorage.setItem(KEY, k); } catch (e) {}
    }
    var ini = (location.search.match(/[?&]tab=([a-z]+)/) || [])[1];
    try { ini = ini || sessionStorage.getItem(KEY); } catch (e) {}
    tab(root.querySelector('[data-aj-panel="' + ini + '"]') ? ini : 'operadoras');
    function linea(k) {
        $$('[data-aj-linea]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.ajLinea === k ? 'true' : 'false'); });
        $$('[data-aj-linea-fila]').forEach(function (tr) { tr.hidden = k !== '' && tr.dataset.ajLineaFila !== k; });
    }
    linea('fibra');

    // URLs públicas absolutas (el core puede devolverlas relativas)
    $$('[data-aj-abs]').forEach(function (i) { try { i.value = new URL(i.value, location.href).href; } catch (e) {} });
    $$('[data-aj-abs-txt]').forEach(function (n) { try { n.textContent = new URL(n.textContent, location.href).href; } catch (e) {} });

    function rellenar(form, d) {
        form.reset();
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || el.type === 'button' || el.type === 'submit') { return; }
            if (el.name === 'fecha_prueba') { return; }
            var v = Object.prototype.hasOwnProperty.call(d, el.name) ? d[el.name] : '';
            if (el.type === 'checkbox') { el.checked = String(v) === '1'; }
            else if (el.type === 'color') { el.value = /^#[0-9a-f]{6}$/i.test(String(v || '')) ? v : '#64748b'; }
            else { el.value = v === null || v === undefined ? '' : String(v); }
        });
        var info = form.querySelector('[data-aj-secreto-info]');
        if (info) { info.textContent = d.secreto_guardado ? 'Hay un secreto guardado (cifrado). Déjalo vacío para conservarlo.' : 'Sin secreto guardado.'; }
        var out = form.querySelector('[data-aj-probar-out]'); if (out) { out.hidden = true; out.textContent = ''; }
        conector(form);
    }
    function conector(form) {
        var s = form.querySelector('[data-aj-conector]'), f = form.querySelector('[data-aj-api]');
        if (s && f) { f.hidden = s.value !== 'api_rest'; }
    }
    root.addEventListener('change', function (e) { if (e.target.matches('[data-aj-conector]')) { conector(e.target.form); } });

    root.addEventListener('click', function (e) {
        var t = e.target.closest('[data-aj-tab]'); if (t) { tab(t.dataset.ajTab); return; }
        var l = e.target.closest('[data-aj-linea]'); if (l) { linea(l.dataset.ajLinea); return; }
        var ed = e.target.closest('[data-aj-edit]');
        if (ed) {
            var m = document.getElementById(ed.dataset.ajModal); if (!m) { return; }
            var d = {}; try { d = JSON.parse(ed.dataset.ajEdit || '{}'); } catch (x) {}
            var f = m.querySelector('form'); rellenar(f, d);
            var tt = m.querySelector('[data-aj-titulo-dest]'); if (tt) { tt.textContent = ed.dataset.ajTitulo || ''; }
            window.tecModal.open(ed.dataset.ajModal);
            if (ed.dataset.ajModal === 'm-aj-zona') { mapaZona(m, d); }
            return;
        }
        var cp = e.target.closest('[data-aj-copiar]');
        if (cp) { var inp = cp.parentNode.querySelector('input'); inp.select(); (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(inp.value) : Promise.reject()).then(function () { window.tecToast('Copiado.', 'success'); }).catch(function () { try { document.execCommand('copy'); window.tecToast('Copiado.', 'success'); } catch (x) {} }); return; }
        var ej = e.target.closest('[data-aj-ejemplo]');
        if (ej) { var fm = ej.closest('form'); var ta = fm.querySelector('[name=api_mapeo_json]'); var tpl = fm.querySelector('[data-aj-ejemplo-json]'); if (ta && tpl) { var tmp = document.createElement('textarea'); tmp.innerHTML = tpl.innerHTML; ta.value = tmp.value; } return; }
        var pr = e.target.closest('[data-aj-probar]');
        if (pr) {
            var form = pr.closest('form'), out = form.querySelector('[data-aj-probar-out]');
            pr.disabled = true; out.hidden = false; out.textContent = 'Probando…';
            window.tecPost(pr.dataset.ajProbar, new FormData(form)).then(function (r) {
                pr.disabled = false;
                var txt = (r && r.ok ? '✓ ' : '✗ ') + ((r && (r.message || r.error)) || 'Sin respuesta.');
                if (r && r.status) { txt += '\nHTTP ' + r.status; }
                if (r && r.muestra && r.muestra.length) { txt += '\n\nMuestra (primeras órdenes normalizadas):\n' + JSON.stringify(r.muestra, null, 2); }
                out.textContent = txt;
            }).catch(function () { pr.disabled = false; out.textContent = '✗ Error de red.'; });
        }
    });

    // Mini-mapa de la zona: clic = centro.
    function mapaZona(m, d) {
        var nodo = m.querySelector('[data-aj-map]'), iLat = m.querySelector('[data-aj-lat]'), iLng = m.querySelector('[data-aj-lng]');
        if (!window.CRMAssetLoader) { nodo.textContent = 'Mapa no disponible: escribe las coordenadas.'; return; }
        window.CRMAssetLoader.load('geo').then(function () {
            var L = window.L; if (!L) { return; }
            var lat = parseFloat(String(d.centro_lat || nodo.dataset.lat).replace(',', '.')), lng = parseFloat(String(d.centro_lng || nodo.dataset.lng).replace(',', '.'));
            if (!nodo._ajMap) {
                nodo._ajMap = L.map(nodo).setView([lat, lng], parseInt(nodo.dataset.zoom || '11', 10));
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(nodo._ajMap);
                nodo._ajMap.on('click', function (ev) {
                    iLat.value = ev.latlng.lat.toFixed(6); iLng.value = ev.latlng.lng.toFixed(6);
                    marcar(ev.latlng.lat, ev.latlng.lng);
                });
                var mover = function () { var a = parseFloat(iLat.value.replace(',', '.')), b = parseFloat(iLng.value.replace(',', '.')); if (!isNaN(a) && !isNaN(b)) { marcar(a, b); nodo._ajMap.panTo([a, b]); } };
                iLat.addEventListener('change', mover); iLng.addEventListener('change', mover);
            }
            function marcar(a, b) { if (nodo._ajMk) { nodo._ajMk.setLatLng([a, b]); } else { nodo._ajMk = L.marker([a, b]).addTo(nodo._ajMap); } }
            if (nodo._ajMk) { nodo._ajMap.removeLayer(nodo._ajMk); nodo._ajMk = null; }
            if (d.centro_lat) { marcar(lat, lng); }
            nodo._ajMap.setView([lat, lng], d.centro_lat ? 12 : parseInt(nodo.dataset.zoom || '11', 10));
            setTimeout(function () { nodo._ajMap.invalidateSize(); }, 120);
        }).catch(function () { nodo.textContent = 'No se pudo cargar el mapa: escribe las coordenadas.'; });
    }
})();
</script>
<?php
tec_shell_close();
