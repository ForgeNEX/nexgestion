<?php
/**
 * tec_equipos · Trazabilidad de equipos: localizar cualquier equipo por nº de serie / MAC (o cámara),
 * ver dónde está ahora y su historial, moverlo por la máquina de estados y listar/exportar el parque.
 * Lógica en includes/tec_almacen.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_almacen.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$VIEW = 'tec_equipos';
$puede = tec_puede('tec_equipos.gestionar');
$estados = tec_equipo_estados();
$tipos = tec_movimiento_tipos();
$trans = tec_equipo_transiciones();
$tecnicos = tec_tecnicos($pdo, false);
$tecActivos = tec_tecnicos($pdo);
$almacenes = tec_almacenes($pdo, false);
$articulos = tec_articulos($pdo, '', false);
$principalId = tec_almacen_principal_id($pdo);

$serie = trim((string) ($_GET['serie'] ?? ''));
$ficha = $serie !== '' ? tec_equipo_localizar($pdo, $serie) : null;
$f = array_intersect_key($_GET, array_flip(['estado', 'articulo_id', 'tecnico_id', 'almacen_id', 'q']));
if ($serie !== '' && !$ficha && !isset($f['q'])) {
    $f['q'] = $serie;
}
$lista = tec_equipos_buscar($pdo, $f, 301);
$hayMas = count($lista) > 300;
$lista = array_slice($lista, 0, 300);
$kp = tec_equipos_kpis($pdo);

$tn = static fn($id) => $id && isset($tecnicos[(int) $id]) ? tec_tecnico_nombre($tecnicos[(int) $id]) : '';
$opt = static function (array $items, $sel, string $vacio = ''): string {
    $h = $vacio !== '' ? '<option value="">' . s($vacio) . '</option>' : '';
    foreach ($items as $v => $l) {
        $h .= '<option value="' . s($v) . '"' . ((string) $sel === (string) $v ? ' selected' : '') . '>' . s($l) . '</option>';
    }
    return $h;
};
$tecOpts = [];
foreach ($tecActivos as $id => $t) {
    $tecOpts[$id] = tec_tecnico_nombre($t);
}
$almOpts = [];
$almBaseOpts = [];
foreach ($almacenes as $id => $a) {
    if ((int) $a['activo'] !== 1) {
        continue;
    }
    $almOpts[$id] = (string) $a['nombre'];
    if ((string) $a['tipo'] !== 'furgoneta') {
        $almBaseOpts[$id] = (string) $a['nombre'];
    }
}
$artSerie = [];
foreach ($articulos as $id => $a) {
    if ((int) $a['serializado'] === 1) {
        $artSerie[$id] = $a['codigo'] . ' · ' . $a['nombre'];
    }
}
$tonoColor = ['success' => '#16a34a', 'info' => '#2563eb', 'warning' => '#d97706', 'danger' => '#dc2626', 'special' => '#7c3aed', 'neutral' => '#475569'];
$iconoEstado = ['en_almacen' => 'box', 'en_furgoneta' => 'truck', 'transito' => 'swap', 'instalado' => 'pin', 'averiado' => 'alert', 'devuelto_operadora' => 'upload', 'baja' => 'x'];

$exportUrl = tec_action_url($VIEW, 'equipos_export', $f);
$acciones = '<a href="' . s($exportUrl) . '" target="_blank" rel="noopener" hx-boost="false" class="' . s(tec_btn('secondary', 'sm')) . '">' . tec_icon('download', 'tec-ico h-4 w-4') . 'Exportar Excel</a>'
    . '<a ' . tec_nav_attrs(tec_url('tec_almacen')) . ' class="' . s(tec_btn('secondary', 'sm')) . '">' . tec_icon('box', 'tec-ico h-4 w-4') . 'Almacén</a>';
if ($puede) {
    $acciones .= '<button type="button" data-tec-open="m-eq-alta" class="' . s(tec_btn('primary', 'sm')) . '">' . tec_icon('plus', 'tec-ico h-4 w-4') . 'Alta de equipo</button>';
}

tec_shell_open($VIEW, 'Trazabilidad de equipos', 'Dónde está cada equipo ahora mismo: almacén, furgoneta, traspaso o instalado en cliente, con todo su historial.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .tec-eq-search{display:flex;gap:8px;align-items:stretch;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-eq-search__input{flex:1 1 320px;min-width:0}
[data-module-root="huerta_erp"] .tec-eq-search__input input{height:52px;font-size:18px;letter-spacing:.02em}
[data-module-root="huerta_erp"] .tec-eq-loc{display:flex;gap:16px;align-items:center;border-radius:14px;padding:16px 18px;border:1px solid color-mix(in srgb,var(--tec-eq-c) 35%,transparent);background:color-mix(in srgb,var(--tec-eq-c) 8%,transparent)}
[data-module-root="huerta_erp"] .tec-eq-loc__ico{width:56px;height:56px;border-radius:16px;display:flex;align-items:center;justify-content:center;background:var(--tec-eq-c);color:#fff;flex:none}
[data-module-root="huerta_erp"] .tec-eq-loc__ico svg{width:30px;height:30px}
[data-module-root="huerta_erp"] .tec-eq-loc__txt{font-size:20px;font-weight:800;line-height:1.25;color:var(--tec-eq-c)}
[data-module-root="huerta_erp"] .tec-eq-loc__det{font-size:13px;opacity:.8;margin-top:2px}
[data-module-root="huerta_erp"] .tec-eq-meta{display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));margin-top:14px;font-size:13px}
[data-module-root="huerta_erp"] .tec-eq-meta dt{font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.6}
[data-module-root="huerta_erp"] .tec-eq-meta dd{margin:0;font-weight:600}
[data-module-root="huerta_erp"] .tec-eq-serie{font-family:ui-monospace,SFMono-Regular,Menlo,monospace}
[data-module-root="huerta_erp"] .tec-eq-tl{list-style:none;margin:0;padding:0 0 0 22px;position:relative}
[data-module-root="huerta_erp"] .tec-eq-tl:before{content:"";position:absolute;left:7px;top:6px;bottom:6px;width:2px;background:rgba(100,116,139,.25)}
[data-module-root="huerta_erp"] .tec-eq-tl li{position:relative;padding:0 0 14px}
[data-module-root="huerta_erp"] .tec-eq-tl li:before{content:"";position:absolute;left:-20px;top:4px;width:12px;height:12px;border-radius:999px;background:var(--tec-eq-c,#64748b);box-shadow:0 0 0 3px var(--color-surface,#fff)}
[data-module-root="huerta_erp"] .tec-eq-tl__head{display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:13px}
[data-module-root="huerta_erp"] .tec-eq-tl__body{font-size:13px;margin-top:2px}
[data-module-root="huerta_erp"] .tec-eq-kpi{display:block;text-decoration:none;color:inherit;border-left:4px solid var(--tec-eq-c)}
[data-module-root="huerta_erp"] .tec-eq-kpi[aria-current]{box-shadow:0 0 0 2px var(--tec-eq-c)}
[data-module-root="huerta_erp"] .tec-eq-grid{display:grid;gap:16px;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr)}
[data-module-root="huerta_erp"] .tec-eq-video{width:100%;max-height:60vh;border-radius:12px;background:#000}
@media (max-width:900px){[data-module-root="huerta_erp"] .tec-eq-grid{grid-template-columns:1fr}}
@media (max-width:640px){[data-module-root="huerta_erp"] .tec-eq-loc__txt{font-size:17px}}
</style>

<form class="tec-card" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" action="router.php" method="get" id="tec-eq-buscar">
    <input type="hidden" name="view" value="<?= s($VIEW) ?>">
    <label class="<?= s(tec_label()) ?>" for="eq-serie">Localizar un equipo</label>
    <div class="tec-eq-search">
        <div class="tec-eq-search__input"><input id="eq-serie" name="serie" type="search" value="<?= s($serie) ?>" autocomplete="off" autofocus placeholder="Nº de serie o MAC (escanea o escribe)…" class="<?= s(tec_field('search', 'md', 'block', 'mono')) ?>"></div>
        <button type="submit" class="<?= s(tec_btn('primary')) ?>" style="height:52px"><?= tec_icon('search') ?>Buscar</button>
        <button type="button" class="<?= s(tec_btn('secondary')) ?>" style="height:52px" data-eq-camara hidden><?= tec_icon('camera') ?>Cámara</button>
    </div>
    <p class="<?= s(tec_help()) ?>">Admite la MAC con o sin separadores. Si no hay coincidencia exacta se muestran los equipos que contienen el texto.</p>
</form>

<?php if ($serie !== '' && !$ficha): ?>
    <div class="tec-card" role="status"><strong>No hay ningún equipo con nº de serie o MAC «<?= s($serie) ?>».</strong> <span class="tec-muted"><?= $lista ? 'Coincidencias parciales abajo.' : 'Revisa el número o dale de alta desde Almacén → Entradas.' ?></span></div>
<?php endif; ?>

<?php if ($ficha):
    $e = $ficha['equipo'];
    $u = $ficha['ubicacion'];
    $col = $tonoColor[$u['tono']] ?? '#475569';
    $art = $ficha['articulo'] ?? [];
    $alm = $e['almacen_id'] ? ($almacenes[(int) $e['almacen_id']] ?? null) : null;
    // Órdenes recientes del técnico para instalar (datalist).
    $ordenesSug = [];
    $tecRef = (int) ($e['tecnico_id'] ?? 0);
    if ($tecRef > 0) {
        $d1 = (new DateTimeImmutable(tec_today(), tec_tz()))->modify('-7 days')->format('Y-m-d');
        $d2 = (new DateTimeImmutable(tec_today(), tec_tz()))->modify('+3 days')->format('Y-m-d');
        $st = $pdo->prepare('SELECT codigo_externo, cliente_nombre, fecha FROM tec_ordenes WHERE tecnico_id = :t AND fecha >= :d1 AND fecha <= :d2 ORDER BY fecha DESC LIMIT 40');
        $st->execute([':t' => $tecRef, ':d1' => $d1, ':d2' => $d2]);
        $ordenesSug = $st->fetchAll(PDO::FETCH_ASSOC);
    }
    ?>
    <div class="tec-eq-grid">
        <div class="tec-card">
            <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:12px">
                <div>
                    <div class="tec-eq-serie" style="font-size:18px;font-weight:800"><?= s($e['numero_serie']) ?></div>
                    <div class="tec-muted"><?= s(($art['nombre'] ?? '') . ' · ' . ($art['codigo'] ?? '')) ?></div>
                </div>
                <?= tec_badge($estados[(string) $e['estado']]['label'] ?? $e['estado'], $estados[(string) $e['estado']]['tone'] ?? 'neutral', 'soft', 'md') ?>
            </div>
            <div class="tec-eq-loc" style="--tec-eq-c:<?= s($col) ?>" data-eq-ubicacion>
                <div class="tec-eq-loc__ico"><?= tec_icon($u['icono'], 'tec-eq-ico') ?></div>
                <div>
                    <div class="tec-eq-loc__txt"><?= s($u['texto']) ?></div>
                    <?php if ($u['detalle'] !== ''): ?><div class="tec-eq-loc__det"><?= s($u['detalle']) ?></div><?php endif; ?>
                </div>
            </div>
            <dl class="tec-eq-meta">
                <div><dt>MAC</dt><dd class="tec-eq-serie"><?= s($e['mac'] ?: '—') ?></dd></div>
                <div><dt>Propiedad</dt><dd><?= (string) ($art['propiedad'] ?? '') === 'operadora' ? 'Operadora (se devuelve)' : 'Empresa' ?></dd></div>
                <div><dt>Almacén</dt><dd><?= s($alm['nombre'] ?? '—') ?></dd></div>
                <div><dt>Técnico</dt><dd><?= s($tn($e['tecnico_id']) ?: '—') ?></dd></div>
                <?php if ($e['codigo_orden']): ?><div><dt>Orden</dt><dd class="tec-eq-serie"><?= s($e['codigo_orden']) ?></dd></div><?php endif; ?>
                <?php if ($e['cliente_ref']): ?><div style="grid-column:span 2"><dt>Cliente</dt><dd><?= s($e['cliente_ref']) ?></dd></div><?php endif; ?>
                <div><dt>Alta</dt><dd><?= s(tec_fecha_humana((string) $e['created_at'])) ?></dd></div>
                <?php if ($e['notas']): ?><div style="grid-column:1/-1"><dt>Notas</dt><dd style="font-weight:400"><?= s($e['notas']) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($puede): ?>
            <div class="tec-toolbar" style="margin-top:16px">
                <?php if ($ficha['traspaso']): ?>
                    <button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-eq-resolver="1" data-grupo="<?= s(tec_traspaso_grupo_clave($ficha['traspaso'])) ?>"><?= tec_icon('check') ?>Aceptar traspaso</button>
                    <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-eq-resolver="0" data-grupo="<?= s(tec_traspaso_grupo_clave($ficha['traspaso'])) ?>"><?= tec_icon('x') ?>Rechazar traspaso</button>
                <?php endif; ?>
                <?php foreach ($ficha['acciones'] as $t):
                    $var = in_array($t, ['instalacion', 'carga_furgoneta'], true) ? 'primary' : (in_array($t, ['baja', 'averia'], true) ? 'danger' : 'secondary'); ?>
                    <button type="button" class="<?= s(tec_btn($var, 'sm')) ?>" data-eq-mover="<?= s($t) ?>" data-id="<?= (int) $e['id'] ?>"><?= s($trans[$t]['label']) ?></button>
                <?php endforeach; ?>
                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-tec-open="m-eq-editar"><?= tec_icon('edit') ?>Editar datos</button>
            </div>
            <?php endif; ?>
        </div>
        <div class="tec-card">
            <div class="tec-card__title"><?= tec_icon('clock') ?>Historial (<?= count($ficha['historial']) ?>)</div>
            <ol class="tec-eq-tl">
            <?php $tonoMov = ['entrada' => 'neutral', 'carga_furgoneta' => 'info', 'devolucion_almacen' => 'neutral', 'traspaso_tecnico' => 'warning', 'instalacion' => 'success', 'retirada' => 'info', 'averia' => 'danger', 'devolucion_operadora' => 'special', 'baja' => 'neutral', 'ajuste' => 'warning', 'consumo' => 'neutral'];
            foreach ($ficha['historial'] as $m):
                $c = $tonoColor[$tonoMov[(string) $m['tipo']] ?? 'neutral'] ?? '#64748b'; ?>
                <li style="--tec-eq-c:<?= s($c) ?>">
                    <div class="tec-eq-tl__head"><strong><?= s($tipos[(string) $m['tipo']] ?? $m['tipo']) ?></strong><span class="tec-muted"><?= s(tec_fecha_humana((string) $m['created_at'])) ?></span>
                        <?php if ((string) $m['estado'] !== 'confirmado'): ?><?= tec_badge(ucfirst((string) $m['estado']), (string) $m['estado'] === 'pendiente' ? 'warning' : 'danger') ?><?php endif; ?></div>
                    <div class="tec-eq-tl__body"><?= s(tec_movimiento_describir($m, $tecnicos, $almacenes)) ?></div>
                    <?php if (!empty($m['usuario_nombre']) || !empty($m['notas'])): ?><div class="tec-muted"><?= s(trim((!empty($m['usuario_nombre']) ? 'Por ' . $m['usuario_nombre'] : '') . (!empty($m['notas']) ? ' · «' . $m['notas'] . '»' : ''), ' ·')) ?></div><?php endif; ?>
                </li>
            <?php endforeach; ?>
            <?php if (!$ficha['historial']): ?><li class="tec-muted">Sin movimientos registrados.</li><?php endif; ?>
            </ol>
        </div>
    </div>
    <?php if ($puede): ?>
    <datalist id="eq-ordenes"><?php foreach ($ordenesSug as $o): ?><option value="<?= s($o['codigo_externo']) ?>"><?= s(tec_fecha_humana((string) $o['fecha']) . ' · ' . $o['cliente_nombre']) ?></option><?php endforeach; ?></datalist>
    <div class="tec-modal" id="m-eq-mover" hidden role="dialog" aria-modal="true" aria-labelledby="m-eq-mover-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'equipo_mover')) ?>">
                <div class="tec-modal__head"><strong id="m-eq-mover-t">Mover equipo</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><input type="hidden" name="tipo" value="">
                    <p style="margin:0 0 12px"><span class="tec-eq-serie"><strong><?= s($e['numero_serie']) ?></strong></span> · <?= s($u['texto']) ?></p>
                    <div class="tec-form-grid">
                        <div data-para="carga_furgoneta retirada instalacion"><label class="<?= s(tec_label()) ?>" for="mv-tec">Técnico</label><select id="mv-tec" name="tecnico_id" class="<?= s(tec_field('select')) ?>"><?= $opt($tecOpts, $e['tecnico_id'] ?? '', 'Elige técnico…') ?></select>
                            <p class="<?= s(tec_help('sm')) ?>" data-para="retirada">El equipo retirado va a la furgoneta de este técnico.</p></div>
                        <div data-para="instalacion"><label class="<?= s(tec_label()) ?>" for="mv-ord">ID de la orden</label><input id="mv-ord" name="codigo_orden" list="eq-ordenes" maxlength="80" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="PP80062623231"></div>
                        <div data-para="instalacion" style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="mv-cli">Cliente / dirección</label><input id="mv-cli" name="cliente_ref" maxlength="255" class="<?= s(tec_field()) ?>" placeholder="Si la orden existe se rellena sola"></div>
                        <div data-para="devolucion_almacen entrada"><label class="<?= s(tec_label()) ?>" for="mv-alm">Almacén</label><select id="mv-alm" name="almacen_id" class="<?= s(tec_field('select')) ?>"><?= $opt($almBaseOpts, $principalId) ?></select></div>
                        <label class="inline-flex items-center gap-2 text-sm" data-para="retirada devolucion_almacen" style="grid-column:1/-1"><input type="checkbox" name="averiado" value="1" class="<?= s(tec_field('choice')) ?>"> Está averiado</label>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="mv-not">Notas</label><input id="mv-not" name="notas" maxlength="200" class="<?= s(tec_field()) ?>" placeholder="Motivo, síntoma de la avería…"></div>
                    </div>
                    <p class="<?= s(tec_help()) ?>" data-para="devolucion_operadora baja">El equipo sale del inventario (queda en el historial).</p>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>" data-eq-mover-ok>Confirmar</button></div>
            </form>
        </div>
    </div>
    <div class="tec-modal" id="m-eq-editar" hidden role="dialog" aria-modal="true" aria-labelledby="m-eq-editar-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'equipo_guardar')) ?>" data-eq-tras-guardar data-tec-after="none">
                <div class="tec-modal__head"><strong id="m-eq-editar-t">Datos del equipo</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label()) ?>" for="ed-s">Nº de serie</label><input id="ed-s" name="numero_serie" required value="<?= s($e['numero_serie']) ?>" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ed-m">MAC</label><input id="ed-m" name="mac" value="<?= s($e['mac'] ?? '') ?>" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ed-a">Modelo</label><select id="ed-a" name="articulo_id" class="<?= s(tec_field('select')) ?>"><?= $opt($artSerie, $e['articulo_id']) ?></select></div>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ed-n">Notas</label><textarea id="ed-n" name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"><?= s($e['notas'] ?? '') ?></textarea></div>
                    </div>
                    <p class="<?= s(tec_help()) ?>">Para cambiarlo de sitio usa los botones de movimiento: así queda en el historial.</p>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>

<div class="tec-kpis">
<?php foreach ($estados as $k => $es):
    if ($k === 'baja' && !$kp[$k]) { continue; }
    $c = $tonoColor[$es['tone']] ?? '#475569'; $on = ($f['estado'] ?? '') === $k; ?>
    <a class="tec-kpi tec-eq-kpi" style="--tec-eq-c:<?= s($c) ?>" <?= $on ? 'aria-current="true"' : '' ?> <?= tec_nav_attrs(tec_url($VIEW, $on ? [] : ['estado' => $k])) ?>>
        <div class="tec-kpi__label"><?= s($es['label']) ?></div>
        <div class="tec-kpi__value" style="color:<?= s($c) ?>"><?= (int) $kp[$k] ?></div>
    </a>
<?php endforeach; ?>
</div>

<div class="tec-card">
    <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" action="router.php" method="get" class="tec-toolbar" style="margin-bottom:12px">
        <input type="hidden" name="view" value="<?= s($VIEW) ?>">
        <div><label class="<?= s(tec_label('sm')) ?>" for="fl-e">Estado</label><select id="fl-e" name="estado" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt(array_map(static fn($x) => $x['label'], $estados), $f['estado'] ?? '', 'Todos') ?></select></div>
        <div><label class="<?= s(tec_label('sm')) ?>" for="fl-a">Modelo</label><select id="fl-a" name="articulo_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($artSerie, $f['articulo_id'] ?? '', 'Todos') ?></select></div>
        <div><label class="<?= s(tec_label('sm')) ?>" for="fl-t">Técnico</label><select id="fl-t" name="tecnico_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($tecOpts, $f['tecnico_id'] ?? '', 'Todos') ?></select></div>
        <div><label class="<?= s(tec_label('sm')) ?>" for="fl-al">Almacén</label><select id="fl-al" name="almacen_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($almOpts, $f['almacen_id'] ?? '', 'Todos') ?></select></div>
        <div><label class="<?= s(tec_label('sm')) ?>" for="fl-q">Contiene</label><input id="fl-q" type="search" name="q" value="<?= s((string) ($f['q'] ?? '')) ?>" placeholder="Serie, MAC, orden, cliente…" class="<?= s(tec_field('search', 'sm', 'auto')) ?>"></div>
        <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('search') ?>Filtrar</button>
        <?php if ($f): ?><a <?= tec_nav_attrs(tec_url($VIEW)) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>">Quitar filtros</a><?php endif; ?>
    </form>
    <p class="tec-muted" style="margin:0 0 8px"><?= count($lista) ?><?= $hayMas ? '+' : '' ?> equipos<?= $hayMas ? ' (se muestran 300: afina los filtros o exporta a Excel)' : '' ?>.</p>
    <div class="tec-table-wrap">
        <table class="tec-table">
            <thead><tr><th>Nº de serie</th><th>Modelo</th><th>Estado</th><th>Localización</th><th>Último cambio</th><th></th></tr></thead>
            <tbody>
            <?php
            $pend = [];
            foreach ($pdo->query("SELECT equipo_id, tecnico_origen_id, tecnico_destino_id, created_at FROM tec_movimientos WHERE tipo = 'traspaso_tecnico' AND estado = 'pendiente' AND equipo_id IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $pm) {
                $pend[(int) $pm['equipo_id']] = $pm;
            }
            foreach ($lista as $e):
                $u = tec_equipo_ubicacion($e, $tecnicos, $almacenes, $pend[(int) $e['id']] ?? null);
                $col = $tonoColor[$u['tono']] ?? '#475569'; ?>
                <tr>
                    <td><a class="tec-eq-serie" <?= tec_nav_attrs(tec_url($VIEW, ['serie' => $e['numero_serie']])) ?>><strong><?= s($e['numero_serie']) ?></strong></a><?php if ($e['mac']): ?><div class="tec-muted tec-eq-serie"><?= s($e['mac']) ?></div><?php endif; ?></td>
                    <td><?= s($e['articulo_nombre']) ?><div class="tec-muted"><?= s($e['articulo_codigo']) ?></div></td>
                    <td><?= tec_badge($estados[(string) $e['estado']]['label'] ?? $e['estado'], $estados[(string) $e['estado']]['tone'] ?? 'neutral') ?></td>
                    <td><span style="display:inline-flex;gap:6px;align-items:center;color:<?= s($col) ?>;font-weight:600"><?= tec_icon($u['icono']) ?><?= s($u['texto']) ?></span><?php if ($u['detalle'] !== ''): ?><div class="tec-muted"><?= s($u['detalle']) ?></div><?php endif; ?></td>
                    <td class="tec-muted" style="white-space:nowrap"><?= s(tec_fecha_humana((string) $e['updated_at'])) ?></td>
                    <td><a <?= tec_nav_attrs(tec_url($VIEW, ['serie' => $e['numero_serie']])) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>"><?= tec_icon('eye') ?>Ver</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$lista): ?><tr><td colspan="6" class="tec-empty">No hay equipos con estos filtros.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($puede): ?>
<div class="tec-modal" id="m-eq-alta" hidden role="dialog" aria-modal="true" aria-labelledby="m-eq-alta-t">
    <div class="tec-modal__dialog">
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'equipo_guardar')) ?>">
            <div class="tec-modal__head"><strong id="m-eq-alta-t">Alta de un equipo</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body">
                <div class="tec-form-grid">
                    <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="al-a">Modelo</label><select id="al-a" name="articulo_id" required class="<?= s(tec_field('select')) ?>"><?= $opt($artSerie, '', 'Elige…') ?></select></div>
                    <div><label class="<?= s(tec_label()) ?>" for="al-s">Nº de serie</label><input id="al-s" name="numero_serie" required maxlength="120" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
                    <div><label class="<?= s(tec_label()) ?>" for="al-m">MAC</label><input id="al-m" name="mac" maxlength="40" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
                    <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="al-al">Almacén</label><select id="al-al" name="almacen_id" class="<?= s(tec_field('select')) ?>"><?= $opt($almOpts, $principalId) ?></select>
                        <p class="<?= s(tec_help('sm')) ?>">Para muchas unidades usa Almacén → Entradas (pegar lista o importar Excel).</p></div>
                </div>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Dar de alta</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="tec-modal" id="m-eq-camara" hidden role="dialog" aria-modal="true" aria-labelledby="m-eq-camara-t">
    <div class="tec-modal__dialog">
        <div class="tec-modal__head"><strong id="m-eq-camara-t">Leer código con la cámara</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close data-eq-camara-stop aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
        <div class="tec-modal__body"><video class="tec-eq-video" playsinline muted data-eq-video></video><p class="<?= s(tec_help()) ?>" data-eq-camara-msg>Apunta al código de barras o QR de la etiqueta.</p></div>
    </div>
</div>

<script data-fragment-script="huerta-tec_equipos">
(function () {
    var R = '[data-module-root="huerta_erp"][data-tec-view="tec_equipos"]';
    var URL_RESOLVER = <?= json_encode(tec_action_url('tec_almacen', 'traspaso_resolver')) ?>;
    var TITULOS = <?= tec_json(array_map(static fn($t) => $t['label'], $trans)) ?>;
    var cam = { stream: null, timer: null };
    function pararCamara() {
        if (cam.timer) { clearInterval(cam.timer); cam.timer = null; }
        if (cam.stream) { cam.stream.getTracks().forEach(function (t) { t.stop(); }); cam.stream = null; }
    }
    function abrirCamara() {
        var v = document.querySelector(R + ' [data-eq-video]'); var msg = document.querySelector(R + ' [data-eq-camara-msg]');
        if (!v || !('BarcodeDetector' in window) || !navigator.mediaDevices) { return; }
        window.tecModal.open('m-eq-camara');
        var det = new window.BarcodeDetector();
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
            cam.stream = s; v.srcObject = s; v.play();
            cam.timer = setInterval(function () {
                det.detect(v).then(function (codes) {
                    if (!codes || !codes.length) { return; }
                    var val = String(codes[0].rawValue || '').trim(); if (!val) { return; }
                    pararCamara(); window.tecModal.close('m-eq-camara');
                    var inp = document.querySelector(R + ' #eq-serie'); if (inp) { inp.value = val; inp.form.requestSubmit(); }
                }).catch(function () {});
            }, 350);
        }).catch(function () { if (msg) { msg.textContent = 'No se pudo abrir la cámara (permiso denegado o sin cámara).'; } });
    }
    function prepararMover(tipo, id) {
        var m = document.getElementById('m-eq-mover'); if (!m) { return; }
        var f = m.querySelector('form');
        f.elements.tipo.value = tipo; f.elements.id.value = id;
        m.querySelector('#m-eq-mover-t').textContent = TITULOS[tipo] || 'Mover equipo';
        m.querySelectorAll('[data-para]').forEach(function (n) { n.hidden = (' ' + n.getAttribute('data-para') + ' ').indexOf(' ' + tipo + ' ') < 0; });
        var ok = m.querySelector('[data-eq-mover-ok]'); ok.textContent = TITULOS[tipo] || 'Confirmar';
        f.elements.tecnico_id.required = tipo === 'carga_furgoneta';
        f.elements.codigo_orden.required = tipo === 'instalacion';
        f.setAttribute('data-tec-confirm', ['baja', 'devolucion_operadora'].indexOf(tipo) >= 0 ? '¿Seguro? El equipo sale del inventario.' : '');
        if (!f.getAttribute('data-tec-confirm')) { f.removeAttribute('data-tec-confirm'); }
        window.tecModal.open('m-eq-mover');
    }
    if (!window.__tecEqBound) {
        window.__tecEqBound = true;
        document.addEventListener('click', function (e) {
            if (!e.target.closest || !e.target.closest(R)) { return; }
            var b;
            if ((b = e.target.closest('[data-eq-mover]'))) { prepararMover(b.getAttribute('data-eq-mover'), b.getAttribute('data-id')); return; }
            if ((b = e.target.closest('[data-eq-camara]'))) { abrirCamara(); return; }
            if ((b = e.target.closest('[data-eq-camara-stop]'))) { pararCamara(); return; }
            if ((b = e.target.closest('[data-eq-resolver]'))) {
                var ok = b.getAttribute('data-eq-resolver') === '1';
                window.tecConfirm(ok ? '¿Aceptar el traspaso? El equipo pasa a la furgoneta del técnico que lo recibe.' : '¿Rechazar el traspaso? El equipo vuelve a la furgoneta de origen.', { tone: ok ? 'primary' : 'danger' }).then(function (si) {
                    if (!si) { return; }
                    window.tecPost(URL_RESOLVER, { grupo: b.getAttribute('data-grupo'), aceptar: ok ? '1' : '0' }).then(function (r) {
                        if (r && r.ok) { window.tecToast(r.message, 'success'); window.tecReload(); } else { window.tecToast((r && r.error) || 'No se pudo resolver.', 'error'); }
                    });
                });
            }
        });
        // Tras corregir el nº de serie, recargar buscando el nuevo número.
        document.addEventListener('tec:saved', function (e) {
            var f = e.target;
            if (!f.matches || !f.matches(R + ' form[data-eq-tras-guardar]')) { return; }
            var s = f.elements.numero_serie.value.trim().toUpperCase();
            setTimeout(function () { window.tecGo(<?= json_encode(tec_url($VIEW)) ?> + '&serie=' + encodeURIComponent(s)); }, 50);
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { pararCamara(); } });
    }
    var btnCam = document.querySelector(R + ' [data-eq-camara]');
    if (btnCam && !btnCam.dataset.init) { btnCam.dataset.init = '1'; btnCam.hidden = !('BarcodeDetector' in window && navigator.mediaDevices && window.isSecureContext); }
})();
</script>
<?php
tec_shell_close();
