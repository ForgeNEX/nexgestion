<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_expediente.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../src/AI/AIEngine.php';

use App\AI\AIEngine;

header('Content-Type: application/json; charset=utf-8');
ob_start();

$result = ['ok' => false, 'error' => null, 'summary' => null, 'note_id' => null];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) throw new Exception('Database connection not available');

    $petId    = (int) ($_POST['pet_id'] ?? 0);
    $saveNote = !empty($_POST['save_note']);
    $existing = trim((string) ($_POST['summary'] ?? ''));
    $userId   = (int) ($_SESSION['user_id'] ?? 0);

    if ($petId <= 0) throw new Exception('ID de mascota inválido.');

    // If save_note + existing text, just save it — no API call needed
    if ($saveNote && $existing !== '') {
        $ins = $pdo->prepare(
            'INSERT INTO mod_clientes_peludos_historial
             (pet_id, entry_type, entry_title, entry_notes, created_by, created_at)
             VALUES (:pet_id, :type, :title, :notes, :by, CURRENT_TIMESTAMP)'
        );
        $ins->execute([
            ':pet_id' => $petId,
            ':type'   => 'ia_resumen',
            ':title'  => 'Resumen IA · ' . date('d/m/Y'),
            ':notes'  => $existing,
            ':by'     => $userId > 0 ? $userId : null,
        ]);
        $result['ok']      = true;
        $result['note_id'] = (int) $pdo->lastInsertId();
        ob_end_clean();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Fetch pet info
    $stPet = $pdo->prepare(
        'SELECT pet_name, breed, age_years, status, medical_alert, temperament_tag
         FROM mod_clientes_peludos_pets WHERE id = :id LIMIT 1'
    );
    $stPet->execute([':id' => $petId]);
    $pet = $stPet->fetch(PDO::FETCH_ASSOC);
    if (!$pet) throw new Exception('Mascota no encontrada.');

    // Fetch history (max 60 entries, chronological)
    $stHist = $pdo->prepare(
        'SELECT entry_type, entry_title, entry_notes, created_at
         FROM mod_clientes_peludos_historial
         WHERE pet_id = :id AND entry_type != :skip
         ORDER BY created_at ASC LIMIT 60'
    );
    $stHist->execute([':id' => $petId, ':skip' => 'ia_resumen']);
    $history = $stHist->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (empty($history)) throw new Exception('No hay entradas de historial para analizar. Añade al menos una visita antes de generar el resumen.');

    // Build prompt
    $typeMap = ['medico' => 'Médico', 'comportamiento' => 'Comportamiento', 'tecnico' => 'Técnico'];
    $historyText = '';
    foreach ($history as $h) {
        $typeLabel   = $typeMap[$h['entry_type']] ?? 'Técnico';
        $dateShort   = substr((string) ($h['created_at'] ?? ''), 0, 10);
        $historyText .= "- [{$typeLabel}] {$h['entry_title']} ({$dateShort})";
        if (!empty($h['entry_notes'])) {
            $historyText .= "\n  Notas: " . $h['entry_notes'];
        }
        $historyText .= "\n";
    }

    $petLine = (string) $pet['pet_name'];
    $petLine .= !empty($pet['breed']) ? ', ' . $pet['breed'] : '';
    $petLine .= ', ' . (int) $pet['age_years'] . ' años';
    $petLine .= ', estado: ' . $pet['status'];
    if (!empty($pet['medical_alert'])) $petLine .= '. Alerta médica: ' . $pet['medical_alert'];
    if (!empty($pet['temperament_tag'])) $petLine .= '. Etiquetas: ' . $pet['temperament_tag'];

    $prompt = <<<PROMPT
Eres asistente experto en peluquería y cuidado canino/felino. Analiza el historial de una mascota y genera un resumen de comportamiento breve y útil para el equipo de trabajo.

Mascota: {$petLine}

Historial de visitas:
{$historyText}

Genera un resumen en español con estas tres secciones (máximo 2-3 frases cada una):
**Patrón de visitas**: frecuencia y regularidad observada.
**Comportamiento en sesiones**: reacciones, incidencias recurrentes o mejoras notables.
**Recomendaciones para la próxima visita**: puntos de atención específicos.

Sé conciso y práctico. Evita tecnicismos innecesarios.
PROMPT;

    // Call AI via core AIEngine
    $aiResult = (new AIEngine($pdo))->chatTask(
        [['role' => 'user', 'content' => $prompt]],
        'summary',
        ['max_tokens' => 700]
    );

    if (!(bool) ($aiResult['ok'] ?? false)) {
        throw new Exception((string) ($aiResult['error'] ?? 'Error en IA Core'));
    }

    $summary = trim((string) ($aiResult['content'] ?? ''));
    $result['summary'] = $summary;

    // If save_note requested and no existing text was supplied (single-call flow)
    if ($saveNote) {
        $ins = $pdo->prepare(
            'INSERT INTO mod_clientes_peludos_historial
             (pet_id, entry_type, entry_title, entry_notes, created_by, created_at)
             VALUES (:pet_id, :type, :title, :notes, :by, CURRENT_TIMESTAMP)'
        );
        $ins->execute([
            ':pet_id' => $petId,
            ':type'   => 'ia_resumen',
            ':title'  => 'Resumen IA · ' . date('d/m/Y'),
            ':notes'  => $summary,
            ':by'     => $userId > 0 ? $userId : null,
        ]);
        $result['note_id'] = (int) $pdo->lastInsertId();
    }

    $result['ok'] = true;

} catch (Throwable $e) {
    error_log('clientes_peludos generate_ai_summary error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
