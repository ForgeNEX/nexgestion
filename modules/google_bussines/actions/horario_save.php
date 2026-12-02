<?php
/**
 * GOOGLE BUSINESS · Acción horario_save — guarda el horario semanal completo
 * (los 7 días de golpe, Sección 3). Recibe listing_id + arrays por día
 * (cerrado[d], apertura1[d], cierre1[d], apertura2[d], cierre2[d]).
 * Valida formato HH:MM y coherencia de franjas (cierre > apertura; la 2ª
 * franja requiere la 1ª y empieza tras su cierre), reescribe gb_horarios
 * (DELETE + INSERT, portable), registra historial (tipo 'horario', solo días
 * que cambian), refresca completitud y crea tarea si la cuenta es manual.
 * Éxito: HX-Redirect a la ficha (&tab=horarios&saved=1); con ajax=1 JSON.
 * Errores: return ['errors'=>['dia_N'=>msg], 'old'=>$_POST].
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listing.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$listingId = (int)($_POST['listing_id'] ?? ($_GET['id'] ?? 0));
$l = $listingId ? gb_listing($listingId) : null;
if (!$l) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$dias     = gb_dias_semana();
$cerrados = (array)($_POST['cerrado'] ?? []);
$a1 = (array)($_POST['apertura1'] ?? []); $c1 = (array)($_POST['cierre1'] ?? []);
$a2 = (array)($_POST['apertura2'] ?? []); $c2 = (array)($_POST['cierre2'] ?? []);

$hhmm = fn(string $v): bool => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);

// ── Validación + normalización de los 7 días ────────────────────────────────
$errors = []; $nuevo = [];
for ($d = 0; $d < 7; $d++) {
    $cerrado = !empty($cerrados[$d]) ? 1 : 0;
    $va1 = trim((string)($a1[$d] ?? '')); $vc1 = trim((string)($c1[$d] ?? ''));
    $va2 = trim((string)($a2[$d] ?? '')); $vc2 = trim((string)($c2[$d] ?? ''));
    if ($cerrado) {
        $nuevo[$d] = ['cerrado' => 1, 'apertura1' => null, 'cierre1' => null, 'apertura2' => null, 'cierre2' => null];
        continue;
    }
    foreach ([$va1, $vc1, $va2, $vc2] as $v) {
        if ($v !== '' && !$hhmm($v)) { $errors['dia_' . $d] = 'Hora no válida (formato HH:MM).'; break;    }
    }
    if (isset($errors['dia_' . $d])) continue;
    if (($va1 === '') !== ($vc1 === '')) {
        $errors['dia_' . $d] = 'La primera franja necesita apertura y cierre.';
        continue;
    }
    if ($va1 !== '' && $vc1 <= $va1) {
        $errors['dia_' . $d] = 'El cierre de la primera franja debe ser posterior a la apertura.';
        continue;
    }
    if ($va2 !== '' || $vc2 !== '') {
        if ($va1 === '') { $errors['dia_' . $d] = 'La segunda franja requiere haber rellenado la primera.'; continue; }
        if ($va2 === '' || $vc2 === '') { $errors['dia_' . $d] = 'La segunda franja necesita apertura y cierre.'; continue; }
        if ($vc2 <= $va2) { $errors['dia_' . $d] = 'El cierre de la segunda franja debe ser posterior a su apertura.'; continue; }
        if ($va2 < $vc1) { $errors['dia_' . $d] = 'La segunda franja debe empezar después del cierre de la primera.'; continue; }
    }
    $nuevo[$d] = [
        'cerrado'   => 0,
        'apertura1' => $va1 !== '' ? $va1 : null,
        'cierre1'   => $vc1 !== '' ? $vc1 : null,
        'apertura2' => $va2 !== '' ? $va2 : null,
        'cierre2'   => $vc2 !== '' ? $vc2 : null,
    ];
}

if ($errors) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Revisa los días marcados en rojo.', 'errors' => $errors, 'old' => $_POST];
}

// ── Persistencia: los 7 días de golpe (DELETE + INSERT, SQL portable) ───────
$st = $pdo->prepare('SELECT * FROM gb_horarios WHERE listing_id = ?');
$st->execute([$listingId]);
$antes = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $h) $antes[(int)$h['dia']] = $h;

$resumen = function (?array $h): string {
    if (!$h || (int)($h['cerrado'] ?? 0) === 1) return 'Cerrado';
    if (empty($h['apertura1'])) return 'Sin horario';
    $s = $h['apertura1'] . '–' . $h['cierre1'];
    if (!empty($h['apertura2'])) $s .= ' y ' . $h['apertura2'] . '–' . $h['cierre2'];
    return $s;
};

$pdo->prepare('DELETE FROM gb_horarios WHERE listing_id = ?')->execute([$listingId]);
$ins = $pdo->prepare('INSERT INTO gb_horarios (listing_id, dia, cerrado, apertura1, cierre1, apertura2, cierre2)
                      VALUES (?,?,?,?,?,?,?)');
$cambios = [];
for ($d = 0; $d < 7; $d++) {
    $n = $nuevo[$d];
    $ins->execute([$listingId, $d, $n['cerrado'], $n['apertura1'], $n['cierre1'], $n['apertura2'], $n['cierre2']]);
    $oldTxt = $resumen($antes[$d] ?? null);
    $newTxt = $resumen($n);
    if ($oldTxt !== $newTxt) {
        gb_historial_log($listingId, 'horario', 'Horario · ' . $dias[$d], $oldTxt, $newTxt);
        $cambios[] = $dias[$d] . ': ' . $newTxt;
    }
}
$pdo->prepare('UPDATE gb_listings SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $listingId]);

// Completitud (regla dura §12)
gb_completitud_refresh($listingId);

// Modo manual → tarea con checklist (regla dura §11)
$tareaCreada = false;
if ($cambios && gb_listing_es_manual($listingId)) {
    gb_tarea_crear($listingId, 'Actualizar horarios en Google · ' . $l['nombre'],
        "Aplicar a mano en Google Business Profile el nuevo horario semanal:\n- " . implode("\n- ", $cambios),
        'cambio');
    $tareaCreada = true;
}

$msg = $cambios
    ? 'Horario semanal guardado (' . count($cambios) . ' día' . (count($cambios) === 1 ? '' : 's') . ' modificado' . (count($cambios) === 1 ? '' : 's') . ').'
    : 'Horario semanal guardado (sin cambios).';
if ($tareaCreada) $msg .= ' Cambios añadidos a tareas pendientes (cuenta manual).';

$redirect = 'router.php?view=gb_listing&id=' . $listingId . '&tab=horarios&saved=1';
if (!empty($_GET['ajax']) || !empty($_POST['ajax'])) {
    return gb_action_respond(['ok' => true, 'redirect' => $redirect, 'msg' => $msg]);
}
if (!headers_sent()) header('HX-Redirect: ' . $redirect);
return;
