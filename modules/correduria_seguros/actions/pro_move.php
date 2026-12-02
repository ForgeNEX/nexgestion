<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · mover de etapa (drag&drop del kanban y selects de etapa).
 * POST id, stage. Contrato con la vista (csProMove):
 *   - etapa válida y "viva" → actualiza stage/probability/stage_changed_at → {ok:true,msg}
 *   - stage=perdido → {ok:false, need:'lose_reason'} (la vista abre el modal de motivo → pro_lose)
 *   - stage=ganado  → {ok:false, need:'convert'}     (la vista lanza csProConvert → pro_convert)
 * Reactivar un perdido limpia lost_reason. Audita el cambio de etapa.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('editar');

$id    = (int)($_POST['id'] ?? 0);
$stage = trim((string)($_POST['stage'] ?? ''));

$p = cs_fetch('cs_prospectos', $id);
if (!$p) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];

$stages = cs_prospect_stages();
if (!isset($stages[$stage])) return ['ok' => false, 'msg' => 'Etapa no válida.', 'type' => 'error'];
if ($stage === $p['stage']) return ['ok' => true];

// Las etapas finales tienen flujo propio (motivo de pérdida / conversión en cliente)
if ($stage === 'perdido') return ['ok' => false, 'need' => 'lose_reason'];
if ($stage === 'ganado')  return ['ok' => false, 'need' => 'convert'];

$pdo->prepare("UPDATE cs_prospectos
               SET stage = ?, probability = ?, stage_changed_at = CURRENT_TIMESTAMP,
                   lost_reason = NULL, updated_at = CURRENT_TIMESTAMP
               WHERE id = ?")
    ->execute([$stage, (int)$stages[$stage]['prob'], $id]);

cs_audit('prospectos', $id, 'editar', 'stage', $p['stage'], $stage);

return ['ok' => true, 'msg' => '«' . cs_pro_name($p) . '» movido a ' . $stages[$stage]['label'] . '.'];
