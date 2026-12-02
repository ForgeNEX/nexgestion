<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$students = $credentials = [];
try {
    $students = $pdo->query("SELECT s.id, s.first_name, s.last_name, s.age_years FROM mod_water_students s WHERE s.is_active = 1 AND (s.age_years >= 18 OR EXISTS (SELECT 1 FROM mod_water_student_guardians sg WHERE sg.student_id = s.id AND sg.authority_status = 'verified')) ORDER BY s.first_name, s.last_name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $credentials = $pdo->query("SELECT q.id, q.status, q.issued_at, q.revoked_at, s.first_name, s.last_name FROM mod_water_qr_credentials q INNER JOIN mod_water_students s ON s.id = q.student_id ORDER BY q.created_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { error_log('school_water credentials view error: ' . $e->getMessage()); }
$moduleHeroTitle = 'Credenciales QR';
$moduleHeroDescription = 'Carnets supervisados: el QR contiene un token opaco y se muestra solo al emitirlo.';
require __DIR__ . '/../../../views/partials/module_hero.php';
$token = $flash && ($flash['ok'] ?? false) ? (string) ($flash['credential_token'] ?? '') : '';
$credentialTableRows = array_map(static function (array $credential): array {
    $last = trim((string) ($credential['last_name'] ?? ''));
    return ['id' => (int) $credential['id'], 'student' => trim((string) $credential['first_name'] . ' ' . ($last !== '' ? mb_substr($last, 0, 1) . '.' : '')), 'status' => (string) $credential['status'], 'issued_at' => (string) $credential['issued_at']];
}, $credentials);
$credentialTablePayload = json_encode($credentialTableRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
<div id="water-credentials-root" class="mt-5 space-y-4" data-core-select-engine="native">
<?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? ($feedbackOk ? 'Guardado.' : 'Error'))); ?><div data-action-feedback="1" data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($feedbackMessage); ?>" data-ds-component="badge" data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>" class="rounded-md border p-3 text-sm"><?php echo s($feedbackMessage); ?></div><?php endif; ?>
<?php if ($token !== ''): ?><section data-ds-accent="special" class="rounded-lg border border-secondary/15 bg-surface p-5"><h3 data-ds-accent-role="text" class="font-semibold">QR recién emitido</h3><p class="mt-1 text-sm text-secondary">Entréguelo ahora. Al salir de esta vista no se podrá recuperar.</p><canvas id="water-issued-qr" class="mt-4 bg-white p-3"></canvas></section><?php endif; ?>
<section class="rounded-lg border border-secondary/15 bg-surface p-5"><h3 class="font-semibold text-primary">Emitir o regenerar</h3><form class="mt-3 flex flex-col gap-3 md:flex-row" hx-post="router.php?view=water_credenciales&amp;action=issue_qr_credential" hx-target="#main-content"><select required name="student_id" data-core-select class="min-w-0 flex-1"><option value="">Seleccionar alumno autorizado</option><?php foreach ($students as $student): $last = trim((string) $student['last_name']); ?><option value="<?php echo (int) $student['id']; ?>"><?php echo s((string) $student['first_name'] . ' ' . ($last !== '' ? mb_substr($last, 0, 1) . '.' : '') . ' · ' . (int) $student['age_years'] . ' años'); ?></option><?php endforeach; ?></select><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Emitir QR</button></form></section>
<section class="rounded-lg border border-secondary/15 bg-surface p-5"><h3 class="font-semibold text-primary">Historial de credenciales</h3><div id="water-credentials-table" class="mt-3"></div></section></div>
<div id="water-credential-revoke-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="confirmation" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--confirmation"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="water-credential-revoke-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Credenciales</p><h3 id="water-credential-revoke-title" class="core-pines-modal__title">Revocar credencial</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar confirmación">×</button></header><form class="core-pines-modal__form" hx-post="router.php?view=water_credenciales&amp;action=revoke_qr_credential" hx-target="#main-content"><input id="water-credential-revoke-id" type="hidden" name="credential_id"><div class="core-pines-modal__body"><p class="text-sm text-primary">El QR dejará de ser válido inmediatamente. Podrás emitir otra credencial más adelante.</p></div><footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cancelar</button><button type="submit" data-ds-accent="danger" data-ds-accent-role="badge" class="rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold">Revocar</button></footer></form></section></div></div>
<script data-fragment-script="water-credentials-table">
(() => {
    const root = document.getElementById('water-credentials-table');
    if (!root || root.dataset.mounted === 'true') return;
    const token = <?php echo json_encode($token); ?>;
    const rows = <?php echo $credentialTablePayload; ?>;
    const mount = () => {
        if (!root.isConnected || root.dataset.mounted === 'true') return;
        root.dataset.mounted = 'true';
        const canvas = document.getElementById('water-issued-qr');
        if (token && canvas && window.CoreQr) window.CoreQr.renderToCanvas(canvas, token, { width: 240, margin: 1 });
        window.CoreSelect?.mount(document.getElementById('water-credentials-root') || document);
        window.CorePines?.mountModals?.(document);
        new window.Tabulator(root, {data:rows,layout:'fitColumns',responsiveLayout:'collapse',pagination:true,paginationSize:25,columns:[
            {title:'Alumno',field:'student',headerFilter:'input',minWidth:180},
            {title:'Estado',field:'status',headerFilter:'list',headerFilterParams:{values:{'':'Todos',active:'Activa',revoked:'Revocada'}}},
            {title:'Emisión',field:'issued_at',minWidth:160},
            {title:'',field:'id',width:110,headerSort:false,formatter:(cell)=>cell.getRow().getData().status==='active'?'<button type="button" data-ds-accent="danger" data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 text-xs">Revocar</button>':'',cellClick:(event,cell)=>{if(cell.getRow().getData().status!=='active')return;const input=document.getElementById('water-credential-revoke-id');if(input)input.value=String(cell.getValue()||'');window.CorePines?.openModal?.('water-credential-revoke-modal',{initialFocus:'#water-credential-revoke-title'});}}
        ]});
    };
    if (!window.CRMAssetLoader) return;
    Promise.all([window.CRMAssetLoader.load('qr'), window.CRMAssetLoader.load('tabulator')]).then(mount).catch((error) => console.error('No se pudieron cargar los recursos de credenciales QR.', error));
})();
</script>
