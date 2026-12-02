<?php
/**
 * RRHH · Exportación (GET): tipo = plantilla | documentos | evaluaciones | alertas; format = xlsx (defecto) | csv | pdf.
 * Filtro opcional trab (trabajador_id) para documentos y evaluaciones.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_rrhh.ver', 'hue_rrhh.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
require_once dirname(__DIR__) . '/includes/export.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}

$tipo = (string) ($_GET['tipo'] ?? 'plantilla');
$fmt = (string) ($_GET['format'] ?? 'xlsx');
if (!in_array($fmt, ['xlsx', 'csv', 'pdf'], true)) {
    $fmt = 'xlsx';
}
$trabId = (int) ($_GET['trab'] ?? 0);
$trab = hue_admin_trabajadores($pdo);
$lineas = hue_admin_lineas();
$contratos = hue_admin_tipos_contrato();
$f = static fn(?string $d): string => $d ? tec_fecha_humana(substr($d, 0, 10)) : '';

switch ($tipo) {
    case 'documentos':
        $sql = 'SELECT * FROM hue_rrhh_documentos' . ($trabId > 0 ? ' WHERE trabajador_id = :t' : '') . ' ORDER BY trabajador_id, created_at DESC';
        $st = $pdo->prepare($sql);
        $st->execute($trabId > 0 ? [':t' => $trabId] : []);
        $rows = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = [$trab[(int) $r['trabajador_id']]['nombre'] ?? ('#' . $r['trabajador_id']), hue_admin_tipos_documento()[$r['tipo']]['label'] ?? $r['tipo'],
                $r['nombre'], (string) $r['periodo'], $f($r['fecha_caducidad']), $f($r['created_at']), (string) $r['notas']];
        }
        hue_export_emit($fmt, 'rrhh_documentos_' . tec_today(), ['Trabajador', 'Tipo', 'Documento', 'Periodo', 'Caducidad', 'Subido', 'Notas'], $rows, ['title' => 'Documentos de RRHH']);
        exit;

    case 'evaluaciones':
        $sql = 'SELECT * FROM hue_evaluaciones' . ($trabId > 0 ? ' WHERE trabajador_id = :t' : '') . ' ORDER BY fecha DESC, id DESC';
        $st = $pdo->prepare($sql);
        $st->execute($trabId > 0 ? [':t' => $trabId] : []);
        $evs = $st->fetchAll(PDO::FETCH_ASSOC);
        $objs = [];
        foreach ($pdo->query('SELECT evaluacion_id, titulo, estado FROM hue_evaluacion_objetivos ORDER BY evaluacion_id, orden')->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $objs[(int) $o['evaluacion_id']][] = $o['titulo'] . ' (' . (hue_admin_estados_objetivo()[$o['estado']]['label'] ?? $o['estado']) . ')';
        }
        $rows = [];
        foreach ($evs as $r) {
            $rows[] = [$trab[(int) $r['trabajador_id']]['nombre'] ?? ('#' . $r['trabajador_id']), $f($r['fecha']), $r['periodo'], (string) (int) $r['puntuacion'],
                (string) $r['evaluador_nombre'], (string) $r['comentarios'], (string) $r['plan_mejora'], implode(' · ', $objs[(int) $r['id']] ?? [])];
        }
        hue_export_emit($fmt, 'rrhh_evaluaciones_' . tec_today(), ['Trabajador', 'Fecha', 'Periodo', 'Nota', 'Evaluador', 'Comentarios', 'Plan de mejora', 'Objetivos'], $rows, ['title' => 'Evaluaciones de desempeño']);
        exit;

    case 'alertas':
        $rows = [];
        $tiposAl = ['contrato' => 'Contrato', 'prueba' => 'Periodo de prueba', 'documento' => 'Documento', 'prl' => 'Formación PRL', 'epi' => 'EPI'];
        foreach (hue_rrhh_alertas($pdo) as $a) {
            $rows[] = [$a['nombre'], $tiposAl[$a['tipo']] ?? $a['tipo'], $a['texto'], $f($a['fecha']), $a['nivel'] === 'danger' ? 'Vencido' : 'Próximo'];
        }
        hue_export_emit($fmt, 'rrhh_alertas_' . tec_today(), ['Trabajador', 'Tipo', 'Alerta', 'Fecha', 'Estado'], $rows, ['title' => 'Alertas de RRHH']);
        exit;

    default:
        $rows = [];
        foreach ($trab as $t) {
            $rows[] = [$t['nombre'], $t['dni'], $lineas[$t['linea']]['label'] ?? $t['linea'], $t['puesto'], hue_estados_trabajador()[$t['estado']]['label'] ?? $t['estado'],
                $contratos[$t['tipo_contrato']]['label'] ?? '', hue_admin_jornadas()[$t['jornada']] ?? '', $f($t['fecha_alta']), $f($t['fecha_fin_contrato']),
                $f($t['fecha_fin_prueba']), $f($t['fecha_baja']), $f($t['fecha_nacimiento']), $t['telefono'], $t['email']];
        }
        hue_export_emit($fmt, 'rrhh_plantilla_' . tec_today(), ['Trabajador', 'DNI/NIE', 'Línea', 'Puesto', 'Estado', 'Contrato', 'Jornada', 'Alta', 'Fin contrato',
            'Fin prueba', 'Baja', 'Nacimiento', 'Teléfono', 'Email'], $rows, ['title' => 'Plantilla']);
        exit;
}
