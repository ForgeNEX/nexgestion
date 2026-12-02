<?php
/**
 * RRHH · Exportar empleados en csv|xls|pdf. El periodo (mes|anio|rango|filtrado)
 * se resuelve con rrhh_export_periodo y acota por fecha_alta; los filtros del
 * listado (q, departamento_id, estado, tipo_contrato, responsable_id) se
 * aplican siempre que lleguen. Emite con rrhh_export_emit + exit.
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.ver'], ['GET', 'POST']);
if (!$g['ok']) return $g;
global $pdo;

$in = $_REQUEST;
[$desde, $hasta, $etiqueta] = rrhh_export_periodo($in);

$formato = strtolower(trim((string)($in['formato'] ?? 'csv')));
if (!in_array($formato, ['csv', 'xls', 'pdf'], true)) $formato = 'csv';

// ── Filtros ──────────────────────────────────────────────────────────────────
$where  = '1=1';
$params = [];
if ($desde !== null && $hasta !== null) {
    $where .= ' AND e.fecha_alta BETWEEN :desde AND :hasta';
    $params[':desde'] = $desde;
    $params[':hasta'] = $hasta;
}
$q = trim((string)($in['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (e.nombre LIKE :q OR e.dni LIKE :q OR e.email LIKE :q OR e.puesto LIKE :q OR d.nombre LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}
$fDep = (int)($in['departamento_id'] ?? 0);
if ($fDep > 0) { $where .= ' AND e.departamento_id = :dep'; $params[':dep'] = $fDep; }
$fEst = (string)($in['estado'] ?? '');
if ($fEst !== '' && isset(rrhh_estados_empleado()[$fEst])) { $where .= ' AND e.estado = :est'; $params[':est'] = $fEst; }
$fTc = (string)($in['tipo_contrato'] ?? '');
if ($fTc !== '' && isset(rrhh_tipos_contrato()[$fTc])) { $where .= ' AND e.tipo_contrato = :tc'; $params[':tc'] = $fTc; }
$fResp = (int)($in['responsable_id'] ?? 0);
if ($fResp > 0) { $where .= ' AND e.responsable_id = :resp'; $params[':resp'] = $fResp; }

$st = $pdo->prepare('SELECT e.*, d.nombre AS dep_nombre, r.nombre AS resp_nombre
    FROM rrhh_empleados e
    LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
    LEFT JOIN rrhh_empleados r ON r.id = e.responsable_id
    WHERE ' . $where . '
    ORDER BY e.nombre COLLATE NOCASE ASC');
$st->execute($params);

$tiposContrato = rrhh_tipos_contrato();
$estados = rrhh_estados_empleado();

$headers = ['Nombre', 'DNI', 'Email', 'Teléfono', 'Departamento', 'Puesto', 'Responsable', 'Tipo contrato',
    'Fecha alta', 'Fin contrato', 'Estado', 'Salario base', 'Días vacaciones'];
$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
    $rows[] = [
        (string)$e['nombre'],
        (string)$e['dni'],
        (string)$e['email'],
        (string)($e['telefono'] ?? ''),
        (string)($e['dep_nombre'] ?? ''),
        (string)($e['puesto'] ?? ''),
        (string)($e['resp_nombre'] ?? ''),
        $tiposContrato[$e['tipo_contrato']] ?? (string)$e['tipo_contrato'],
        (string)$e['fecha_alta'],
        (string)($e['fecha_fin_contrato'] ?? ''),
        $estados[$e['estado']] ?? (string)$e['estado'],
        $e['salario_base'] !== null && $e['salario_base'] !== '' ? number_format((float)$e['salario_base'], 2, ',', '') : '',
        $e['dias_vacaciones_anuales'] !== null && $e['dias_vacaciones_anuales'] !== '' ? (string)(int)$e['dias_vacaciones_anuales'] : '',
    ];
}

rrhh_export_emit('empleados_' . date('Ymd_His'), $formato, $headers, $rows, 'Empleados · ' . $etiqueta);
exit;
