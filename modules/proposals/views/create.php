<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/proposals/views/create.php

/** @var PDO $pdo */
$currentUser = auth_get_current_user($pdo);

if (!function_exists('proposal_extract_text_from_html')) {
    function proposal_extract_text_from_html(?string $html): string {
        $html = (string)$html;
        if ($html === '') return '';
        if (preg_match('/<div[^>]*class="[^"]*proposal-description[^"]*"[^>]*>(.*?)<\/div>/is', $html, $m)) {
            $chunk = preg_replace('/<br\s*\/?>/i', "\n", $m[1]);
            $text = trim(html_entity_decode(strip_tags((string)$chunk), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($text !== '') return $text;
        }
        $fallback = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return mb_substr($fallback, 0, 4000);
    }
}

if (!function_exists('proposal_extract_items_from_html')) {
    function proposal_extract_items_from_html(?string $html): array {
        $html = (string)$html;
        if ($html === '') return [];
        $items = [];
        if (preg_match('/<table[^>]*class="[^"]*proposal-table[^"]*"[^>]*>.*?<tbody>(.*?)<\/tbody>/is', $html, $tbodyMatch)) {
            if (preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', (string)$tbodyMatch[1], $rowMatches)) {
                foreach ($rowMatches[1] as $rowHtml) {
                    if (!preg_match_all('/<td[^>]*>(.*?)<\/td>/is', (string)$rowHtml, $cellMatches)) continue;
                    $cells = $cellMatches[1] ?? [];
                    if (count($cells) < 3) continue;
                    $desc = trim(html_entity_decode(strip_tags((string)($cells[0] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($desc === '') continue;
                    $qtyRaw = trim(html_entity_decode(strip_tags((string)($cells[1] ?? '1')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $qty = (float)str_replace(',', '.', preg_replace('/[^0-9,.\-]/', '', $qtyRaw));
                    if ($qty <= 0) $qty = 1;
                    $priceRaw = trim(html_entity_decode(strip_tags((string)($cells[2] ?? '0')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $price = (float)str_replace(',', '.', preg_replace('/[^0-9,.\-]/', '', $priceRaw));
                    if ($price < 0) $price = 0;
                    $discount = 0.0;
                    if (isset($cells[3])) {
                        $discountRaw = trim(html_entity_decode(strip_tags((string)$cells[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        if (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*%/', $discountRaw, $dm)) {
                            $discount = (float)str_replace(',', '.', $dm[1]);
                        }
                    }
                    $items[] = ['desc' => $desc, 'qty' => $qty, 'price' => $price, 'discount' => max(0.0, min(100.0, $discount))];
                }
            }
        }
        return $items;
    }
}

$targetLeadId = $_GET['lead_id'] ?? null;
$targetClientId = $_GET['client_id'] ?? null;
$prefilledClient = null;
$prefilledClientType = null;
$reuseProposalData = null;

$reuseProposalId = trim((string)($_GET['reuse'] ?? ''));
if ($reuseProposalId !== '') {
    $stmtReuse = $pdo->prepare("SELECT * FROM proposals WHERE proposal_id = ? LIMIT 1");
    $stmtReuse->execute([$reuseProposalId]);
    $reuseProposal = $stmtReuse->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($reuseProposal) {
        $prefilledClient = [
            'name' => (string)($reuseProposal['client_name'] ?? ''),
            'email' => (string)($reuseProposal['client_email'] ?? ''),
        ];
        $targetLeadId = $reuseProposal['lead_id'] ?? $targetLeadId;
        $targetClientId = $reuseProposal['client_id'] ?? $targetClientId;
        $reuseProposalData = [
            'proposal_id' => (string)($reuseProposal['proposal_id'] ?? ''),
            'template_name' => (string)($reuseProposal['template_name'] ?? ''),
            'subject' => (string)($reuseProposal['subject'] ?? ''),
            'description_text' => proposal_extract_text_from_html((string)($reuseProposal['content_html'] ?? '')),
            'items' => proposal_extract_items_from_html((string)($reuseProposal['content_html'] ?? '')),
        ];
    }
}

if ($targetLeadId) {
    $stmt = $pdo->prepare("SELECT name, email FROM prospects WHERE id = ?");
    $stmt->execute([$targetLeadId]);
    $prefilledClient = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($prefilledClient) $prefilledClientType = 'lead';
} elseif ($targetClientId) {
    $stmt = $pdo->prepare("SELECT name, email FROM clients WHERE id = ?");
    $stmt->execute([$targetClientId]);
    $prefilledClient = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($prefilledClient) $prefilledClientType = 'client';
}

$projectRoot = dirname(__DIR__, 3);
$viewerUserId = (int) ($currentUser['id'] ?? 0);
$groupName = strtolower(trim((string) ($currentUser['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$proposalMediaBase = '/uploads/media/propuestas';
$proposalTemplatesPrefix = $proposalMediaBase . '/templates/';
$proposalAttachmentsPrefix = $proposalMediaBase . '/adjuntos/';

$templatesDir = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . 'propuestas' . DIRECTORY_SEPARATOR . 'templates';
$attachmentsDir = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . 'propuestas' . DIRECTORY_SEPARATOR . 'adjuntos';
if (!is_dir($templatesDir)) {
    @mkdir($templatesDir, 0755, true);
}
if (!is_dir($attachmentsDir)) {
    @mkdir($attachmentsDir, 0755, true);
}

if (!function_exists('proposal_seed_default_templates')) {
    function proposal_seed_default_templates(string $projectRoot, string $templatesDir): void
    {
        $existing = glob(rtrim($templatesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.{html,htm,txt}', GLOB_BRACE);
        if (is_array($existing) && count($existing) > 0) {
            return;
        }
        $seedDir = $projectRoot . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'proposals' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'placeholders';
        if (!is_dir($seedDir)) {
            return;
        }
        $seedFiles = glob($seedDir . DIRECTORY_SEPARATOR . '*.html');
        if (!is_array($seedFiles) || count($seedFiles) === 0) {
            return;
        }
        foreach ($seedFiles as $seedFile) {
            $targetName = basename((string) $seedFile);
            $targetPath = rtrim($templatesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $targetName;
            if (!is_file($targetPath)) {
                @copy((string) $seedFile, $targetPath);
            }
        }
    }
}

if (!function_exists('proposal_index_media_folder_files')) {
    function proposal_index_media_folder_files(PDO $pdo, string $baseDir, string $webPrefix, array $allowedExt, int $userId): void
    {
        if (!is_dir($baseDir)) {
            return;
        }
        $rii = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        $checkStmt = $pdo->prepare('SELECT id FROM core_media WHERE path = :path LIMIT 1');
        $insertStmt = $pdo->prepare('
            INSERT INTO core_media (filename, entity_type, entity_id, uploaded_by, original_name, mime_type, size, path, thumbnail_path, access_scope, created_at)
            VALUES (:filename, NULL, NULL, :uploaded_by, :original_name, :mime_type, :size, :path, NULL, :access_scope, :created_at)
        ');
        $createdAt = date('Y-m-d H:i:s');

        foreach ($rii as $fileInfo) {
            if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
                continue;
            }
            $ext = strtolower((string) $fileInfo->getExtension());
            if ($ext === '' || !in_array($ext, $allowedExt, true)) {
                continue;
            }
            $absPath = str_replace('\\', '/', (string) $fileInfo->getPathname());
            $baseNorm = rtrim(str_replace('\\', '/', $baseDir), '/');
            if (!str_starts_with($absPath, $baseNorm . '/')) {
                continue;
            }
            $rel = ltrim(substr($absPath, strlen($baseNorm)), '/');
            $webPath = rtrim($webPrefix, '/') . '/' . $rel;

            $checkStmt->execute([':path' => $webPath]);
            if ($checkStmt->fetchColumn()) {
                continue;
            }

            $mime = (string) (mime_content_type((string) $fileInfo->getPathname()) ?: 'application/octet-stream');
            if (in_array($ext, ['html', 'htm'], true)) {
                $mime = 'text/html';
            } elseif ($ext === 'txt') {
                $mime = 'text/plain';
            } elseif ($ext === 'pdf') {
                $mime = 'application/pdf';
            }
            $size = (int) $fileInfo->getSize();
            $originalName = (string) $fileInfo->getFilename();
            $safeFilename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $originalName);
            $safeFilename = trim((string) $safeFilename, '._-');
            if ($safeFilename === '') {
                $safeFilename = 'archivo_' . time();
            }
            $insertStmt->execute([
                ':filename' => $safeFilename,
                ':uploaded_by' => $userId > 0 ? $userId : null,
                ':original_name' => $originalName,
                ':mime_type' => $mime,
                ':size' => $size,
                ':path' => $webPath,
                ':access_scope' => 'public',
                ':created_at' => $createdAt,
            ]);
        }
    }
}

$templates_data = [];
$pdfs_data = [];

try {
    // Primera instalación: si no hay plantillas en Medios/propuestas/templates, copiar placeholders del módulo.
    proposal_seed_default_templates($projectRoot, $templatesDir);

    // Normaliza visibilidad compartida para recursos del módulo Propuestas.
    $normalizeStmt = $pdo->prepare("
        UPDATE core_media
        SET access_scope = 'public'
        WHERE (
            path LIKE :template_prefix_abs
            OR path LIKE :template_prefix_rel
            OR path LIKE :pdf_prefix_abs
            OR path LIKE :pdf_prefix_rel
        )
          AND (access_scope IS NULL OR access_scope <> 'public')
    ");
    $normalizeStmt->execute([
        ':template_prefix_abs' => $proposalTemplatesPrefix . '%',
        ':template_prefix_rel' => ltrim($proposalTemplatesPrefix, '/') . '%',
        ':pdf_prefix_abs' => $proposalAttachmentsPrefix . '%',
        ':pdf_prefix_rel' => ltrim($proposalAttachmentsPrefix, '/') . '%',
    ]);

    // Indexa archivos copiados manualmente a disco para que aparezcan en el selector.
    proposal_index_media_folder_files($pdo, $templatesDir, '/uploads/media/propuestas/templates', ['html', 'htm', 'txt'], $viewerUserId);
    proposal_index_media_folder_files($pdo, $attachmentsDir, '/uploads/media/propuestas/adjuntos', ['pdf'], $viewerUserId);

    $templateSql = "
        SELECT id, original_name, mime_type, path, uploaded_by, access_scope, created_at
        FROM core_media
        WHERE (
            path LIKE :template_prefix_abs
            OR path LIKE :template_prefix_rel
        )
          AND (
            mime_type IN ('text/html', 'text/plain')
            OR LOWER(path) LIKE '%.html'
            OR LOWER(path) LIKE '%.htm'
            OR LOWER(path) LIKE '%.txt'
          )
    ";
    if (!$isAdminGroup) {
        $templateSql .= " AND (uploaded_by = :viewer_user_id OR access_scope = 'public')";
    }
    $templateSql .= " ORDER BY created_at DESC, id DESC";

    $templateStmt = $pdo->prepare($templateSql);
    $templateStmt->bindValue(':template_prefix_abs', $proposalTemplatesPrefix . '%');
    $templateStmt->bindValue(':template_prefix_rel', ltrim($proposalTemplatesPrefix, '/') . '%');
    if (!$isAdminGroup) {
        $templateStmt->bindValue(':viewer_user_id', $viewerUserId, PDO::PARAM_INT);
    }
    $templateStmt->execute();

    $templateRows = $templateStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($templateRows as $row) {
        $relativePath = str_replace('\\', '/', (string) ($row['path'] ?? ''));
        if ($relativePath === '') {
            continue;
        }
        $absolutePath = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (!is_file($absolutePath)) {
            continue;
        }
        $raw = file_get_contents($absolutePath);
        if ($raw === false) {
            continue;
        }

        $fileName = trim((string) ($row['original_name'] ?? basename($absolutePath)));
        if ($fileName === '') {
            $fileName = basename($absolutePath);
        }
        $name = trim(ucwords(str_replace(['template_', '.html', '.txt', '_', '-'], ['', '', '', ' ', ' '], $fileName)));
        if ($name === '') {
            $name = $fileName;
        }

        $templates_data[] = [
            'media_id' => (int) ($row['id'] ?? 0),
            'file' => $fileName,
            'name' => $name,
            'content' => mb_convert_encoding($raw, 'UTF-8', 'auto'),
            'source' => 'media',
            'path' => $relativePath,
        ];
    }

    $pdfSql = "
        SELECT id, original_name, mime_type, uploaded_by, access_scope, created_at
        FROM core_media
        WHERE (
            path LIKE :pdf_prefix_abs
            OR path LIKE :pdf_prefix_rel
        )
          AND (
            mime_type = 'application/pdf'
            OR LOWER(path) LIKE '%.pdf'
          )
    ";
    if (!$isAdminGroup) {
        $pdfSql .= " AND (uploaded_by = :viewer_user_id OR access_scope = 'public')";
    }
    $pdfSql .= " ORDER BY created_at DESC, id DESC";

    $pdfStmt = $pdo->prepare($pdfSql);
    $pdfStmt->bindValue(':pdf_prefix_abs', $proposalAttachmentsPrefix . '%');
    $pdfStmt->bindValue(':pdf_prefix_rel', ltrim($proposalAttachmentsPrefix, '/') . '%');
    if (!$isAdminGroup) {
        $pdfStmt->bindValue(':viewer_user_id', $viewerUserId, PDO::PARAM_INT);
    }
    $pdfStmt->execute();

    $pdfRows = $pdfStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($pdfRows as $row) {
        $name = trim((string) ($row['original_name'] ?? ''));
        if ($name === '') {
            $name = 'Documento.pdf';
        }
        $pdfs_data[] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => mb_convert_encoding($name, 'UTF-8', 'auto'),
            'source' => 'media',
        ];
    }
} catch (Throwable $e) {
    // Si falla la consulta, se devuelve vacío y el usuario debe cargar recursos en Medios.
}

$clients = [];
try {
    $stmtClients = $pdo->query("SELECT id, name, email, 'client' AS entity_type FROM clients WHERE email IS NOT NULL AND email <> '' ORDER BY name ASC");
    $clientRows = $stmtClients->fetchAll(PDO::FETCH_ASSOC);
    $stmtLeads = $pdo->query("SELECT id, name, email, 'lead' AS entity_type FROM prospects WHERE email IS NOT NULL AND email <> '' ORDER BY name ASC");
    $leadRows = $stmtLeads->fetchAll(PDO::FETCH_ASSOC);
    $clients = array_merge($clientRows ?: [], $leadRows ?: []);
    foreach ($clients as &$clientRow) {
        $typeLabel = ($clientRow['entity_type'] ?? '') === 'lead' ? 'Lead' : 'Cliente';
        $clientRow['name'] = mb_convert_encoding($clientRow['name'], 'UTF-8', 'auto');
        $clientRow['label'] = trim(($clientRow['name'] ?? '') . ' <' . ($clientRow['email'] ?? '') . '> [' . $typeLabel . ']');
    }
    unset($clientRow);
} catch (Exception $e) {}

$prefilledClientDisplay = $prefilledClient ? trim((string)($prefilledClient['name'] ?? '')) : '';
?>

<script id="proposal-data" type="application/json">
<?= json_encode([
    'templates' => $templates_data,
    'pdfs' => $pdfs_data,
    'clients' => $clients,
    'reused' => $reuseProposalData
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>
</script>

<script data-fragment-script="proposals-create">
(() => {
    const proposalBuilderFactory = () => ({
        selectedTemplate: 0,
        propId: '#' + Math.floor(10000 + Math.random() * 90000),
        propDate: new Date().toISOString().split('T')[0],
        propExpiry: new Date(new Date().setDate(new Date().getDate() + 15)).toISOString().split('T')[0],
        clientName: '<?= addslashes($prefilledClientDisplay) ?>',
        clientEmail: '<?= addslashes($prefilledClient['email'] ?? '') ?>',
        userId: '<?= addslashes($targetClientId ?? '') ?>',
        leadId: '<?= addslashes($targetLeadId ?? '') ?>',
        proposalTextBody: '',
        items: [{ desc: 'Servicio Estándar', qty: 1, price: 0, discount: 0 }],
        subtotal: 0,
        globalDiscount: 0,
        tax: 0,
        total: 0,
        hideTotalsBlock: false,
        selectedPdfs: [],
        previewGenerated: false,
        openSendModal: false,
        emailSubject: 'Propuesta Comercial',
        sending: false,
        openConceptsModal: false,
        allConcepts: [],
        conceptSearch: '',
        editingConcept: false,
        conceptForm: { id: null, title: '', description: '', price: 0 },
        templates: [],
        availablePdfs: [],
        clientsData: [],
        reusedData: null,
        mediaHostUrl: '<?= addslashes((string) app_path('elfinder_host.php')) ?>',
        
        init() {
            try {
                const d = JSON.parse(document.getElementById('proposal-data').textContent);
                this.templates = d.templates || [];
                this.availablePdfs = d.pdfs || [];
                this.clientsData = d.clients || [];
                this.reusedData = d.reused || null;
                
                if (this.reusedData) {
                    this.proposalTextBody = this.reusedData.description_text || '';
                    if (this.reusedData.items && this.reusedData.items.length) {
                        this.items = this.reusedData.items;
                    }
                    let idx = this.templates.findIndex(t => t.name === this.reusedData.template_name || t.file === this.reusedData.template_name);
                    if (idx !== -1) this.selectedTemplate = idx;
                } else {
                    let idx = this.templates.findIndex(t => t.name.toLowerCase().includes('seo'));
                    if (idx !== -1) this.selectedTemplate = idx;
                }
            } catch (e) {
                console.error('Error loading proposal data:', e);
            }
            this.updateTotals();
            setTimeout(() => this.render(), 100);
        },

        get filteredConcepts() {
            if (!this.conceptSearch) return this.allConcepts;
            const term = this.conceptSearch.toLowerCase();
            return this.allConcepts.filter(c => c.title.toLowerCase().includes(term));
        },
        
        fetchConcepts() {
            fetch('router.php?view=proposals_create&action=api_concepts')
                .then(r => r.json())
                .then(data => {
                    this.allConcepts = Array.isArray(data) ? data : [];
                });
        },

        selectConcept(c) {
            this.editingConcept = true;
            this.conceptForm = { id: c.id, title: c.title, description: c.description || '', price: parseFloat(c.price) || 0 };
        },

        resetConceptForm() {
            this.editingConcept = false;
            this.conceptForm = { id: null, title: '', description: '', price: 0 };
        },

        saveConcept() {
            if (!this.conceptForm.title) return alert('El título es obligatorio.');
            const url = this.editingConcept ? 'router.php?view=proposals_create&action=api_concepts&action_do=update' : 'router.php?view=proposals_create&action=api_concepts&action_do=create';
            fetch(url, {
                method: 'POST',
                headers: {'Content-Type':'application/json'},
                body: JSON.stringify(this.conceptForm)
            })
            .then(r => r.json())
            .then(res => {
                if (res.status === 'success') {
                    this.fetchConcepts();
                    this.resetConceptForm();
                } else {
                    alert('Error guardando');
                }
            });
        },

        deleteConcept() {
            if (!this.conceptForm.id || !confirm('¿Eliminar este concepto del catálogo?')) return;
            fetch('router.php?view=proposals_create&action=api_concepts&id=' + this.conceptForm.id, { method: 'DELETE' })
            .then(r => r.json())
            .then(res => {
                if (res.status === 'success') {
                    this.fetchConcepts();
                    this.resetConceptForm();
                } else {
                    alert('Error eliminando');
                }
            });
        },

        handleClientInput(val) {
            const term = val.trim().toLowerCase();
            const found = this.clientsData.find(c => (c.label||'').toLowerCase() === term || (c.name||'').toLowerCase() === term);
            if (found) {
                this.clientEmail = found.email;
                if (found.entity_type === 'lead') {
                    this.leadId = found.id; this.userId = '';
                } else {
                    this.userId = found.id; this.leadId = '';
                }
            } else {
                this.userId = ''; this.leadId = '';
            }
        },

        openMediaFolder(folder, label) {
            const safeFolder = String(folder || '').trim().replace(/^\/+|\/+$/g, '');
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    targetLabel: String(label || 'Archivos'),
                    folder: safeFolder,
                    lockFolder: true
                });
                return;
            }
            const u = new URL(this.mediaHostUrl, window.location.href);
            u.searchParams.set('picker', '1');
            u.searchParams.set('folder', safeFolder);
            u.searchParams.set('lock_folder', '1');
            window.open(u.toString(), '_blank', 'noopener');
        },

        addItem() {
            this.items.push({ desc: '', qty: 1, price: 0, discount: 0 });
            this.updateTotals();
        },

        removeItem(idx) {
            this.items.splice(idx, 1);
            this.updateTotals();
            this.render();
        },

        updateTotals() {
            let s = 0;
            this.items.forEach(i => {
                s += (i.qty * i.price) * (1 - (parseFloat(i.discount)||0)/100);
            });
            const d = s * ((parseFloat(this.globalDiscount) || 0) / 100);
            const net = s - d;
            this.tax = net * 0.21;
            this.subtotal = net;
            this.total = net + this.tax;
        },

        formatMoney(num) {
            return parseFloat(num || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
        },

        generateItemsHtml() {
            let html = `<table class="proposal-table" style="width: 100%; border-collapse: collapse; font-family: inherit; margin-top: 25px; border-top: 1px solid #7E7A73; border-bottom: 1px solid #7E7A73;">
                    <thead style="color: #7E7A73;">
                        <tr>
                            <th style="text-align: left; padding: 12px 0; font-size: 12px; text-transform: uppercase; letter-spacing: 0.1em; border-bottom: 1px solid #7E7A73;">Concepto</th>
                            <th style="text-align: center; padding: 12px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.1em; border-bottom: 1px solid #7E7A73;">Cant.</th>
                            <th style="text-align: right; padding: 12px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.1em; border-bottom: 1px solid #7E7A73;">Precio</th>
                            <th style="text-align: right; padding: 12px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.1em; border-bottom: 1px solid #7E7A73;">Dto.</th>
                            <th style="text-align: right; padding: 12px 0; font-size: 12px; text-transform: uppercase; letter-spacing: 0.1em; border-bottom: 1px solid #7E7A73;">Total</th>
                        </tr>
                    </thead><tbody>`;
            this.items.forEach((it, idx) => {
                const bg = idx % 2 === 0 ? 'transparent' : 'rgba(126, 122, 115, 0.05)';
                const lTotal = (it.qty * it.price) * (1 - (parseFloat(it.discount)||0)/100);
                const dStr = it.discount > 0 ? `-${it.discount}%` : '-';
                html += `<tr style="border-bottom: 1px dashed rgba(126, 122, 115, 0.3); background-color: ${bg};">
                    <td style="padding: 12px 0; color: #161615; font-weight: 500;">${it.desc}</td>
                    <td style="padding: 12px; text-align: center; color: #7E7A73;">${it.qty}</td>
                    <td style="padding: 12px; text-align: right; color: #7E7A73;">${this.formatMoney(it.price)}</td>
                    <td style="padding: 12px; text-align: right; color: #C1172F;">${dStr}</td>
                    <td style="padding: 12px 0; text-align: right; color: #161615; font-weight: 700;">${this.formatMoney(lTotal)}</td>
                </tr>`;
            });
            html += `</tbody></table>`;
            
            if (!this.hideTotalsBlock) {
                html += `<table style="width: 100%; max-width: 350px; margin-left: auto; margin-top: 20px; font-family: inherit; border-collapse: collapse;">
                    <tr><td style="text-align: right; padding: 8px; color: #7E7A73;">Subtotal:</td><td style="text-align: right; padding: 8px; color: #161615;">${this.formatMoney(this.subtotal)}</td></tr>
                    <tr><td style="text-align: right; padding: 8px; color: #7E7A73;">IVA (21%):</td><td style="text-align: right; padding: 8px; color: #161615;">${this.formatMoney(this.tax)}</td></tr>
                    <tr><td style="text-align: right; padding: 16px 8px; color: #161615; font-weight: bold; border-top: 1px solid #7E7A73; font-size: 16px;">TOTAL:</td><td style="text-align: right; padding: 16px 8px; color: #161615; font-weight: bold; border-top: 1px solid #7E7A73; font-size: 16px;">${this.formatMoney(this.total)}</td></tr>
                </table>`;
            }
            return html;
        },

        render() {
            if (!this.templates[this.selectedTemplate]) return;
            let content = this.templates[this.selectedTemplate].content;
            
            content = content.replace(/#\{PROPOSAL_ID\}|\{PROPOSAL_ID\}/g, this.propId);
            content = content.replace(/\{PROPOSAL_DATE\}/g, new Date(this.propDate).toLocaleDateString('es-ES'));
            content = content.replace(/\{PROPOSAL_EXPIRY_DATE\}/g, new Date(this.propExpiry).toLocaleDateString('es-ES'));
            content = content.replace(/\{PROPOSAL_TO_INFO\}/g, this.clientName || 'Cliente');
            content = content.replace(/\{PROPOSAL_DESCRIPTION\}/g, this.proposalTextBody.replace(/\n/g, '<br>'));
            content = content.replace(/\{PROPOSAL_ITEMS\}/g, this.generateItemsHtml());
            
            content = content.replace(/\{COMPANY_INFO\}/g, 'NEXGestión');
            content = content.replace(/\{COMPANY_WEBSITE\}/g, window.location.hostname);
            
            this.$refs.previewOutput.innerHTML = content;
            this.previewGenerated = true;
        },

        performSend() {
            if (!this.clientEmail) {
                alert('Falta email de destinatario');
                return;
            }
            this.sending = true;
            const fd = new FormData();
            fd.append('destinatario_email', this.clientEmail);
            fd.append('destinatario_nombre', this.clientName);
            fd.append('asunto', this.emailSubject);
            fd.append('custom_body', this.$refs.previewOutput.innerHTML);
            fd.append('proposal_id', this.propId.replace('#', ''));
            const selectedTemplateData = this.templates[this.selectedTemplate] || null;
            fd.append('template_name', selectedTemplateData ? String(selectedTemplateData.name || '') : '');
            fd.append('total_amount', this.total);
            fd.append('user_id', this.userId);
            fd.append('lead_id', this.leadId);
            
            this.selectedPdfs.forEach(p => fd.append('adjuntos[]', p));
            if (selectedTemplateData && selectedTemplateData.media_id) {
                fd.append('template_media_id', String(selectedTemplateData.media_id));
            }

            fetch('router.php?view=proposals_create&action=send_proposal', {
                method: 'POST', body: fd
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    alert('Enviado correctamente!');
                    this.openSendModal = false;
                    htmx.ajax('GET', 'router.php?view=proposals_list', {target: '#main-content', pushUrl: 'admin.php?view=proposals_list'});
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(e => alert('Fallo de red'))
            .finally(() => this.sending = false);
        }
    });

    window.proposalBuilder = proposalBuilderFactory;
    window.crmAlpineFactory('proposalBuilder', proposalBuilderFactory);
})();

</script>

<style>
    .proposal-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        border-radius: 0.55rem;
        border: 1px solid transparent;
        font-weight: 700;
        transition: background-color .15s ease, color .15s ease, border-color .15s ease, transform .15s ease, box-shadow .15s ease;
    }
    .proposal-btn:focus-visible {
        outline: 2px solid color-mix(in srgb, var(--color-tertiary) 35%, transparent);
        outline-offset: 1px;
    }
    .proposal-btn:disabled {
        opacity: .6;
        cursor: not-allowed;
        transform: none;
    }
    .proposal-btn-sm { padding: .35rem .6rem; font-size: .72rem; }
    .proposal-btn-md { padding: .55rem .9rem; font-size: .78rem; }
    .proposal-btn-lg { padding: .9rem 1.2rem; font-size: .85rem; width: 100%; }
    .proposal-btn-icon { width: 1.8rem; height: 1.8rem; padding: 0; }
    .proposal-btn-primary {
        background: var(--color-tertiary);
        color: var(--color-on_primary);
        box-shadow: 0 8px 20px color-mix(in srgb, var(--color-tertiary) 18%, transparent);
    }
    .proposal-btn-primary:hover:not(:disabled) { opacity: .92; transform: translateY(-1px); }
    .proposal-btn-neutral {
        background: var(--color-neutral);
        border-color: color-mix(in srgb, var(--color-secondary) 25%, transparent);
        color: var(--color-primary);
    }
    .proposal-btn-neutral:hover:not(:disabled) {
        border-color: color-mix(in srgb, var(--color-tertiary) 40%, transparent);
        color: var(--color-tertiary);
        background: color-mix(in srgb, var(--color-tertiary) 8%, var(--color-neutral));
    }
    .proposal-btn-ghost {
        background: transparent;
        border-color: color-mix(in srgb, var(--color-secondary) 22%, transparent);
        color: var(--color-secondary);
    }
    .proposal-btn-ghost:hover:not(:disabled) {
        color: var(--color-primary);
        border-color: color-mix(in srgb, var(--color-primary) 30%, transparent);
        background: color-mix(in srgb, var(--color-primary) 6%, transparent);
    }
    .proposal-btn-danger {
        background: color-mix(in srgb, var(--color-primary) 10%, transparent);
        border-color: color-mix(in srgb, var(--color-primary) 26%, transparent);
        color: var(--color-primary);
    }
    .proposal-btn-danger:hover:not(:disabled) {
        background: color-mix(in srgb, var(--color-primary) 16%, transparent);
        border-color: color-mix(in srgb, var(--color-primary) 32%, transparent);
    }
</style>

<div class="max-w-7xl mx-auto p-4 md:p-6 flex flex-col md:flex-row gap-6 animate-fade-in h-[calc(100vh-80px)]" x-data="proposalBuilder()">
    
    <!-- Editor Column -->
    <div class="w-full md:w-[500px] flex flex-col gap-4 shrink-0 overflow-hidden">
        <div class="bg-surface border border-secondary/20 rounded-xl flex-1 overflow-y-auto p-6 space-y-8 shadow-xs">
            
            <div class="flex items-center justify-between border-b border-secondary/20 pb-4">
                <h2 class="text-xl font-display font-bold text-primary uppercase">Constructor</h2>
                <button @click="render()" class="proposal-btn proposal-btn-primary proposal-btn-sm label-mono">
                    <i data-core-icon="refresh-cw" class="w-4 h-4"></i> Vista Previa
                </button>
            </div>

            <!-- Configuration -->
            <div class="space-y-4">
                <div class="flex items-center gap-2 text-tertiary mb-1 border-b border-secondary/10 pb-2">
                    <i data-core-icon="sliders-horizontal" class="w-4 h-4"></i>
                    <h3 class="font-bold text-sm uppercase tracking-wider text-primary">Configuración</h3>
                    <button type="button" @click="openMediaFolder('propuestas/templates', 'Plantillas de propuestas')" class="ml-auto proposal-btn proposal-btn-neutral proposal-btn-sm text-[10px] label-mono">
                        <i data-core-icon="folder-open" class="w-4 h-4"></i> Abrir Medios/Templates
                    </button>
                    <button type="button" @click="window.location.reload()" class="proposal-btn proposal-btn-ghost proposal-btn-sm text-[10px] label-mono">
                        <i data-core-icon="refresh-cw" class="w-4 h-4"></i> Recargar
                    </button>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-secondary mb-1 uppercase">Plantilla</label>
                    <select x-model="selectedTemplate" @change="render()" class="w-full bg-neutral border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
                        <template x-for="(t, idx) in templates" :key="idx">
                            <option :value="idx" x-text="t.name"></option>
                        </template>
                    </select>
                    <p class="mt-1 text-[10px] text-secondary label-mono">Carpeta: <strong>Medios/propuestas/templates</strong>.</p>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-bold text-secondary mb-1 uppercase">Ref / ID</label>
                        <input type="text" x-model="propId" readonly class="w-full bg-neutral/50 border border-secondary/10 rounded p-2 text-sm text-secondary font-mono">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-secondary mb-1 uppercase">Fecha</label>
                        <input type="text" x-model="propDate" @change="render()" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral border border-secondary/20 rounded p-2 text-sm text-primary">
                    </div>
                </div>
            </div>

            <!-- Client -->
            <div class="space-y-4">
                <div class="flex items-center gap-2 text-tertiary mb-1 border-b border-secondary/10 pb-2">
                    <i data-core-icon="user-round" class="w-4 h-4"></i>
                    <h3 class="font-bold text-sm uppercase tracking-wider text-primary">Cliente</h3>
                </div>
                <div class="relative">
                    <input type="text" x-model="clientName" @input="handleClientInput($event.target.value); render()" list="clientsList" placeholder="Escribe para buscar cliente o lead..." class="w-full bg-neutral border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
                    <datalist id="clientsList">
                        <template x-for="c in clientsData" :key="c.id">
                            <option :value="c.name" :label="c.label"></option>
                        </template>
                    </datalist>
                </div>
                <input type="email" x-model="clientEmail" placeholder="email@cliente.com" class="w-full bg-neutral border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
            </div>

            <!-- Text Body -->
            <div class="space-y-4">
                <div class="flex items-center gap-2 text-tertiary mb-1 border-b border-secondary/10 pb-2">
                    <i data-core-icon="align-left" class="w-4 h-4"></i>
                    <h3 class="font-bold text-sm uppercase tracking-wider text-primary">Cuerpo Descriptivo</h3>
                </div>
                <textarea x-model="proposalTextBody" @input="render()" class="w-full bg-neutral border border-secondary/20 rounded p-3 text-sm h-40 focus:border-tertiary focus:outline-hidden font-sans" placeholder="Escribe el cuerpo de la propuesta..."></textarea>
            </div>

            <!-- Items -->
            <div class="space-y-4">
                <div class="flex items-center justify-between text-tertiary mb-1 border-b border-secondary/10 pb-2">
                    <div class="flex items-center gap-2">
                        <i data-core-icon="boxes" class="w-4 h-4"></i>
                        <h3 class="font-bold text-sm uppercase tracking-wider text-primary">Servicios</h3>
                    </div>
                    <div class="flex gap-2">
                        <button @click="openConceptsModal = true; fetchConcepts();" class="proposal-btn proposal-btn-neutral proposal-btn-sm text-[10px] label-mono">
                            <i data-core-icon="book" class="w-4 h-4"></i> Catálogo
                        </button>
                        <button @click="addItem()" class="proposal-btn proposal-btn-neutral proposal-btn-icon text-xs"><i data-core-icon="plus" class="w-4 h-4"></i></button>
                    </div>
                </div>
                
                <div class="space-y-3">
                    <template x-for="(item, index) in items" :key="index">
                        <div class="p-3 bg-neutral border border-secondary/10 rounded relative">
                            <button @click="removeItem(index)" class="absolute top-2 right-2 proposal-btn proposal-btn-ghost proposal-btn-icon text-xs" title="Quitar línea"><i data-core-icon="x" class="w-3 h-3"></i></button>
                            <input type="text" x-model="item.desc" @input="updateTotals(); render();" placeholder="Concepto" class="w-full bg-surface border border-secondary/20 rounded px-2 py-1 text-xs mb-2 text-primary focus:border-tertiary focus:outline-hidden">
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <label class="text-[9px] text-secondary uppercase font-bold">Cant.</label>
                                    <input type="number" x-model.number="item.qty" @input="updateTotals(); render();" class="w-full bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary text-center focus:border-tertiary focus:outline-hidden">
                                </div>
                                <div>
                                    <label class="text-[9px] text-secondary uppercase font-bold">Precio</label>
                                    <input type="number" x-model.number="item.price" @input="updateTotals(); render();" class="w-full bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary text-right focus:border-tertiary focus:outline-hidden">
                                </div>
                                <div>
                                    <label class="text-[9px] text-secondary uppercase font-bold">Dto %</label>
                                    <input type="number" x-model.number="item.discount" @input="updateTotals(); render();" class="w-full bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-tertiary font-bold text-right focus:border-tertiary focus:outline-hidden">
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Totals -->
                <div class="bg-neutral border border-secondary/20 p-4 rounded-lg space-y-2 mt-4 font-mono text-sm">
                    <div class="flex justify-between items-center text-secondary">
                        <span>Subtotal_</span> <span x-text="formatMoney(subtotal)"></span>
                    </div>
                    <div class="flex justify-between items-center text-secondary">
                        <span>Desc. Global (%)_</span> 
                        <input type="number" x-model.number="globalDiscount" @input="updateTotals(); render();" class="w-16 bg-surface border border-secondary/20 rounded px-1 text-right text-xs text-primary focus:border-tertiary focus:outline-hidden">
                    </div>
                    <div class="flex justify-between items-center text-secondary">
                        <span>IVA (21%)_</span> <span x-text="formatMoney(tax)"></span>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-secondary mt-2 cursor-pointer font-sans">
                        <input type="checkbox" x-model="hideTotalsBlock" @change="render()" class="rounded border-secondary/30 text-tertiary focus:ring-tertiary">
                        <span>Ocultar desglose total al cliente</span>
                    </label>
                    <div class="flex justify-between items-center font-bold text-primary text-lg pt-2 border-t border-secondary/20 mt-2">
                        <span>TOTAL</span> <span x-text="formatMoney(total)"></span>
                    </div>
                </div>
            </div>

            <!-- PDFs -->
            <div class="space-y-4">
                <div class="flex items-center gap-2 text-tertiary mb-1 border-b border-secondary/10 pb-2">
                    <i data-core-icon="paperclip" class="w-4 h-4"></i>
                    <h3 class="font-bold text-sm uppercase tracking-wider text-primary">Adjuntos PDF</h3>
                    <button type="button" @click="openMediaFolder('propuestas/adjuntos', 'Adjuntos de propuestas')" class="ml-auto proposal-btn proposal-btn-neutral proposal-btn-sm text-[10px] label-mono">
                        <i data-core-icon="folder-open" class="w-4 h-4"></i> Abrir Medios/Adjuntos
                    </button>
                </div>
                <div class="space-y-2">
                    <template x-for="pdf in availablePdfs" :key="'media-' + (pdf.id || 0)">
                        <label class="flex items-center gap-3 p-2 rounded bg-neutral border border-secondary/10 hover:border-tertiary transition cursor-pointer">
                            <input type="checkbox" :value="String(pdf.id || pdf.name || '')" x-model="selectedPdfs" class="rounded border-secondary/30 text-tertiary focus:ring-tertiary">
                            <span class="text-xs text-primary truncate flex-1 font-mono" x-text="pdf.name || pdf"></span>
                            <span x-show="pdf.id" class="label-mono text-[9px] text-secondary">#<span x-text="pdf.id"></span></span>
                            <i data-core-icon="file-text" class="w-4 h-4 text-red-500/70"></i>
                        </label>
                    </template>
                    <p class="text-[10px] text-secondary label-mono">Carpeta: <strong>Medios/propuestas/adjuntos</strong>.</p>
                    <p x-show="availablePdfs.length === 0" class="text-xs text-secondary italic">No hay PDFs disponibles en Medios/propuestas/adjuntos.</p>
                </div>
            </div>

            <!-- Send Action -->
            <div class="pt-6 border-t border-secondary/20">
                <button @click="openSendModal = true" class="proposal-btn proposal-btn-primary proposal-btn-lg rounded-xl">
                    <i data-core-icon="send" class="w-4 h-4"></i> ENVIAR PROPUESTA
                </button>
            </div>
        </div>
    </div>

    <!-- Preview Column -->
    <div class="hidden md:flex flex-1 flex-col gap-4 overflow-hidden">
        <div class="flex-1 bg-surface border border-secondary/20 rounded-xl overflow-hidden relative flex flex-col shadow-xs">
            <div class="bg-neutral h-8 border-b border-secondary/20 flex items-center px-4 gap-2">
                <div class="w-3 h-3 rounded-full bg-red-400"></div>
                <div class="w-3 h-3 rounded-full bg-amber-400"></div>
                <div class="w-3 h-3 rounded-full bg-green-400"></div>
                <div class="ml-4 text-[10px] text-secondary font-mono tracking-widest uppercase">Vista Previa del Cliente</div>
            </div>
            <div class="flex-1 overflow-auto bg-neutral p-8 flex justify-center items-start">
                <div x-show="!previewGenerated" class="flex flex-col items-center justify-center h-full opacity-50 text-secondary">
                    <i data-core-icon="receipt-text" class="w-9 h-9 mb-4"></i>
                    <p class="font-mono text-sm uppercase tracking-widest">Presiona Vista Previa</p>
                </div>
                <div x-show="previewGenerated" x-ref="previewOutput" class="bg-white shadow-xl w-[800px] min-h-[1100px] origin-top scale-[0.85] text-black">
                </div>
            </div>
        </div>
    </div>

    <!-- Send Modal -->
    <div x-show="openSendModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="display: none;">
        <div x-show="openSendModal" x-transition.opacity class="absolute inset-0 bg-primary/60 backdrop-blur-xs" @click="openSendModal = false"></div>
        <div x-show="openSendModal" x-transition.scale.95 class="relative w-full max-w-lg bg-surface border border-secondary/20 rounded-xl shadow-2xl p-6">
            <h3 class="font-display font-bold text-xl text-primary uppercase mb-4 border-b border-secondary/20 pb-3">Confirmar Envío</h3>
            
            <div class="space-y-4 mb-6">
                <div>
                    <label class="block text-[10px] font-bold text-secondary uppercase">Destinatario</label>
                    <div class="text-primary font-medium" x-text="clientName + ' <' + clientEmail + '>'"></div>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-secondary uppercase">Asunto del Correo</label>
                    <input type="text" x-model="emailSubject" class="w-full bg-neutral border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
                </div>
                <div class="bg-neutral p-3 rounded border border-secondary/10">
                    <div class="flex justify-between items-center text-sm font-bold text-primary">
                        <span>Total (IVA incl.):</span>
                        <span x-text="formatMoney(total)" class="text-tertiary font-mono"></span>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <button @click="openSendModal = false" class="proposal-btn proposal-btn-ghost proposal-btn-md">Cancelar</button>
                <button @click="performSend()" :disabled="sending" class="proposal-btn proposal-btn-primary proposal-btn-md">
                    <i data-core-icon="loader-circle" class="w-4 h-4 animate-spin" x-show="sending"></i>
                    <span x-text="sending ? 'Enviando...' : 'Enviar Ahora'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Concepts Catalog Modal -->
    <div x-show="openConceptsModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="display: none;">
        <div x-show="openConceptsModal" x-transition.opacity class="absolute inset-0 bg-primary/60 backdrop-blur-xs" @click="openConceptsModal = false"></div>
        <div x-show="openConceptsModal" x-transition.scale.95 class="relative w-full max-w-4xl max-h-[80vh] bg-surface border border-secondary/20 rounded-xl shadow-2xl flex flex-col overflow-hidden">
            <div class="flex justify-between items-center border-b border-secondary/20 p-6 bg-neutral">
                <h3 class="font-display font-bold text-lg text-primary uppercase">Catálogo de Servicios</h3>
                <button @click="openConceptsModal = false" class="proposal-btn proposal-btn-ghost proposal-btn-icon" title="Cerrar"><i data-core-icon="x" class="w-4 h-4"></i></button>
            </div>
            
            <div class="flex flex-1 overflow-hidden">
                <div class="w-1/2 p-6 flex flex-col gap-4 border-r border-secondary/20">
                    <input type="text" x-model="conceptSearch" placeholder="Buscar concepto..." class="w-full bg-neutral border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
                    
                    <div class="flex-1 overflow-y-auto space-y-2 pr-2">
                        <template x-for="c in filteredConcepts" :key="c.id">
                            <div class="flex justify-between items-center p-3 bg-neutral border border-secondary/10 rounded hover:border-tertiary transition cursor-pointer group" @click="selectConcept(c)">
                                <div>
                                    <div class="font-bold text-sm text-primary group-hover:text-tertiary transition-colors" x-text="c.title"></div>
                                    <div class="text-[10px] text-secondary font-mono" x-text="formatMoney(c.price)"></div>
                                </div>
                                <button @click.stop="items.push({desc: c.title, qty: 1, price: parseFloat(c.price), discount: 0}); updateTotals(); render(); openConceptsModal = false;" class="proposal-btn proposal-btn-primary proposal-btn-icon" title="Añadir a propuesta">
                                    <i data-core-icon="plus" class="w-3 h-3"></i>
                                </button>
                            </div>
                        </template>
                        <div x-show="filteredConcepts.length === 0" class="text-center text-secondary py-8 text-sm italic">No hay resultados en el catálogo.</div>
                    </div>
                </div>

                <div class="w-1/2 bg-neutral/50 p-6 overflow-y-auto flex flex-col gap-4">
                    <h3 class="text-sm font-bold text-tertiary uppercase" x-text="editingConcept ? 'Editar Concepto' : 'Crear Concepto'"></h3>
                    
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs text-secondary mb-1">Título</label>
                            <input type="text" x-model="conceptForm.title" class="w-full bg-surface border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
                        </div>
                        <div>
                            <label class="block text-xs text-secondary mb-1">Precio (€)</label>
                            <input type="number" x-model.number="conceptForm.price" class="w-full bg-surface border border-secondary/20 rounded p-2 text-sm text-primary focus:border-tertiary focus:outline-hidden">
                        </div>
                        <div>
                            <label class="block text-xs text-secondary mb-1">Descripción</label>
                            <textarea x-model="conceptForm.description" class="w-full bg-surface border border-secondary/20 rounded p-2 text-sm text-primary h-24 focus:border-tertiary focus:outline-hidden"></textarea>
                        </div>
                    </div>

                    <div class="flex justify-between items-center mt-4 pt-4 border-t border-secondary/20">
                        <button @click="resetConceptForm()" class="proposal-btn proposal-btn-ghost proposal-btn-sm">LIMPIAR</button>
                        <div class="flex gap-2">
                            <button x-show="editingConcept" @click="deleteConcept()" class="proposal-btn proposal-btn-danger proposal-btn-sm">ELIMINAR</button>
                            <button @click="saveConcept()" class="proposal-btn proposal-btn-primary proposal-btn-sm">GUARDAR</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>

