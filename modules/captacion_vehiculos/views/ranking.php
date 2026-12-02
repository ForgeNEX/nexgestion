<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Ranking de comerciales (capt_ranking).
 *
 * Una fila por comercial con el rendimiento completo del periodo: lo que capta,
 * lo que cierra, a qué precio y con qué margen, cuánto tarda en cerrar y —lo
 * más importante para el jefe de compras— cuánto abandona (captaciones sin
 * contacto, archivadas por inactividad y reactivadas por otro comercial).
 *
 * Patrón de listado del módulo: el formulario de filtros vive FUERA de la
 * región recargable (#cv-ranking-region) y la repinta por ?partial=table.
 * Orden por cualquier columna con cv_th() y exportación a PDF/Excel con
 * selección de columnas (acción ranking_export).
 *
 * Las cifras se agregan en PHP a partir de una única lectura filtrada: el
 * margen depende de cv_margen() (que combina cuatro columnas con reglas de
 * negocio) y los umbrales de inactividad de cv_dias_para_archivo(), así que no
 * se pueden calcular en SQL sin duplicar el dominio.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
cv_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

$urlFn = fn(array $over = [], array $remove = []) => cv_qs(['partial' => 'table'] + $over, $remove);

if (!function_exists('cv_ranking_datos')) {
    /**
     * Agrega el rendimiento por comercial.
     *
     * $f: ['ini' => 'Y-m-d'|null, 'fin' => 'Y-m-d'|null, 'plat' => clave|'', 'tipo' => clave|'']
     *
     * Criterios (los mismos que usa el panel de métricas):
     *  - «creadas»    → fecha de alta (created_at) dentro del periodo;
     *  - «compradas» / «rechazadas» → captaciones en ese estado cuya última
     *    modificación (updated_at) cae en el periodo: el esquema no guarda una
     *    fecha de cierre propia y es updated_at quien sella el cambio de estado;
     *  - «sin contacto» → foto de AHORA sobre las captaciones activas
     *    (indicador de abandono, no del periodo);
     *  - «archivadas por inactividad» → archivado_tipo = 'auto' en el periodo;
     *  - «reactivadas por otro» → se imputan al comercial ANTERIOR, que es quien
     *    dejó morir la captación.
     *
     * Devuelve una lista de filas con todas las métricas ya calculadas.
     */
    function cv_ranking_datos(PDO $pdo, array $f): array {
        $ini   = ($f['ini'] ?? '') !== '' ? (string)$f['ini'] : null;
        $fin   = ($f['fin'] ?? '') !== '' ? (string)$f['fin'] : null;
        $iniDT = $ini !== null ? $ini . ' 00:00:00' : null;
        $finDT = $fin !== null ? $fin . ' 23:59:59' : null;

        // Sin la bandeja «Scrapeados»: sin comercial asignado no hay actividad
        // comercial que medir (cv_sql_no_pendiente).
        $where = 'c.deleted_at IS NULL AND ' . cv_sql_no_pendiente('c'); $params = [];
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

            // Abandono en curso: activas (ni cerradas, ni archivadas, ni liberadas)
            // sin contacto desde hace más de N días (nunca contactadas cuentan
            // desde el alta).
            if (!$archivada && !in_array($estado, ['comprada', 'rechazada', 'archivada', 'liberada'], true)) {
                $ref = trim((string)($c['ultimo_contacto_at'] ?? '')) !== ''
                    ? (string)$c['ultimo_contacto_at'] : (string)($c['created_at'] ?? '');
                if ($ref !== '' && $ref < $limiteContacto) $filas[$cid]['sin_contacto']++;
            }

            // Abandono consumado: archivadas automáticamente por inactividad.
            if ((string)($c['archivado_tipo'] ?? '') === 'auto' && $enRango($c['archivado_en'])) {
                $filas[$cid]['archivadas']++;
            }

            // Reactivadas del archivo por OTRO comercial: se imputan al anterior.
            $ant = (int)($c['comercial_anterior_id'] ?? 0);
            if ($ant > 0 && $ant !== $cid && $enRango($c['reactivada_en'])) {
                $bucket($ant);
                $filas[$ant]['reactivadas']++;
            }
        }

        // Intentos de duplicado bloqueados por el motor, por usuario que los provocó.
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
            $wc = 'c.deleted_at IS NULL AND ' . cv_sql_no_pendiente('c'); $pc = [];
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
            $ws = "c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . " AND s.estado = 'hecho'"; $ps = [];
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
            $wa = "a.tipo = 'estado' AND a.valor_nuevo IN (?, ?) AND c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c');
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
            $filas[$cid]['tasa']        = $r['creadas'] > 0 ? round($r['compradas'] * 100 / $r['creadas'], 1) : 0.0;
            $filas[$cid]['margen']      = $r['margen_n'] > 0 ? $r['margen_sum'] / $r['margen_n'] : null;
            $filas[$cid]['margen_pct']  = $r['compra_base'] > 0 ? round($r['margen_sum'] * 100 / $r['compra_base'], 1) : null;
            $filas[$cid]['dias']        = $r['dias_n'] > 0 ? (int)round($r['dias_sum'] / $r['dias_n']) : null;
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

// ═══════════════════════════════════════════════════════════════════════════
// FILTROS
// ═══════════════════════════════════════════════════════════════════════════
$hoy    = cv_today();
$mesIni = cv_now('Y-m') . '-01';
$mesFin = date('Y-m-t', strtotime($mesIni));

// Sin parámetros en la URL, el ranking arranca en el mes en curso.
$desde = isset($_GET['desde']) ? trim((string)$_GET['desde']) : $mesIni;
$hasta = isset($_GET['hasta']) ? trim((string)$_GET['hasta']) : $mesFin;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = '';
if ($desde !== '' && $hasta !== '' && strtotime($hasta) < strtotime($desde)) { $tmp = $desde; $desde = $hasta; $hasta = $tmp; }

$plat = trim((string)($_GET['plat'] ?? ''));
$tipo = trim((string)($_GET['tipo'] ?? ''));
if ($plat !== '' && !isset(cv_opciones('plataforma', true)[$plat]))       $plat = '';
if ($tipo !== '' && !isset(cv_opciones('tipo_adquisicion', true)[$tipo])) $tipo = '';

$chips = [];
if ($desde !== '') $chips[] = ['k' => 'desde', 'label' => 'Desde ' . cv_date_es($desde)];
if ($hasta !== '') $chips[] = ['k' => 'hasta', 'label' => 'Hasta ' . cv_date_es($hasta)];
if ($plat  !== '') $chips[] = ['k' => 'plat',  'label' => 'Plataforma: ' . cv_opt_label('plataforma', $plat)];
if ($tipo  !== '') $chips[] = ['k' => 'tipo',  'label' => 'Tipo: ' . cv_opt_label('tipo_adquisicion', $tipo)];

$periodoLabel = ($desde === '' && $hasta === '')
    ? 'Todo el histórico'
    : 'Del ' . ($desde !== '' ? cv_date_es($desde) : 'principio') . ' al ' . ($hasta !== '' ? cv_date_es($hasta) : cv_date_es($hoy));

$filas = cv_ranking_datos($pdo, ['ini' => $desde, 'fin' => $hasta, 'plat' => $plat, 'tipo' => $tipo]);

// ── Orden por cualquier columna ─────────────────────────────────────────────
[$sortCol, $sortDir] = cv_sort(
    ['comercial', 'creadas', 'compradas', 'tasa', 'rechazadas', 'importe', 'margen', 'margenpct',
     'dias', 'sincontacto', 'archivadas', 'reactivadas', 'duplicados',
     'llamadas', 'contestadas', 'pctcontacto', 'whatsapps', 'emails', 'seghechos',
     'interesados', 'citas', 'contratos', 'duracion'],
    'compradas', 'desc');
$sortKey = [
    'comercial' => 'comercial', 'creadas' => 'creadas', 'compradas' => 'compradas', 'tasa' => 'tasa',
    'rechazadas' => 'rechazadas', 'importe' => 'importe', 'margen' => 'margen', 'margenpct' => 'margen_pct',
    'dias' => 'dias', 'sincontacto' => 'sin_contacto', 'archivadas' => 'archivadas',
    'reactivadas' => 'reactivadas', 'duplicados' => 'duplicados',
    'llamadas' => 'llamadas', 'contestadas' => 'contestadas', 'pctcontacto' => 'pct_contacto',
    'whatsapps' => 'whatsapps', 'emails' => 'emails', 'seghechos' => 'seg_hechos',
    'interesados' => 'interesados', 'citas' => 'citas', 'contratos' => 'contratos', 'duracion' => 'dur_media',
][$sortCol];

// Duración media de llamada en mm:ss (los segundos vienen enteros de la BD).
$durFmt = function (?int $seg): string {
    if ($seg === null || $seg <= 0) return '—';
    return floor($seg / 60) . ':' . str_pad((string)($seg % 60), 2, '0', STR_PAD_LEFT);
};
usort($filas, function (array $a, array $b) use ($sortKey, $sortCol, $sortDir): int {
    $va = $a[$sortKey]; $vb = $b[$sortKey];
    if ($sortCol === 'comercial') $cmp = strcasecmp((string)$va, (string)$vb);
    else $cmp = (float)($va ?? -1) <=> (float)($vb ?? -1);
    if ($cmp === 0) $cmp = (int)$b['compradas'] <=> (int)$a['compradas'];
    return $sortDir === 'asc' ? $cmp : -$cmp;
});

// Líder por captaciones cerradas (se destaca visualmente).
$liderId = null; $maxCerradas = 0;
foreach ($filas as $r) {
    if ((int)$r['compradas'] > $maxCerradas) { $maxCerradas = (int)$r['compradas']; $liderId = (int)$r['comercial_id']; }
}

// Totales de la tabla
$tot = ['creadas' => 0, 'compradas' => 0, 'rechazadas' => 0, 'importe' => 0.0, 'margen_sum' => 0.0,
        'margen_n' => 0, 'compra_base' => 0.0, 'dias_sum' => 0, 'dias_n' => 0,
        'sin_contacto' => 0, 'archivadas' => 0, 'reactivadas' => 0, 'duplicados' => 0,
        'llamadas' => 0, 'contestadas' => 0, 'whatsapps' => 0, 'emails' => 0,
        'seg_hechos' => 0, 'interesados' => 0, 'citas' => 0, 'contratos' => 0,
        'dur_sum' => 0, 'dur_n' => 0];
foreach ($filas as $r) foreach (array_keys($tot) as $k) $tot[$k] += $r[$k];
$totTasa      = $tot['creadas'] > 0 ? round($tot['compradas'] * 100 / $tot['creadas'], 1) : 0.0;
$totMargen    = $tot['margen_n'] > 0 ? $tot['margen_sum'] / $tot['margen_n'] : null;
$totMargenPct = $tot['compra_base'] > 0 ? round($tot['margen_sum'] * 100 / $tot['compra_base'], 1) : null;
$totDias      = $tot['dias_n'] > 0 ? (int)round($tot['dias_sum'] / $tot['dias_n']) : null;
$totPctCont   = $tot['llamadas'] > 0 ? round($tot['contestadas'] * 100 / $tot['llamadas'], 1) : null;
$totDur       = $tot['dur_n'] > 0 ? (int)round($tot['dur_sum'] / $tot['dur_n']) : null;

// Columnas exportables (misma clave que espera ranking_export).
$colsExport = [
    'comercial'   => 'Comercial',
    'creadas'     => 'Captaciones creadas',
    'compradas'   => 'Cerradas · compradas',
    'tasa'        => 'Tasa de cierre (%)',
    'rechazadas'  => 'Rechazadas',
    'importe'     => 'Importe comprado (€)',
    'margen'      => 'Margen medio (€)',
    'margenpct'   => 'Margen medio (%)',
    'dias'        => 'Días hasta el cierre',
    'sincontacto' => 'Sin contacto > 7 días',
    'archivadas'  => 'Archivadas por inactividad',
    'reactivadas' => 'Reactivadas por otro',
    'duplicados'  => 'Duplicados bloqueados',
    'llamadas'    => 'Llamadas',
    'contestadas' => 'Contestadas',
    'pctcontacto' => '% contacto',
    'whatsapps'   => 'WhatsApps',
    'emails'      => 'Emails',
    'seghechos'   => 'Seguimientos hechos',
    'interesados' => 'Interesados',
    'citas'       => 'Citas',
    'contratos'   => 'Contratos firmados',
    'duracion'    => 'Duración media (mm:ss)',
];

// ═══════════════════════════════════════════════════════════════════════════
// REGIÓN RECARGABLE
// ═══════════════════════════════════════════════════════════════════════════
ob_start(); ?>
<div id="cv-ranking-region" data-url="<?= s($urlFn()) ?>">

  <?php
  echo '<div id="cv-rank-guide-kpis">' . cv_kpis([
      ['label' => 'Comerciales con actividad', 'value' => count($filas), 'color' => 'indigo', 'icon' => 'users'],
      ['label' => 'Captaciones creadas', 'value' => (int)$tot['creadas'], 'color' => 'sky', 'icon' => 'sparkles'],
      ['label' => 'Compras cerradas', 'value' => (int)$tot['compradas'], 'color' => 'emerald', 'icon' => 'check-circle-2',
       'sub' => cv_money($tot['importe'])],
      ['label' => 'Tasa de cierre global', 'value' => number_format($totTasa, 1, ',', '.') . ' %', 'color' => 'violet', 'icon' => 'percent'],
      ['label' => 'Margen medio', 'value' => $totMargen === null ? '—' : cv_money($totMargen), 'color' => 'teal', 'icon' => 'trending-up',
       'sub' => $totMargenPct === null ? null : number_format($totMargenPct, 1, ',', '.') . ' % sobre la compra'],
      ['label' => 'Abandono', 'value' => (int)$tot['sin_contacto'] + (int)$tot['archivadas'], 'color' => 'red', 'icon' => 'user-x',
       'sub' => $tot['sin_contacto'] . ' sin contacto · ' . $tot['archivadas'] . ' archivadas'],
  ], '#main-content', 'innerHTML') . '</div>';
  ?>

  <?= cv_chips($chips, $urlFn, '#cv-ranking-region', 'router.php?view=capt_ranking&desde=&hasta=') ?>

  <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
    <p class="text-[12px] text-secondary flex items-center gap-1.5">
      <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-indigo-500"></i>
      <?= s($periodoLabel) ?> · <?= count($filas) ?> comercial<?= count($filas) === 1 ? '' : 'es' ?></p>
  </div>

  <div id="cv-rank-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-900 border-b border-slate-700"><tr>
          <?= cv_th('comercial',   'Comercial',        $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('creadas',     'Creadas',          $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('compradas',   'Compradas',        $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('tasa',        '% cierre',         $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('rechazadas',  'Rechazadas',       $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('importe',     'Importe comprado', $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('margen',      'Margen medio €',   $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('margenpct',   'Margen medio %',   $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('dias',        'Días al cierre',   $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('sincontacto', 'Sin contacto > 7 d', $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('archivadas',  'Archivadas',       $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('reactivadas', 'Reactivadas por otro', $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('duplicados',  'Duplicados bloqueados', $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('llamadas',    'Llamadas',         $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('contestadas', 'Contestadas',      $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('pctcontacto', '% contacto',       $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('whatsapps',   'WhatsApps',        $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('emails',      'Emails',           $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('seghechos',   'Seguim. hechos',   $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('interesados', 'Interesados',      $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('citas',       'Citas',            $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('contratos',   'Contratos',        $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
          <?= cv_th('duracion',    'Duración media',   $sortCol, $sortDir, $urlFn, '#cv-ranking-region') ?>
        </tr></thead>
        <tbody>
          <?php if (!$filas) echo cv_empty(23, 'Ningún comercial tiene actividad de captación en el periodo seleccionado.', 'trophy'); ?>
          <?php foreach ($filas as $r):
              $cid    = (int)$r['comercial_id'];
              $lider  = $liderId !== null && $cid === $liderId && $maxCerradas > 0;
              $abandono = (int)$r['sin_contacto'] + (int)$r['archivadas'];
              $panelCom = $cid > 0 ? 'router.php?view=capt_panel&com=' . $cid : 'router.php?view=capt_panel'; ?>
          <tr class="border-b border-slate-100 <?= $lider ? 'bg-amber-50/70' : 'hover:bg-indigo-50/40' ?> transition-colors">
            <td class="px-3 py-2 whitespace-nowrap">
              <a href="<?= s($panelCom) ?>" hx-get="<?= s($panelCom) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 class="inline-flex items-center gap-2 font-semibold text-primary hover:text-indigo-700">
                <?= cv_avatar((string)$r['comercial'], 'w-6 h-6') ?><?= s((string)$r['comercial']) ?>
                <?php if ($lider): ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="trophy" class="w-3 h-3"></i>Nº 1 en cierres</span>
                <?php endif; ?>
              </a>
            </td>
            <td class="px-3 py-2 font-semibold text-primary"><?= (int)$r['creadas'] ?></td>
            <td class="px-3 py-2">
              <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"><?= (int)$r['compradas'] ?></span>
            </td>
            <td class="px-3 py-2 font-semibold <?= $r['tasa'] >= 30 ? 'text-emerald-600' : ($r['tasa'] >= 15 ? 'text-amber-600' : 'text-secondary') ?>">
              <?= s(number_format((float)$r['tasa'], 1, ',', '.')) ?> %</td>
            <td class="px-3 py-2 text-secondary"><?= (int)$r['rechazadas'] ?></td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold text-primary"><?= s(cv_money($r['importe'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap <?= $r['margen'] !== null && $r['margen'] < 0 ? 'text-red-600 font-semibold' : 'text-primary' ?>">
              <?= $r['margen'] === null ? '<span class="text-secondary">—</span>' : s(cv_money($r['margen'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-secondary">
              <?= $r['margen_pct'] === null ? '—' : s(number_format((float)$r['margen_pct'], 1, ',', '.')) . ' %' ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-secondary">
              <?= $r['dias'] === null ? '—' : (int)$r['dias'] . ' d' ?></td>
            <td class="px-3 py-2">
              <?php if ((int)$r['sin_contacto'] > 0): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"
                    title="Captaciones activas sin contacto desde hace más de 7 días">
                <i data-lucide="phone-off" class="w-3 h-3"></i><?= (int)$r['sin_contacto'] ?></span>
              <?php else: ?><span class="text-secondary">0</span><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php if ((int)$r['archivadas'] > 0): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?>"
                    title="Archivadas automáticamente por inactividad: abandono real">
                <i data-lucide="alarm-clock" class="w-3 h-3"></i><?= (int)$r['archivadas'] ?></span>
              <?php else: ?><span class="text-secondary">0</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary" title="Captaciones suyas que otro comercial rescató del archivo">
              <?= (int)$r['reactivadas'] ?></td>
            <td class="px-3 py-2 text-secondary" title="Intentos de crear una captación ya existente que el motor bloqueó">
              <?= (int)$r['duplicados'] ?></td>
            <td class="px-3 py-2 font-semibold text-primary" title="Llamadas registradas en el periodo"><?= (int)$r['llamadas'] ?></td>
            <td class="px-3 py-2 text-secondary" title="Llamadas con resultado distinto de «No contesta»"><?= (int)$r['contestadas'] ?></td>
            <td class="px-3 py-2 font-semibold <?= $r['pct_contacto'] !== null && $r['pct_contacto'] >= 50 ? 'text-emerald-600' : 'text-secondary' ?>"
                title="Contestadas sobre llamadas del periodo">
              <?= $r['pct_contacto'] === null ? '—' : s(number_format((float)$r['pct_contacto'], 1, ',', '.')) . ' %' ?></td>
            <td class="px-3 py-2 text-secondary"><?= (int)$r['whatsapps'] ?></td>
            <td class="px-3 py-2 text-secondary"><?= (int)$r['emails'] ?></td>
            <td class="px-3 py-2 text-secondary" title="Seguimientos completados en el periodo (de sus captaciones)"><?= (int)$r['seg_hechos'] ?></td>
            <td class="px-3 py-2 text-secondary" title="Contactos con resultado «Interesado»"><?= (int)$r['interesados'] ?></td>
            <td class="px-3 py-2 text-secondary" title="Contactos con resultado «Cita agendada»"><?= (int)$r['citas'] ?></td>
            <td class="px-3 py-2" title="Cambios de estado a «Contrato firmado» registrados en la auditoría">
              <?php if ((int)$r['contratos'] > 0): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'sm'), ENT_QUOTES) ?>"><?= (int)$r['contratos'] ?></span>
              <?php else: ?><span class="text-secondary">0</span><?php endif; ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-secondary" title="Duración media de llamada (mm:ss)">
              <?= s($durFmt($r['dur_media'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if ($filas): ?>
        <tfoot>
          <tr class="bg-indigo-50/70 border-t border-indigo-200 font-semibold text-primary">
            <td class="px-3 py-2 text-[12px]">Total del periodo</td>
            <td class="px-3 py-2"><?= (int)$tot['creadas'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['compradas'] ?></td>
            <td class="px-3 py-2"><?= s(number_format($totTasa, 1, ',', '.')) ?> %</td>
            <td class="px-3 py-2"><?= (int)$tot['rechazadas'] ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= s(cv_money($tot['importe'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= $totMargen === null ? '—' : s(cv_money($totMargen)) ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= $totMargenPct === null ? '—' : s(number_format($totMargenPct, 1, ',', '.')) . ' %' ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= $totDias === null ? '—' : (int)$totDias . ' d' ?></td>
            <td class="px-3 py-2"><?= (int)$tot['sin_contacto'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['archivadas'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['reactivadas'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['duplicados'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['llamadas'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['contestadas'] ?></td>
            <td class="px-3 py-2"><?= $totPctCont === null ? '—' : s(number_format($totPctCont, 1, ',', '.')) . ' %' ?></td>
            <td class="px-3 py-2"><?= (int)$tot['whatsapps'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['emails'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['seg_hechos'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['interesados'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['citas'] ?></td>
            <td class="px-3 py-2"><?= (int)$tot['contratos'] ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= s($durFmt($totDur)) ?></td>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

  <p class="text-[11px] text-secondary mt-2">
    Las compras y los rechazos se imputan al periodo por su última modificación (es la que sella el cambio de estado).
    «Sin contacto» es una foto de la situación actual del pipeline, no del periodo.
    Las columnas de actividad (llamadas, contestadas, WhatsApps, emails, interesados y citas) cuentan los contactos
    registrados en el periodo por cada usuario; los seguimientos hechos se imputan al comercial de la captación;
    «Contratos» son los cambios a «Contrato firmado» según la auditoría. La exportación incluye las 23 columnas
    (las 13 clásicas y las 10 de actividad), con selección de columnas en el menú Exportar.
  </p>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo cv_flash_toast($flash) . cv_saved_toast();
?>
<div data-module-root="captacion_vehiculos" hx-history="false">
  <?php
  // Menú Exportar propio (el estándar cv_export_menu no lleva selección de
  // columnas): mismo controlador de popover cv-pop, form POST target=_blank.
  ob_start(); ?>
  <div class="cv-pop relative" style="position:relative">
    <button type="button" data-cv-pop-btn aria-haspopup="true" aria-expanded="false"
            class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
      <i data-lucide="download" class="w-3.5 h-3.5"></i>Exportar <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
    <div data-cv-pop-panel hidden class="cv-pop-panel w-72 rounded-xl border border-slate-200 shadow-xl p-3">
      <form method="POST" action="router.php?view=capt_ranking&action=ranking_export" hx-boost="false" target="_blank">
        <input type="hidden" name="plat"  value="<?= s($plat) ?>">
        <input type="hidden" name="tipo"  value="<?= s($tipo) ?>">
        <input type="hidden" name="desde" value="<?= s($desde) ?>">
        <input type="hidden" name="hasta" value="<?= s($hasta) ?>">
        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Periodo</p>
        <select name="period" data-core-select data-core-select-engine="native"
                class="<?= s(ui_field_classes('select', 'sm')) ?> mb-1.5"
                onchange="this.form.querySelector('[data-exp-month]').classList.toggle('hidden',this.value!=='month');this.form.querySelector('[data-exp-year]').classList.toggle('hidden',this.value!=='year');this.form.querySelector('[data-exp-range]').classList.toggle('hidden',this.value!=='range')">
          <option value="all">Filtros actuales de la pantalla</option>
          <option value="month">Por mes</option>
          <option value="year">Por año</option>
          <option value="range">Por rango de fechas</option>
        </select>
        <input data-exp-month type="month" name="month" value="<?= s(cv_now('Y-m')) ?>" aria-label="Mes de exportación" class="hidden <?= s(ui_field_classes('text', 'sm')) ?> mb-1.5">
        <input data-exp-year type="number" name="year" value="<?= s(cv_now('Y')) ?>" min="2000" max="2100" aria-label="Año de exportación" class="hidden <?= s(ui_field_classes('text', 'sm')) ?> mb-1.5">
        <div data-exp-range class="hidden grid grid-cols-2 gap-1.5 mb-1.5">
          <input type="date" name="from" aria-label="Desde" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
          <input type="date" name="to" aria-label="Hasta" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
        </div>
        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1 mt-2">Columnas</p>
        <div class="rounded-lg border border-slate-200 p-2 mb-2 space-y-0.5" style="max-height:170px;overflow-y:auto">
          <?php foreach ($colsExport as $ck => $cl): ?>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-1.5">
            <input type="checkbox" name="cols[]" value="<?= s($ck) ?>" checked class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"><?= s($cl) ?></label>
          <?php endforeach; ?>
        </div>
        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Formato</p>
        <div class="grid grid-cols-3 gap-1.5">
          <button name="format" value="csv" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">CSV</button>
          <button name="format" value="xls" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Excel</button>
          <button name="format" value="pdf" class="<?= s(ui_button_classes('primary', 'sm')) ?>">PDF</button>
        </div>
      </form>
    </div>
  </div>
  <?php
  $exportMenu = ob_get_clean();

  echo cv_page_header('trophy', 'Ranking de comerciales',
      'Quién capta, quién cierra, con qué margen y en cuánto tiempo — y quién está dejando morir oportunidades.',
      cv_btn_panel_metricas('Panel de métricas')
      . cv_btn('router.php?view=capt_panel', 'crosshair', 'Captaciones', 'secondary')
      . '<span id="cv-rank-guide-exportar">' . $exportMenu . '</span>'
      . cv_guide_button('ranking'),
      'router.php?view=capt_panel', 'Captaciones');
  ?>

  <!-- Filtros FUERA de la región recargable (BUILD_SPEC §1.4). -->
  <form id="cv-rank-filtros" hx-get="router.php?view=capt_ranking" hx-target="#cv-ranking-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input delay:400ms"
        hx-sync="this:replace"
        class="flex flex-wrap items-end gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Desde
      <input type="date" name="desde" value="<?= s($desde) ?>"
             class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> mt-1">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Hasta
      <input type="date" name="hasta" value="<?= s($hasta) ?>"
             class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> mt-1">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Plataforma de origen
      <select name="plat" data-core-select data-core-select-engine="native"
              class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> mt-1">
        <option value="">Todas</option>
        <?= cv_opt_options('plataforma', $plat, '') ?>
      </select>
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo de captación
      <select name="tipo" data-core-select data-core-select-engine="native"
              class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> mt-1">
        <option value="">Todos</option>
        <?= cv_opt_options('tipo_adquisicion', $tipo, '') ?>
      </select>
    </label>
  </form>

  <?= $regionHtml ?>
</div>

<script data-fragment-script="cv-guide-steps-ranking">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.ranking = [
  { sel: null, title: 'Ranking de comerciales', text: 'El rendimiento de cada comercial en el periodo: cuántas captaciones abre, cuántas acaban en compra, a qué precio, con qué margen y en cuántos días. Arranca en el mes en curso.' },
  { sel: '#cv-rank-filtros', title: 'Filtros', text: 'Acota por rango de fechas, plataforma de origen y tipo de captación. Deja las fechas en blanco para ver todo el histórico.' },
  { sel: '#cv-rank-guide-kpis', title: 'Resumen del equipo', text: 'Los totales del periodo: comerciales con actividad, captaciones abiertas, compras cerradas y su importe, tasa de cierre global, margen medio y el abandono acumulado del equipo.' },
  { sel: '#cv-rank-guide-tabla', title: 'Tabla comparativa', text: 'Una fila por comercial. Tras las columnas de resultado y abandono van las de actividad del periodo: llamadas y contestadas con su % de contacto, WhatsApps, emails, seguimientos hechos, interesados, citas, contratos firmados y la duración media de llamada. Desplázate en horizontal para verlas todas y pulsa cualquier cabecera para ordenar.' },
  { sel: '#cv-rank-guide-tabla tbody tr:first-child', title: 'Líder en cierres', text: 'El comercial con más compras cerradas aparece resaltado en ámbar con el distintivo «Nº 1 en cierres». Al pulsar su nombre se abre el listado de captaciones filtrado por él.' },
  { sel: '#cv-rank-guide-exportar', title: 'Exportar', text: 'Descarga el ranking en PDF, Excel o CSV por mes, por año, por rango de fechas o con los filtros que tengas puestos, eligiendo qué columnas quieres incluir.' }
];
</script>
<?= cv_guide_engine_js() ?>
<?= cv_shared_js() ?>
<script data-fragment-script="cv-ranking">
(function () {
  if (window.__cvRankingInit) return;
  window.__cvRankingInit = true;

  // Evita repetir la misma consulta de filtros (el `change` al salir del campo
  // repetía la que el `input` ya había lanzado).
  var ultimaQuery = null;
  document.body.addEventListener('htmx:configRequest', function (evt) {
    var d = evt.detail || {};
    if (!d.elt || d.elt.id !== 'cv-rank-filtros') return;
    var pares = Object.keys(d.parameters || {}).sort().map(function (k) { return k + '=' + d.parameters[k]; }).join('&');
    if (pares === ultimaQuery) { evt.preventDefault(); return; }
    ultimaQuery = pares;
  });

  // Tras cada swap, sincronizar el formulario y los hidden del menú Exportar
  // con los parámetros vivos de la región (los chips cambian filtros por su cuenta).
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg = document.getElementById('cv-ranking-region');
    var form = document.getElementById('cv-rank-filtros');
    if (!reg) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['desde', 'hasta', 'plat', 'tipo'].forEach(function (k) {
      if (form) {
        var el = form.querySelector('[name="' + k + '"]');
        if (el && el !== document.activeElement) el.value = qs.get(k) || '';
      }
      var hid = document.querySelector('#cv-rank-guide-exportar [name="' + k + '"]');
      if (hid) hid.value = qs.get(k) || '';
    });
  });
})();
</script>
