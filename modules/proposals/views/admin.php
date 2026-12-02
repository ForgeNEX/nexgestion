<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/proposals/views/admin.php

/** @var PDO $pdo */
$stmt = $pdo->query("SELECT COUNT(*) as total FROM proposals");
$total_sent = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

$stmt = $pdo->query("SELECT * FROM proposals ORDER BY sent_at DESC LIMIT 50");
$proposals = $stmt->fetchAll(PDO::FETCH_ASSOC);

$publicBaseLink = '';
try {
    $stmtAlias = $pdo->prepare("
        SELECT alias_path
        FROM public_route_aliases
        WHERE module_slug = 'proposals' AND endpoint_id = 'view_proposal' AND is_enabled = 1
        LIMIT 1
    ");
    $stmtAlias->execute();
    $aliasPath = trim((string) ($stmtAlias->fetchColumn() ?: ''));
    if ($aliasPath !== '') {
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443)) ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $basePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/router.php'))), '/');
        $baseUrl = $scheme . '://' . $host . (($basePath === '' || $basePath === '/') ? '' : $basePath);
        $publicBaseLink = $baseUrl . app_public_url($aliasPath) . '&id=';
    }
} catch (Throwable $e) {
    $publicBaseLink = '';
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Propuestas';
    $moduleHeroDescription = 'Gestión operativa de Propuestas.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="max-w-7xl mx-auto p-4 md:p-8 space-y-8 animate-fade-in" x-data="{
    searchQuery: '',
    loading: false,
    previewId: null,
    previewLoading: false,
    previewHtml: '',
    showPreview: false,
    
    openPreview(id) {
        this.previewId = id;
        this.showPreview = true;
        this.previewLoading = true;
        this.previewHtml = '';
        fetch(`router.php?view=proposals_list&action=api_get_content&id=${encodeURIComponent(id)}`)
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    this.previewHtml = data.content;
                } else {
                    alert('Error: ' + data.message);
                    this.showPreview = false;
                }
            })
            .catch(err => {
                alert('Error al cargar');
                this.showPreview = false;
            })
            .finally(() => this.previewLoading = false);
    },
    
    deleteProposal(id) {
        if(!confirm('¿Eliminar esta propuesta?')) return;
        // The core CRM normally handles deletes through HTMX, 
        // we can trigger a form or a direct fetch here
    }
}">

    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div class="flex flex-col sm:flex-row gap-3 w-full md:w-auto">
            <div class="relative flex-1 sm:w-64">
                <i data-core-icon="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-secondary"></i>
                <input type="text" x-model="searchQuery" placeholder="Buscar propuesta..." class="w-full bg-surface border border-secondary/20 rounded-md pl-10 pr-4 py-2 text-sm text-primary focus:outline-hidden focus:border-tertiary focus:ring-1 focus:ring-tertiary transition-colors">
            </div>
            <button hx-get="router.php?view=proposals_create" hx-target="#main-content" hx-push-url="admin.php?view=proposals_create" class="bg-tertiary text-on_primary font-bold px-4 py-2 rounded-md shadow-xs transition-transform hover:-translate-y-0.5 flex items-center gap-2">
                <i data-core-icon="plus" class="w-4 h-4"></i> <span class="label-mono font-bold">Nueva Propuesta</span>
            </button>
        </div>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-surface rounded-lg p-4 border border-secondary/20 flex flex-col justify-between">
            <div class="flex justify-between items-start mb-2">
                <span class="label-mono text-secondary">Total Enviadas</span>
                <i data-core-icon="send" class="w-4 h-4 text-secondary/50"></i>
            </div>
            <span class="text-2xl font-bold font-display text-primary"><?php echo $total_sent; ?></span>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-surface rounded-lg border border-secondary/20 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-neutral text-secondary text-[10px] uppercase font-bold tracking-wider">
                    <tr>
                        <th class="p-4 border-b border-secondary/10">Ref / Cliente</th>
                        <th class="p-4 border-b border-secondary/10 hidden md:table-cell">Asunto</th>
                        <th class="p-4 border-b border-secondary/10 text-right">Importe</th>
                        <th class="p-4 border-b border-secondary/10 hidden sm:table-cell">Estado</th>
                        <th class="p-4 border-b border-secondary/10 text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10 text-sm text-primary">
                    <?php if (empty($proposals)): ?>
                        <tr>
                            <td colspan="5" class="p-8 text-center text-secondary italic font-mono text-xs">Aún no hay presupuestos enviados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($proposals as $prop): ?>
                        <tr class="hover:bg-neutral/50 transition-colors" x-show="searchQuery === '' || '<?php echo strtolower(htmlspecialchars($prop['proposal_id'] . ' ' . $prop['client_name'] . ' ' . $prop['subject'])); ?>'.includes(searchQuery.toLowerCase())">
                            <td class="p-4">
                                <div class="font-bold text-primary"><?php echo htmlspecialchars($prop['client_name']); ?></div>
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="label-mono text-tertiary px-1 py-0.5 bg-tertiary/10 rounded border border-tertiary/20 text-[9px]"><?php echo htmlspecialchars($prop['proposal_id']); ?></span>
                                    <span class="text-xs text-secondary hidden sm:inline"><?php echo htmlspecialchars($prop['client_email']); ?></span>
                                </div>
                            </td>
                            <td class="p-4 hidden md:table-cell">
                                <div class="truncate max-w-[200px] text-sm"><?php echo htmlspecialchars($prop['subject']); ?></div>
                                <div class="text-[10px] text-secondary font-mono mt-1 opacity-70"><?php echo htmlspecialchars($prop['template_name'] ?? ''); ?></div>
                            </td>
                            <td class="p-4 text-right">
                                <div class="font-bold font-mono"><?php echo number_format((float)($prop['total_amount'] ?? 0), 2, ',', '.'); ?> €</div>
                                <div class="text-[10px] text-secondary mt-1"><?php echo date('d/m/Y', strtotime($prop['sent_at'])); ?></div>
                            </td>
                            <td class="p-4 hidden sm:table-cell">
                                <?php 
                                    $status = $prop['status'] ?? 'sent';
                                    $statusColors = [
                                        'sent' => 'bg-blue-100 text-blue-700 border-blue-200',
                                        'accepted' => 'bg-green-100 text-green-700 border-green-200',
                                        'rejected' => 'bg-red-100 text-red-700 border-red-200',
                                        'reviewing' => 'bg-amber-100 text-amber-700 border-amber-200'
                                    ];
                                    $color = $statusColors[$status] ?? 'bg-secondary/10 text-secondary border-secondary/20';
                                    $label = match($status) {
                                        'sent' => 'Enviado',
                                        'accepted' => 'Aceptado',
                                        'rejected' => 'Rechazado',
                                        'reviewing' => 'En revisión',
                                        default => strtoupper($status)
                                    };
                                ?>
                                <span class="label-mono text-[9px] px-2 py-1 rounded-xs border <?php echo $color; ?>"><?php echo $label; ?></span>
                            </td>
                            <td class="p-4">
                                <div class="flex items-center justify-center gap-3">
                                    <button @click="openPreview('<?php echo $prop['proposal_id']; ?>')" class="text-secondary hover:text-primary transition" title="Ver Desglose">
                                        <i data-core-icon="eye" class="w-4 h-4"></i>
                                    </button>
                                    <button hx-get="router.php?view=proposals_create&reuse=<?php echo urlencode($prop['proposal_id']); ?>" hx-target="#main-content" hx-push-url="admin.php?view=proposals_create&reuse=<?php echo urlencode($prop['proposal_id']); ?>" class="text-secondary hover:text-tertiary transition" title="Usar como base">
                                        <i data-core-icon="copy" class="w-4 h-4"></i>
                                    </button>
                                    <?php if ($publicBaseLink !== ''): ?>
                                        <a href="<?php echo s($publicBaseLink . urlencode($prop['proposal_id'])); ?>" target="_blank" rel="noopener" class="text-secondary hover:text-green-600 transition" title="Enlace Público">
                                            <i data-core-icon="external-link" class="w-4 h-4"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-secondary/40 cursor-not-allowed" title="Publica el alias del endpoint para habilitar este enlace">
                                            <i data-core-icon="external-link" class="w-4 h-4"></i>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Preview Modal -->
    <div x-show="showPreview" class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6" x-cloak>
        <div x-show="showPreview" x-transition.opacity class="absolute inset-0 bg-primary/60 backdrop-blur-xs" @click="showPreview = false"></div>
        <div x-show="showPreview" x-transition.scale.95 class="relative w-full max-w-4xl h-[90vh] bg-surface border border-secondary/20 rounded-xl shadow-2xl flex flex-col overflow-hidden">
            <div class="flex justify-between items-center p-4 border-b border-secondary/20 bg-neutral">
                <h3 class="font-display font-bold text-primary uppercase">
                    Vista Previa: <span x-text="previewId" class="text-tertiary font-mono tracking-widest ml-2"></span>
                </h3>
                <button @click="showPreview = false" class="text-secondary hover:text-primary transition"><i data-core-icon="x" class="w-5 h-5"></i></button>
            </div>
            
            <div class="flex-1 bg-white relative overflow-hidden">
                <div x-show="previewLoading" class="absolute inset-0 flex items-center justify-center bg-white/80 z-10">
                    <i data-core-icon="loader-circle" class="w-7 h-7 text-tertiary animate-spin"></i>
                </div>
                <iframe x-ref="iframe" :srcdoc="previewHtml" class="w-full h-full border-none bg-white"></iframe>
            </div>
        </div>
    </div>
</div>

