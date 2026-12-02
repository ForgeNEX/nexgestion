<?php
/**
 * Grupo Huerta ERP · Portada del módulo (hue_flujo).
 *
 * El organigrama del cliente convertido en mapa de proceso interactivo:
 * raíz → FIBRA / REFORMAS / ADMINISTRACIÓN → tronco común CONTABILIDAD →
 * FACTURACIÓN (core) → COBROS → RENTABILIDAD, y el bloque transversal de
 * ALMACÉN Y VEHÍCULOS con la app del técnico. Cada nodo abre su pantalla (sin
 * permiso: gris y sin enlace) y muestra 1-2 cifras vivas que se cargan tras
 * pintar con la acción GET flujo_datos (JSON). Debajo, «Cómo trabaja Grupo
 * Huerta» en 5 pasos. Responsive: en móvil las ramas pasan a acordeón.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/hue_flujo.php';
hue_require('ver');
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];

$ramas = hue_fl_ramas();
$nodos = hue_fl_nodos();
$facturacionUrl = hue_facturacion_core_url($pdo);
$datosUrl = tec_action_url('hue_flujo', 'flujo_datos');
$empresa = tec_ajuste($pdo, 'empresa_nombre', 'Instalaciones y Mantenimientos Huerta SLU');
$centro = tec_ajuste($pdo, 'centro_defecto', 'Tarragona');

/** Pinta un nodo del mapa. */
$nodo = static function (string $key, bool $horizontal = false) use ($nodos, $ramas, $facturacionUrl): string {
    $n = $nodos[$key];
    $color = $ramas[$n['rama']]['color'];
    $sec = !empty($n['secundario']);
    $ext = !empty($n['externo']);
    $puede = $ext || tec_puede($n['vista'] . '.ver');
    $cls = 'hue-fl-node' . ($sec ? ' hue-fl-node--sec' : '') . ($ext ? ' hue-fl-node--ext' : '') . ($puede ? '' : ' is-locked');
    $inner = '<span class="hue-fl-node__icon">' . hue_fl_icon($n['icon']) . '</span>'
        . '<span class="hue-fl-node__txt"><span class="hue-fl-node__title">' . s($n['titulo'])
        . ($ext ? ' <span class="hue-fl-pill">en el core</span>' : '') . '</span>'
        . '<span class="hue-fl-node__sub">' . s($n['sub']) . '</span></span>'
        . '<span class="hue-fl-node__go">' . hue_fl_icon($puede ? ($ext ? 'external' : 'arrow') : 'lock') . '</span>'
        . '<span class="hue-fl-node__data" data-hue-fl-dato="' . s($key) . '"><span class="hue-fl-sk"></span><span class="hue-fl-sk hue-fl-sk--s"></span></span>';
    $style = ' style="--c:' . s($color) . '"';
    if (!$puede) {
        return '<div class="' . $cls . '"' . $style . ' aria-disabled="true" title="No tienes permiso para abrir esta pantalla">' . $inner . '</div>';
    }
    if ($ext) {
        return '<a class="' . $cls . '"' . $style . ' href="' . s($facturacionUrl) . '" hx-boost="false" title="Abrir la facturación del CRM">' . $inner . '</a>';
    }
    return '<a class="' . $cls . '"' . $style . ' ' . tec_nav_attrs(tec_url($n['vista'])) . '>' . $inner . '</a>';
};

/** Cabecera de una rama (botón de acordeón en móvil). */
$ramaHead = static function (string $rama, string $datoKey = '', bool $abierta = true) use ($ramas): string {
    $r = $ramas[$rama];
    return '<button type="button" class="hue-fl-lane__head" data-hue-fl-toggle aria-expanded="' . ($abierta ? 'true' : 'false') . '">'
        . '<span class="hue-fl-lane__badge">' . hue_fl_icon($r['icon']) . '</span>'
        . '<span class="hue-fl-lane__txt"><span class="hue-fl-lane__title">' . s($r['label']) . '</span>'
        . '<span class="hue-fl-lane__desc">' . s($r['desc']) . '</span></span>'
        . ($datoKey !== '' ? '<span class="hue-fl-lane__dato" data-hue-fl-dato="' . s($datoKey) . '" data-hue-fl-compact><span class="hue-fl-sk hue-fl-sk--s"></span></span>' : '')
        . '<span class="hue-fl-lane__chev">' . hue_fl_icon('chevron') . '</span></button>';
};

$pasos = [
    ['n' => 1, 'color' => $ramas['fibra']['color'], 'icon' => 'tower', 'titulo' => 'La operadora asigna la orden',
        'txt' => 'Teleco, Obremo o Endesa asignan cada orden a un técnico. Entran por API o volcando su Excel, sin ir técnico por técnico.',
        'vista' => 'tec_control', 'cta' => 'Centro de control'],
    ['n' => 2, 'color' => $ramas['transversal']['color'], 'icon' => 'phone', 'titulo' => 'El técnico trabaja con la app',
        'txt' => 'Ficha en el fichador, ve sus órdenes del día, registra la producción con solo ID + tipo y se traspasa material con compañeros.',
        'vista' => 'tec_mi_jornada', 'cta' => 'Mi jornada'],
    ['n' => 3, 'color' => $ramas['fibra']['color'], 'icon' => 'scale', 'titulo' => 'Producción y conciliación',
        'txt' => 'La producción suma puntos por baremo. A mes vencido se cruza con la liquidación de la operadora para no dejar nada sin cobrar.',
        'vista' => 'tec_conciliacion', 'cta' => 'Conciliación'],
    ['n' => 4, 'color' => $ramas['tronco']['color'], 'icon' => 'receipt', 'titulo' => 'Facturación en el core',
        'txt' => 'Con la producción conciliada y las certificaciones de obra se emiten las facturas desde la facturación del CRM.',
        'vista' => '', 'cta' => 'Facturación'],
    ['n' => 5, 'color' => $ramas['tronco']['color'], 'icon' => 'trending', 'titulo' => 'Cobro y rentabilidad',
        'txt' => 'Tesorería controla vencimientos y cobros; el dashboard muestra el margen por cliente, técnico, obra y mes.',
        'vista' => 'tec_dashboard', 'cta' => 'Rentabilidad'],
];

$acciones = '';
if (tec_puede('tec_control.ver')) {
    $acciones .= '<a ' . tec_nav_attrs(tec_url('tec_control')) . ' class="' . s(tec_btn('primary', 'sm')) . '">' . hue_fl_icon('map', 'hue-fl-ico hue-fl-ico--sm') . 'Centro de control</a>';
}
if (tec_puede('hue_contabilidad.ver')) {
    $acciones .= '<a ' . tec_nav_attrs(tec_url('hue_contabilidad')) . ' class="' . s(tec_btn('secondary', 'sm')) . '">' . hue_fl_icon('book', 'hue-fl-ico hue-fl-ico--sm') . 'Contabilidad</a>';
}

echo hue_page_header('network', 'Grupo Huerta ERP', 'Todo el negocio en un mapa: de la orden de la operadora al margen del mes. Pulsa cualquier bloque para entrar.', '<div class="flex flex-wrap items-center gap-2">' . $acciones . '</div>');
tec_shared_css();
?>
<div data-module-root="huerta_erp" class="hue-fl" data-hue-fl data-hue-fl-url="<?= s($datosUrl) ?>">
<style>
[data-module-root="huerta_erp"].hue-fl{--fl-surface:var(--color-surface,#fff);--fl-line:rgba(100,116,139,.22);--fl-muted:rgba(71,85,105,.9);--fl-gap:22px;color:inherit}
.hue-fl .hue-fl-ico{width:18px;height:18px;flex:none}
.hue-fl .hue-fl-ico--sm{width:15px;height:15px}
.hue-fl .hue-fl-map{position:relative;background:var(--fl-surface);border:1px solid var(--fl-line);border-radius:18px;padding:18px 20px 22px;overflow:hidden}
.hue-fl .hue-fl-map::before{content:"";position:absolute;inset:0;background-image:radial-gradient(rgba(100,116,139,.13) 1px,transparent 1px);background-size:18px 18px;pointer-events:none;opacity:.7}
.hue-fl .hue-fl-top{position:relative;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px}
.hue-fl .hue-fl-legend{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:12px;color:var(--fl-muted)}
.hue-fl .hue-fl-legend span{display:inline-flex;align-items:center;gap:6px}
.hue-fl .hue-fl-legend i{width:10px;height:10px;border-radius:3px;background:var(--c);display:inline-block}
.hue-fl .hue-fl-updated{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--fl-muted)}
.hue-fl .hue-fl-live{width:8px;height:8px;border-radius:99px;background:#16a34a;box-shadow:0 0 0 0 rgba(22,163,74,.5);animation:hueFlPulse 2s infinite}
.hue-fl .hue-fl-live.is-loading{background:#f59e0b}
@keyframes hueFlPulse{0%{box-shadow:0 0 0 0 rgba(22,163,74,.45)}70%{box-shadow:0 0 0 8px rgba(22,163,74,0)}100%{box-shadow:0 0 0 0 rgba(22,163,74,0)}}
.hue-fl .hue-fl-canvas{position:relative;display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:0 26px;align-items:start}
.hue-fl .hue-fl-main{min-width:0}
/* raíz */
.hue-fl .hue-fl-rootwrap{display:flex;justify-content:center;position:relative;padding-bottom:26px}
.hue-fl .hue-fl-rootwrap::after{content:"";position:absolute;left:50%;bottom:0;height:26px;border-left:2px solid #2563eb;transform:translateX(-1px)}
.hue-fl .hue-fl-root{display:flex;align-items:center;gap:14px;padding:12px 22px 12px 14px;border-radius:16px;color:#fff;background:linear-gradient(135deg,#1e3a8a,#2563eb 60%,#0284c7);box-shadow:0 10px 26px rgba(30,58,138,.28);position:relative;z-index:1}
.hue-fl .hue-fl-root__logo{width:46px;height:46px;border-radius:12px;background:rgba(255,255,255,.16);display:flex;align-items:center;justify-content:center}
.hue-fl .hue-fl-root__logo .hue-fl-ico{width:26px;height:26px}
.hue-fl .hue-fl-root__t{font-weight:800;font-size:18px;letter-spacing:.06em;line-height:1.1}
.hue-fl .hue-fl-root__s{font-size:12px;opacity:.85;margin-top:3px}
/* ramas */
.hue-fl .hue-fl-branches{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:var(--fl-gap);position:relative}
.hue-fl .hue-fl-lane{position:relative;border:1px solid color-mix(in srgb,var(--c) 28%,transparent);border-radius:16px;background:color-mix(in srgb,var(--c) 5%,var(--fl-surface));padding:0 0 14px;z-index:1}
.hue-fl .hue-fl-branches .hue-fl-lane{margin-top:24px}
.hue-fl .hue-fl-branches .hue-fl-lane::before{content:"";position:absolute;top:-25px;left:50%;height:24px;border-left:2px solid var(--c);transform:translateX(-1px)}
.hue-fl .hue-fl-branches .hue-fl-lane::after{content:"";position:absolute;top:-25px;border-top:2px solid var(--c)}
.hue-fl .hue-fl-branches .hue-fl-lane:nth-child(1)::after{left:50%;right:calc(-1 * var(--fl-gap) / 2)}
.hue-fl .hue-fl-branches .hue-fl-lane:nth-child(2)::after{left:calc(-1 * var(--fl-gap) / 2);right:calc(-1 * var(--fl-gap) / 2)}
.hue-fl .hue-fl-branches .hue-fl-lane:nth-child(3)::after{left:calc(-1 * var(--fl-gap) / 2);right:50%}
.hue-fl .hue-fl-lane__head{all:unset;box-sizing:border-box;width:100%;display:flex;align-items:center;gap:10px;padding:12px 14px;border-radius:15px 15px 0 0;background:color-mix(in srgb,var(--c) 11%,var(--fl-surface));border-bottom:1px solid color-mix(in srgb,var(--c) 22%,transparent);cursor:default}
.hue-fl .hue-fl-lane__badge{width:34px;height:34px;border-radius:10px;background:var(--c);color:#fff;display:flex;align-items:center;justify-content:center;flex:none;box-shadow:0 4px 12px color-mix(in srgb,var(--c) 35%,transparent)}
.hue-fl .hue-fl-lane__txt{min-width:0;flex:1}
.hue-fl .hue-fl-lane__title{display:block;font-weight:800;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:var(--c)}
.hue-fl .hue-fl-lane__desc{display:block;font-size:11.5px;line-height:1.35;color:var(--fl-muted)}
.hue-fl .hue-fl-lane__dato{text-align:right;font-size:11px;color:var(--fl-muted);line-height:1.2;flex:none;max-width:118px}
.hue-fl .hue-fl-lane__dato b{display:block;font-size:15px;color:inherit;color:var(--c);font-variant-numeric:tabular-nums}
.hue-fl .hue-fl-lane__chev{display:none}
.hue-fl .hue-fl-lane__body{display:flex;flex-direction:column;gap:18px;padding:14px 14px 0}
.hue-fl .hue-fl-lane__body > .hue-fl-node + .hue-fl-node::before{content:"";position:absolute;left:50%;top:-19px;height:18px;border-left:2px solid var(--c);transform:translateX(-1px)}
.hue-fl .hue-fl-lane__body > .hue-fl-node--sec::before{border-left-style:dashed!important}
/* nodo */
.hue-fl .hue-fl-node{position:relative;display:grid;grid-template-columns:38px minmax(0,1fr) 18px;grid-template-areas:"i t g" "d d d";gap:8px 10px;align-items:center;padding:11px 12px;border-radius:13px;background:var(--fl-surface);border:1px solid var(--fl-line);border-left:4px solid var(--c);text-decoration:none;color:inherit;transition:transform .15s ease,box-shadow .15s ease,border-color .15s ease;box-shadow:0 1px 2px rgba(15,23,42,.05)}
.hue-fl a.hue-fl-node:hover,.hue-fl a.hue-fl-node:focus-visible{transform:translateY(-2px);box-shadow:0 10px 24px color-mix(in srgb,var(--c) 22%,transparent);border-color:color-mix(in srgb,var(--c) 55%,transparent);outline:none}
.hue-fl .hue-fl-node--sec{border-style:dashed;border-left-style:solid;background:color-mix(in srgb,var(--c) 3%,var(--fl-surface))}
.hue-fl .hue-fl-node__icon{grid-area:i;width:38px;height:38px;border-radius:11px;display:flex;align-items:center;justify-content:center;color:var(--c);background:color-mix(in srgb,var(--c) 13%,transparent)}
.hue-fl .hue-fl-node__txt{grid-area:t;min-width:0}
.hue-fl .hue-fl-node__title{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-weight:700;font-size:13.5px;line-height:1.25}
.hue-fl .hue-fl-node__sub{display:block;font-size:11.5px;color:var(--fl-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hue-fl .hue-fl-node__go{grid-area:g;color:color-mix(in srgb,var(--c) 70%,#64748b);opacity:.55;transition:opacity .15s,transform .15s}
.hue-fl .hue-fl-node__go .hue-fl-ico{width:16px;height:16px}
.hue-fl a.hue-fl-node:hover .hue-fl-node__go{opacity:1;transform:translateX(2px)}
.hue-fl .hue-fl-node__data{grid-area:d;display:flex;align-items:baseline;flex-wrap:wrap;gap:2px 12px;padding-top:8px;border-top:1px dashed var(--fl-line);min-height:30px}
.hue-fl .hue-fl-v{font-size:19px;font-weight:800;line-height:1.1;font-variant-numeric:tabular-nums;color:var(--c);white-space:nowrap}
.hue-fl .tv-bad .hue-fl-v{color:#dc2626}
.hue-fl .tv-warn .hue-fl-v{color:#b45309}
.hue-fl .tv-ok .hue-fl-v{color:#15803d}
.hue-fl .hue-fl-l{font-size:11.5px;color:var(--fl-muted)}
.hue-fl .hue-fl-v2{font-size:12.5px;font-weight:700;font-variant-numeric:tabular-nums}
.hue-fl .hue-fl-pair{display:inline-flex;align-items:baseline;gap:5px}
.hue-fl .hue-fl-pair--2{margin-left:auto}
.hue-fl .hue-fl-bar{flex-basis:100%;height:5px;border-radius:99px;background:color-mix(in srgb,var(--c) 14%,transparent);overflow:hidden;margin-top:4px}
.hue-fl .hue-fl-bar i{display:block;height:100%;border-radius:99px;background:var(--c);transition:width .6s ease}
.hue-fl .tone-warn .hue-fl-v2,.hue-fl .tone-warn.hue-fl-v2{color:#b45309}
.hue-fl .tone-bad .hue-fl-v2,.hue-fl .tone-bad.hue-fl-v2{color:#dc2626}
.hue-fl .hue-fl-pill{display:inline-flex;align-items:center;font-size:9.5px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:2px 7px;border-radius:99px;background:color-mix(in srgb,var(--c) 14%,transparent);color:var(--c)}
.hue-fl .hue-fl-node.is-locked{filter:grayscale(1);opacity:.55;cursor:not-allowed;--c:#94a3b8}
.hue-fl .hue-fl-node.is-locked .hue-fl-node__data{visibility:hidden}
.hue-fl .hue-fl-sk{display:inline-block;height:14px;width:64px;border-radius:6px;background:linear-gradient(90deg,rgba(148,163,184,.18),rgba(148,163,184,.38),rgba(148,163,184,.18));background-size:200% 100%;animation:hueFlSk 1.2s linear infinite}
.hue-fl .hue-fl-sk--s{width:90px;height:10px}
@keyframes hueFlSk{0%{background-position:200% 0}100%{background-position:-200% 0}}
/* confluencia hacia el tronco */
.hue-fl .hue-fl-merge{position:relative;height:46px}
.hue-fl .hue-fl-merge span{position:absolute;top:0;height:22px;border-left:2px solid var(--c);transform:translateX(-1px)}
.hue-fl .hue-fl-merge b{position:absolute;top:22px;border-top:2px solid var(--c)}
.hue-fl .hue-fl-merge em{position:absolute;left:50%;top:22px;height:24px;border-left:2px solid #1e3a8a;transform:translateX(-1px)}
/* tronco */
.hue-fl .hue-fl-lane--trunk .hue-fl-lane__body{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:26px}
.hue-fl .hue-fl-lane--trunk .hue-fl-node__data{flex-direction:column;align-items:flex-start;gap:3px}
.hue-fl .hue-fl-lane--trunk .hue-fl-pair--2{margin-left:0}
.hue-fl .hue-fl-lane--trunk .hue-fl-node__sub{white-space:normal}
.hue-fl .hue-fl-lane--trunk .hue-fl-node + .hue-fl-node::before{content:"";position:absolute;top:50%;left:-24px;width:20px;height:2px;background:var(--c);transform:none;border:0}
.hue-fl .hue-fl-lane--trunk .hue-fl-node + .hue-fl-node::after{content:"";position:absolute;top:calc(50% - 4px);left:-9px;border:5px solid transparent;border-left:6px solid var(--c)}
/* transversal */
.hue-fl .hue-fl-side{position:relative;margin-top:120px}
.hue-fl .hue-fl-lane--side{border-style:dashed}
.hue-fl .hue-fl-lane--side .hue-fl-lane__body{gap:12px}
.hue-fl .hue-fl-side__note{display:flex;gap:8px;align-items:flex-start;font-size:11.5px;color:var(--fl-muted);padding:12px 14px 0;line-height:1.45}
/* pasos */
.hue-fl .hue-fl-steps{margin-top:18px;background:var(--fl-surface);border:1px solid var(--fl-line);border-radius:18px;padding:18px 20px 20px}
.hue-fl .hue-fl-steps__head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:6px;margin-bottom:14px}
.hue-fl .hue-fl-steps__head h2{font-size:17px;font-weight:800;margin:0}
.hue-fl .hue-fl-steps__head p{font-size:12.5px;color:var(--fl-muted);margin:0}
.hue-fl .hue-fl-steps__list{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:28px;list-style:none;margin:0;padding:0;counter-reset:none}
.hue-fl .hue-fl-step{position:relative;display:flex;flex-direction:column;gap:8px;padding:14px;border-radius:14px;border:1px solid var(--fl-line);background:color-mix(in srgb,var(--c) 4%,var(--fl-surface))}
.hue-fl .hue-fl-step + .hue-fl-step::before{content:"";position:absolute;top:30px;left:-24px;width:20px;height:2px;background:rgba(100,116,139,.45)}
.hue-fl .hue-fl-step + .hue-fl-step::after{content:"";position:absolute;top:26px;left:-9px;border:5px solid transparent;border-left:6px solid rgba(100,116,139,.6)}
.hue-fl .hue-fl-step__top{display:flex;align-items:center;gap:10px}
.hue-fl .hue-fl-step__n{width:30px;height:30px;border-radius:99px;background:var(--c);color:#fff;font-weight:800;font-size:14px;display:flex;align-items:center;justify-content:center;flex:none}
.hue-fl .hue-fl-step__icon{color:var(--c);margin-left:auto;opacity:.8}
.hue-fl .hue-fl-step__icon .hue-fl-ico{width:22px;height:22px}
.hue-fl .hue-fl-step h3{font-size:13.5px;font-weight:800;margin:2px 0 0;line-height:1.3}
.hue-fl .hue-fl-step p{font-size:12px;line-height:1.5;color:var(--fl-muted);margin:0;flex:1}
.hue-fl .hue-fl-step__cta{display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:var(--c);text-decoration:none;align-self:flex-start}
.hue-fl .hue-fl-step__cta .hue-fl-ico{width:14px;height:14px}
.hue-fl a.hue-fl-step__cta:hover{text-decoration:underline}
/* responsive */
@media (max-width:1280px){
  .hue-fl .hue-fl-canvas{grid-template-columns:minmax(0,1fr)}
  .hue-fl .hue-fl-side{margin-top:18px}
  .hue-fl .hue-fl-lane--side .hue-fl-lane__body{display:grid;grid-template-columns:repeat(4,minmax(0,1fr))}
  .hue-fl .hue-fl-steps__list{grid-template-columns:repeat(3,minmax(0,1fr))}
  .hue-fl .hue-fl-step:nth-child(4)::before,.hue-fl .hue-fl-step:nth-child(4)::after{display:none}
}
@media (max-width:960px){
  .hue-fl .hue-fl-lane--trunk .hue-fl-lane__body,.hue-fl .hue-fl-lane--side .hue-fl-lane__body{grid-template-columns:repeat(2,minmax(0,1fr))}
  .hue-fl .hue-fl-lane--trunk .hue-fl-node:nth-child(3)::before,.hue-fl .hue-fl-lane--trunk .hue-fl-node:nth-child(3)::after{display:none}
  .hue-fl .hue-fl-steps__list{grid-template-columns:repeat(2,minmax(0,1fr))}
  .hue-fl .hue-fl-step:nth-child(odd)::before,.hue-fl .hue-fl-step:nth-child(odd)::after{display:none}
  .hue-fl .hue-fl-step:nth-child(4)::before,.hue-fl .hue-fl-step:nth-child(4)::after{display:block}
}
@media (max-width:760px){
  .hue-fl .hue-fl-map{padding:14px 12px 16px;border-radius:14px}
  .hue-fl .hue-fl-top{margin-bottom:10px}
  .hue-fl .hue-fl-root{width:100%;padding:10px 12px}
  .hue-fl .hue-fl-root__t{font-size:16px}
  .hue-fl .hue-fl-rootwrap{padding-bottom:18px}
  .hue-fl .hue-fl-rootwrap::after{display:none}
  .hue-fl .hue-fl-branches{grid-template-columns:minmax(0,1fr);gap:12px;padding-left:16px}
  .hue-fl .hue-fl-branches::before{content:"";position:absolute;left:5px;top:-18px;bottom:-24px;border-left:2px solid #2563eb}
  .hue-fl .hue-fl-branches .hue-fl-lane{margin-top:0}
  .hue-fl .hue-fl-branches .hue-fl-lane::before{top:24px;left:-11px;width:11px;height:0;border-left:0;border-top:2px solid var(--c);transform:none}
  .hue-fl .hue-fl-branches .hue-fl-lane::after{display:none}
  .hue-fl .hue-fl-lane__head{cursor:pointer}
  .hue-fl .hue-fl-lane__chev{display:flex;color:var(--c);transition:transform .2s}
  .hue-fl .hue-fl-lane:not([data-open]) .hue-fl-lane__chev{transform:rotate(-90deg)}
  .hue-fl .hue-fl-lane:not([data-open]) .hue-fl-lane__body{display:none}
  .hue-fl .hue-fl-lane:not([data-open]){padding-bottom:0}
  .hue-fl .hue-fl-lane:not([data-open]) .hue-fl-lane__head{border-radius:15px;border-bottom:0}
  .hue-fl .hue-fl-lane__desc{white-space:normal}
  .hue-fl .hue-fl-merge{height:24px}
  .hue-fl .hue-fl-merge span,.hue-fl .hue-fl-merge b{display:none}
  .hue-fl .hue-fl-merge em{top:0;height:24px}
  .hue-fl .hue-fl-lane--trunk .hue-fl-lane__body,.hue-fl .hue-fl-lane--side .hue-fl-lane__body{grid-template-columns:minmax(0,1fr);gap:18px}
  .hue-fl .hue-fl-lane--side .hue-fl-lane__body{gap:12px}
  .hue-fl .hue-fl-lane--trunk .hue-fl-node__data{flex-direction:column;align-items:flex-start;gap:3px}
.hue-fl .hue-fl-lane--trunk .hue-fl-pair--2{margin-left:0}
.hue-fl .hue-fl-lane--trunk .hue-fl-node__sub{white-space:normal}
.hue-fl .hue-fl-lane--trunk .hue-fl-node + .hue-fl-node::before{left:50%;top:-17px;width:2px;height:16px;display:block!important}
  .hue-fl .hue-fl-lane--trunk .hue-fl-node + .hue-fl-node::after{display:none!important}
  .hue-fl .hue-fl-steps{padding:14px 12px}
  .hue-fl .hue-fl-steps__list{grid-template-columns:minmax(0,1fr);gap:14px}
  .hue-fl .hue-fl-step::before,.hue-fl .hue-fl-step::after{display:none!important}
  .hue-fl .hue-fl-node__sub{white-space:normal}
}
@media (prefers-reduced-motion:reduce){.hue-fl *{animation:none!important;transition:none!important}}
</style>

  <section class="hue-fl-map" aria-label="Mapa del proceso de Grupo Huerta">
    <div class="hue-fl-top">
      <div class="hue-fl-legend" aria-hidden="true">
        <span style="--c:<?= s($ramas['fibra']['color']) ?>"><i></i>Fibra</span>
        <span style="--c:<?= s($ramas['reformas']['color']) ?>"><i></i>Reformas</span>
        <span style="--c:<?= s($ramas['admin']['color']) ?>"><i></i>Administración</span>
        <span style="--c:<?= s($ramas['tronco']['color']) ?>"><i></i>Tronco económico</span>
        <span style="--c:<?= s($ramas['transversal']['color']) ?>"><i></i>Almacén y vehículos</span>
      </div>
      <div class="hue-fl-updated">
        <span class="hue-fl-live is-loading" data-hue-fl-live></span>
        <span data-hue-fl-at>Cargando cifras…</span>
        <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-hue-fl-refresh title="Actualizar cifras" aria-label="Actualizar cifras"><?= hue_fl_icon('refresh', 'hue-fl-ico hue-fl-ico--sm') ?></button>
      </div>
    </div>

    <div class="hue-fl-canvas">
      <div class="hue-fl-main">
        <div class="hue-fl-rootwrap">
          <div class="hue-fl-root">
            <span class="hue-fl-root__logo"><?= hue_fl_icon('network') ?></span>
            <span><span class="hue-fl-root__t">GRUPO HUERTA ERP</span><span class="hue-fl-root__s d-block" style="display:block"><?= s($empresa) ?> · <?= s($centro) ?></span></span>
          </div>
        </div>

        <div class="hue-fl-branches">
          <?php foreach (['fibra' => ['operadoras', 'tecnicos', 'produccion', 'conciliacion'], 'reformas' => ['clientes', 'obras', 'materiales', 'averias'], 'admin' => ['rrhh', 'nominas', 'prl', 'costehora']] as $rama => $keys): ?>
          <div class="hue-fl-lane" style="--c:<?= s($ramas[$rama]['color']) ?>" <?= $rama === 'fibra' ? 'data-open' : '' ?>>
            <?= $ramaHead($rama, hue_fl_rama_dato()[$rama], $rama === 'fibra') ?>
            <div class="hue-fl-lane__body">
              <?php foreach ($keys as $k) { echo $nodo($k); } ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

        <div class="hue-fl-merge" aria-hidden="true">
          <span style="--c:<?= s($ramas['fibra']['color']) ?>;left:calc((100% - 2 * var(--fl-gap)) / 6)"></span>
          <span style="--c:<?= s($ramas['reformas']['color']) ?>;left:50%"></span>
          <span style="--c:<?= s($ramas['admin']['color']) ?>;left:calc(100% - (100% - 2 * var(--fl-gap)) / 6)"></span>
          <b style="--c:<?= s($ramas['reformas']['color']) ?>;left:calc((100% - 2 * var(--fl-gap)) / 6 - 1px);right:50%"></b>
          <b style="--c:<?= s($ramas['admin']['color']) ?>;left:50%;right:calc((100% - 2 * var(--fl-gap)) / 6 - 1px)"></b>
          <em></em>
        </div>

        <div class="hue-fl-lane hue-fl-lane--trunk" style="--c:<?= s($ramas['tronco']['color']) ?>" data-open>
          <div class="hue-fl-lane__head" style="cursor:default">
            <span class="hue-fl-lane__badge"><?= hue_fl_icon('book') ?></span>
            <span class="hue-fl-lane__txt"><span class="hue-fl-lane__title">Tronco común</span><span class="hue-fl-lane__desc">Todo confluye aquí: contabilidad, facturación, cobro y margen</span></span>
          </div>
          <div class="hue-fl-lane__body">
            <?php foreach (['contabilidad', 'facturacion', 'cobros', 'rentabilidad'] as $k) { echo $nodo($k, true); } ?>
          </div>
        </div>
      </div>

      <aside class="hue-fl-side">
        <div class="hue-fl-lane hue-fl-lane--side" style="--c:<?= s($ramas['transversal']['color']) ?>" data-open>
          <?= $ramaHead('transversal') ?>
          <div class="hue-fl-lane__body">
            <?php foreach (['almacen', 'equipos', 'vehiculos', 'app'] as $k) { echo $nodo($k); } ?>
          </div>
          <p class="hue-fl-side__note"><?= hue_fl_icon('swap', 'hue-fl-ico hue-fl-ico--sm') ?><span>Cada furgoneta es un subalmacén del principal: cada equipo está siempre localizado (almacén, furgoneta, cliente, compañero o devuelto).</span></p>
        </div>
      </aside>
    </div>
  </section>

  <section class="hue-fl-steps" aria-labelledby="hue-fl-steps-t">
    <div class="hue-fl-steps__head">
      <h2 id="hue-fl-steps-t">Cómo trabaja Grupo Huerta</h2>
      <p>Del encargo de la operadora al dinero en el banco, en cinco pasos.</p>
    </div>
    <ol class="hue-fl-steps__list">
      <?php foreach ($pasos as $p):
          $ext = $p['vista'] === '';
          $puede = $ext || tec_puede($p['vista'] . '.ver'); ?>
      <li class="hue-fl-step" style="--c:<?= s($p['color']) ?>">
        <div class="hue-fl-step__top"><span class="hue-fl-step__n"><?= (int) $p['n'] ?></span><span class="hue-fl-step__icon"><?= hue_fl_icon($p['icon']) ?></span></div>
        <h3><?= s($p['titulo']) ?></h3>
        <p><?= s($p['txt']) ?></p>
        <?php if ($ext): ?>
          <a class="hue-fl-step__cta" href="<?= s($facturacionUrl) ?>" hx-boost="false"><?= s($p['cta']) ?> (core) <?= hue_fl_icon('external') ?></a>
        <?php elseif ($puede): ?>
          <a class="hue-fl-step__cta" <?= tec_nav_attrs(tec_url($p['vista'])) ?>><?= s($p['cta']) ?> <?= hue_fl_icon('arrow') ?></a>
        <?php else: ?>
          <span class="hue-fl-step__cta" style="opacity:.5"><?= hue_fl_icon('lock') ?> Sin acceso</span>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
</div>
<?php tec_shared_js(); ?>
<script data-fragment-script="huerta-hue_flujo">
(function () {
    function esc(t) { var d = document.createElement('span'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function pinta(root, data) {
        root.querySelectorAll('[data-hue-fl-dato]').forEach(function (n) {
            var d = data[n.getAttribute('data-hue-fl-dato')];
            var tone = d && d.tone ? ' tone-' + d.tone : '';
            n.className = n.className.replace(/\s*tv-(ok|warn|bad)/g, '') + (d && d.tv ? ' tv-' + d.tv : '');
            if (!d) { n.innerHTML = '<span class="hue-fl-pair"><span class="hue-fl-v">—</span><span class="hue-fl-l">sin datos</span></span>'; return; }
            if (n.hasAttribute('data-hue-fl-compact')) { n.innerHTML = '<b>' + esc(d.v) + '</b>' + esc(d.l); return; }
            var h = '<span class="hue-fl-pair"><span class="hue-fl-v">' + esc(d.v) + '</span><span class="hue-fl-l">' + esc(d.l) + '</span></span>';
            if (d.v2 !== undefined && d.v2 !== null) { h += '<span class="hue-fl-pair hue-fl-pair--2' + tone + '"><span class="hue-fl-v2">' + esc(d.v2) + '</span><span class="hue-fl-l">' + esc(d.l2 || '') + '</span></span>'; }
            if (typeof d.p === 'number') { h += '<span class="hue-fl-bar"><i style="width:' + Math.max(0, Math.min(100, d.p)) + '%"></i></span>'; }
            n.innerHTML = h;
        });
    }
    function carga(root) {
        var live = root.querySelector('[data-hue-fl-live]'), at = root.querySelector('[data-hue-fl-at]');
        if (live) { live.classList.add('is-loading'); }
        var url = root.getAttribute('data-hue-fl-url');
        return fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.ok) { throw new Error((j && j.error) || 'error'); }
                pinta(root, j.data || {});
                if (at) { at.textContent = 'Cifras en vivo · ' + (j.hora || ''); }
                if (live) { live.classList.remove('is-loading'); }
            })
            .catch(function () {
                pinta(root, {});
                if (at) { at.textContent = 'No se pudieron cargar las cifras'; }
            });
    }
    function init() {
        var root = document.querySelector('[data-hue-fl]');
        if (!root || root.dataset.init === '1') { return; }
        root.dataset.init = '1';
        carga(root);
        var t = setInterval(function () {
            if (!document.body.contains(root)) { clearInterval(t); return; }
            if (!document.hidden) { carga(root); }
        }, 120000);
    }
    if (!window.__hueFlujoDelegado) {
        window.__hueFlujoDelegado = true;
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[data-hue-fl] [data-hue-fl-toggle]');
            if (b) {
                if (!window.matchMedia('(max-width: 760px)').matches) { return; }
                var lane = b.closest('.hue-fl-lane');
                var abrir = !lane.hasAttribute('data-open');
                if (abrir) { lane.setAttribute('data-open', ''); } else { lane.removeAttribute('data-open'); }
                b.setAttribute('aria-expanded', abrir ? 'true' : 'false');
                return;
            }
            var r = e.target.closest && e.target.closest('[data-hue-fl] [data-hue-fl-refresh]');
            if (r) { carga(r.closest('[data-hue-fl]')); }
        });
    }
    init();
})();
</script>
