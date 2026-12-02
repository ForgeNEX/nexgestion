<?php
/**
 * whatsapp · contacto_bulk — acciones masivas sobre contactos seleccionados.
 * POST: op = etiqueta | agente | no_contactar ; ids[] = contactos.
 *   - etiqueta:     etiqueta_id → se añade a TODAS las conversaciones de cada contacto.
 *   - agente:       agente_id (0 = quitar) → agente_habitual_id.
 *   - no_contactar: valor (1|0) → marca/desmarca opt-out. Solo admin.
 * (La exportación de la selección va por GET a contacto_export con ids[].)
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_contactos.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$op = strtolower(trim((string) ($_POST['op'] ?? '')));
$idsRaw = $_POST['ids'] ?? [];
if (is_string($idsRaw)) { $idsRaw = explode(',', $idsRaw); }
$ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsRaw), fn($v) => $v > 0)));
if ($ids === []) { return ['ok' => false, 'error' => 'No has seleccionado ningún contacto.']; }
if (count($ids) > 500) { return ['ok' => false, 'error' => 'Selecciona como máximo 500 contactos por operación.']; }

$agent = wa_current_agent($pdo, wa_current_user_id());
if ($agent['rol'] === 'lectura') { return ['ok' => false, 'error' => 'Tu rol en WhatsApp es de solo lectura.']; }

$inList = implode(',', $ids); // enteros ya casteados
$stmt = $pdo->query('SELECT id FROM wa_contactos WHERE id IN (' . $inList . ')');
$existentes = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
if ($existentes === []) { return ['ok' => false, 'error' => 'Ninguno de los contactos seleccionados existe ya.']; }
$inList = implode(',', $existentes);
$n = count($existentes);

switch ($op) {
    case 'etiqueta': {
        $etiquetaId = (int) ($_POST['etiqueta_id'] ?? 0);
        if ($etiquetaId <= 0) { return ['ok' => false, 'error' => 'Elige la etiqueta a añadir.']; }
        $s = $pdo->prepare('SELECT nombre FROM wa_etiquetas WHERE id = ?');
        $s->execute([$etiquetaId]);
        $nombreEtq = $s->fetchColumn();
        if (!$nombreEtq) { return ['ok' => false, 'error' => 'La etiqueta no existe.']; }
        $convs = $pdo->query('SELECT id FROM wa_conversaciones WHERE contacto_id IN (' . $inList . ')')->fetchAll(PDO::FETCH_COLUMN);
        $ya = $pdo->prepare('SELECT 1 FROM wa_conversacion_etiquetas WHERE conversacion_id = ? AND etiqueta_id = ?');
        $ins = $pdo->prepare('INSERT INTO wa_conversacion_etiquetas (conversacion_id, etiqueta_id) VALUES (?, ?)');
        $anadidas = 0;
        foreach ($convs as $cid) {
            $cid = (int) $cid;
            $ya->execute([$cid, $etiquetaId]);
            if ($ya->fetchColumn()) { continue; }
            $ins->execute([$cid, $etiquetaId]);
            wa_system_message($pdo, $cid, "Etiqueta '" . $nombreEtq . "' añadida");
            $anadidas++;
        }
        return ['ok' => true, 'contactos' => $n, 'conversaciones' => $anadidas,
            'mensaje' => 'Etiqueta "' . $nombreEtq . '" añadida a ' . $anadidas . ' conversación(es) de ' . $n . ' contacto(s).'];
    }
    case 'agente': {
        $agenteId = (int) ($_POST['agente_id'] ?? 0);
        $nombreAg = null;
        if ($agenteId > 0) {
            try {
                $s = $pdo->prepare('SELECT name FROM users WHERE id = ?');
                $s->execute([$agenteId]);
                $nombreAg = $s->fetchColumn();
                if ($nombreAg === false) { return ['ok' => false, 'error' => 'El agente indicado no existe.']; }
            } catch (Throwable $e) {}
        }
        $pdo->prepare('UPDATE wa_contactos SET agente_habitual_id = ? WHERE id IN (' . $inList . ')')->execute([$agenteId > 0 ? $agenteId : null]);
        return ['ok' => true, 'contactos' => $n,
            'mensaje' => $agenteId > 0
                ? ($nombreAg ? '"' . $nombreAg . '"' : 'Agente') . ' asignado como habitual a ' . $n . ' contacto(s).'
                : 'Agente habitual quitado de ' . $n . ' contacto(s).'];
    }
    case 'no_contactar': {
        if ($agent['rol'] !== 'admin') { return ['ok' => false, 'error' => 'Solo un administrador de WhatsApp puede marcar "No contactar" en bloque.']; }
        $valor = (!isset($_POST['valor']) || (string) $_POST['valor'] !== '0') ? 1 : 0;
        $pdo->prepare('UPDATE wa_contactos SET no_contactar = ? WHERE id IN (' . $inList . ')')->execute([$valor]);
        return ['ok' => true, 'contactos' => $n,
            'mensaje' => ($valor ? 'Marcados como "No contactar": ' : 'Quitada la marca "No contactar" a ') . $n . ' contacto(s).'];
    }
}

return ['ok' => false, 'error' => 'Operación masiva no válida (etiqueta | agente | no_contactar).'];
