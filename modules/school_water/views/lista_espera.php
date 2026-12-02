<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// Obtener alumnos en espera (activos pero NO en producción)
$waitlist = [];
try {
    $stmt = $pdo->query("
        SELECT s.* 
        FROM mod_water_students s
        LEFT JOIN mod_water_block_students bs ON s.id = bs.student_id
        WHERE s.is_active = 1 AND bs.id IS NULL
        ORDER BY s.created_at ASC
    ");
    $waitlist = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) { error_log('school_water waitlist view error: ' . $e->getMessage()); }

// Helpers para días
$allDays = ['L' => 'Lunes', 'M' => 'Martes', 'X' => 'Miércoles', 'J' => 'Jueves', 'V' => 'Viernes', 'S' => 'Sábado'];
$waitlistTableRows = array_map(static function (array $student, int $index): array {
    $days = json_decode((string) ($student['requested_days_json'] ?? '[]'), true);
    return ['id' => (int) $student['id'], 'turn' => $index + 1, 'created_at' => (string) $student['created_at'], 'student' => trim((string) $student['first_name'] . ' ' . (string) $student['last_name']), 'category' => (string) ($student['category'] ?? ''), 'age' => $student['age_years'] !== null ? (int) $student['age_years'] : null, 'days' => is_array($days) ? array_values($days) : []];
}, $waitlist, array_keys($waitlist));
$waitlistTablePayload = json_encode($waitlistTableRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Lista de Espera';
    $moduleHeroDescription = 'Gestión operativa de Lista de Espera.';
    ob_start();
?>
    <a href="router.php?view=water_cribado" hx-get="router.php?view=water_cribado" hx-target="#main-content" class="inline-flex rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold text-primary">Abrir cribado</a>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="water-waitlist-root" class="mx-auto max-w-[1400px] space-y-5 px-4 py-6">
    <?php if ($flash): ?>
        <?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? '')); ?>
        <div data-action-feedback="1" data-feedback-type="<?= $feedbackOk ? 'success' : 'error' ?>" data-feedback-message="<?= s($feedbackMessage) ?>" data-ds-component="badge" data-ds-accent="<?= $feedbackOk ? 'success' : 'danger' ?>" data-ds-accent-role="indicator" role="<?= $feedbackOk ? 'status' : 'alert' ?>" class="rounded-md border p-4 text-sm"><?= s($feedbackMessage) ?></div>
    <?php endif; ?>

    <section class="overflow-hidden rounded-lg border border-secondary/15 bg-surface">
        <header class="border-b border-secondary/10 p-4"><h3 class="font-semibold text-primary">Cola por antigüedad</h3><p class="mt-1 text-sm text-secondary">Actualiza aquí los días solicitados sin alterar el orden de entrada.</p></header>
        <div id="water-waitlist-tabulator" class="p-4"></div>
    </section>
</div>

<script data-fragment-script="water-waitlist-table">
(() => { const rows=<?php echo $waitlistTablePayload; ?>; const dayLabels={L:'Lunes',M:'Martes',X:'Miércoles',J:'Jueves',V:'Viernes',S:'Sábado'}; const mount=()=>{const root=document.getElementById('water-waitlist-tabulator');if(!root||!window.Tabulator||root.dataset.mounted==='1')return;root.dataset.mounted='1';const esc=(v)=>String(v).replace(/[&<>"]/g,(c)=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));new window.Tabulator(root,{data:rows,layout:'fitColumns',responsiveLayout:'collapse',pagination:true,paginationSize:25,initialSort:[{column:'turn',dir:'asc'}],columns:[{title:'Turno',field:'turn',width:90,hozAlign:'center'},{title:'Alumno',field:'student',headerFilter:'input',minWidth:200},{title:'Categoría',field:'category',headerFilter:'list',headerFilterParams:{valuesLookup:true}},{title:'Edad',field:'age',width:90,hozAlign:'center'},{title:'Días solicitados',field:'days',minWidth:280,formatter:(cell)=>{const d=cell.getValue()||[];const checked=(key)=>d.includes(key)?' checked':'';return `<form hx-post="router.php?view=water_lista_espera&action=update_waitlist_days" hx-target="#main-content" class="flex flex-wrap items-center gap-1"><input type="hidden" name="student_id" value="${cell.getRow().getData().id}">${Object.keys(dayLabels).map((key)=>`<label class="rounded border border-secondary/20 px-2 py-1 text-xs text-primary"><input type="checkbox" name="days[]" value="${key}"${checked(key)}> ${esc(dayLabels[key])}</label>`).join('')}<button class="ml-1 rounded bg-tertiary px-2 py-1 text-xs font-semibold text-white">Guardar</button></form>`;}}]});if(window.htmx)window.htmx.process(root);};if(typeof window.Tabulator==='function')mount();else if(window.CRMAssetLoader)window.CRMAssetLoader.load('tabulator').then(mount).catch((error)=>console.error('[Natación] No se pudo cargar Tabulator.',error));})();
</script>
