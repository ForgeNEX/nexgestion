<?php
/**
 * PROYECTOS · actions/plantilla_save.php — Alta/edición de pj_plantillas.
 *
 * Valida nombre + tipo del catálogo + JSON de estructura (json_decode con
 * mensaje claro del error de sintaxis) y NORMALIZA la estructura al formato
 * canónico de pj_plantillas.estructura: iniciativas[{nombre,color,listas[
 * {nombre,tareas[{titulo,horas,offset_dias,duracion_dias,depende_de[],
 * subtareas[]}]}]}] + hitos[{nombre,tipo,offset_dias}] — sin fechas concretas,
 * solo offsets. Errores → ['errors'=>…, 'old'=>$_POST] (el panel se reabre).
 * Fechas created/updated calculadas en PHP (portabilidad SQLite/MySQL).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_plantillas.crear', 'proyectos_plantillas.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? 'general');
if (!isset(pj_tipos_plantilla()[$tipo])) $tipo = 'general';
$desc   = trim((string)($_POST['descripcion'] ?? '')) ?: null;
$rawEst = trim((string)($_POST['estructura'] ?? ''));

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre de la plantilla es obligatorio.';

// ── Validación + normalización del JSON de estructura ──────────────────────
$estNorm = null;
if ($rawEst === '') {
    $errors['estructura'] = 'La estructura JSON es obligatoria (usa el formato de ayuda de abajo).';
} else {
    $dec = json_decode($rawEst, true);
    if (!is_array($dec)) {
        $errors['estructura'] = 'JSON no válido: ' . json_last_error_msg() . '. Revisa comas, comillas dobles y llaves.';
    } elseif (empty($dec['iniciativas']) || !is_array($dec['iniciativas'])) {
        $errors['estructura'] = 'La estructura debe incluir al menos una entrada en "iniciativas".';
    } else {
        $coloresOk = array_keys(pj_colores_iniciativa());
        $estNorm = ['iniciativas' => [], 'hitos' => []];
        foreach (array_values($dec['iniciativas']) as $io => $ini) {
            if (!is_array($ini)) { $errors['estructura'] = 'La iniciativa #' . ($io + 1) . ' no es un objeto JSON.'; break; }
            $color = (string)($ini['color'] ?? 'indigo');
            if (!in_array($color, $coloresOk, true)) $color = 'indigo';
            $iniN = ['nombre' => trim((string)($ini['nombre'] ?? '')) ?: ('Iniciativa ' . ($io + 1)),
                     'color'  => $color, 'listas' => []];
            foreach (array_values((array)($ini['listas'] ?? [])) as $lo => $lst) {
                if (!is_array($lst)) continue;
                $lstN = ['nombre' => trim((string)($lst['nombre'] ?? '')) ?: ('Lista ' . ($lo + 1)), 'tareas' => []];
                foreach (array_values((array)($lst['tareas'] ?? [])) as $to => $t) {
                    if (!is_array($t)) continue;
                    $titulo = trim((string)($t['titulo'] ?? ''));
                    if ($titulo === '') {
                        $errors['estructura'] = 'La tarea #' . ($to + 1) . ' de la lista «' . $lstN['nombre'] . '» no tiene "titulo".';
                        break 3;
                    }
                    $deps = [];
                    foreach ((array)($t['depende_de'] ?? []) as $d) {
                        if (is_numeric($d) && (int)$d >= 0) $deps[] = (int)$d;
                    }
                    $subs = [];
                    foreach ((array)($t['subtareas'] ?? []) as $s) {
                        $s = is_array($s) ? trim((string)($s['titulo'] ?? '')) : trim((string)$s);
                        if ($s !== '') $subs[] = $s;
                    }
                    $tN = ['titulo'        => $titulo,
                           'horas'         => max(0, (float)($t['horas'] ?? 0)),
                           'offset_dias'   => max(0, (int)($t['offset_dias'] ?? 0)),
                           'duracion_dias' => max(1, (int)($t['duracion_dias'] ?? 1))];
                    if ($deps) $tN['depende_de'] = $deps;
                    if ($subs) $tN['subtareas'] = $subs;
                    $lstN['tareas'][] = $tN;
                }
                $iniN['listas'][] = $lstN;
            }
            $estNorm['iniciativas'][] = $iniN;
        }
        foreach (array_values((array)($dec['hitos'] ?? [])) as $ho => $h) {
            if (!is_array($h)) continue;
            $hTipo = (string)($h['tipo'] ?? 'hito');
            if (!isset(pj_tipos_hito()[$hTipo])) $hTipo = 'hito';
            $estNorm['hitos'][] = ['nombre'      => trim((string)($h['nombre'] ?? '')) ?: ('Hito ' . ($ho + 1)),
                                   'tipo'        => $hTipo,
                                   'offset_dias' => max(0, (int)($h['offset_dias'] ?? 0))];
        }
    }
}

if ($errors) return ['errors' => $errors, 'old' => $_POST];

$json = json_encode($estNorm, JSON_UNESCAPED_UNICODE);
$now  = date('Y-m-d H:i:s'); // fecha en PHP: portabilidad

try {
    if ($id > 0) {
        $prev = pj_fetch('pj_plantillas', $id);
        if (!$prev) return ['ok' => false, 'type' => 'error', 'msg' => 'La plantilla que intentas editar ya no existe.'];
        $pdo->prepare('UPDATE pj_plantillas SET nombre = ?, tipo = ?, descripcion = ?, estructura = ?, updated_at = ? WHERE id = ?')
            ->execute([$nombre, $tipo, $desc, $json, $now, $id]);
        pj_audit(null, 'pj_plantillas', $id, 'editar', 'nombre', $prev['nombre'], $nombre);
        $msg = 'Plantilla «' . $nombre . '» actualizada.';
    } else {
        $pdo->prepare('INSERT INTO pj_plantillas (nombre, tipo, descripcion, estructura, origen, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$nombre, $tipo, $desc, $json, 'manual', $now, $now]);
        $id = (int)$pdo->lastInsertId();
        pj_audit(null, 'pj_plantillas', $id, 'crear', 'nombre', null, $nombre);
        $msg = 'Plantilla «' . $nombre . '» creada.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar la plantilla: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => $msg];
