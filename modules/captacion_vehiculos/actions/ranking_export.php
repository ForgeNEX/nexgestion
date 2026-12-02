<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · ranking_export — exporta el ranking de comerciales.
 *
 * POST desde el menú Exportar de capt_ranking:
 *  - periodo: por mes, por año, por rango de fechas (cv_export_period) o
 *    «filtros actuales de la pantalla» (los hidden desde/hasta que viajan con
 *    el formulario);
 *  - filtros activos: plataforma de origen (plat) y tipo de captación (tipo);
 *  - selección de columnas (`cols[]`; sin ella se exportan todas).
 *
 * Excel = XLSX real y PDF = cv_pdf_shell, ambos a través de cv_export_emit.
 * Emite su propio body y hace `return;` (no-array), como exige el contrato del
 * router.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ranking.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

if (!function_exists('cv_ranking_datos')) {
    /**
     * Agregación del ranking por comercial. Copia deliberada de la que usa
     * views/ranking.php (protegida por function_exists: si ambos ficheros
     * entran en la misma petición, la primera definición manda y los números
     * de pantalla y de la exportación no se pueden desviar).
     *
     * $f: ['ini' => 'Y-m-d'|null, 'fin' => 'Y-m-d'|null, 'plat' => clave|'', 'tipo' => clave|'']
     */
    function cv_ranking_datos(PDO $pdo, array $f): array {
        $ini   = ($f['ini'] ?? '') !== '' ? (string)$f['ini'] : null;
        $fin   = ($f['fin'] ?? '') !== '' ? (string)$f['fin'] : null;
        $iniDT = $ini !== null ? $ini . ' 00:00:00' : null;
        $finDT = $fin !== null ? $fin . ' 23:59:59' : null;

        $where = 'c.deleted_at IS NULL'; $params = [];
        if (($f['plat'] ?? '') !== '') { $where .= ' AND c.plataforma = ?';       $params[] = (string)$f['plat']; }
        if (($f['tipo'] ?? '') !== '') { $where .= ' AND c.tipo_adquisicion = ?'; $params[] = (string)$f['tipo']; }

        $enRango = function ($valor) use ($iniDT, $finDT): bool {
            $v = trim((string)$valor);
            if ($v === '') return false;
            if ($iniDT !== null && $v < $iniDT) return false;
            if ($finDT !== null && $v > $finDT) return false;
            return true;
        };

        $diasSinContacto = max(1, (int)cv_setting_get('cv_dias_sin_contacto_tarea', 7));
        $limiteContacto  = date('Y-m-d H:i:s', (strtotime(cv_now()) ?: time()) - $diasSinContacto * 86400);

        $st = $pdo->prepare("SELECT c.id, c.comercial_id, c.comercial_nombre, c.comercial_anterior_id, c.estado,
                                    c.precio_pedido, c.valoracion_interna, c.precio_venta_estimado, c.precio_final,
                                    c.coste_reacond, c.created_at, c.updated_at, c.archivado_en, c.archivado_tipo,
                                    c.reactivada_en, c.ultimo_contacto_at
                               FROM cv_captaciones c WHERE $where");
        $st->execute($params);

        $filas = [];
        $bucket = function (int $cid, string $nombre = '') use (&$filas): int {
            if (!isset($filas[$cid])) {
                $filas[$cid] = [
                    'comercial_id' => $cid,
                    'comercial'    => $nombre !== '' ? $nombre : ($cid > 0 ? cv_user_name($cid) : 'Sin asignar'),
                    'creadas' => 0, 'compradas' => 0, 'rechazadas' => 0, 'importe' => 0.0,
                    'margen_sum' => 0.0, 'margen_n' => 0, 'compra_base' => 0.0,
                    'dias_sum' => 0, 'dias_n' => 0,
                    'sin_contacto' => 0, 'archivadas' => 0, 'reactivadas' => 0, 'duplicados' => 0,
                    // Actividad comercial del periodo (v1.5.0)
                    'llamadas' => 0, 'contestadas' => 0, 'whatsapps' => 0, 'emails' => 0,
                    'seg_hechos' => 0, 'interesados' => 0, 'citas' => 0, 'contratos' => 0,
                    'dur_sum' => 0, 'dur_n' => 0,
                ];
            } elseif ($nombre !== '' && $filas[$cid]['comercial'] === 'Usuario #' . $cid) {
                $filas[$cid]['comercial'] = $nombre;
            }
            return $cid;
        };

        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $cid = (int)($c['comercial_id'] ?? 0);
            $bucket($cid, trim((string)($c['comercial_nombre'] ?? '')));
            $estado    = (string)($c['estado'] ?? '');
            $archivada = trim((string)($c['archivado_en'] ?? '')) !== '';

            if ($enRango($c['created_at'])) $filas[$cid]['creadas']++;

            if ($estado === 'comprada' && $enRango($c['updated_at'])) {
                $filas[$cid]['compradas']++;
                $filas[$cid]['importe'] += (float)($c['precio_final'] ?? 0);
                $m = cv_margen($c);
                if ($m !== null) {
                    $filas[$cid]['margen_sum'] += $m;
                    $filas[$cid]['margen_n']++;
                    $base = $c['precio_final'] !== null && $c['precio_final'] !== ''
                        ? (float)$c['precio_final']
                        : ($c['valoracion_interna'] !== null && $c['valoracion_interna'] !== ''
                            ? (float)$c['valoracion_interna'] : (float)($c['precio_pedido'] ?? 0));
                    $filas[$cid]['compra_base'] += $base;
                }
                $t1 = strtotime((string)$c['created_at']);
                $t2 = strtotime((string)$c['updated_at']);
                if ($t1 && $t2 && $t2 >= $t1) {
                    $filas[$cid]['dias_sum'] += (int)floor(($t2 - $t1) / 86400);
                    $filas[$cid]['dias_n']++;
                }
            }

            if ($estado === 'rechazada' && $enRango($c['updated_at'])) $filas[$cid]['rechazadas']++;

            if (!$archivada && !in_array($estado, ['comprada', 'rechazada', 'archivada', 'liberada'], true)) {
                $ref = trim((string)($c['ultimo_contacto_at'] ?? '')) !== ''
                    ? (string)$c['ultimo_contacto_at'] : (string)($c['created_at'] ?? '');
                if ($ref !== '' && $ref < $limiteContacto) $filas[$cid]['sin_contacto']++;
            }

            if ((string)($c['archivado_tipo'] ?? '') === 'auto' && $enRango($c['archivado_en'])) {
                $filas[$cid]['archivadas']++;
            }

            $ant = (int)($c['comercial_anterior_id'] ?? 0);
            if ($ant > 0 && $ant !== $cid && $enRango($c['reactivada_en'])) {
                $bucket($ant);
                $filas[$ant]['reactivadas']++;
            }
        }

        try {
            $wd = "d.resultado = 'bloqueado'"; $pd = [];
            if ($iniDT !== null) { $wd .= ' AND d.created_at >= ?'; $pd[] = $iniDT; }
            if ($finDT !== null) { $wd .= ' AND d.created_at <= ?'; $pd[] = $finDT; }
            $sd = $pdo->prepare("SELECT d.usuario_id, d.usuario, COUNT(*) AS n FROM cv_duplicados d
                                  WHERE $wd GROUP BY d.usuario_id, d.usuario");
            $sd->execute($pd);
            foreach ($sd->fetchAll(PDO::FETCH_ASSOC) ?: [] as $d) {
                $uid = (int)($d['usuario_id'] ?? 0);
                if ($uid <= 0) continue;
                $bucket($uid, trim((string)($d['usuario'] ?? '')));
                $filas[$uid]['duplicados'] += (int)$d['n'];
            }
        } catch (Throwable $e) { /* cv_duplicados aún sin datos */ }

        // ── Actividad comercial del periodo (v1.5.0) ────────────────────────
        // Contactos: se imputan al USUARIO que los registró (cv_contactos.usuario_id),
        // respetando los filtros de plataforma/tipo de la captación.
        //  - llamadas    → tipo 'llamada';
        //  - contestadas → llamadas con resultado ≠ 'no_contesta';
        //  - interesados → contactos (de cualquier tipo) con resultado 'interesado';
        //  - citas       → CRITERIO ÚNICO: contactos con resultado 'cita_agendada'
        //    (no se mezcla con el estado `cita` para no contar dos veces la misma cita);
        //  - duración media → AVG de duracion_seg sobre las llamadas que la registran.
        try {
            $wc = 'c.deleted_at IS NULL'; $pc = [];
            if (($f['plat'] ?? '') !== '') { $wc .= ' AND c.plataforma = ?';       $pc[] = (string)$f['plat']; }
            if (($f['tipo'] ?? '') !== '') { $wc .= ' AND c.tipo_adquisicion = ?'; $pc[] = (string)$f['tipo']; }
            if ($iniDT !== null) { $wc .= ' AND ct.fecha >= ?'; $pc[] = $iniDT; }
            if ($finDT !== null) { $wc .= ' AND ct.fecha <= ?'; $pc[] = $finDT; }
            $sc = $pdo->prepare("SELECT ct.usuario_id, ct.usuario, ct.tipo, ct.resultado, ct.duracion_seg
                                   FROM cv_contactos ct JOIN cv_captaciones c ON c.id = ct.captacion_id
                                  WHERE $wc");
            $sc->execute($pc);
            foreach ($sc->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ct) {
                $uid = (int)($ct['usuario_id'] ?? 0);
                if ($uid <= 0) continue;
                $bucket($uid, trim((string)($ct['usuario'] ?? '')));
                $tipoCt = (string)($ct['tipo'] ?? '');
                $resCt  = (string)($ct['resultado'] ?? '');
                if ($tipoCt === 'llamada') {
                    $filas[$uid]['llamadas']++;
                    if ($resCt !== 'no_contesta') $filas[$uid]['contestadas']++;
                    $dur = (int)($ct['duracion_seg'] ?? 0);
                    if ($dur > 0) { $filas[$uid]['dur_sum'] += $dur; $filas[$uid]['dur_n']++; }
                } elseif ($tipoCt === 'whatsapp') { $filas[$uid]['whatsapps']++; }
                elseif ($tipoCt === 'email')     { $filas[$uid]['emails']++; }
                if ($resCt === 'interesado')     $filas[$uid]['interesados']++;
                if ($resCt === 'cita_agendada')  $filas[$uid]['citas']++;
            }
        } catch (Throwable $e) { /* cv_contactos sin columnas v1.5.0 aún */ }

        // Seguimientos hechos: completados en el periodo. Se imputan al COMERCIAL
        // de la captación (el seguimiento es suyo aunque lo cierre un admin).
        try {
            $ws = "c.deleted_at IS NULL AND s.estado = 'hecho'"; $ps = [];
            if (($f['plat'] ?? '') !== '') { $ws .= ' AND c.plataforma = ?';       $ps[] = (string)$f['plat']; }
            if (($f['tipo'] ?? '') !== '') { $ws .= ' AND c.tipo_adquisicion = ?'; $ps[] = (string)$f['tipo']; }
            if ($iniDT !== null) { $ws .= ' AND s.completado_en >= ?'; $ps[] = $iniDT; }
            if ($finDT !== null) { $ws .= ' AND s.completado_en <= ?'; $ps[] = $finDT; }
            $ss = $pdo->prepare("SELECT c.comercial_id, c.comercial_nombre, COUNT(*) AS n
                                   FROM cv_seguimientos s JOIN cv_captaciones c ON c.id = s.captacion_id
                                  WHERE $ws GROUP BY c.comercial_id, c.comercial_nombre");
            $ss->execute($ps);
            foreach ($ss->fetchAll(PDO::FETCH_ASSOC) ?: [] as $sg) {
                $uid = (int)($sg['comercial_id'] ?? 0);
                if ($uid <= 0) continue;
                $bucket($uid, trim((string)($sg['comercial_nombre'] ?? '')));
                $filas[$uid]['seg_hechos'] += (int)$sg['n'];
            }
        } catch (Throwable $e) { /* cv_seguimientos aún sin crear */ }

        // Contratos firmados: cambios de estado → 'contrato_firmado' registrados
        // en cv_auditoria (tipo 'estado') dentro del periodo, por quien lo hizo.
        // La auditoría guarda la ETIQUETA legible del estado (cv_estado_cambiar),
        // así que se acepta la clave (siembras/datos antiguos) O la etiqueta actual.
        try {
            $wa = "a.tipo = 'estado' AND a.valor_nuevo IN (?, ?) AND c.deleted_at IS NULL";
            $pa = ['contrato_firmado', cv_opt_label('estado', 'contrato_firmado')];
            if (($f['plat'] ?? '') !== '') { $wa .= ' AND c.plataforma = ?';       $pa[] = (string)$f['plat']; }
            if (($f['tipo'] ?? '') !== '') { $wa .= ' AND c.tipo_adquisicion = ?'; $pa[] = (string)$f['tipo']; }
            if ($iniDT !== null) { $wa .= ' AND a.created_at >= ?'; $pa[] = $iniDT; }
            if ($finDT !== null) { $wa .= ' AND a.created_at <= ?'; $pa[] = $finDT; }
            $sa = $pdo->prepare("SELECT a.usuario_id, a.usuario, COUNT(*) AS n
                                   FROM cv_auditoria a JOIN cv_captaciones c ON c.id = a.captacion_id
                                  WHERE $wa GROUP BY a.usuario_id, a.usuario");
            $sa->execute($pa);
            foreach ($sa->fetchAll(PDO::FETCH_ASSOC) ?: [] as $au) {
                $uid = (int)($au['usuario_id'] ?? 0);
                if ($uid <= 0) continue;
                $bucket($uid, trim((string)($au['usuario'] ?? '')));
                $filas[$uid]['contratos'] += (int)$au['n'];
            }
        } catch (Throwable $e) { /* auditoría sin datos */ }

        // Derivadas
        foreach ($filas as $cid => $r) {
            $filas[$cid]['tasa']         = $r['creadas'] > 0 ? round($r['compradas'] * 100 / $r['creadas'], 1) : 0.0;
            $filas[$cid]['margen']       = $r['margen_n'] > 0 ? $r['margen_sum'] / $r['margen_n'] : null;
            $filas[$cid]['margen_pct']   = $r['compra_base'] > 0 ? round($r['margen_sum'] * 100 / $r['compra_base'], 1) : null;
            $filas[$cid]['dias']         = $r['dias_n'] > 0 ? (int)round($r['dias_sum'] / $r['dias_n']) : null;
            $filas[$cid]['pct_contacto'] = $r['llamadas'] > 0 ? round($r['contestadas'] * 100 / $r['llamadas'], 1) : null;
            $filas[$cid]['dur_media']    = $r['dur_n'] > 0 ? (int)round($r['dur_sum'] / $r['dur_n']) : null;
        }

        // Fuera los comerciales sin ninguna actividad en el periodo.
        $filas = array_filter($filas, function (array $r): bool {
            return $r['creadas'] || $r['compradas'] || $r['rechazadas'] || $r['sin_contacto']
                || $r['archivadas'] || $r['reactivadas'] || $r['duplicados']
                || $r['llamadas'] || $r['whatsapps'] || $r['emails'] || $r['seg_hechos']
                || $r['interesados'] || $r['citas'] || $r['contratos'];
        });
        return array_values($filas);
    }
}

// ── Periodo: mes / año / rango, o los filtros de la pantalla ────────────────
[$pFrom, $pTo, $pDesc] = cv_export_period($_POST);
$desde = trim((string)($_POST['desde'] ?? ''));
$hasta = trim((string)($_POST['hasta'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = '';

$filtrosTxt = [];
if ($pFrom !== null || $pTo !== null) {
    $ini = $pFrom; $fin = $pTo;
    $filtrosTxt[] = $pDesc;
} else {
    $ini = $desde !== '' ? $desde : null;
    $fin = $hasta !== '' ? $hasta : null;
    $filtrosTxt[] = ($ini === null && $fin === null)
        ? 'Todo el histórico'
        : 'Del ' . ($ini !== null ? cv_date_es($ini) : 'principio') . ' al ' . ($fin !== null ? cv_date_es($fin) : cv_date_es(cv_today()));
}

$plat = trim((string)($_POST['plat'] ?? ''));
$tipo = trim((string)($_POST['tipo'] ?? ''));
if ($plat !== '' && !isset(cv_opciones('plataforma', true)[$plat]))       $plat = '';
if ($tipo !== '' && !isset(cv_opciones('tipo_adquisicion', true)[$tipo])) $tipo = '';
if ($plat !== '') $filtrosTxt[] = 'Plataforma: ' . cv_opt_label('plataforma', $plat);
if ($tipo !== '') $filtrosTxt[] = 'Tipo: ' . cv_opt_label('tipo_adquisicion', $tipo);

$filas = cv_ranking_datos($pdo, ['ini' => $ini, 'fin' => $fin, 'plat' => $plat, 'tipo' => $tipo]);
usort($filas, fn(array $a, array $b) => (int)$b['compradas'] <=> (int)$a['compradas']);

// ── Selección de columnas (clave => [etiqueta, callable]) ───────────────────
$diasSinContacto = max(1, (int)cv_setting_get('cv_dias_sin_contacto_tarea', 7));
// Duración media de llamada en mm:ss (mismo formato que la pantalla).
$cvRankDur = function ($seg): string {
    $seg = $seg === null ? 0 : (int)$seg;
    if ($seg <= 0) return '';
    return floor($seg / 60) . ':' . str_pad((string)($seg % 60), 2, '0', STR_PAD_LEFT);
};
$columnas = [
    'comercial'   => ['Comercial',                  fn(array $r) => (string)$r['comercial']],
    'creadas'     => ['Captaciones creadas',        fn(array $r) => (string)(int)$r['creadas']],
    'compradas'   => ['Cerradas · compradas',       fn(array $r) => (string)(int)$r['compradas']],
    'tasa'        => ['Tasa de cierre (%)',         fn(array $r) => number_format((float)$r['tasa'], 1, ',', '.') . ' %'],
    'rechazadas'  => ['Rechazadas',                 fn(array $r) => (string)(int)$r['rechazadas']],
    'importe'     => ['Importe comprado',           fn(array $r) => cv_money($r['importe'])],
    'margen'      => ['Margen medio (€)',           fn(array $r) => $r['margen'] === null ? '' : cv_money($r['margen'])],
    'margenpct'   => ['Margen medio (%)',           fn(array $r) => $r['margen_pct'] === null ? '' : number_format((float)$r['margen_pct'], 1, ',', '.') . ' %'],
    'dias'        => ['Días hasta el cierre',       fn(array $r) => $r['dias'] === null ? '' : (string)(int)$r['dias']],
    'sincontacto' => ['Sin contacto > ' . $diasSinContacto . ' días', fn(array $r) => (string)(int)$r['sin_contacto']],
    'archivadas'  => ['Archivadas por inactividad', fn(array $r) => (string)(int)$r['archivadas']],
    'reactivadas' => ['Reactivadas por otro',       fn(array $r) => (string)(int)$r['reactivadas']],
    'duplicados'  => ['Duplicados bloqueados',      fn(array $r) => (string)(int)$r['duplicados']],
    // Actividad comercial del periodo (v1.5.0) — mismo orden que la pantalla.
    'llamadas'    => ['Llamadas',                   fn(array $r) => (string)(int)$r['llamadas']],
    'contestadas' => ['Contestadas',                fn(array $r) => (string)(int)$r['contestadas']],
    'pctcontacto' => ['% contacto',                 fn(array $r) => $r['pct_contacto'] === null ? '' : number_format((float)$r['pct_contacto'], 1, ',', '.') . ' %'],
    'whatsapps'   => ['WhatsApps',                  fn(array $r) => (string)(int)$r['whatsapps']],
    'emails'      => ['Emails',                     fn(array $r) => (string)(int)$r['emails']],
    'seghechos'   => ['Seguimientos hechos',        fn(array $r) => (string)(int)$r['seg_hechos']],
    'interesados' => ['Interesados',                fn(array $r) => (string)(int)$r['interesados']],
    'citas'       => ['Citas',                      fn(array $r) => (string)(int)$r['citas']],
    'contratos'   => ['Contratos firmados',         fn(array $r) => (string)(int)$r['contratos']],
    'duracion'    => ['Duración media (mm:ss)',     fn(array $r) => $cvRankDur($r['dur_media'] ?? null)],
];

$sel = [];
foreach ((array)($_POST['cols'] ?? []) as $k) {
    $k = (string)$k;
    if (isset($columnas[$k]) && !in_array($k, $sel, true)) $sel[] = $k;
}
if (!$sel) $sel = array_keys($columnas);
else $filtrosTxt[] = 'Columnas: ' . count($sel);

$header = [];
foreach ($sel as $k) $header[] = $columnas[$k][0];
$rows = [];
foreach ($filas as $f) {
    $fila = [];
    foreach ($sel as $k) $fila[] = (string)$columnas[$k][1]($f);
    $rows[] = $fila;
}

$format = in_array((string)($_POST['format'] ?? 'pdf'), ['csv', 'xls', 'pdf'], true) ? (string)$_POST['format'] : 'pdf';
cv_export_emit($format, 'ranking_comerciales_' . cv_now('Ymd_His'), $header, $rows, [
    'title'       => 'Ranking de comerciales (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => 'landscape',
    'extra_html'  => '<div class="filters">Las compras y los rechazos se imputan al periodo por su última modificación. '
                   . '«Sin contacto» refleja la situación actual del pipeline. Las columnas de actividad (llamadas, '
                   . 'contestadas, WhatsApps, emails, interesados y citas) cuentan los contactos registrados en el periodo '
                   . 'por cada usuario; los seguimientos hechos se imputan al comercial de la captación y «Contratos '
                   . 'firmados» son los cambios de estado registrados en la auditoría.</div>',
]);
return;
