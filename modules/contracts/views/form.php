<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/contracts/views/form.php
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_GET['id'] ?? 0);
$prefillClientId = (int) ($_GET['client_id'] ?? 0);
$contract = [
    'id' => 0,
    'client_id' => 0,
    'title' => '',
    'content' => '',
    'content_json' => '',
    'html_template' => '',
    'attachment_path' => '',
    'type' => 'one_time',
    'amount' => 0.00,
    'valid_until' => '',
    'status' => 'draft',
    'signer_email' => ''
];

$clients = [];
$representativeOptions = [];
$clientRepresentativeMap = [];
$companyProfile = [
    'business_legal_name' => 'NOMBRE EMPRESA S.L.',
    'business_tax_id' => 'B00000000',
    'business_address' => 'Dirección empresa',
    'business_city' => 'Ciudad',
    'business_legal_rep_1' => 'Representante Legal 1',
    'business_legal_rep_2' => 'Representante Legal 2',
];

try {
    $stmtClients = $pdo->query("
        SELECT id, name, first_name, last_name1, last_name2, birth_date, client_type, dni, address, zip_code, city, province, country, latitude, longitude, phone, email
        FROM clients
        WHERE lifecycle_stage = 'cliente'
        ORDER BY name ASC
        LIMIT 500
    ");
    $clients = $stmtClients ? $stmtClients->fetchAll(PDO::FETCH_ASSOC) : [];
    $stmtRepresentativeOptions = $pdo->query("
        SELECT id, name, email
        FROM clients
        WHERE lifecycle_stage = 'cliente'
          AND client_type = 'persona'
        ORDER BY name ASC
        LIMIT 500
    ");
    $representativeOptions = $stmtRepresentativeOptions ? $stmtRepresentativeOptions->fetchAll(PDO::FETCH_ASSOC) : [];
    $stmtRepresentativeMap = $pdo->query("
        SELECT company_client_id, representative_client_id
        FROM client_representatives
        ORDER BY company_client_id ASC, representative_client_id ASC
    ");
    foreach (($stmtRepresentativeMap ? $stmtRepresentativeMap->fetchAll(PDO::FETCH_ASSOC) : []) as $repRow) {
        $companyId = (int) ($repRow['company_client_id'] ?? 0);
        $representativeId = (int) ($repRow['representative_client_id'] ?? 0);
        if ($companyId <= 0 || $representativeId <= 0) {
            continue;
        }
        if (!isset($clientRepresentativeMap[$companyId])) {
            $clientRepresentativeMap[$companyId] = [];
        }
        $clientRepresentativeMap[$companyId][] = $representativeId;
    }
    $stBusiness = $pdo->query("SELECT `key`,`value` FROM settings WHERE `key` IN ('business_legal_name','business_tax_id','business_address','business_city','business_legal_rep_1','business_legal_rep_2')");
    $rowsBusiness = $stBusiness ? $stBusiness->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($rowsBusiness as $rowBusiness) {
        $bk = (string) ($rowBusiness['key'] ?? '');
        $bv = trim((string) ($rowBusiness['value'] ?? ''));
        if ($bk !== '' && $bv !== '' && array_key_exists($bk, $companyProfile)) $companyProfile[$bk] = $bv;
    }

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM mod_contracts WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $contract = $row;
    } elseif ($prefillClientId > 0) {
        $contract['client_id'] = $prefillClientId;
    }
} catch (Throwable $e) {
    echo '<div class="p-6 text-red-500">Error al cargar datos.</div>';
    return;
}

$mediaDocCount = 0;
$signedPdfMediaId = 0;
if ($id > 0) {
    try {
        $stmtMedia = $pdo->prepare("SELECT COUNT(*) FROM core_media WHERE entity_type = 'contract' AND entity_id = ?");
        $stmtMedia->execute([$id]);
        $mediaDocCount = (int) ($stmtMedia->fetchColumn() ?: 0);
        $stmtSignedPdf = $pdo->prepare("
            SELECT id
            FROM core_media
            WHERE entity_type = 'contract'
              AND entity_id = ?
              AND mime_type = 'application/pdf'
              AND original_name = ?
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmtSignedPdf->execute([$id, 'Contrato firmado #' . $id . '.pdf']);
        $signedPdfMediaId = (int) ($stmtSignedPdf->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $mediaDocCount = 0;
        $signedPdfMediaId = 0;
    }
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-3">
        <button hx-get="router.php?view=contracts_panel" hx-target="#main-content" class="text-secondary hover:text-primary"><i data-core-icon="arrow-left" class="w-4 h-4"></i> Volver</button>
        <div>
            <p class="label-mono text-secondary mb-1">Módulo Legal</p>
            <h2 class="text-2xl font-display font-bold tracking-tight text-primary uppercase">
                <?php echo $id > 0 ? 'Editar Contrato' : 'Nuevo Contrato'; ?>
            </h2>
        </div>
        </div>
        <div class="flex items-center gap-2">
            <?php if ($id > 0): ?>
                <button
                    type="button"
                    id="contract-open-media"
                    class="bg-surface px-4 py-2 rounded-md label-mono text-[10px] text-primary border border-secondary/20 hover:text-tertiary hover:border-tertiary/30 transition-all active:scale-95"
                >Medios (<?php echo (int) $mediaDocCount; ?>)</button>
            <?php else: ?>
                <span class="label-mono text-[10px] text-secondary">Guarda el contrato para habilitar Medios.</span>
            <?php endif; ?>
        </div>
    </div>

    <form hx-post="router.php?view=contracts_panel&action=save_contract" hx-target="#main-content" hx-swap="innerHTML" class="space-y-6">
        
        <input type="hidden" name="id" value="<?php echo $id; ?>">
        <input type="hidden" name="template_key" value="<?php echo s((string) ($contract['template_key'] ?? 'marco_colaboracion_v1')); ?>">
        <input type="hidden" id="contract-html-template" name="html_template" value="<?php echo s((string) ($contract['html_template'] ?? '')); ?>">

        <section class="bg-surface rounded-md border border-secondary/10 p-4 md:p-5 space-y-4">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight border-b border-secondary/10 pb-2">Ajustes Generales</h3>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Cliente Asignado *</label>
                    <input id="contract-client-search" type="text" placeholder="Buscar cliente..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden mb-2">
                    <select id="contract-client-id" name="client_id" required class="hidden">
                        <option value="">Seleccionar cliente...</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?php echo (int) $client['id']; ?>" <?php echo $contract['client_id'] == $client['id'] ? 'selected' : ''; ?>>
                                <?php echo s($client['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            id="contract-edit-client-btn"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary"
                        >
                            <i data-core-icon="square-pen" class="w-4 h-4"></i>
                            Editar cliente
                        </button>
                        <span id="contract-client-edit-hint" class="label-mono text-[9px] text-secondary">Selecciona un cliente para editarlo sin salir del contrato.</span>
                    </div>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                    <select name="status" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="draft" <?php echo $contract['status'] === 'draft' ? 'selected' : ''; ?>>Borrador</option>
                        <option value="sent" <?php echo $contract['status'] === 'sent' ? 'selected' : ''; ?>>Enviado al cliente</option>
                        <option value="signed" <?php echo $contract['status'] === 'signed' ? 'selected' : ''; ?>>Firmado / Aceptado</option>
                        <option value="cancelled" <?php echo $contract['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelado</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Importe (€)</label>
                    <input type="number" step="0.01" name="amount" value="<?php echo number_format((float)$contract['amount'], 2, '.', ''); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Válido hasta</label>
                    <input type="text" name="valid_until" value="<?php echo s((string) ($contract['valid_until'] ?? '')); ?>" data-core-datepicker data-core-datepicker-placeholder="Validez" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Tipo</label>
                    <select name="type" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="one_time" <?php echo $contract['type'] === 'one_time' ? 'selected' : ''; ?>>Pago Único</option>
                        <option value="recurring" <?php echo $contract['type'] === 'recurring' ? 'selected' : ''; ?>>Recurrente</option>
                    </select>
                </div>
            </div>
        </section>

        <div id="contract-editor-layout" class="grid grid-cols-1 gap-4 lg:gap-5 lg:grid-cols-1">
            <section id="contract-editor-pane" class="bg-surface rounded-md border border-secondary/10 p-4 md:p-5 space-y-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Título del Documento *</label>
                    <input type="text" name="title" required value="<?php echo s((string) $contract['title']); ?>" placeholder="Ej: Contrato de Prestación de Servicios Web" class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>

                <div>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label class="label-mono text-[10px] text-secondary block">Contenido del contrato</label>
                    </div>
                    <div id="contract-editor-holder" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 min-h-[320px]"></div>
                    <textarea id="contract-content" name="content" class="hidden"><?php echo s((string) $contract['content']); ?></textarea>
                    <textarea id="contract-content-json" name="content_json" class="hidden"><?php echo s((string) ($contract['content_json'] ?? '')); ?></textarea>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    <button type="button" id="contract-preview-btn" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Vista previa</button>
                    <button type="button" id="contract-export-pdf-btn" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Exportar PDF</button>
                </div>
                <p class="label-mono text-[9px] text-secondary mt-1"><i data-core-icon="info" class="w-4 h-4"></i> Puedes revisar el contenido y la vista previa antes de guardar el contrato.</p>
            </section>
            <aside id="contract-preview-panel" class="hidden bg-surface rounded-md border border-secondary/10 p-4 md:p-5">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="font-display font-bold text-primary uppercase tracking-tight">Vista previa</h4>
                    <button type="button" id="contract-preview-close" class="px-2 py-1 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Cerrar</button>
                </div>
                <div id="contract-preview-surface" class="rounded-md border border-secondary/20 bg-white p-4 min-h-[520px] max-h-[72vh] overflow-auto text-[14px] leading-6 text-slate-800"></div>
            </aside>
        </div>

        <div class="space-y-4">
            <section class="bg-surface rounded-md border border-secondary/10 p-4 md:p-5 space-y-4">
                <?php if ($id > 0): ?>
                <div class="pt-3 border-t border-secondary/10 space-y-2">
                    <label class="label-mono text-[10px] text-secondary block">Firma externa</label>
                    <input id="contract-signer-email" type="email" value="<?php echo s((string) ($contract['signer_email'] ?? '')); ?>" placeholder="email firmante" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <div class="grid grid-cols-2 gap-2">
                        <input id="contract-sign-exp-hours" type="number" min="1" max="720" value="72" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <button type="button" id="contract-send-sign-link" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Enviar link</button>
                    </div>
                    <input id="contract-sign-link" type="text" readonly placeholder="Se mostrará aquí..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 text-secondary">
                    <p id="contract-sign-link-feedback" class="label-mono text-[9px] text-secondary"></p>
                </div>
                <div class="pt-3 border-t border-secondary/10 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label class="label-mono text-[10px] text-secondary block">Firma digital core</label>
                        <span class="label-mono text-[9px] text-amber-700">EXPERIMENTAL / SIMULADA</span>
                    </div>
                    <p class="text-[11px] text-secondary">Prepara el PDF del contrato y lo registra como sobre reutilizable para futuros proveedores de firma.</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <button type="button" id="contract-core-sign-create" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Crear sobre</button>
                        <button type="button" id="contract-core-sign-start" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary" disabled>Iniciar simulación</button>
                        <button type="button" id="contract-core-sign-status" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary" disabled>Consultar estado</button>
                    </div>
                    <p id="contract-core-sign-feedback" class="label-mono text-[9px] text-secondary"></p>
                </div>
                <?php endif; ?>

                <div class="pt-4 border-t border-secondary/10">
                    <button type="submit" class="w-full md:w-auto px-5 py-2.5 rounded-md bg-primary text-surface font-display font-bold text-sm uppercase tracking-tight shadow-md hover:shadow-lg transition-all text-center">
                        <i data-core-icon="save" class="w-4 h-4 mr-2"></i> Guardar Contrato
                    </button>
                </div>
            </section>

            <?php if ($id > 0 && $contract['status'] === 'signed'): ?>
                <section class="bg-emerald-500/10 border border-emerald-500/30 rounded-lg p-5">
                    <h3 class="font-display font-bold text-emerald-700 uppercase tracking-tight mb-2"><i data-core-icon="file-pen-line" class="w-4 h-4"></i> Datos de Firma</h3>
                    <p class="text-xs text-emerald-600 mb-1"><strong>Firmante:</strong> <?php echo s((string)$contract['signer_name']); ?></p>
                    <p class="text-xs text-emerald-600 mb-1"><strong>IP:</strong> <?php echo s((string)$contract['signer_ip']); ?></p>
                    <p class="text-xs text-emerald-600"><strong>Fecha:</strong> <?php echo s((string)$contract['signed_at']); ?></p>
                    <div class="mt-3">
                        <a
                            href="router.php?view=contracts_panel&action=download_signed_pdf&id=<?php echo (int) $id; ?>"
                            target="_blank"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[10px] uppercase hover:bg-emerald-500/10"
                        >
                            <i data-core-icon="file-text" class="w-4 h-4"></i>
                            <?php echo $signedPdfMediaId > 0 ? 'Descargar PDF firmado' : 'Generar y descargar PDF firmado'; ?>
                        </a>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </form>
</div>
<div id="contract-client-modal" class="hidden fixed inset-0 z-[96]">
    <div id="contract-client-modal-backdrop" class="absolute inset-0 bg-primary/55 backdrop-blur-xs"></div>
    <div class="relative h-full w-full flex items-end md:items-center justify-center p-0 md:p-4 overflow-y-auto">
        <div class="w-full max-w-4xl h-[100dvh] md:h-auto bg-surface border border-secondary/20 rounded-none md:rounded-xl shadow-xl my-0 md:my-8 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-display font-bold tracking-tight text-primary">Editar cliente</h3>
                    <p class="mt-0.5 text-[11px] text-secondary">Actualiza los datos del cliente y vuelve al contrato sin salir del flujo.</p>
                </div>
                <button type="button" id="contract-client-modal-close" aria-label="Cerrar" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-secondary hover:text-primary hover:bg-neutral border border-secondary/20 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <form id="contract-client-modal-form" class="p-4 md:p-5 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-x-4 gap-y-3 h-[calc(100dvh-69px)] md:max-h-[calc(100vh-7rem)] overflow-y-auto min-w-0">
                <input type="hidden" name="id" id="contract-client-modal-id">
                <input type="hidden" name="name" id="contract-client-modal-name-hidden">
                <input type="hidden" name="latitude" id="contract-client-modal-latitude">
                <input type="hidden" name="longitude" id="contract-client-modal-longitude">

                <div class="md:col-span-2 xl:col-span-3 flex items-center gap-3 pb-1">
                    <span class="text-sm font-semibold text-primary">Identidad</span>
                    <span class="h-px flex-1 bg-secondary/10"></span>
                </div>
                <div class="md:col-span-2 xl:col-span-3">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Tipo de cliente</label>
                    <select id="contract-client-modal-type" name="client_type" data-core-select class="w-full bg-neutral px-3 py-2.5 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="persona">Persona</option>
                        <option value="autonomo">Autónomo</option>
                        <option value="empresa">Empresa</option>
                    </select>
                </div>
                <div id="contract-client-modal-first-name-wrap">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Nombre</label>
                    <input id="contract-client-modal-first-name" type="text" name="first_name" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div id="contract-client-modal-last-name1-wrap">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Primer apellido</label>
                    <input id="contract-client-modal-last-name1" type="text" name="last_name1" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div id="contract-client-modal-last-name2-wrap">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Segundo apellido</label>
                    <input id="contract-client-modal-last-name2" type="text" name="last_name2" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div id="contract-client-modal-birth-date-wrap">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Fecha de nacimiento</label>
                    <input id="contract-client-modal-birth-date" type="text" name="birth_date" data-core-datepicker data-core-datepicker-placeholder="Selecciona fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div id="contract-client-modal-company-name-wrap" class="md:col-span-2 xl:col-span-3 hidden">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Razón social / nombre completo</label>
                    <input id="contract-client-modal-company-name" type="text" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div id="contract-client-modal-representatives-wrap" class="md:col-span-2 xl:col-span-3 hidden">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Representantes</label>
                    <select id="contract-client-modal-representative-ids" name="representative_ids[]" multiple data-core-select class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden min-h-[92px]">
                        <?php foreach ($representativeOptions as $representativeOption): ?>
                            <option value="<?php echo (int) ($representativeOption['id'] ?? 0); ?>">
                                <?php
                                    $representativeName = trim((string) ($representativeOption['name'] ?? ''));
                                    $representativeEmail = trim((string) ($representativeOption['email'] ?? ''));
                                    echo s($representativeEmail !== '' ? ($representativeName . ' · ' . $representativeEmail) : $representativeName);
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="mt-1.5 text-[11px] text-secondary">Solo aplica a empresas y debe conservar al menos un representante.</p>
                </div>

                <div class="md:col-span-2 xl:col-span-3 flex items-center gap-3 pt-1">
                    <span class="text-sm font-semibold text-primary">Contacto</span>
                    <span class="h-px flex-1 bg-secondary/10"></span>
                </div>
                <div>
                    <label id="contract-client-modal-dni-label" class="label-mono text-[10px] text-secondary block mb-1.5">DNI/NIF</label>
                    <input id="contract-client-modal-dni" type="text" name="dni" data-core-mask="dni_nie" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Teléfono</label>
                    <input id="contract-client-modal-phone" type="text" name="phone" data-core-mask="phone_es" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Correo electrónico</label>
                    <input id="contract-client-modal-email" type="email" name="email" data-core-mask="email_sanitize" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div class="md:col-span-2 xl:col-span-3">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Cambiar contraseña de portal</label>
                    <input id="contract-client-modal-portal-password" type="password" name="portal_password" minlength="8" placeholder="Déjala vacía para conservar la actual" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>

                <div class="md:col-span-2 xl:col-span-3 flex items-center gap-3 pt-1">
                    <span class="text-sm font-semibold text-primary">Dirección</span>
                    <span class="h-px flex-1 bg-secondary/10"></span>
                </div>
                <div class="md:col-span-2 xl:col-span-3">
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Dirección</label>
                    <input id="contract-client-modal-address" type="text" name="address" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Código postal</label>
                    <input id="contract-client-modal-zip-code" type="text" name="zip_code" data-core-mask="postal_es" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Ciudad</label>
                    <input id="contract-client-modal-city" type="text" name="city" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">Provincia</label>
                    <input id="contract-client-modal-province" type="text" name="province" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1.5">País</label>
                    <input id="contract-client-modal-country" type="text" name="country" class="w-full h-10 bg-neutral px-3 rounded-lg text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>

                <div class="md:col-span-2 xl:col-span-3 flex items-center justify-between gap-3 pt-3 border-t border-secondary/10">
                    <p id="contract-client-modal-feedback" class="label-mono text-[10px] text-secondary">Los cambios se guardarán con las mismas validaciones de Clientes.</p>
                    <div class="flex items-center gap-2">
                        <button type="button" id="contract-client-modal-cancel" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Cancelar</button>
                        <button type="submit" id="contract-client-modal-save" class="px-4 py-2 rounded-md bg-primary text-surface label-mono text-[10px] uppercase hover:brightness-110">Guardar cliente</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<style>
    .core-split-gutter { background: transparent; position: relative; }
    .core-split-gutter-horizontal { cursor: col-resize; width: 10px; }
    .core-split-gutter-horizontal::before {
        content: '';
        position: absolute;
        left: 50%;
        top: 8px;
        bottom: 8px;
        width: 2px;
        transform: translateX(-50%);
        background: rgba(100,116,139,.45);
        border-radius: 999px;
    }
    .split-dragging, .split-dragging * { user-select: none !important; }
</style>
<script src="assets/vendor/editorjs/editorjs.umd.js"></script>
<script src="assets/vendor/editorjs/paragraph.umd.js"></script>
<script src="assets/vendor/editorjs/header.umd.js"></script>
<script src="assets/vendor/editorjs/list.umd.js"></script>
<script src="assets/vendor/editorjs/checklist.umd.js"></script>
<script src="assets/vendor/editorjs/quote.umd.js"></script>
<script src="assets/vendor/editorjs/marker.umd.js"></script>
<script src="assets/vendor/editorjs/underline.umd.js"></script>
<script src="assets/vendor/editorjs/inline-code.umd.js"></script>
<script src="assets/js/core-rich-editor.js"></script>
<script>
(() => {
    const companyProfile = <?php echo json_encode($companyProfile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const clientsMap = <?php echo json_encode(array_values(array_map(static function (array $c): array {
        return [
            'id' => (int) ($c['id'] ?? 0),
            'name' => (string) ($c['name'] ?? ''),
            'first_name' => (string) ($c['first_name'] ?? ''),
            'last_name1' => (string) ($c['last_name1'] ?? ''),
            'last_name2' => (string) ($c['last_name2'] ?? ''),
            'birth_date' => (string) ($c['birth_date'] ?? ''),
            'client_type' => (string) ($c['client_type'] ?? 'persona'),
            'dni' => (string) ($c['dni'] ?? ''),
            'address' => (string) ($c['address'] ?? ''),
            'zip_code' => (string) ($c['zip_code'] ?? ''),
            'city' => (string) ($c['city'] ?? ''),
            'province' => (string) ($c['province'] ?? ''),
            'country' => (string) ($c['country'] ?? 'España'),
            'latitude' => (string) ($c['latitude'] ?? ''),
            'longitude' => (string) ($c['longitude'] ?? ''),
            'phone' => (string) ($c['phone'] ?? ''),
            'email' => (string) ($c['email'] ?? ''),
            'representative_ids' => array_values(array_map(static fn ($value): int => (int) $value, $clientRepresentativeMap[(int) ($c['id'] ?? 0)] ?? [])),
        ];
    }, $clients)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || [];
    const representativeOptions = <?php echo json_encode(array_values(array_map(static function (array $c): array {
        return [
            'id' => (int) ($c['id'] ?? 0),
            'name' => (string) ($c['name'] ?? ''),
            'email' => (string) ($c['email'] ?? ''),
        ];
    }, $representativeOptions)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || [];
    const formEl = document.querySelector('form[hx-post*="contracts_panel&action=save_contract"]');
    const contentEl = document.getElementById('contract-content');
    const contentJsonEl = document.getElementById('contract-content-json');
    const editorHolderEl = document.getElementById('contract-editor-holder');
    const htmlTemplateEl = document.getElementById('contract-html-template');
    const editorPane = document.getElementById('contract-editor-pane');
    const clientSearchEl = document.getElementById('contract-client-search');
    const clientSelectEl = document.getElementById('contract-client-id');
    const editClientBtn = document.getElementById('contract-edit-client-btn');
    const editClientHintEl = document.getElementById('contract-client-edit-hint');
    const clientModalEl = document.getElementById('contract-client-modal');
    const clientModalBackdropEl = document.getElementById('contract-client-modal-backdrop');
    const clientModalCloseEl = document.getElementById('contract-client-modal-close');
    const clientModalCancelEl = document.getElementById('contract-client-modal-cancel');
    const clientModalFormEl = document.getElementById('contract-client-modal-form');
    const clientModalSaveEl = document.getElementById('contract-client-modal-save');
    const clientModalFeedbackEl = document.getElementById('contract-client-modal-feedback');
    const clientModalFields = {
        id: document.getElementById('contract-client-modal-id'),
        nameHidden: document.getElementById('contract-client-modal-name-hidden'),
        clientType: document.getElementById('contract-client-modal-type'),
        firstName: document.getElementById('contract-client-modal-first-name'),
        lastName1: document.getElementById('contract-client-modal-last-name1'),
        lastName2: document.getElementById('contract-client-modal-last-name2'),
        birthDate: document.getElementById('contract-client-modal-birth-date'),
        companyName: document.getElementById('contract-client-modal-company-name'),
        dni: document.getElementById('contract-client-modal-dni'),
        phone: document.getElementById('contract-client-modal-phone'),
        email: document.getElementById('contract-client-modal-email'),
        portalPassword: document.getElementById('contract-client-modal-portal-password'),
        address: document.getElementById('contract-client-modal-address'),
        zipCode: document.getElementById('contract-client-modal-zip-code'),
        city: document.getElementById('contract-client-modal-city'),
        province: document.getElementById('contract-client-modal-province'),
        country: document.getElementById('contract-client-modal-country'),
        latitude: document.getElementById('contract-client-modal-latitude'),
        longitude: document.getElementById('contract-client-modal-longitude'),
        representativeIds: document.getElementById('contract-client-modal-representative-ids'),
        firstNameWrap: document.getElementById('contract-client-modal-first-name-wrap'),
        lastName1Wrap: document.getElementById('contract-client-modal-last-name1-wrap'),
        lastName2Wrap: document.getElementById('contract-client-modal-last-name2-wrap'),
        birthDateWrap: document.getElementById('contract-client-modal-birth-date-wrap'),
        companyNameWrap: document.getElementById('contract-client-modal-company-name-wrap'),
        representativesWrap: document.getElementById('contract-client-modal-representatives-wrap'),
        dniLabel: document.getElementById('contract-client-modal-dni-label'),
    };
    const previewBtn = document.getElementById('contract-preview-btn');
    const previewCloseBtn = document.getElementById('contract-preview-close');
    const previewPanel = document.getElementById('contract-preview-panel');
    const editorLayout = document.getElementById('contract-editor-layout');
    const exportBtn = document.getElementById('contract-export-pdf-btn');
    const previewSurface = document.getElementById('contract-preview-surface');
    const openMediaBtn = document.getElementById('contract-open-media');
    let splitInstance = null;
    let contractEditor = null;
    let syncInProgress = false;
    let clientPickerTagify = null;
    let clientPickerByLabel = new Map();
    let clientModalSaving = false;
    openMediaBtn?.addEventListener('click', () => {
        if (typeof window.coreOpenMediaPicker === 'function') {
            window.coreOpenMediaPicker({
                entityType: 'contract',
                entityId: <?php echo (int) $id; ?>,
                contextTitle: 'Contrato #<?php echo (int) $id; ?>',
                targetInputId: '',
                targetLabelId: ''
            });
            return;
        }
        window.crmNotify ? window.crmNotify('No se pudo abrir Medios en este momento.', 'error') : null;
    });

    const readCurrentHtml = () => {
        const tpl = String(htmlTemplateEl?.value || '').trim();
        if (tpl !== '') return tpl;
        const raw = String(contentEl?.value || '').trim();
        if (raw === '') return '<p>Sin contenido.</p>';
        const looksLikeHtml = /<\/?[a-z][\s\S]*>/i.test(raw);
        if (looksLikeHtml) return raw;
        const escaped = raw
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
        const blocks = escaped
            .split(/\n{2,}/)
            .map((part) => part.trim())
            .filter(Boolean)
            .map((part) => '<p>' + part.replace(/\n/g, '<br>') + '</p>');
        return blocks.length ? blocks.join('') : '<p>Sin contenido.</p>';
    };
    const escapeHtml = (v) => String(v || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const normalizeClientType = (value) => {
        const raw = String(value || '').trim().toLowerCase();
        if (raw === 'empresa') return 'empresa';
        if (raw === 'autonomo' || raw === 'autónomo') return 'autonomo';
        return 'persona';
    };
    const composeClientName = (client) => {
        const type = normalizeClientType(client?.client_type);
        if (type === 'empresa') {
            return String(client?.name || '').trim();
        }
        const parts = [client?.first_name, client?.last_name1, client?.last_name2]
            .map((value) => String(value || '').trim())
            .filter((value) => value !== '');
        const fallback = String(client?.name || '').trim();
        return parts.length > 0 ? parts.join(' ') : fallback;
    };
    const setClientHint = (client) => {
        if (!editClientHintEl) return;
        editClientHintEl.textContent = client
            ? ('Editando inline: ' + composeClientName(client))
            : 'Selecciona un cliente para editarlo sin salir del contrato.';
    };
    const getClientCurrent = () => {
        if (!(clientSelectEl instanceof HTMLSelectElement)) return null;
        const id = parseInt(String(clientSelectEl.value || '0'), 10) || 0;
        if (id <= 0) return null;
        return clientsMap.find((c) => parseInt(String(c.id || '0'), 10) === id) || null;
    };
    const rebuildClientPickerState = () => {
        const whitelist = Array.from(clientSelectEl?.options || [])
            .map((opt) => ({ value: String(opt.textContent || '').trim(), id: String(opt.value || '') }))
            .filter((entry) => entry.id !== '' && entry.value !== '');
        clientPickerByLabel = new Map(whitelist.map((entry) => [entry.value.toLowerCase(), entry.id]));
        if (clientPickerTagify) {
            clientPickerTagify.settings.whitelist = whitelist;
            const current = getClientCurrent();
            clientPickerTagify.removeAllTags();
            if (current) {
                clientPickerTagify.addTags([{ value: composeClientName(current) }]);
            }
        }
        setClientHint(getClientCurrent());
    };
    const syncClientNameHidden = () => {
        if (!clientModalFields.nameHidden) return;
        const clientType = normalizeClientType(clientModalFields.clientType?.value);
        if (clientType === 'empresa') {
            clientModalFields.nameHidden.value = String(clientModalFields.companyName?.value || '').trim();
            return;
        }
        const parts = [
            clientModalFields.firstName?.value,
            clientModalFields.lastName1?.value,
            clientModalFields.lastName2?.value,
        ]
            .map((value) => String(value || '').trim())
            .filter((value) => value !== '');
        clientModalFields.nameHidden.value = parts.join(' ');
    };
    const syncClientModalTypeState = () => {
        const clientType = normalizeClientType(clientModalFields.clientType?.value);
        const isCompany = clientType === 'empresa';
        clientModalFields.firstNameWrap?.classList.toggle('hidden', isCompany);
        clientModalFields.lastName1Wrap?.classList.toggle('hidden', isCompany);
        clientModalFields.lastName2Wrap?.classList.toggle('hidden', isCompany);
        clientModalFields.birthDateWrap?.classList.toggle('hidden', isCompany);
        clientModalFields.companyNameWrap?.classList.toggle('hidden', !isCompany);
        clientModalFields.representativesWrap?.classList.toggle('hidden', !isCompany);
        if (clientModalFields.firstName) clientModalFields.firstName.required = !isCompany;
        if (clientModalFields.companyName) clientModalFields.companyName.required = isCompany;
        if (clientModalFields.dniLabel) {
            clientModalFields.dniLabel.textContent = isCompany ? 'CIF/NIF' : 'DNI/NIF';
        }
        syncClientNameHidden();
    };
    const openClientModal = (client) => {
        if (!clientModalEl || !clientModalFormEl || !client) return;
        clientModalFormEl.reset();
        clientModalFields.id.value = String(client.id || '');
        clientModalFields.clientType.value = normalizeClientType(client.client_type);
        clientModalFields.firstName.value = String(client.first_name || '');
        clientModalFields.lastName1.value = String(client.last_name1 || '');
        clientModalFields.lastName2.value = String(client.last_name2 || '');
        clientModalFields.birthDate.value = String(client.birth_date || '');
        clientModalFields.companyName.value = String(client.name || '');
        clientModalFields.dni.value = String(client.dni || '');
        clientModalFields.phone.value = String(client.phone || '');
        clientModalFields.email.value = String(client.email || '');
        clientModalFields.portalPassword.value = '';
        clientModalFields.address.value = String(client.address || '');
        clientModalFields.zipCode.value = String(client.zip_code || '');
        clientModalFields.city.value = String(client.city || '');
        clientModalFields.province.value = String(client.province || '');
        clientModalFields.country.value = String(client.country || 'España');
        clientModalFields.latitude.value = String(client.latitude || '');
        clientModalFields.longitude.value = String(client.longitude || '');
        Array.from(clientModalFields.representativeIds?.options || []).forEach((option) => {
            option.selected = Array.isArray(client.representative_ids) && client.representative_ids.includes(parseInt(String(option.value || '0'), 10));
        });
        clientModalFeedbackEl.textContent = 'Los cambios se guardarán con las mismas validaciones de Clientes.';
        clientModalFeedbackEl.className = 'label-mono text-[10px] text-secondary';
        syncClientModalTypeState();
        if (window.CoreSelect && typeof window.CoreSelect.refresh === 'function') {
            window.CoreSelect.refresh(clientModalEl);
        }
        clientModalEl.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    };
    const closeClientModal = () => {
        if (!clientModalEl) return;
        clientModalEl.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    };
    const updateClientSelectOption = (client) => {
        if (!(clientSelectEl instanceof HTMLSelectElement) || !client) return;
        let option = Array.from(clientSelectEl.options).find((item) => String(item.value || '') === String(client.id || ''));
        if (!option) {
            option = document.createElement('option');
            option.value = String(client.id || '');
            clientSelectEl.appendChild(option);
        }
        option.textContent = composeClientName(client);
        clientSelectEl.value = String(client.id || '');
        rebuildClientPickerState();
        clientSelectEl.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const upsertClientMapEntry = (clientPayload) => {
        const clientId = parseInt(String(clientPayload?.id || '0'), 10) || 0;
        if (clientId <= 0) return null;
        const nextClient = {
            id: clientId,
            name: String(clientPayload?.name || '').trim(),
            first_name: String(clientPayload?.first_name || '').trim(),
            last_name1: String(clientPayload?.last_name1 || '').trim(),
            last_name2: String(clientPayload?.last_name2 || '').trim(),
            birth_date: String(clientPayload?.birth_date || '').trim(),
            client_type: normalizeClientType(clientPayload?.client_type),
            dni: String(clientPayload?.dni || '').trim(),
            address: String(clientPayload?.address || '').trim(),
            zip_code: String(clientPayload?.zip_code || '').trim(),
            city: String(clientPayload?.city || '').trim(),
            province: String(clientPayload?.province || '').trim(),
            country: String(clientPayload?.country || 'España').trim(),
            latitude: String(clientPayload?.latitude || '').trim(),
            longitude: String(clientPayload?.longitude || '').trim(),
            phone: String(clientPayload?.phone || '').trim(),
            email: String(clientPayload?.email || '').trim(),
            representative_ids: Array.isArray(clientPayload?.representative_ids)
                ? clientPayload.representative_ids.map((value) => parseInt(String(value || '0'), 10)).filter((value) => value > 0)
                : [],
        };
        const index = clientsMap.findIndex((entry) => parseInt(String(entry.id || '0'), 10) === clientId);
        if (index >= 0) {
            clientsMap[index] = nextClient;
        } else {
            clientsMap.push(nextClient);
        }
        return nextClient;
    };
    const composeStandardDocumentHtml = (bodyHtml) => {
        const titleInput = document.querySelector('input[name="title"]');
        const title = String(titleInput?.value || 'Contrato Marco de Colaboración').trim();
        const client = getClientCurrent();
        const dateNow = new Date();
        const year = dateNow.getFullYear();
        const contractId = <?php echo (int) $id; ?>;
        const contractRef = contractId > 0 ? (String(contractId) + '/' + year) : ('BORRADOR/' + year);
        const dateLong = dateNow.toLocaleDateString('es-ES', { day: '2-digit', month: 'long', year: 'numeric' });
        const companyName = String(companyProfile.business_legal_name || 'NOMBRE EMPRESA S.L.');
        const companyTax = String(companyProfile.business_tax_id || 'B00000000');
        const companyAddress = String(companyProfile.business_address || 'Dirección empresa');
        const companyCity = String(companyProfile.business_city || 'Ciudad');
        const companyRepOne = String(companyProfile.business_legal_rep_1 || 'Representante Legal 1');
        const companyRepTwo = String(companyProfile.business_legal_rep_2 || 'Representante Legal 2');
        const clientName = String(client?.name || 'Cliente');
        const clientDni = String(client?.dni || '00000000X');
        const clientAddress = String(client?.address || 'Dirección cliente');
        return `
            <article style="font-family: DejaVu Sans, Arial, sans-serif; color:#0f172a; line-height:1.62; font-size:12.5px;">
                <header style="border-bottom:1px solid #dbe2ea;padding-bottom:12px;margin-bottom:14px">
                    <h1 style="margin:0;font-size:20px;letter-spacing:.3px;">${escapeHtml(companyName)}</h1>
                    <p style="margin:6px 0 0;font-size:16px;font-weight:700;">CONTRATO MARCO DE COLABORACIÓN</p>
                    <p style="margin:6px 0 0;color:#334155;">REF: ${escapeHtml(contractRef)} · Fecha: ${escapeHtml(dateLong)} · Versión: 2.0 IA Legal</p>
                </header>
                <section style="margin-bottom:12px">
                    <p style="margin:0 0 8px;font-weight:700">${escapeHtml(title).toUpperCase()}</p>
                    <p style="margin:0">En ${escapeHtml(companyCity)}, a ${escapeHtml(dateLong)}.</p>
                </section>
                <section style="margin-bottom:12px">
                    <p style="margin:0 0 8px;font-weight:700">REUNIDOS</p>
                    <p style="margin:0 0 8px"><strong>DE UNA PARTE:</strong> ${escapeHtml(companyName)}, con CIF ${escapeHtml(companyTax)}, con domicilio en ${escapeHtml(companyAddress)} (en adelante, "la Compañía").</p>
                    <p style="margin:0 0 8px"><strong>DE OTRA PARTE:</strong> ${escapeHtml(clientName)}, con NIF/NIE/CIF ${escapeHtml(clientDni)}, con domicilio en ${escapeHtml(clientAddress)} (en adelante, "el Colaborador/Cliente").</p>
                    <p style="margin:0">Ambas partes se reconocen la capacidad legal necesaria para obligarse y, al efecto:</p>
                </section>
                <section style="margin-bottom:16px">${bodyHtml}</section>
                <section style="margin-top:18px">
                    <p style="margin:0 0 14px">Y en prueba de conformidad con todo lo acordado, las Partes firman el presente documento por duplicado en el lugar y fecha indicados en el encabezamiento.</p>
                    <table style="width:100%;border-collapse:separate;border-spacing:0 0;">
                        <tr>
                            <td style="width:48%;vertical-align:top;border:1px solid #dbe2ea;border-radius:10px;padding:12px;">
                                <p style="margin:0 0 6px;font-weight:700;color:#1f2b8f">POR ${escapeHtml(companyName)}</p>
                                <p style="margin:0 0 46px;color:#334155">Representación legal mancomunada</p>
                                <p style="border-top:1px solid #cbd5e1;margin:0;padding-top:8px;"><strong>Fdo:</strong> ${escapeHtml(companyRepOne)} / ${escapeHtml(companyRepTwo)}<br><strong>Fecha:</strong> ${escapeHtml(dateLong)}</p>
                            </td>
                            <td style="width:4%"></td>
                            <td style="width:48%;vertical-align:top;border:1px solid #dbe2ea;border-radius:10px;padding:12px;">
                                <p style="margin:0 0 6px;font-weight:700;color:#1f2b8f">POR EL COLABORADOR</p>
                                <p style="margin:0 0 46px;color:#334155">${escapeHtml(clientName)}</p>
                                <p style="border-top:1px solid #cbd5e1;margin:0;padding-top:8px;"><strong>Fdo:</strong> ${escapeHtml(clientName)}<br><strong>Fecha:</strong> ${escapeHtml(dateLong)}</p>
                            </td>
                        </tr>
                    </table>
                </section>
            </article>
        `;
    };
    const normalizePreviewHtml = (html) => {
        const doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
        const blockSelector = 'p,li,blockquote,h1,h2,h3,h4,h5,h6,div,span';
        doc.body.querySelectorAll(blockSelector).forEach((el) => {
            const raw = el.innerHTML || '';
            if (raw.indexOf('<') === -1 && raw.indexOf('\n') !== -1) {
                el.innerHTML = raw
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/\n/g, '<br>');
            }
        });
        return doc.body.innerHTML || '<p>Sin contenido.</p>';
    };
    const syncEditorHidden = async () => {
        if (!contractEditor || !window.CoreRichEditor || !contentEl || !contentJsonEl) return;
        await window.CoreRichEditor.syncHidden(contractEditor, contentEl, contentJsonEl);
    };
    const setEditorFromHtml = async (html) => {
        if (!contractEditor || !window.CoreRichEditor) return;
        try {
            const src = String(html || '');
            const looksLikeHtml = /<\/?[a-z][\s\S]*>/i.test(src);
            let blocks = null;
            if (looksLikeHtml) {
                blocks = window.CoreRichEditor.htmlToBlocks(src);
            } else {
                const parts = src
                    .split(/\n{2,}/)
                    .map((p) => p.trim())
                    .filter(Boolean)
                    .map((p) => ({ type: 'paragraph', data: { text: p.replace(/\n/g, '<br>') } }));
                blocks = { time: Date.now(), blocks: parts, version: 'core-1' };
            }
            if (contractEditor.blocks && typeof contractEditor.blocks.render === 'function') {
                await contractEditor.blocks.render(blocks);
            }
            await syncEditorHidden();
        } catch (_) {}
    };
    const setPreviewMode = (enabled) => {
        if (!previewPanel || !editorLayout || !editorPane) return;
        previewPanel.classList.toggle('hidden', !enabled);
        const wide = window.matchMedia('(min-width: 1024px)').matches;
        if (!enabled || !wide) {
            if (splitInstance && typeof splitInstance.destroy === 'function') {
                splitInstance.destroy();
                splitInstance = null;
            }
            editorLayout.classList.add('lg:grid-cols-1');
            editorLayout.style.display = '';
            return;
        }
        editorLayout.classList.remove('lg:grid-cols-1');
        editorLayout.style.display = 'flex';
        if (!splitInstance && window.CoreSplit) {
            splitInstance = window.CoreSplit.init([editorPane, previewPanel], {
                direction: 'horizontal',
                minSize: [420, 360],
                sizes: [58, 42],
                gutterSize: 10
            });
        }
    };
    const renderPreview = () => {
        if (!previewSurface) return;
        setPreviewMode(true);
        const bodyHtml = normalizePreviewHtml(readCurrentHtml());
        previewSurface.innerHTML = composeStandardDocumentHtml(bodyHtml);
    };
    previewBtn?.addEventListener('click', renderPreview);
    previewCloseBtn?.addEventListener('click', () => setPreviewMode(false));
    window.addEventListener('resize', () => {
        if (previewPanel && !previewPanel.classList.contains('hidden')) {
            setPreviewMode(true);
        }
    });
    exportBtn?.addEventListener('click', () => {
        syncEditorHidden().catch(() => {});
        const html = composeStandardDocumentHtml(normalizePreviewHtml(readCurrentHtml()));
        const docHtml = new DOMParser().parseFromString(html, 'text/html');
        const title = String(document.querySelector('input[name="title"]')?.value || 'Contrato').trim();
        const clientLabel = (() => {
            const select = document.getElementById('contract-client-id');
            if (!(select instanceof HTMLSelectElement)) return 'No indicado';
            const opt = select.options[select.selectedIndex];
            return opt ? String(opt.textContent || '').trim() : 'No indicado';
        })();
        const contractId = <?php echo (int) $id; ?> > 0 ? String(<?php echo (int) $id; ?>) : 'BORRADOR';
        const now = new Date();
        const dateLabel = now.toLocaleDateString('es-ES');
        if (!window.jspdf || !window.jspdf.jsPDF) {
            window.crmNotify ? window.crmNotify('jsPDF no está disponible.', 'error') : null;
            return;
        }
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ unit: 'mm', format: 'a4' });
        let y = 14;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.text(title, 15, y);
        y += 6;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(10);
        doc.text('Contrato Nº: ' + contractId, 15, y);
        y += 5;
        doc.text('Fecha: ' + dateLabel, 15, y);
        y += 5;
        doc.text('Cliente: ' + clientLabel, 15, y);
        y += 7;
        doc.setFont('helvetica', 'bold');
        doc.text('DE UNA PARTE', 15, y);
        y += 5;
        doc.setFont('helvetica', 'normal');
        doc.text('La parte prestadora del servicio/proveedor.', 15, y);
        y += 6;
        doc.setFont('helvetica', 'bold');
        doc.text('Y DE OTRA PARTE', 15, y);
        y += 5;
        doc.setFont('helvetica', 'normal');
        doc.text('La parte cliente/receptora del servicio.', 15, y);
        y += 8;

        const chunks = [];
        const nodes = Array.from(docHtml.body.children || []);
        if (nodes.length === 0) {
            chunks.push((docHtml.body.innerText || '').trim());
        } else {
            nodes.forEach((n) => {
                const t = String(n.innerText || '').trim();
                if (t !== '') chunks.push(t);
            });
        }

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(10);
        chunks.forEach((chunk) => {
            const lines = doc.splitTextToSize(chunk, 180);
            if (y > 278) {
                doc.addPage();
                y = 14;
            }
            doc.text(lines, 15, y);
            y += (lines.length * 4.8) + 3;
        });
        doc.save((title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'contrato') + '.pdf');
    });

    const initEditor = async () => {
        if (!editorHolderEl || !window.CoreRichEditor) return;
        try {
            contractEditor = await window.CoreRichEditor.createEditor({
                holder: editorHolderEl,
                initialHtml: String(contentEl?.value || ''),
                initialJson: String(contentJsonEl?.value || ''),
                autofocus: false
            });
            await syncEditorHidden();
        } catch (_) {}
    };
    initEditor().catch(() => {});

    formEl?.addEventListener('submit', async (ev) => {
        if (syncInProgress) return;
        if (!contractEditor || !window.CoreRichEditor) return;
        ev.preventDefault();
        syncInProgress = true;
        try {
            await syncEditorHidden();
            formEl.requestSubmit();
        } finally {
            syncInProgress = false;
        }
    });

    if (clientSearchEl && clientSelectEl && window.CoreTagify) {
        const whitelist = Array.from(clientSelectEl.options)
            .map((opt) => ({ value: String(opt.textContent || '').trim(), id: String(opt.value || '') }))
            .filter((entry) => entry.id !== '' && entry.value !== '');
        clientPickerByLabel = new Map(whitelist.map((entry) => [entry.value.toLowerCase(), entry.id]));
        clientPickerTagify = window.CoreTagify.initInput(clientSearchEl, { maxTags: 1, whitelist, tagTextProp: 'value', dropdownEnabled: 0 });
        if (clientPickerTagify) {
            clientPickerTagify.settings.enforceWhitelist = true;
            const selected = clientSelectEl.options[clientSelectEl.selectedIndex];
            const selectedLabel = selected ? String(selected.textContent || '').trim() : '';
            if (selectedLabel) clientPickerTagify.addTags([{ value: selectedLabel }]);
            clientPickerTagify.on('change', () => {
                const value = (clientPickerTagify.value && clientPickerTagify.value[0] && clientPickerTagify.value[0].value)
                    ? String(clientPickerTagify.value[0].value).trim().toLowerCase()
                    : '';
                const clientId = value ? (clientPickerByLabel.get(value) || '') : '';
                clientSelectEl.value = clientId;
                clientSelectEl.dispatchEvent(new Event('change', { bubbles: true }));
                setClientHint(getClientCurrent());
            });
        }
    }
    clientSelectEl?.addEventListener('change', () => setClientHint(getClientCurrent()));
    editClientBtn?.addEventListener('click', () => {
        const client = getClientCurrent();
        if (!client) {
            window.crmNotify ? window.crmNotify('Selecciona un cliente antes de editarlo.', 'warning') : null;
            return;
        }
        openClientModal(client);
    });
    clientModalCloseEl?.addEventListener('click', closeClientModal);
    clientModalCancelEl?.addEventListener('click', closeClientModal);
    clientModalBackdropEl?.addEventListener('click', closeClientModal);
    clientModalFields.clientType?.addEventListener('change', syncClientModalTypeState);
    clientModalFields.firstName?.addEventListener('input', syncClientNameHidden);
    clientModalFields.lastName1?.addEventListener('input', syncClientNameHidden);
    clientModalFields.lastName2?.addEventListener('input', syncClientNameHidden);
    clientModalFields.companyName?.addEventListener('input', syncClientNameHidden);
    clientModalFormEl?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (clientModalSaving) return;
        syncClientNameHidden();
        clientModalSaving = true;
        if (clientModalSaveEl) clientModalSaveEl.disabled = true;
        if (clientModalFeedbackEl) {
            clientModalFeedbackEl.textContent = 'Guardando cliente...';
            clientModalFeedbackEl.className = 'label-mono text-[10px] text-secondary';
        }
        try {
            const response = await fetch('router.php?view=clientes&action=update&ajax=1', {
                method: 'POST',
                credentials: 'same-origin',
                body: new FormData(clientModalFormEl),
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.ok) {
                throw new Error(String(json.error || 'No se pudo actualizar el cliente.'));
            }
            const payload = {
                id: clientModalFields.id?.value || '',
                name: clientModalFields.nameHidden?.value || '',
                first_name: clientModalFields.firstName?.value || '',
                last_name1: clientModalFields.lastName1?.value || '',
                last_name2: clientModalFields.lastName2?.value || '',
                birth_date: clientModalFields.birthDate?.value || '',
                client_type: clientModalFields.clientType?.value || 'persona',
                dni: clientModalFields.dni?.value || '',
                phone: clientModalFields.phone?.value || '',
                email: clientModalFields.email?.value || '',
                address: clientModalFields.address?.value || '',
                zip_code: clientModalFields.zipCode?.value || '',
                city: clientModalFields.city?.value || '',
                province: clientModalFields.province?.value || '',
                country: clientModalFields.country?.value || 'España',
                latitude: clientModalFields.latitude?.value || '',
                longitude: clientModalFields.longitude?.value || '',
                representative_ids: Array.from(clientModalFields.representativeIds?.selectedOptions || [])
                    .map((option) => parseInt(String(option.value || '0'), 10))
                    .filter((value) => value > 0),
            };
            const updatedClient = upsertClientMapEntry(payload);
            updateClientSelectOption(updatedClient);
            if (clientModalFeedbackEl) {
                clientModalFeedbackEl.textContent = String(json.message || 'Cliente actualizado correctamente.');
                clientModalFeedbackEl.className = 'label-mono text-[10px] text-emerald-700';
            }
            window.crmNotify ? window.crmNotify(String(json.message || 'Cliente actualizado.'), 'success') : null;
            window.setTimeout(() => closeClientModal(), 250);
        } catch (error) {
            const message = error instanceof Error ? error.message : 'No se pudo actualizar el cliente.';
            if (clientModalFeedbackEl) {
                clientModalFeedbackEl.textContent = message;
                clientModalFeedbackEl.className = 'label-mono text-[10px] text-red-700';
            }
            window.crmNotify ? window.crmNotify(message, 'error') : null;
        } finally {
            clientModalSaving = false;
            if (clientModalSaveEl) clientModalSaveEl.disabled = false;
        }
    });
    setClientHint(getClientCurrent());

    const sendSignBtn = document.getElementById('contract-send-sign-link');
    const signEmailEl = document.getElementById('contract-signer-email');
    const signHoursEl = document.getElementById('contract-sign-exp-hours');
    const signLinkEl = document.getElementById('contract-sign-link');
    const signFeedbackEl = document.getElementById('contract-sign-link-feedback');
    sendSignBtn?.addEventListener('click', async () => {
        const email = String(signEmailEl?.value || '').trim();
        const hours = String(signHoursEl?.value || '72').trim();
        if (!email) {
            window.crmNotify ? window.crmNotify('Email del firmante obligatorio.', 'warning') : null;
            return;
        }
        sendSignBtn.disabled = true;
        signFeedbackEl.textContent = 'Generando enlace...';
        try {
            const fd = new FormData();
            fd.append('id', '<?php echo (int) $id; ?>');
            fd.append('signer_email', email);
            fd.append('expires_hours', hours);
            const rsp = await fetch('router.php?view=contracts_panel&action=send_signature_link&ajax=1', { method: 'POST', credentials: 'same-origin', body: fd });
            const json = await rsp.json().catch(() => ({}));
            if (!rsp.ok || !json.ok) throw new Error(json.error || 'No se pudo generar enlace.');
            if (signLinkEl) signLinkEl.value = String(json.sign_url || '');
            signFeedbackEl.textContent = (json.mail_ok ? 'Enlace generado y enviado por email.' : 'Enlace generado. Email no enviado: ' + String(json.mail_error || ''));
        } catch (e) {
            signFeedbackEl.textContent = e instanceof Error ? e.message : 'No se pudo generar enlace.';
        } finally {
            sendSignBtn.disabled = false;
        }
    });

    const coreCreateBtn = document.getElementById('contract-core-sign-create');
    const coreStartBtn = document.getElementById('contract-core-sign-start');
    const coreStatusBtn = document.getElementById('contract-core-sign-status');
    const coreFeedbackEl = document.getElementById('contract-core-sign-feedback');
    let coreEnvelopeId = 0;
    const setCoreEnvelope = (value) => {
        coreEnvelopeId = Number(value || 0);
        if (coreStartBtn) coreStartBtn.disabled = coreEnvelopeId <= 0;
        if (coreStatusBtn) coreStatusBtn.disabled = coreEnvelopeId <= 0;
    };
    const callCoreContractAction = async (action, options = {}) => {
        const method = options.method || 'POST';
        const query = options.query || '';
        const body = options.body || null;
        const rsp = await fetch('router.php?view=contracts_panel&action=' + action + '&ajax=1' + query, {
            method,
            credentials: 'same-origin',
            body
        });
        const json = await rsp.json().catch(() => ({}));
        if (!rsp.ok || !json.ok) throw new Error(json.error || 'No se pudo completar la operación de firma core.');
        return json;
    };
    coreCreateBtn?.addEventListener('click', async () => {
        coreCreateBtn.disabled = true;
        if (coreFeedbackEl) coreFeedbackEl.textContent = 'Preparando PDF y sobre...';
        try {
            const fd = new FormData();
            fd.append('id', '<?php echo (int) $id; ?>');
            const json = await callCoreContractAction('create_signature_envelope', { body: fd });
            const envelopeId = json?.data?.envelope_id || 0;
            setCoreEnvelope(envelopeId);
            if (coreFeedbackEl) coreFeedbackEl.textContent = 'Sobre #' + envelopeId + ' creado. Puedes iniciar la simulación.';
        } catch (e) {
            if (coreFeedbackEl) coreFeedbackEl.textContent = e instanceof Error ? e.message : 'No se pudo crear el sobre.';
        } finally {
            coreCreateBtn.disabled = false;
        }
    });
    coreStartBtn?.addEventListener('click', async () => {
        if (coreEnvelopeId <= 0) return;
        coreStartBtn.disabled = true;
        if (coreFeedbackEl) coreFeedbackEl.textContent = 'Iniciando proveedor simulado...';
        try {
            const fd = new FormData();
            fd.append('envelope_id', String(coreEnvelopeId));
            const json = await callCoreContractAction('start_signature_envelope', { body: fd });
            if (coreFeedbackEl) coreFeedbackEl.textContent = 'Sobre #' + coreEnvelopeId + ' iniciado en modo simulado.';
            if (json?.data?.provider_url) window.open(String(json.data.provider_url), '_blank', 'noopener');
        } catch (e) {
            if (coreFeedbackEl) coreFeedbackEl.textContent = e instanceof Error ? e.message : 'No se pudo iniciar el sobre.';
        } finally {
            coreStartBtn.disabled = false;
        }
    });
    coreStatusBtn?.addEventListener('click', async () => {
        if (coreEnvelopeId <= 0) return;
        coreStatusBtn.disabled = true;
        if (coreFeedbackEl) coreFeedbackEl.textContent = 'Consultando estado...';
        try {
            const json = await callCoreContractAction('get_signature_envelope_status', {
                method: 'GET',
                query: '&envelope_id=' + encodeURIComponent(String(coreEnvelopeId))
            });
            const state = json?.data?.envelope?.state || json?.data?.state || 'desconocido';
            if (coreFeedbackEl) coreFeedbackEl.textContent = 'Sobre #' + coreEnvelopeId + ': ' + state + '.';
        } catch (e) {
            if (coreFeedbackEl) coreFeedbackEl.textContent = e instanceof Error ? e.message : 'No se pudo consultar el estado.';
        } finally {
            coreStatusBtn.disabled = false;
        }
    });
})();
</script>
<script src="assets/vendor/splitjs/split.min.js"></script>
<script src="assets/js/core-split.js"></script>
<script src="assets/vendor/jspdf/jspdf.umd.min.js"></script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
