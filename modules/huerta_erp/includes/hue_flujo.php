<?php
/**
 * Grupo Huerta ERP · Portada (mapa de proceso) y navegación agrupada.
 *
 *  - hue_fl_icon()        iconos SVG en línea (trazo Lucide) para la portada.
 *  - hue_fl_nodos()       nodo del organigrama → vista, rama, icono y texto.
 *  - hue_fl_datos()       cifras vivas de cada nodo (acción GET flujo_datos).
 *  - hue_nav_grupos()     pantallas agrupadas según el organigrama (sidebar).
 *
 * Todas las cifras van en try/catch individual: si la tabla o función de otra
 * área aún no existe, ese dato sale como «—» y el resto se pinta igual.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/hue_contabilidad.php';

if (defined('HUE_FLUJO_LOADED')) {
    return;
}
define('HUE_FLUJO_LOADED', 1);

/** Icono SVG en línea (trazo tipo Lucide). */
function hue_fl_icon(string $name, string $class = 'hue-fl-ico'): string
{
    static $p = [
        'network' => '<rect x="16" y="16" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="9" y="2" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3M12 12V8"/>',
        'cable' => '<path d="M4 9a2 2 0 0 1-2-2V5h6v2a2 2 0 0 1-2 2Z"/><path d="M3 5V3M7 5V3"/><path d="M19 15V6.5a3.5 3.5 0 0 0-7 0v11a3.5 3.5 0 0 1-7 0V9"/><path d="M17 21v-2M21 21v-2"/><path d="M22 19h-6v-2a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2Z"/>',
        'tower' => '<path d="M4.9 16.1C1 12.2 1 5.8 4.9 1.9"/><path d="M7.8 4.7a6.14 6.14 0 0 0-.8 7.5"/><circle cx="12" cy="9" r="2"/><path d="M16.2 4.8c2 2 2.26 5.11.8 7.47"/><path d="M19.1 1.9a9.96 9.96 0 0 1 0 14.1"/><path d="M9.5 18h5"/><path d="m8 22 4-11 4 11"/>',
        'hardhat' => '<path d="M2 18a1 1 0 0 0 1 1h18a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v2z"/><path d="M10 10V5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v5"/><path d="M4 15v-3a6 6 0 0 1 6-6"/><path d="M14 6a6 6 0 0 1 6 6v3"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/>',
        'scale' => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
        'hammer' => '<path d="m15 12-8.5 8.5a2.12 2.12 0 0 1-3-3L12 9"/><path d="M17.64 15 22 10.64"/><path d="m20.91 11.7-1.25-1.25c-.6-.6-.93-1.4-.93-2.25v-.86L16.01 4.6a5.56 5.56 0 0 0-3.94-1.64H9l.92.82A6.18 6.18 0 0 1 12 8.4v1.56l2 2h2.47l2.26 1.91"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'building' => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4M10 10h4M10 14h4M10 18h4"/>',
        'package' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
        'zap' => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
        'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'idcard' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h2M15 12h2M7 16h10"/>',
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'book' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'receipt' => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'coins' => '<circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/><path d="m16.71 13.88.7.71-2.82 2.82"/>',
        'trending' => '<path d="M22 7 13.5 15.5 8.5 10.5 2 17"/><path d="M16 7h6v6"/>',
        'warehouse' => '<path d="M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35Z"/><path d="M6 18h12M6 14h12"/><path d="M6 22V10h12v12"/>',
        'router' => '<rect x="2" y="14" width="20" height="8" rx="2"/><path d="M6.01 18H6M10.01 18H10M15 10v4"/><path d="M17.84 7.17a4 4 0 0 0-5.66 0"/><path d="M20.66 4.34a8 8 0 0 0-11.31 0"/>',
        'truck' => '<path d="M1 3h15v13H1zM16 8h4l3 3v5h-7"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
        'phone' => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
        'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4M12 16h4M8 11h.01M8 16h.01"/>',
        'map' => '<path d="M9 18l-6 3V6l6-3 6 3 6-3v15l-6 3-6-3z"/><path d="M9 3v15M15 6v15"/>',
        'arrow' => '<path d="M5 12h14M13 5l7 7-7 7"/>',
        'down' => '<path d="M12 5v14M5 13l7 7 7-7"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'external' => '<path d="M15 3h6v6M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'refresh' => '<path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/>',
        'swap' => '<path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
        'edit' => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'trash' => '<path d="M3 6h18M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
    ];
    $d = $p[$name] ?? $p['check'];
    return '<svg class="' . s($class) . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Ramas del organigrama: color y rótulo. */
function hue_fl_ramas(): array
{
    return [
        'fibra' => ['label' => 'Fibra', 'color' => '#0284c7', 'icon' => 'cable', 'desc' => 'Altas y averías para Teleco y Obremo'],
        'reformas' => ['label' => 'Reformas', 'color' => '#2563eb', 'icon' => 'hammer', 'desc' => 'Obras y averías Endesa / Teleco'],
        'admin' => ['label' => 'Administración', 'color' => '#dc2626', 'icon' => 'briefcase', 'desc' => 'Personas, nóminas y PRL'],
        'tronco' => ['label' => 'Economía', 'color' => '#1e3a8a', 'icon' => 'book', 'desc' => 'De la producción al margen'],
        'transversal' => ['label' => 'Almacén y vehículos', 'color' => '#d97706', 'icon' => 'warehouse', 'desc' => 'Da servicio a todas las ramas'],
    ];
}

/**
 * Nodos del mapa. key => [rama, título, subtítulo, vista destino, icono, secundario?, externo?]
 * La vista es la pantalla que abre el clic (nodo sin permiso: gris sin enlace).
 */
function hue_fl_nodos(): array
{
    return [
        // FIBRA
        'operadoras' => ['rama' => 'fibra', 'titulo' => 'Teleco / Obremo', 'sub' => 'Órdenes de las operadoras', 'vista' => 'tec_ordenes', 'icon' => 'tower'],
        'tecnicos' => ['rama' => 'fibra', 'titulo' => 'Técnicos', 'sub' => 'Equipo en campo y fichajes', 'vista' => 'tec_tecnicos', 'icon' => 'hardhat'],
        'produccion' => ['rama' => 'fibra', 'titulo' => 'Producción', 'sub' => 'Puntos y baremo', 'vista' => 'tec_produccion', 'icon' => 'chart'],
        'conciliacion' => ['rama' => 'fibra', 'titulo' => 'Conciliación', 'sub' => 'Liquidación de la operadora', 'vista' => 'tec_conciliacion', 'icon' => 'scale', 'secundario' => true],
        // REFORMAS
        'clientes' => ['rama' => 'reformas', 'titulo' => 'Clientes', 'sub' => 'Clientes y presupuestos', 'vista' => 'hue_clientes', 'icon' => 'users'],
        'obras' => ['rama' => 'reformas', 'titulo' => 'Obras', 'sub' => 'Proyectos en curso', 'vista' => 'hue_proyectos', 'icon' => 'building'],
        'materiales' => ['rama' => 'reformas', 'titulo' => 'Materiales', 'sub' => 'Pedidos a proveedores', 'vista' => 'hue_pedidos', 'icon' => 'package'],
        'averias' => ['rama' => 'reformas', 'titulo' => 'Averías Endesa · Teleco', 'sub' => 'Órdenes asignadas por la operadora', 'vista' => 'tec_reformas', 'icon' => 'zap', 'secundario' => true],
        // ADMINISTRACIÓN
        'rrhh' => ['rama' => 'admin', 'titulo' => 'RRHH', 'sub' => 'Plantilla y ausencias', 'vista' => 'hue_rrhh', 'icon' => 'idcard'],
        'nominas' => ['rama' => 'admin', 'titulo' => 'Nóminas', 'sub' => 'Coste de personal', 'vista' => 'hue_nominas', 'icon' => 'wallet'],
        'prl' => ['rama' => 'admin', 'titulo' => 'PRL / EPI', 'sub' => 'Formación y equipos de protección', 'vista' => 'hue_prl', 'icon' => 'shield'],
        'costehora' => ['rama' => 'admin', 'titulo' => 'Partes y coste/hora', 'sub' => 'Horas reales del fichador', 'vista' => 'hue_costes_mo', 'icon' => 'clock', 'secundario' => true],
        // TRONCO COMÚN
        'contabilidad' => ['rama' => 'tronco', 'titulo' => 'Contabilidad', 'sub' => 'Cuenta de resultados', 'vista' => 'hue_contabilidad', 'icon' => 'book'],
        'facturacion' => ['rama' => 'tronco', 'titulo' => 'Facturación', 'sub' => 'Emisión de facturas', 'vista' => '', 'icon' => 'receipt', 'externo' => true],
        'cobros' => ['rama' => 'tronco', 'titulo' => 'Cobros', 'sub' => 'Tesorería y vencimientos', 'vista' => 'hue_tesoreria', 'icon' => 'coins'],
        'rentabilidad' => ['rama' => 'tronco', 'titulo' => 'Rentabilidad', 'sub' => 'Por cliente, técnico y obra', 'vista' => 'tec_dashboard', 'icon' => 'trending'],
        // TRANSVERSAL
        'almacen' => ['rama' => 'transversal', 'titulo' => 'Almacén', 'sub' => 'Principal + una furgoneta por técnico', 'vista' => 'tec_almacen', 'icon' => 'warehouse'],
        'equipos' => ['rama' => 'transversal', 'titulo' => 'Equipos', 'sub' => 'Trazabilidad por nº de serie', 'vista' => 'tec_equipos', 'icon' => 'router'],
        'vehiculos' => ['rama' => 'transversal', 'titulo' => 'Vehículos', 'sub' => 'Flota, ITV y combustible', 'vista' => 'tec_vehiculos', 'icon' => 'truck'],
        'app' => ['rama' => 'transversal', 'titulo' => 'App del técnico', 'sub' => 'Producción y traspasos en campo', 'vista' => 'tec_mi_jornada', 'icon' => 'phone'],
    ];
}

/** Cifras de cabecera de cada rama (se rellenan con los mismos datos). */
function hue_fl_rama_dato(): array
{
    return ['fibra' => 'rama_fibra', 'reformas' => 'rama_reformas', 'admin' => 'rama_admin'];
}

/**
 * Cifras vivas de todos los nodos.
 * @return array<string, array{v:string,l:string,v2?:string,l2?:string,tone?:string,p?:int}>
 */
function hue_fl_datos(PDO $pdo): array
{
    $hoy = tec_today();
    $mes = substr($hoy, 0, 7);
    [$mIni, $mFin] = [$mes . '-01', $mes . '-31 23:59:59'];
    $out = [];
    $n = static function (string $sql, array $p = []) use ($pdo): float {
        $st = $pdo->prepare($sql);
        $st->execute($p);
        return (float) ($st->fetchColumn() ?: 0);
    };
    $eur = static fn(float $cents): string => number_format($cents / 100, 0, ',', '.') . ' €';
    $num = static fn(float $v, int $d = 0): string => number_format($v, $d, ',', '.');
    $try = static function (string $key, callable $fn) use (&$out): void {
        try {
            $r = $fn();
            if (is_array($r)) {
                $out[$key] = $r;
            }
        } catch (Throwable $e) {
            $out[$key] = ['v' => '—', 'l' => 'sin datos'];
        }
    };

    // ── FIBRA ────────────────────────────────────────────────────────────────
    $try('rama_fibra', function () use ($n, $hoy, $num) {
        $tot = $n("SELECT COUNT(*) FROM tec_ordenes WHERE linea = 'fibra' AND fecha = ?", [$hoy]);
        $ok = $n("SELECT COUNT(*) FROM tec_ordenes WHERE linea = 'fibra' AND fecha = ? AND estado IN ('realizado', 'certificada')", [$hoy]);
        return ['v' => $num($ok) . ' / ' . $num($tot), 'l' => 'cerradas hoy', 'p' => $tot > 0 ? (int) round($ok * 100 / $tot) : 0];
    });
    $try('operadoras', function () use ($n, $hoy, $num) {
        $ops = $n("SELECT COUNT(*) FROM tec_operadoras WHERE activo = 1 AND linea IN ('fibra', 'ambas')");
        $abiertas = $n("SELECT COUNT(*) FROM tec_ordenes WHERE linea = 'fibra' AND fecha = ? AND estado IN ('pendiente', 'citada', 'en_curso', 'en_espera')", [$hoy]);
        return ['v' => $num($abiertas), 'l' => 'órdenes abiertas hoy', 'v2' => $num($ops), 'l2' => 'operadoras'];
    });
    $try('tecnicos', function () use ($pdo, $num) {
        $tecs = $pdo->query("SELECT id, user_id FROM tec_tecnicos WHERE estado = 'activo'")->fetchAll(PDO::FETCH_ASSOC);
        $total = count($tecs);
        $fich = 0;
        $uids = array_values(array_filter(array_map(static fn($t) => (int) $t['user_id'], $tecs)));
        if ($uids !== [] && function_exists('tec_fichador_estado_hoy') === false && is_file(__DIR__ . '/tec_fichador.php')) {
            require_once __DIR__ . '/tec_fichador.php';
        }
        if ($uids !== [] && function_exists('tec_fichador_estado_hoy')) {
            foreach (tec_fichador_estado_hoy($pdo, $uids) as $e) {
                if (($e['estado'] ?? 'sin_fichar') !== 'sin_fichar') {
                    $fich++;
                }
            }
        }
        return ['v' => $num($fich) . ' / ' . $num($total), 'l' => 'fichados hoy', 'p' => $total > 0 ? (int) round($fich * 100 / $total) : 0,
            'tone' => $total > 0 && $fich < $total * 0.6 ? 'warn' : 'ok'];
    });
    $try('produccion', function () use ($n, $mIni, $mFin, $num, $eur) {
        $pts = $n("SELECT SUM(p.puntos) FROM tec_produccion p LEFT JOIN tec_actividades a ON a.id = p.actividad_id WHERE p.fecha BETWEEN ? AND ? AND p.estado <> 'rechazado' AND (a.linea IS NULL OR a.linea <> 'reformas')", [$mIni, $mFin]);
        $imp = $n("SELECT SUM(p.importe_cents) FROM tec_produccion p LEFT JOIN tec_actividades a ON a.id = p.actividad_id WHERE p.fecha BETWEEN ? AND ? AND p.estado <> 'rechazado' AND (a.linea IS NULL OR a.linea <> 'reformas')", [$mIni, $mFin]);
        return ['v' => $num($pts, 0), 'l' => 'puntos este mes', 'v2' => $eur($imp), 'l2' => 'producido'];
    });
    $try('conciliacion', function () use ($n, $num) {
        $pend = $n("SELECT COUNT(*) FROM tec_produccion WHERE estado = 'pendiente'");
        return ['v' => $num($pend), 'l' => 'líneas por validar', 'tone' => $pend > 0 ? 'warn' : 'ok'];
    });

    // ── REFORMAS ─────────────────────────────────────────────────────────────
    $try('rama_reformas', function () use ($n, $num) {
        $obras = $n("SELECT COUNT(*) FROM hue_obras WHERE estado = 'ejecucion'");
        $av = $n("SELECT COUNT(*) FROM tec_ordenes WHERE linea = 'reformas' AND estado IN ('pendiente', 'citada', 'en_curso', 'en_espera', 'reprogramada')");
        return ['v' => $num($obras + $av), 'l' => 'trabajos abiertos'];
    });
    $try('clientes', function () use ($n, $num) {
        $cli = $n('SELECT COUNT(DISTINCT client_id) FROM hue_obras');
        $pre = $n("SELECT COUNT(*) FROM hue_presupuestos WHERE estado IN ('borrador', 'enviado')");
        return ['v' => $num($pre), 'l' => 'presupuestos abiertos', 'v2' => $num($cli), 'l2' => 'clientes con obra'];
    });
    $try('obras', function () use ($n, $num) {
        $ej = $n("SELECT COUNT(*) FROM hue_obras WHERE estado = 'ejecucion'");
        $pl = $n("SELECT COUNT(*) FROM hue_obras WHERE estado = 'planificacion'");
        return ['v' => $num($ej), 'l' => 'en ejecución', 'v2' => $num($pl), 'l2' => 'en planificación'];
    });
    $try('materiales', function () use ($n, $num, $eur) {
        $ped = $n("SELECT COUNT(*) FROM hue_pedidos WHERE estado IN ('borrador', 'enviado')");
        $imp = $n("SELECT SUM(importe) FROM hue_pedidos WHERE estado IN ('borrador', 'enviado')");
        return ['v' => $num($ped), 'l' => 'pedidos en curso', 'v2' => $eur($imp * 100), 'l2' => 'comprometido'];
    });
    $try('averias', function () use ($n, $num, $pdo) {
        $ab = $n("SELECT COUNT(*) FROM tec_ordenes WHERE linea = 'reformas' AND estado IN ('pendiente', 'citada', 'en_curso', 'en_espera', 'reprogramada')");
        $venc = $n("SELECT COUNT(*) FROM tec_ordenes WHERE linea = 'reformas' AND estado IN ('pendiente', 'citada', 'en_curso', 'en_espera', 'reprogramada') AND sla_resolucion_at IS NOT NULL AND sla_resolucion_at < ?", [tec_now()]);
        return ['v' => $num($ab), 'l' => 'abiertas', 'v2' => $num($venc), 'l2' => 'fuera de SLA', 'tone' => $venc > 0 ? 'bad' : 'ok'];
    });

    // ── ADMINISTRACIÓN ───────────────────────────────────────────────────────
    $try('rama_admin', function () use ($n, $num) {
        $t = $n("SELECT COUNT(*) FROM tec_tecnicos WHERE estado <> 'baja'");
        $w = 0.0;
        try {
            $w = $n("SELECT COUNT(*) FROM hue_trabajadores WHERE estado = 'activo'");
        } catch (Throwable $e) {
        }
        return ['v' => $num(max($t, $w)), 'l' => 'personas en plantilla'];
    });
    $try('rrhh', function () use ($n, $num, $hoy) {
        $act = $n("SELECT COUNT(*) FROM hue_trabajadores WHERE estado = 'activo'");
        $aus = $n('SELECT COUNT(*) FROM hue_ausencias WHERE fecha_inicio <= ? AND fecha_fin >= ?', [$hoy, $hoy]);
        return ['v' => $num($act), 'l' => 'trabajadores activos', 'v2' => $num($aus), 'l2' => 'ausentes hoy'];
    });
    $try('nominas', function () use ($pdo, $mes, $eur) {
        $v = hue_conta_nominas_mes($pdo, $mes);
        $l = 'coste del mes';
        if ($v === null) {
            $ant = (new DateTimeImmutable($mes . '-01'))->modify('-1 month')->format('Y-m');
            $v = hue_conta_nominas_mes($pdo, $ant);
            $l = 'nóminas ' . hue_conta_meses_nombre()[(int) substr($ant, 5, 2)] . ' (coste empresa)';
        }
        if ($v === null) {
            $v = (int) $pdo->query("SELECT COALESCE(SUM(coste_mensual_cents), 0) FROM tec_tecnicos WHERE estado <> 'baja' AND modalidad_pago <> 'destajo'")->fetchColumn();
            $l = 'coste mensual (fichas)';
        }
        return ['v' => $eur((float) $v), 'l' => $l];
    });
    $try('prl', function () use ($n, $num, $hoy) {
        $cad = $n("SELECT COUNT(*) FROM hue_prl WHERE estado = 'caducada' OR (fecha_caducidad IS NOT NULL AND fecha_caducidad <> '' AND fecha_caducidad < ?)", [$hoy]);
        $prox = (new DateTimeImmutable($hoy))->modify('+30 days')->format('Y-m-d');
        $epi = 0.0;
        try {
            $epi = $n("SELECT COUNT(*) FROM tec_asignaciones WHERE estado = 'entregado' AND fecha_caducidad IS NOT NULL AND fecha_caducidad <= ?", [$prox]);
        } catch (Throwable $e) {
        }
        return ['v' => $num($cad), 'l' => 'formaciones caducadas', 'v2' => $num($epi), 'l2' => 'EPI por renovar', 'tone' => ($cad + $epi) > 0 ? 'warn' : 'ok'];
    });
    $try('costehora', function () use ($n, $mIni, $mFin, $num) {
        $h = $n('SELECT SUM(horas) FROM hue_partes WHERE fecha BETWEEN ? AND ?', [$mIni, $mFin]);
        $pend = $n("SELECT COUNT(*) FROM hue_partes WHERE estado = 'pendiente'");
        return ['v' => $num($h, 0) . ' h', 'l' => 'en partes este mes', 'v2' => $num($pend), 'l2' => 'partes por validar'];
    });

    // ── TRONCO ECONÓMICO ─────────────────────────────────────────────────────
    $conta = null;
    try {
        $conta = hue_conta_mes($pdo, $mes);
    } catch (Throwable $e) {
        $conta = null;
    }
    $try('contabilidad', function () use ($conta, $eur) {
        if ($conta === null) {
            throw new RuntimeException('sin contabilidad');
        }
        return ['v' => $eur((float) $conta['ingresos']), 'l' => 'ingresos del mes', 'v2' => $eur((float) $conta['gastos']), 'l2' => 'gastos'];
    });
    $try('facturacion', function () use ($n, $eur, $num) {
        $pend = $n("SELECT COUNT(*) FROM hue_certificaciones WHERE estado = 'emitida'");
        $imp = $n("SELECT SUM(importe) FROM hue_certificaciones WHERE estado = 'emitida'");
        return ['v' => $eur($imp * 100), 'l' => 'certificado sin facturar', 'v2' => $num($pend), 'l2' => 'certificaciones'];
    });
    $try('cobros', function () use ($n, $eur, $hoy) {
        $pend = $n("SELECT SUM(importe) FROM hue_tesoreria WHERE tipo = 'cobro' AND estado IN ('previsto', 'vencido')");
        $venc = $n("SELECT SUM(importe) FROM hue_tesoreria WHERE tipo = 'cobro' AND (estado = 'vencido' OR (estado = 'previsto' AND fecha_prevista < ?))", [$hoy]);
        return ['v' => $eur($pend * 100), 'l' => 'pendiente de cobro', 'v2' => $eur($venc * 100), 'l2' => 'vencido', 'tone' => $venc > 0 ? 'bad' : 'ok'];
    });
    $try('rentabilidad', function () use ($conta, $eur) {
        if ($conta === null) {
            throw new RuntimeException('sin contabilidad');
        }
        $m = $conta['margen'];
        $t = $m === null ? 'neutral' : ($m < 0 ? 'bad' : ($m < 10 ? 'warn' : 'ok'));
        return ['v' => $m === null ? '—' : number_format((float) $m, 1, ',', '.') . ' %', 'l' => 'margen del mes', 'v2' => $eur((float) $conta['resultado']), 'l2' => 'resultado', 'tone' => $t, 'tv' => $t];
    });

    // ── TRANSVERSAL ──────────────────────────────────────────────────────────
    $try('almacen', function () use ($n, $num) {
        $bajo = $n('SELECT COUNT(*) FROM (SELECT a.id FROM tec_articulos a JOIN tec_stock s ON s.articulo_id = a.id WHERE a.activo = 1 AND a.stock_minimo IS NOT NULL AND a.stock_minimo > 0 GROUP BY a.id, a.stock_minimo HAVING SUM(s.cantidad) < a.stock_minimo) x');
        $furg = $n("SELECT COUNT(*) FROM tec_almacenes WHERE tipo = 'furgoneta'");
        return ['v' => $num($furg), 'l' => 'furgonetas-almacén', 'v2' => $num($bajo), 'l2' => 'bajo mínimo', 'tone' => $bajo > 0 ? 'warn' : 'ok'];
    });
    $try('equipos', function () use ($n, $num) {
        $furg = $n("SELECT COUNT(*) FROM tec_equipos WHERE estado = 'en_furgoneta'");
        $av = $n("SELECT COUNT(*) FROM tec_equipos WHERE estado = 'averiado'");
        return ['v' => $num($furg), 'l' => 'en furgonetas', 'v2' => $num($av), 'l2' => 'averiados'];
    });
    $try('vehiculos', function () use ($n, $num, $hoy) {
        $act = $n("SELECT COUNT(*) FROM tec_vehiculos WHERE estado <> 'baja'");
        $lim = (new DateTimeImmutable($hoy))->modify('+30 days')->format('Y-m-d');
        $itv = $n("SELECT COUNT(*) FROM tec_vehiculos WHERE estado <> 'baja' AND ((itv_fecha IS NOT NULL AND itv_fecha <> '' AND itv_fecha <= ?) OR (seguro_fecha IS NOT NULL AND seguro_fecha <> '' AND seguro_fecha <= ?))", [$lim, $lim]);
        return ['v' => $num($act), 'l' => 'vehículos activos', 'v2' => $num($itv), 'l2' => 'ITV/seguro en 30 días', 'tone' => $itv > 0 ? 'warn' : 'ok'];
    });
    $try('app', function () use ($n, $num, $hoy) {
        $prod = $n("SELECT COUNT(*) FROM tec_produccion WHERE origen = 'app' AND fecha = ?", [$hoy]);
        $tras = $n("SELECT COUNT(*) FROM tec_movimientos WHERE tipo = 'traspaso_tecnico' AND estado = 'pendiente'");
        return ['v' => $num($prod), 'l' => 'registros desde la app hoy', 'v2' => $num($tras), 'l2' => 'traspasos por aceptar'];
    });

    return $out;
}

/**
 * Pantallas del módulo agrupadas según el organigrama (sidebar y accesos).
 * Cada enlace: [vista, título, icono Lucide]. La vista vacía + 'externo' = core.
 */
function hue_nav_grupos(): array
{
    return [
        ['titulo' => 'Fibra', 'color' => '#38bdf8', 'links' => [
            ['tec_control', 'Centro de control', 'map'],
            ['tec_ordenes', 'Órdenes de fibra', 'list-checks'],
            ['tec_produccion', 'Producción y puntos', 'bar-chart-3'],
            ['tec_conciliacion', 'Conciliación operadoras', 'scale'],
            ['tec_tecnicos', 'Técnicos', 'hard-hat'],
            ['tec_horarios', 'Horarios y guardias', 'calendar-clock'],
        ]],
        ['titulo' => 'Reformas', 'color' => '#60a5fa', 'links' => [
            ['hue_clientes', 'Clientes', 'users'],
            ['hue_presupuestos', 'Presupuestos', 'file-text'],
            ['hue_proyectos', 'Obras', 'building-2'],
            ['tec_reformas', 'Reformas y averías', 'zap'],
            ['hue_proveedores', 'Proveedores', 'truck'],
            ['hue_tarifas', 'Tarifas', 'tags'],
            ['hue_pedidos', 'Pedidos', 'shopping-cart'],
        ]],
        ['titulo' => 'Administración', 'color' => '#f87171', 'links' => [
            ['hue_rrhh', 'RRHH panel', 'id-card'],
            ['hue_trabajadores', 'Trabajadores', 'contact'],
            ['hue_nominas', 'Nóminas', 'wallet'],
            ['hue_partes', 'Partes', 'clipboard-list'],
            ['hue_costes_mo', 'Coste/hora', 'timer'],
            ['hue_ausencias', 'Ausencias', 'calendar-x'],
            ['hue_prl', 'PRL / EPI', 'shield-check'],
        ]],
        ['titulo' => 'Almacén y vehículos', 'color' => '#fbbf24', 'links' => [
            ['tec_almacen', 'Almacén', 'warehouse'],
            ['tec_equipos', 'Equipos', 'router'],
            ['tec_vehiculos', 'Vehículos', 'car'],
        ]],
        ['titulo' => 'Contabilidad', 'color' => '#a5b4fc', 'links' => [
            ['hue_contabilidad', 'Contabilidad', 'book-open'],
            ['hue_finanzas', 'Control financiero', 'line-chart'],
            ['hue_certificaciones', 'Certificaciones', 'file-check'],
            ['hue_facturas_proveedor', 'Facturas proveedor', 'file-input'],
            ['', 'Facturación (core)', 'receipt', 'externo'],
        ]],
        ['titulo' => 'Cobros', 'color' => '#a5b4fc', 'links' => [
            ['hue_tesoreria', 'Tesorería', 'coins'],
        ]],
        ['titulo' => 'Rentabilidad', 'color' => '#a5b4fc', 'links' => [
            ['tec_dashboard', 'Dashboard gerencial', 'trending-up'],
        ]],
        ['titulo' => 'Campo', 'color' => '#34d399', 'links' => [
            ['tec_mi_jornada', 'Mi jornada', 'smartphone'],
        ]],
        ['titulo' => 'Ajustes', 'color' => '#94a3b8', 'links' => [
            ['tec_ajustes', 'Ajustes técnicos', 'sliders-horizontal'],
            ['hue_config', 'Configuración', 'settings'],
        ]],
    ];
}
