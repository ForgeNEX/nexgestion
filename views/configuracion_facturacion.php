<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../src/Billing/DocumentContext.php';
require_once __DIR__ . '/../src/Billing/DocumentTemplateCatalog.php';
require_once __DIR__ . '/../src/Billing/Verifactu/FiscalIdentityValidator.php';
require_once __DIR__ . '/partials/config_ui.php';

$verifactu = app_verifactu();
$verifactuConfig = $verifactu->getConfig();
$verifactuFlash = null;
$certificateValidationResult = null;
$canManageBillingConfig = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'configuracion_pagos.gestionar', $current_group_id);
$billingDocSettings = [
    'billing_default_series_code' => 'FRA',
    'billing_initial_invoice_number' => '0001',
    'billing_default_currency' => 'EUR',
    'billing_default_template_key' => DocumentTemplateCatalog::DEFAULT_KEY,
    'billing_bank_iban' => '',
    'billing_bank_holder' => '',
    'billing_bank_bic' => '',
    'billing_footer_note' => '',
];
$billingDocumentTypeDefaults = BillingDocumentContext::defaultDocumentTypeDefaults();
$billingTaxCatalog = BillingDocumentContext::defaultTaxCatalog();
$billingDocumentTemplates = DocumentTemplateCatalog::all();

try {
    $stmt = $pdo->query("
        SELECT `key`, `value`
        FROM settings
        WHERE `key` IN (
            'billing_default_series_code',
            'billing_initial_invoice_number',
            'billing_default_currency',
            'billing_default_template_key',
            'billing_document_type_defaults',
            'billing_tax_catalog',
            'billing_bank_iban',
            'billing_bank_holder',
            'billing_bank_bic',
            'billing_footer_note'
        )
    ");
    foreach (($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : []) as $row) {
        $key = (string) ($row['key'] ?? '');
        if (array_key_exists($key, $billingDocSettings)) {
            $billingDocSettings[$key] = trim((string) ($row['value'] ?? '')) !== '' ? trim((string) $row['value']) : $billingDocSettings[$key];
        } elseif ($key === 'billing_document_type_defaults') {
            $billingDocumentTypeDefaults = BillingDocumentContext::normalizeDocumentTypeDefaults((string) ($row['value'] ?? ''));
        } elseif ($key === 'billing_tax_catalog') {
            $billingTaxCatalog = BillingDocumentContext::normalizeTaxCatalog((string) ($row['value'] ?? ''));
        }
    }
} catch (Throwable $e) {
    // noop
}
$billingDocSettings['billing_default_template_key'] = DocumentTemplateCatalog::normalizeKey((string) $billingDocSettings['billing_default_template_key']);

$tenantFiscalDefaults = [
    'taxpayer_name' => '', 'taxpayer_nif' => '', 'taxpayer_address' => '', 'taxpayer_country' => 'España',
];
try {
    $tenantFiscalStmt = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ('business_name', 'business_legal_name', 'business_tax_id', 'business_address', 'business_country')");
    $tenantFiscalSettings = [];
    foreach (($tenantFiscalStmt ? ($tenantFiscalStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : []) as $tenantFiscalRow) {
        $tenantFiscalSettings[(string) ($tenantFiscalRow['key'] ?? '')] = trim((string) ($tenantFiscalRow['value'] ?? ''));
    }
    $tenantFiscalDefaults['taxpayer_name'] = (string) (($tenantFiscalSettings['business_legal_name'] ?? '') ?: ($tenantFiscalSettings['business_name'] ?? ''));
    $tenantFiscalDefaults['taxpayer_nif'] = (string) ($tenantFiscalSettings['business_tax_id'] ?? '');
    $tenantFiscalDefaults['taxpayer_address'] = (string) ($tenantFiscalSettings['business_address'] ?? '');
    $tenantFiscalDefaults['taxpayer_country'] = (string) (($tenantFiscalSettings['business_country'] ?? '') ?: 'España');
} catch (Throwable $e) {
    // La configuración fiscal continúa siendo editable aunque falten ajustes generales.
}
foreach ($tenantFiscalDefaults as $tenantFiscalKey => $tenantFiscalValue) {
    if (trim((string) ($verifactuConfig[$tenantFiscalKey] ?? '')) === '' && $tenantFiscalValue !== '') {
        $verifactuConfig[$tenantFiscalKey] = $tenantFiscalValue;
    }
}

if (!function_exists('verifactu_collect_form_config')) {
    /**
     * @param array<string,mixed> $source
     * @param array<string,mixed> $current
     * @return array<string,mixed>
     */
    function verifactu_collect_form_config(array $source, array $current): array
    {
        $certificatePassword = trim((string) ($source['certificate_password'] ?? ''));
        if ($certificatePassword === '' && trim((string) ($current['certificate_password'] ?? '')) !== '') {
            $certificatePassword = (string) $current['certificate_password'];
        }

        return [
            'enabled' => ((string) ($source['enabled'] ?? '0')) === '1',
            'test_delivery_enabled' => ((string) ($source['test_delivery_enabled'] ?? '0')) === '1',
            'environment' => in_array((string) ($source['environment'] ?? 'test'), ['test', 'production'], true)
                ? (string) ($source['environment'] ?? 'test')
                : 'test',
            // La identidad del SIF es del producto y no se acepta desde el navegador del tenant.
            'software_name' => trim((string) ($current['software_name'] ?? '')) ?: 'NEXGestion CRM',
            'software_id' => trim((string) ($current['software_id'] ?? '')) ?: 'NG',
            'software_version' => trim((string) ($current['software_version'] ?? '')) ?: '1.0.0',
            'software_installation_number' => trim((string) ($current['software_installation_number'] ?? '')) ?: 'default',
            'software_vendor_name' => trim((string) ($current['software_vendor_name'] ?? '')) ?: 'NEXGestion',
            'software_vendor_nif' => \App\Billing\Verifactu\FiscalIdentityValidator::normalizeIdentifier((string) ($current['software_vendor_nif'] ?? '')),
            'taxpayer_name' => trim((string) ($source['taxpayer_name'] ?? '')),
            'taxpayer_nif' => \App\Billing\Verifactu\FiscalIdentityValidator::normalizeIdentifier((string) ($source['taxpayer_nif'] ?? '')),
            'taxpayer_business_type' => trim((string) ($source['taxpayer_business_type'] ?? '')),
            'taxpayer_address' => trim((string) ($source['taxpayer_address'] ?? '')),
            'taxpayer_postal_code' => trim((string) ($source['taxpayer_postal_code'] ?? '')),
            'taxpayer_city' => trim((string) ($source['taxpayer_city'] ?? '')),
            'taxpayer_province' => trim((string) ($source['taxpayer_province'] ?? '')),
            'taxpayer_country' => trim((string) ($source['taxpayer_country'] ?? 'España')) ?: 'España',
            'fiscal_activation_date' => trim((string) ($source['fiscal_activation_date'] ?? '')),
            'certificate_path' => trim((string) ($current['certificate_path'] ?? '')),
            'certificate_password' => $certificatePassword,
        ];
    }
}

if (!function_exists('verifactu_store_uploaded_certificate')) {
    function verifactu_store_uploaded_certificate(?array $file): ?string
    {
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('No se pudo subir el certificado fiscal.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $name = (string) ($file['name'] ?? 'certificado');
        $size = (int) ($file['size'] ?? 0);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($tmp === '' || !is_uploaded_file($tmp) || !in_array($extension, ['p12', 'pfx'], true)) {
            throw new RuntimeException('Selecciona un certificado P12 o PFX válido.');
        }
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('El certificado no puede superar 5 MB.');
        }
        $directory = dirname(__DIR__) . '/storage/app/fiscal/certificates';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el almacenamiento privado del certificado.');
        }
        $path = $directory . '/certificate_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
        if (!move_uploaded_file($tmp, $path)) {
            throw new RuntimeException('No se pudo guardar el certificado en el almacenamiento privado.');
        }
        @chmod($path, 0600);
        return $path;
    }
}

if (!function_exists('verifactu_delete_managed_certificate')) {
    function verifactu_delete_managed_certificate(string $path): void
    {
        $directory = realpath(dirname(__DIR__) . '/storage/app/fiscal/certificates');
        $realPath = realpath($path);
        if ($directory !== false && $realPath !== false && str_starts_with($realPath, $directory . DIRECTORY_SEPARATOR)) {
            @unlink($realPath);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim((string) ($_POST['_action'] ?? 'save_verifactu_config')));
    if (isset($_POST['validate_certificate'])) {
        $action = 'validate_certificate';
    }
    if ($action === 'save_billing_runtime_config') {
        $nextDocumentTypeDefaults = BillingDocumentContext::normalizeDocumentTypeDefaults((string) ($_POST['billing_document_type_defaults_json'] ?? '[]'));
        $facturaDefaults = (array) ($nextDocumentTypeDefaults['FACTURA'] ?? []);
        $nextSeriesCode = strtoupper(trim((string) ($facturaDefaults['series_code'] ?? 'FRA')));
        $nextInitialNumber = trim((string) ($facturaDefaults['start_number'] ?? '0001'));
        try {
            (new \App\Billing\Verifactu\FiscalLifecycleService($pdo))->assertCurrentExerciseConfigurationMutable();
        } catch (Throwable $e) {
            $verifactuFlash = ['ok' => false, 'msg' => $e->getMessage()];
        }
        if ($verifactuFlash !== null) {
            // El ejercicio ya iniciado manda sobre las preferencias de pantalla.
        } elseif ($nextInitialNumber === '' || !preg_match('/^\d+$/', $nextInitialNumber)) {
            $verifactuFlash = ['ok' => false, 'msg' => 'El número inicial debe ser numérico y no puede ir vacío.'];
        } else {
            $nextInitialNumber = str_pad($nextInitialNumber, max(4, strlen($nextInitialNumber)), '0', STR_PAD_LEFT);
            $nextDefaultCurrency = strtoupper(trim((string) ($_POST['billing_default_currency'] ?? 'EUR')));
            if ($nextDefaultCurrency === '') {
                $nextDefaultCurrency = 'EUR';
            }
            $nextDefaultTemplateKey = DocumentTemplateCatalog::normalizeKey((string) ($_POST['billing_default_template_key'] ?? DocumentTemplateCatalog::DEFAULT_KEY));
            $nextTaxCatalog = BillingDocumentContext::normalizeTaxCatalog((string) ($_POST['billing_tax_catalog_json'] ?? '[]'));
            $nextBillingIban = strtoupper(trim((string) ($_POST['billing_bank_iban'] ?? '')));
            $nextBillingHolder = trim((string) ($_POST['billing_bank_holder'] ?? ''));
            $nextBillingBic = strtoupper(trim((string) ($_POST['billing_bank_bic'] ?? '')));
            $nextBillingFooterNote = trim((string) ($_POST['billing_footer_note'] ?? ''));
            try {
                $upsert = $pdo->prepare("
                    INSERT INTO settings (`key`, `value`)
                    VALUES (:key, :value)
                    ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
                ");
                $upsert->execute([':key' => 'billing_default_series_code', ':value' => $nextSeriesCode]);
                $upsert->execute([':key' => 'billing_initial_invoice_number', ':value' => $nextInitialNumber]);
                $upsert->execute([':key' => 'billing_default_currency', ':value' => $nextDefaultCurrency]);
                $upsert->execute([':key' => 'billing_default_template_key', ':value' => $nextDefaultTemplateKey]);
                $upsert->execute([':key' => 'billing_document_type_defaults', ':value' => (string) json_encode($nextDocumentTypeDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                $upsert->execute([':key' => 'billing_tax_catalog', ':value' => (string) json_encode($nextTaxCatalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                $upsert->execute([':key' => 'billing_bank_iban', ':value' => $nextBillingIban]);
                $upsert->execute([':key' => 'billing_bank_holder', ':value' => $nextBillingHolder]);
                $upsert->execute([':key' => 'billing_bank_bic', ':value' => $nextBillingBic]);
                $upsert->execute([':key' => 'billing_footer_note', ':value' => $nextBillingFooterNote]);
                $billingDocSettings['billing_default_series_code'] = $nextSeriesCode;
                $billingDocSettings['billing_initial_invoice_number'] = $nextInitialNumber;
                $billingDocSettings['billing_default_currency'] = $nextDefaultCurrency;
                $billingDocSettings['billing_default_template_key'] = $nextDefaultTemplateKey;
                $billingDocumentTypeDefaults = $nextDocumentTypeDefaults;
                $billingTaxCatalog = $nextTaxCatalog;
                $billingDocSettings['billing_bank_iban'] = $nextBillingIban;
                $billingDocSettings['billing_bank_holder'] = $nextBillingHolder;
                $billingDocSettings['billing_bank_bic'] = $nextBillingBic;
                $billingDocSettings['billing_footer_note'] = $nextBillingFooterNote;
                $verifactuFlash = ['ok' => true, 'msg' => 'Configuración comercial de facturación guardada.'];
            } catch (Throwable $e) {
                $verifactuFlash = ['ok' => false, 'msg' => 'No se pudo guardar la numeración comercial: ' . $e->getMessage()];
            }
        }
    } elseif ($action === 'validate_certificate') {
        $nextConfig = verifactu_collect_form_config($_POST, $verifactuConfig);
        $uploadedCertificatePath = null;
        try {
            $uploadedCertificatePath = verifactu_store_uploaded_certificate(isset($_FILES['certificate_file']) && is_array($_FILES['certificate_file']) ? $_FILES['certificate_file'] : null);
            if ($uploadedCertificatePath !== null) {
                $nextConfig['certificate_path'] = $uploadedCertificatePath;
            }
        } catch (Throwable $e) {
            $verifactuFlash = ['ok' => false, 'msg' => $e->getMessage()];
        }
        if ($verifactuFlash !== null) {
            $verifactuConfig = $nextConfig;
        } else {
        $certificateValidationResult = $verifactu->validateCertificate($nextConfig);
        $verifactuConfig = $nextConfig;
        $verifactuFlash = [
            'ok' => (bool) $certificateValidationResult['valid'],
            'msg' => $certificateValidationResult['valid']
                ? 'Certificado validado localmente. Todavía no se ha guardado ni se ha enviado nada a AEAT; vuelve a introducir la contraseña antes de guardar.'
                : (string) ($certificateValidationResult['errors'][0] ?? 'No se pudo validar el certificado.'),
        ];
        }
        if ($uploadedCertificatePath !== null) {
            verifactu_delete_managed_certificate($uploadedCertificatePath);
        }
    } elseif ($action === 'save_verifactu_config') {
        $nextConfig = verifactu_collect_form_config($_POST, $verifactuConfig);
        $previousCertificatePath = (string) ($verifactuConfig['certificate_path'] ?? '');
        $uploadedCertificatePath = null;
        try {
            $uploadedCertificatePath = verifactu_store_uploaded_certificate(isset($_FILES['certificate_file']) && is_array($_FILES['certificate_file']) ? $_FILES['certificate_file'] : null);
            if ($uploadedCertificatePath !== null) {
                $nextConfig['certificate_path'] = $uploadedCertificatePath;
            }
        } catch (Throwable $e) {
            $verifactuFlash = ['ok' => false, 'msg' => $e->getMessage()];
            $verifactuConfig = $nextConfig;
        }

        if ($verifactuFlash === null) try {
            (new \App\Billing\Verifactu\FiscalLifecycleService($pdo))->assertCurrentExerciseConfigurationMutable();
        } catch (Throwable $e) {
            $verifactuFlash = ['ok' => false, 'msg' => $e->getMessage()];
            $verifactuConfig = $nextConfig;
        }

        if ($verifactuFlash !== null) {
            // La instantánea del ejercicio prevalece hasta el siguiente año fiscal.
        } elseif ($nextConfig['software_id'] === '') {
            $verifactuFlash = ['ok' => false, 'msg' => 'El identificador corto del sistema es obligatorio.'];
            $verifactuConfig = $nextConfig;
        } elseif (mb_strlen((string) $nextConfig['software_id']) > 2) {
            $verifactuFlash = ['ok' => false, 'msg' => 'El identificador corto del sistema debe tener como máximo 2 caracteres.'];
            $verifactuConfig = $nextConfig;
        } else {
            try {
                $verifactu->assertConfigurationCanBeEnabled($nextConfig);
                if ($nextConfig['enabled'] && (string) $nextConfig['environment'] === 'production') {
                    $preflight = $verifactu->productionPreflight($nextConfig);
                    if (!$preflight['ready']) {
                        throw new RuntimeException('No se puede activar Producción: ' . implode(' ', $preflight['errors']));
                    }
                }
                $ok = $verifactu->saveConfig($nextConfig);
                if (!$ok) {
                    throw new RuntimeException('No se pudo guardar la configuración VERI*FACTU.');
                }
                $verifactuConfig = $verifactu->getConfig();
                if ($uploadedCertificatePath !== null && $previousCertificatePath !== $uploadedCertificatePath) {
                    verifactu_delete_managed_certificate($previousCertificatePath);
                }
                $verifactuFlash = ['ok' => true, 'msg' => 'Configuración VERI*FACTU guardada.'];
            } catch (Throwable $e) {
                $verifactuConfig = $nextConfig;
                $verifactuFlash = ['ok' => false, 'msg' => $e->getMessage()];
            }
        }
        if (empty($verifactuFlash['ok']) && $uploadedCertificatePath !== null) {
            verifactu_delete_managed_certificate($uploadedCertificatePath);
        }
    }
}

$baseBadgeClass = ((bool) ($verifactuConfig['enabled'] ?? false))
    ? ui_badge_classes('success', 'soft', 'sm')
    : ui_badge_classes('neutral', 'soft', 'sm');
$envLabel = ((string) ($verifactuConfig['environment'] ?? 'test')) === 'production' ? 'Producción' : 'Test';
$certificateValidation = $certificateValidationResult ?? $verifactu->validateCertificate($verifactuConfig);
$hasCertificate = (bool) $certificateValidation['valid'];
$verifactuPreflight = $verifactu->productionPreflight($verifactuConfig);
?>

<div class="p-6 space-y-6" data-fiscal-tabs-root="1">
    <section data-ds-component="module-hero" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
        <div class="grid grid-cols-1 xl:grid-cols-[1.3fr_.9fr] gap-0">
            <div class="p-6 md:p-8 space-y-4">
                <p class="text-xs uppercase tracking-[0.28em] text-secondary">Fiscal core</p>
                <div class="space-y-2">
                    <h2 class="text-4xl font-semibold leading-none text-primary">Facturación & VERI*FACTU</h2>
                    <?php
                    echo crm_config_ui_tooltip(
                        'Gobierno fiscal del core',
                        'Aquí se define el SIF, el obligado tributario y el entorno de envío AEAT, junto al runtime comercial que consumen los borradores del módulo de Gestión.'
                    );
                    ?>
                    <div class="flex" data-context-guide-slot></div>
                </div>
            </div>
            <div class="border-t xl:border-t-0 xl:border-l border-neutral/70 bg-[linear-gradient(135deg,rgba(249,115,22,0.06),rgba(255,255,255,0.92))] p-6 md:p-8">
                <div class="grid grid-cols-2 gap-3">
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Estado</p>
                        <p class="mt-3 text-2xl font-semibold text-primary"><?php echo ((bool) ($verifactuConfig['enabled'] ?? false)) ? 'Activo' : 'Pausado'; ?></p>
                        <p class="mt-2 text-xs text-secondary">Motor fiscal del core.</p>
                    </article>
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Entorno</p>
                        <p class="mt-3 text-2xl font-semibold text-primary"><?php echo s($envLabel); ?></p>
                        <p class="mt-2 text-xs text-secondary">Sale por defecto en test.</p>
                    </article>
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">SIF</p>
                        <p class="mt-3 text-2xl font-semibold uppercase text-primary"><?php echo s((string) ($verifactuConfig['software_id'] ?? 'NG')); ?></p>
                        <p class="mt-2 text-xs text-secondary">ID corto del sistema.</p>
                    </article>
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Certificado</p>
                        <p class="mt-3 text-2xl font-semibold text-primary"><?php echo $hasCertificate ? 'Validado' : 'Pendiente'; ?></p>
                        <p class="mt-2 text-xs text-secondary">P12/PFX, clave privada y vigencia.</p>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <?php if ($verifactuFlash): ?>
    <div data-action-feedback="1" data-feedback-type="<?php echo $verifactuFlash['ok'] ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s((string) $verifactuFlash['msg']); ?>" class="rounded-2xl border px-4 py-3 text-sm <?php echo $verifactuFlash['ok'] ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200'; ?>">
        <?php echo s((string) $verifactuFlash['msg']); ?>
    </div>
    <?php endif; ?>

    <nav class="rounded-[24px] border border-neutral bg-surface/90 p-3 shadow-xs" aria-label="Áreas de configuración fiscal">
        <?php /* La pista la pinta el contenedor: la `nav` de arriba es blanca y `segment` marca en blanco. */ ?>
        <div class="ui-selectable-track flex flex-wrap items-center gap-1 rounded-full p-1" role="tablist">
            <button type="button" role="tab" data-fiscal-tab-trigger="resumen" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs uppercase tracking-[0.18em]">Alta fiscal</button>
            <button type="button" role="tab" data-fiscal-tab-trigger="motor" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs uppercase tracking-[0.18em]">Motor y entorno</button>
            <button type="button" role="tab" data-fiscal-tab-trigger="emisor" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs uppercase tracking-[0.18em]">Emisor</button>
            <button type="button" role="tab" data-fiscal-tab-trigger="certificado" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs uppercase tracking-[0.18em]">Certificado</button>
            <button type="button" role="tab" data-fiscal-tab-trigger="runtime" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> rounded-full px-4 py-2 text-xs uppercase tracking-[0.18em]">Documentos y series</button>
            <?php if ($canManageBillingConfig): ?>
                <button type="submit" form="fiscal-configuration-form" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex ml-auto">Guardar fiscal</button>
            <?php endif; ?>
        </div>
    </nav>

    <section data-fiscal-tab-panel="resumen" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <button type="button" data-fiscal-tab-trigger="motor" class="rounded-[24px] border border-neutral bg-surface/90 p-5 text-left shadow-xs transition hover:border-tertiary/35">
            <p class="label-mono text-[10px] text-secondary">Fiscal core</p>
            <p class="mt-2 text-lg font-semibold text-primary"><?php echo !empty($verifactuConfig['enabled']) ? 'Configurado' : 'En preparación'; ?></p>
            <p class="mt-2 text-xs text-secondary">Estado y activación del motor.</p>
        </button>
        <button type="button" data-fiscal-tab-trigger="motor" class="rounded-[24px] border border-neutral bg-surface/90 p-5 text-left shadow-xs transition hover:border-tertiary/35">
            <p class="label-mono text-[10px] text-secondary">Motor y entorno</p>
            <p class="mt-2 text-lg font-semibold text-primary"><?php echo s($envLabel); ?></p>
            <p class="mt-2 text-xs text-secondary">Test crea simulaciones; producción emite fiscalmente.</p>
        </button>
        <button type="button" data-fiscal-tab-trigger="emisor" class="rounded-[24px] border border-neutral bg-surface/90 p-5 text-left shadow-xs transition hover:border-tertiary/35">
            <p class="label-mono text-[10px] text-secondary">Emisor y SIF</p>
            <p class="mt-2 text-lg font-semibold text-primary"><?php echo trim((string) ($verifactuConfig['taxpayer_nif'] ?? '')) !== '' ? 'Identificado' : 'Pendiente'; ?></p>
            <p class="mt-2 text-xs text-secondary">Obligado tributario y sistema certificado.</p>
        </button>
        <button type="button" data-fiscal-tab-trigger="certificado" class="rounded-[24px] border border-neutral bg-surface/90 p-5 text-left shadow-xs transition hover:border-tertiary/35">
            <p class="label-mono text-[10px] text-secondary">Firma y transporte</p>
            <p class="mt-2 text-lg font-semibold text-primary"><?php echo $hasCertificate ? 'Certificado válido' : 'Pendiente'; ?></p>
            <p class="mt-2 text-xs text-secondary">P12/PFX privado y comprobado localmente.</p>
        </button>
    </section>

    <?php if ($certificateValidationResult !== null): ?>
    <section data-fiscal-tab-panel="certificado" class="rounded-2xl border border-neutral bg-surface/90 p-5 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="label-mono text-[10px] uppercase text-secondary">Validación local</p><h3 class="mt-1 font-display text-lg font-bold text-primary">Resultado del certificado</h3></div>
            <span class="<?php echo $certificateValidationResult['valid'] ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('danger', 'soft', 'sm'); ?>"><?php echo $certificateValidationResult['valid'] ? 'Certificado válido' : 'Requiere corrección'; ?></span>
        </div>
        <div class="mt-4 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($certificateValidationResult['checks'] as $certificateCheck): ?>
                <div class="rounded-xl border px-3 py-2 <?php echo $certificateCheck['ok'] ? 'border-emerald-100 bg-emerald-50/60' : 'border-rose-100 bg-rose-50/60'; ?>"><p class="text-sm font-semibold text-primary"><?php echo s($certificateCheck['label']); ?></p><p class="mt-1 text-xs text-secondary"><?php echo s($certificateCheck['detail']); ?></p></div>
            <?php endforeach; ?>
        </div>
        <p class="mt-3 text-xs text-secondary">Esta comprobación no guarda la contraseña ni remite datos a AEAT.</p>
    </section>
    <?php endif; ?>

    <section data-fiscal-tab-panel="resumen" class="rounded-2xl border border-neutral bg-surface/90 p-5 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="label-mono text-[10px] uppercase text-secondary">Preflight de producción</p><h3 class="mt-1 font-display text-lg font-bold text-primary">Alta fiscal del tenant</h3></div>
            <span class="<?php echo $verifactuPreflight['ready'] ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('warning', 'soft', 'sm'); ?>"><?php echo $verifactuPreflight['ready'] ? 'Apto para producción' : 'Pendiente de completar'; ?></span>
        </div>
        <div class="mt-4 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($verifactuPreflight['checks'] as $preflightCheck): ?>
                <div class="rounded-xl border px-3 py-2 <?php echo $preflightCheck['ok'] ? 'border-emerald-100 bg-emerald-50/60' : 'border-amber-100 bg-amber-50/60'; ?>"><p class="text-sm font-semibold text-primary"><?php echo s($preflightCheck['label']); ?></p><p class="mt-1 text-xs text-secondary"><?php echo s($preflightCheck['detail']); ?></p></div>
            <?php endforeach; ?>
        </div>
    </section>

    <form data-fiscal-tab-panel="runtime" hx-post="router.php?view=configuracion_facturacion" hx-target="#config-seccion" class="space-y-6">
        <input type="hidden" name="_action" value="save_billing_runtime_config">

        <section data-billing-commercial="1" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
            <div class="border-b border-neutral/70 p-6 grid grid-cols-1 xl:grid-cols-[1.2fr_.8fr] gap-5 items-start">
                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Numeración comercial</p>
                    <h3 class="text-2xl font-semibold text-primary">Serie, divisa y numeración del borrador</h3>
                    <?php echo crm_config_ui_tooltip('Runtime de borradores', 'Estos datos gobiernan los próximos borradores del composer en Gestión. Serie, divisa y plantilla salen de aquí para no cargar cada documento con opciones repetitivas.'); ?>
                </div>
                <aside class="rounded-[24px] border border-neutral bg-slate-50/80 p-5 space-y-3">
                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Runtime actual</p>
                    <div class="flex items-center gap-3">
                        <span class="<?php echo ui_badge_classes('warning', 'soft', 'lg', true); ?>">
                            Serie <?php echo s((string) $billingDocSettings['billing_default_series_code']); ?>
                        </span>
                        <span class="font-mono text-lg font-semibold text-primary">
                            <?php echo s((string) $billingDocSettings['billing_initial_invoice_number']); ?>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs text-secondary">
                        <span class="inline-flex items-center rounded-full border border-neutral px-3 py-1 uppercase tracking-[0.16em] bg-surface">
                            <?php echo s((string) $billingDocSettings['billing_default_currency']); ?>
                        </span>
                        <span class="inline-flex items-center rounded-full border border-neutral px-3 py-1 uppercase tracking-[0.16em] bg-surface">
                            Plantilla <?php echo s((string) $billingDocSettings['billing_default_template_key']); ?>
                        </span>
                    </div>
                    <?php echo crm_config_ui_tooltip('Correlativo real', 'Si ya existen documentos emitidos en esa serie, el motor seguirá el último correlativo fiscal válido por encima del valor inicial configurado.'); ?>
                </aside>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Divisa por defecto</span>
                    <input type="text" name="billing_default_currency" maxlength="8" value="<?php echo s((string) $billingDocSettings['billing_default_currency']); ?>" class="<?php echo ui_field_classes('text'); ?> uppercase">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Plantilla por defecto</span>
                    <select name="billing_default_template_key" data-core-select data-core-select-search="false" data-core-select-placeholder="Plantilla por defecto" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($billingDocumentTemplates as $template): ?>
                            <option value="<?php echo s((string) $template['key']); ?>" <?php echo (string) $billingDocSettings['billing_default_template_key'] === (string) $template['key'] ? 'selected' : ''; ?>><?php echo s((string) $template['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">IBAN</span>
                    <input type="text" name="billing_bank_iban" value="<?php echo s((string) $billingDocSettings['billing_bank_iban']); ?>" class="<?php echo ui_field_classes('text', 'md', 'block', 'mono'); ?> uppercase" placeholder="ES00 0000 0000 0000 0000 0000">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Titular cuenta</span>
                    <input type="text" name="billing_bank_holder" value="<?php echo s((string) $billingDocSettings['billing_bank_holder']); ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="Nombre del titular">
                </label>
                <label class="space-y-2 text-sm md:col-span-2">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">BIC / SWIFT</span>
                    <input type="text" name="billing_bank_bic" value="<?php echo s((string) $billingDocSettings['billing_bank_bic']); ?>" class="<?php echo ui_field_classes('text', 'md', 'block', 'mono'); ?> uppercase" placeholder="Opcional">
                </label>
                <label class="space-y-2 text-sm md:col-span-2">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Nota pie comercial</span>
                    <textarea name="billing_footer_note" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Condiciones de pago, agradecimiento, instrucciones de transferencia..."><?php echo s((string) $billingDocSettings['billing_footer_note']); ?></textarea>
                </label>
            </div>

            <div class="border-t border-neutral/70 p-6 space-y-5">
                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Series por documento</p>
                    <h4 class="text-xl font-semibold text-primary">Tipo documental y serie gobernada</h4>
                    <?php echo crm_config_ui_tooltip('Series tipadas', 'Cada documento usa su propia serie por defecto. En el creador solo se elige el tipo; la serie y el arranque se resuelven desde esta consola.'); ?>
                </div>
                <input type="hidden" name="billing_document_type_defaults_json" id="billing-document-type-defaults-json" value="<?php echo s((string) json_encode($billingDocumentTypeDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                <div id="billing-document-series-grid" class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    <?php foreach ($billingDocumentTypeDefaults as $docTypeKey => $docTypeConfig): ?>
                    <article class="rounded-[24px] border border-neutral bg-slate-50/70 p-5 space-y-4" data-doc-type-card="<?php echo s((string) $docTypeKey); ?>">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-[11px] uppercase tracking-[0.22em] text-secondary"><?php echo s((string) $docTypeKey); ?></p>
                                <h5 class="text-lg font-semibold text-primary"><?php echo s((string) ($docTypeConfig['label'] ?? $docTypeKey)); ?></h5>
                            </div>
                            <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] uppercase tracking-[0.16em] <?php echo ui_badge_skin_classes('neutral'); ?>">Borrador</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="space-y-2 text-sm">
                                <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Serie</span>
                                <input type="text" value="<?php echo s((string) ($docTypeConfig['series_code'] ?? '')); ?>" data-doc-series-code="<?php echo s((string) $docTypeKey); ?>" class="<?php echo ui_field_classes('text'); ?> uppercase">
                            </label>
                            <label class="space-y-2 text-sm">
                                <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Arranque</span>
                                <input type="text" value="<?php echo s((string) ($docTypeConfig['start_number'] ?? '0001')); ?>" data-doc-start-number="<?php echo s((string) $docTypeKey); ?>" class="<?php echo ui_field_classes('text', 'md', 'block', 'mono'); ?>">
                            </label>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="border-t border-neutral/70 p-6 space-y-5">
                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Maestros fiscales</p>
                    <h4 class="text-xl font-semibold text-primary">Tipos IVA e IRPF consumidos por el creador</h4>
                    <?php echo crm_config_ui_tooltip('Catálogo fiscal', 'Aquí se administran las opciones disponibles de IVA e IRPF. En el editor fiscal solo se seleccionan; no se teclean porcentajes manuales.'); ?>
                </div>
                <input type="hidden" name="billing_tax_catalog_json" id="billing-tax-catalog-json" value="<?php echo s((string) json_encode($billingTaxCatalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                    <?php foreach (['IVA' => 'IVA', 'IRPF' => 'IRPF'] as $taxTypeKey => $taxTypeLabel): ?>
                    <section class="rounded-[24px] border border-neutral bg-slate-50/70 p-5 space-y-4" data-tax-group="<?php echo s($taxTypeKey); ?>">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-[11px] uppercase tracking-[0.22em] text-secondary"><?php echo s($taxTypeLabel); ?></p>
                                <h5 class="text-lg font-semibold text-primary">Opciones de <?php echo s($taxTypeLabel); ?></h5>
                            </div>
                            <button type="button" class="rounded-full border border-orange-200 bg-orange-50 px-4 py-2 text-xs font-semibold text-primary" data-add-tax-row="<?php echo s($taxTypeKey); ?>">Añadir <?php echo s($taxTypeLabel); ?></button>
                        </div>
                        <div class="space-y-3" data-tax-list="<?php echo s($taxTypeKey); ?>">
                            <?php foreach ($billingTaxCatalog as $taxRow): ?>
                                <?php if ((string) ($taxRow['type'] ?? '') !== $taxTypeKey) { continue; } ?>
                                <article class="rounded-2xl border border-neutral bg-surface p-4 grid grid-cols-1 md:grid-cols-[1.2fr_.45fr_auto_auto] gap-3 items-end" data-tax-row="<?php echo s($taxTypeKey); ?>">
                                    <label class="space-y-2 text-sm">
                                        <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Nombre</span>
                                        <input type="text" value="<?php echo s((string) ($taxRow['name'] ?? '')); ?>" data-tax-name class="<?php echo ui_field_classes('text'); ?>">
                                    </label>
                                    <label class="space-y-2 text-sm">
                                        <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">%</span>
                                        <input type="number" min="0" step="0.01" value="<?php echo s((string) ($taxRow['rate'] ?? '0')); ?>" data-tax-rate class="<?php echo ui_field_classes('text'); ?>">
                                    </label>
                                    <label class="inline-flex items-center gap-2 text-xs uppercase tracking-[0.16em] font-semibold pb-3 text-secondary">
                                        <input class="<?php echo ui_field_classes('choice'); ?>" type="radio" name="billing-default-<?php echo s($taxTypeKey); ?>" value="<?php echo s((string) ($taxRow['key'] ?? '')); ?>" data-tax-default <?php echo !empty($taxRow['is_default']) ? 'checked' : ''; ?>>
                                        Default
                                    </label>
                                    <button type="button" class="<?php echo ui_button_classes('danger', 'md'); ?>" data-remove-tax-row>Quitar</button>
                                    <input type="hidden" value="<?php echo s((string) ($taxRow['key'] ?? '')); ?>" data-tax-key>
                                    <input type="hidden" value="<?php echo s($taxTypeKey); ?>" data-tax-type>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="px-6 pb-6 flex justify-end">
                <?php if ($canManageBillingConfig): ?>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Guardar datos del borrador</button>
                <?php else: ?>
                    <p class="text-sm text-secondary">Solo lectura. Necesitas `configuracion_pagos.gestionar` para guardar esta configuración.</p>
                <?php endif; ?>
            </div>
        </section>
    </form>

    <form id="fiscal-configuration-form" hx-post="router.php?view=configuracion_facturacion" hx-target="#config-seccion" hx-encoding="multipart/form-data" enctype="multipart/form-data" class="space-y-6">
        <input type="hidden" name="_action" value="save_verifactu_config">

        <section data-fiscal-tab-panel="motor" data-billing-fiscal="1" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
            <div class="border-b border-neutral/70 p-6 flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                <div class="space-y-2">
                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Gobierno fiscal</p>
                    <h3 class="text-2xl font-semibold text-primary">Motor, entorno y postura operativa</h3>
                    <?php echo crm_config_ui_tooltip('Postura operativa', 'El entorno nace en test por defecto. No conviene activar producción hasta cerrar certificado, obligado tributario y política de emisión del tenant.'); ?>
                </div>
                <span class="gap-2 <?php echo $baseBadgeClass; ?>">
                    <span class="inline-flex h-2 w-2 rounded-full <?php echo ((bool) ($verifactuConfig['enabled'] ?? false)) ? 'bg-emerald-500' : 'bg-slate-400'; ?>"></span>
                    <?php echo ((bool) ($verifactuConfig['enabled'] ?? false)) ? 'Preparado para AEAT' : 'Configuración en borrador'; ?>
                </span>
            </div>

            <div class="p-6 grid grid-cols-1 xl:grid-cols-[1.05fr_.95fr] gap-6">
                <article class="rounded-[24px] border border-neutral bg-surface p-6 space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <label class="space-y-2 text-sm">
                            <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Estado</span>
                            <select name="enabled" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado VERI*FACTU" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="0" <?php echo !((bool) ($verifactuConfig['enabled'] ?? false)) ? 'selected' : ''; ?>>Pausado</option>
                                <option value="1" <?php echo ((bool) ($verifactuConfig['enabled'] ?? false)) ? 'selected' : ''; ?>>Activo</option>
                            </select>
                        </label>
                        <label class="space-y-2 text-sm">
                            <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Remisión de pruebas</span>
                            <select name="test_delivery_enabled" data-core-select data-core-select-search="false" data-core-select-placeholder="Pruebas AEAT" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="0" <?php echo !((bool) ($verifactuConfig['test_delivery_enabled'] ?? false)) ? 'selected' : ''; ?>>Bloqueada</option>
                                <option value="1" <?php echo ((bool) ($verifactuConfig['test_delivery_enabled'] ?? false)) ? 'selected' : ''; ?>>Permitida explícitamente</option>
                            </select>
                        </label>

                        <label class="space-y-2 text-sm">
                            <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Entorno</span>
                            <select name="environment" data-core-select data-core-select-search="false" data-core-select-placeholder="Entorno" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="test" <?php echo ((string) ($verifactuConfig['environment'] ?? 'test')) === 'test' ? 'selected' : ''; ?>>Test</option>
                                <option value="production" <?php echo ((string) ($verifactuConfig['environment'] ?? 'test')) === 'production' ? 'selected' : ''; ?>>Producción</option>
                            </select>
                        </label>
                        <label class="space-y-2 text-sm">
                            <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Fecha de activación fiscal</span>
                            <input type="date" name="fiscal_activation_date" value="<?php echo s((string) ($verifactuConfig['fiscal_activation_date'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                    </div>
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        La configuración nueva entra en <strong>test</strong> por defecto. Esto deja preparado el core fiscal sin riesgo de remitir a AEAT real hasta que lo cambies manualmente.
                    </div>
                </article>

                <aside class="rounded-[24px] border border-neutral bg-slate-50/80 p-6 space-y-4">
                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Estado del rollout</p>
                    <h4 class="text-lg font-semibold text-primary">Qué cubre ya esta fase</h4>
                    <?php echo crm_config_ui_tooltip('Cobertura actual', 'Esta fase ya cubre configuración del SIF, obligado tributario, generación de RegistroAlta, hash, QR, persistencia XML y envío backend a AEAT desde el servicio core.'); ?>
                </aside>
            </div>
        </section>

        <section data-fiscal-tab-panel="emisor" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
            <div class="border-b border-neutral/70 p-6 space-y-2">
                <p class="text-xs uppercase tracking-[0.22em] text-secondary">Sistema informático de facturación</p>
                <h3 class="text-2xl font-semibold text-primary">SIF y productor software</h3>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div class="rounded-2xl border border-neutral bg-slate-50/70 p-4 xl:col-span-2"><p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Sistema</p><p class="mt-2 font-semibold text-primary"><?php echo s((string) ($verifactuConfig['software_name'] ?? 'NEXGestion CRM')); ?></p></div>
                <div class="rounded-2xl border border-neutral bg-slate-50/70 p-4"><p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Identificador SIF</p><p class="mt-2 font-mono font-semibold text-primary"><?php echo s((string) ($verifactuConfig['software_id'] ?? 'NG')); ?> · v<?php echo s((string) ($verifactuConfig['software_version'] ?? '1.0.0')); ?></p></div>
                <div class="rounded-2xl border border-neutral bg-slate-50/70 p-4"><p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Instalación tenant</p><p class="mt-2 font-mono text-sm font-semibold text-primary"><?php echo s((string) ($verifactuConfig['software_installation_number'] ?? 'default')); ?></p></div>
                <div class="rounded-2xl border border-neutral bg-slate-50/70 p-4 md:col-span-2"><p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Productor del software</p><p class="mt-2 font-semibold text-primary"><?php echo s((string) ($verifactuConfig['software_vendor_name'] ?? 'NEXGestion')); ?> · <?php echo s((string) ($verifactuConfig['software_vendor_nif'] ?? 'Pendiente de plataforma')); ?></p></div>
                <p class="md:col-span-2 xl:col-span-3 text-xs text-secondary">Estos datos identifican el sistema de facturación y los administra la plataforma. No se pueden alterar desde el tenant.</p>
            </div>
        </section>

        <section data-fiscal-tab-panel="emisor" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
            <div class="border-b border-neutral/70 p-6 space-y-2">
                <p class="text-xs uppercase tracking-[0.22em] text-secondary">Obligado tributario</p>
                <h3 class="text-2xl font-semibold text-primary">Datos fiscales del emisor</h3>
                <p class="text-sm text-secondary">Se precargan desde Configuración general cuando todavía están vacíos; puedes corregirlos aquí si la identidad fiscal difiere. El motor valida el control del DNI, NIE o CIF.</p>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Nombre / razón social</span>
                    <input type="text" name="taxpayer_name" required minlength="2" maxlength="120" value="<?php echo s((string) ($verifactuConfig['taxpayer_name'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">NIF, NIE o CIF</span>
                    <input type="text" name="taxpayer_nif" required maxlength="9" pattern="[A-Za-z0-9]{9}" value="<?php echo s((string) ($verifactuConfig['taxpayer_nif'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?> uppercase" placeholder="12345678Z / X1234567L / B12345674">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Forma jurídica</span>
                    <select name="taxpayer_business_type" required data-core-select data-core-select-search="false" data-core-select-placeholder="Selecciona tipo" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Selecciona una opción</option>
                        <?php foreach (\App\Billing\Verifactu\FiscalIdentityValidator::businessTypes() as $businessType => $businessTypeLabel): ?>
                            <option value="<?php echo s($businessType); ?>" <?php echo (string) ($verifactuConfig['taxpayer_business_type'] ?? '') === $businessType ? 'selected' : ''; ?>><?php echo s($businessTypeLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="space-y-2 text-sm xl:col-span-2">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Domicilio fiscal</span>
                    <input type="text" name="taxpayer_address" required minlength="4" maxlength="180" value="<?php echo s((string) ($verifactuConfig['taxpayer_address'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="Calle, número, piso...">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Código postal</span>
                    <input type="text" name="taxpayer_postal_code" required inputmode="numeric" maxlength="5" pattern="[0-9]{5}" value="<?php echo s((string) ($verifactuConfig['taxpayer_postal_code'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="28001">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Municipio</span>
                    <input type="text" name="taxpayer_city" required minlength="2" maxlength="80" value="<?php echo s((string) ($verifactuConfig['taxpayer_city'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Provincia</span>
                    <input type="text" name="taxpayer_province" required minlength="2" maxlength="80" value="<?php echo s((string) ($verifactuConfig['taxpayer_province'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="space-y-2 text-sm">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">País fiscal</span>
                    <input type="text" name="taxpayer_country" required value="<?php echo s((string) ($verifactuConfig['taxpayer_country'] ?? 'España')); ?>" class="<?php echo ui_field_classes('text'); ?>" readonly>
                </label>
            </div>
        </section>

        <section data-fiscal-tab-panel="certificado" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
            <div class="border-b border-neutral/70 p-6 space-y-2">
                <p class="text-xs uppercase tracking-[0.22em] text-secondary">Firma y transporte</p>
                <h3 class="text-2xl font-semibold text-primary">Certificado para AEAT</h3>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-2 text-sm md:col-span-2">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Certificado `.p12/.pfx`</span>
                    <input class="<?php echo ui_field_classes('file'); ?>" type="file" name="certificate_file" accept=".p12,.pfx,application/x-pkcs12" data-core-filepond data-core-filepond-accepted=".p12,.pfx,application/x-pkcs12" data-core-filepond-max-file-size="5MB" data-core-filepond-label-idle="Arrastra el certificado o <span class='filepond--label-action'>explora tu equipo</span>" data-core-filepond-expected-types="Admite certificados P12 o PFX" data-core-filepond-allow-image-preview="false">
                    <p class="text-xs text-secondary"><?php echo trim((string) ($verifactuConfig['certificate_path'] ?? '')) !== '' ? 'Hay un certificado privado almacenado. Selecciona otro archivo solo para sustituirlo.' : 'El archivo se guarda en el almacenamiento privado del tenant; nunca necesitas escribir una ruta del servidor.'; ?></p>
                </div>
                <label class="space-y-2 text-sm md:col-span-2">
                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Contraseña del certificado</span>
                    <input type="password" name="certificate_password" value="" placeholder="<?php echo trim((string) ($verifactuConfig['certificate_password'] ?? '')) !== '' ? '•••••••• (dejar vacío para conservar)' : 'Contraseña del P12/PFX'; ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <p class="text-xs md:col-span-2 text-secondary">Valida el archivo y su contraseña antes de guardar. La validación es local al servidor y no realiza ningún envío a AEAT. Por seguridad, tras validar debes volver a introducir la contraseña para guardarla.</p>
            </div>
        </section>

        <div data-fiscal-tab-panel="certificado" class="flex flex-wrap justify-end gap-3">
            <?php if ($canManageBillingConfig): ?>
                <button type="submit" name="validate_certificate" value="1" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Validar certificado</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.querySelector('form[hx-post="router.php?view=configuracion_facturacion"] input[name="_action"][value="save_billing_runtime_config"]')?.closest('form');
    const docDefaultsField = document.getElementById('billing-document-type-defaults-json');
    const taxCatalogField = document.getElementById('billing-tax-catalog-json');
    const docSeriesGrid = document.getElementById('billing-document-series-grid');

    const syncDocumentTypeDefaults = () => {
        if (!(docDefaultsField instanceof HTMLInputElement) || !(docSeriesGrid instanceof HTMLElement)) return;
        const payload = {};
        docSeriesGrid.querySelectorAll('[data-doc-type-card]').forEach((card) => {
            if (!(card instanceof HTMLElement)) return;
            const docType = String(card.getAttribute('data-doc-type-card') || '').trim();
            if (!docType) return;
            const seriesCode = card.querySelector('[data-doc-series-code]');
            const startNumber = card.querySelector('[data-doc-start-number]');
            payload[docType] = {
                series_code: seriesCode instanceof HTMLInputElement ? seriesCode.value : '',
                start_number: startNumber instanceof HTMLInputElement ? startNumber.value : '0001',
            };
        });
        docDefaultsField.value = JSON.stringify(payload);
    };

    const buildTaxCatalog = () => {
        const rows = [];
        document.querySelectorAll('[data-tax-row]').forEach((row, index) => {
            if (!(row instanceof HTMLElement)) return;
            const keyField = row.querySelector('[data-tax-key]');
            const nameField = row.querySelector('[data-tax-name]');
            const rateField = row.querySelector('[data-tax-rate]');
            const typeField = row.querySelector('[data-tax-type]');
            const defaultField = row.querySelector('[data-tax-default]');
            const type = typeField instanceof HTMLInputElement ? String(typeField.value || '').trim().toUpperCase() : '';
            if (!type) return;
            rows.push({
                key: keyField instanceof HTMLInputElement && keyField.value.trim() !== '' ? keyField.value.trim() : `${type.toLowerCase()}_${index}`,
                name: nameField instanceof HTMLInputElement ? nameField.value : '',
                type,
                rate: rateField instanceof HTMLInputElement ? Number(rateField.value || 0) : 0,
                is_default: defaultField instanceof HTMLInputElement ? defaultField.checked : false,
            });
        });
        return rows;
    };

    const syncTaxCatalog = () => {
        if (!(taxCatalogField instanceof HTMLInputElement)) return;
        taxCatalogField.value = JSON.stringify(buildTaxCatalog());
    };

    const buildTaxRow = (type, seed) => {
        const wrapper = document.createElement('article');
        wrapper.className = 'rounded-2xl border border-neutral bg-surface p-4 grid grid-cols-1 md:grid-cols-[1.2fr_.45fr_auto_auto] gap-3 items-end';
        wrapper.setAttribute('data-tax-row', type);
        const key = `${type.toLowerCase()}_${Math.random().toString(36).slice(2, 10)}`;
        wrapper.innerHTML = `
            <label class="space-y-2 text-sm">
                <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Nombre</span>
                <input type="text" value="${seed?.name ?? ''}" data-tax-name class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="space-y-2 text-sm">
                <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">%</span>
                <input type="number" min="0" step="0.01" value="${seed?.rate ?? '0'}" data-tax-rate class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="inline-flex items-center gap-2 text-xs uppercase tracking-[0.16em] font-semibold pb-3 text-secondary">
                <input class="<?php echo ui_field_classes('choice'); ?>" type="radio" name="billing-default-${type}" value="${seed?.key ?? key}" data-tax-default ${seed?.is_default ? 'checked' : ''}>
                Default
            </label>
            <button type="button" class="<?php echo ui_button_classes('danger', 'md'); ?>" data-remove-tax-row>Quitar</button>
            <input type="hidden" value="${seed?.key ?? key}" data-tax-key>
            <input type="hidden" value="${type}" data-tax-type>
        `;
        return wrapper;
    };

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        const addBtn = target.closest('[data-add-tax-row]');
        if (addBtn instanceof HTMLElement) {
            const type = String(addBtn.getAttribute('data-add-tax-row') || '').trim().toUpperCase();
            const list = document.querySelector(`[data-tax-list="${type}"]`);
            if (list instanceof HTMLElement) {
                list.appendChild(buildTaxRow(type, { name: type === 'IVA' ? 'Nuevo IVA' : 'Nuevo IRPF', rate: 0, is_default: false }));
                syncTaxCatalog();
            }
            return;
        }
        const removeBtn = target.closest('[data-remove-tax-row]');
        if (removeBtn instanceof HTMLElement) {
            const row = removeBtn.closest('[data-tax-row]');
            const list = row?.parentElement;
            row?.remove();
            if (list instanceof HTMLElement && list.children.length === 0) {
                const type = String(list.getAttribute('data-tax-list') || '').trim().toUpperCase();
                list.appendChild(buildTaxRow(type, { name: type === 'IVA' ? 'Nuevo IVA' : 'Nuevo IRPF', rate: 0, is_default: true }));
            }
            syncTaxCatalog();
        }
    });

    document.addEventListener('input', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        if (target.closest('[data-doc-type-card]')) {
            syncDocumentTypeDefaults();
        }
        if (target.closest('[data-tax-row]')) {
            syncTaxCatalog();
        }
    });

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        if (target.closest('[data-doc-type-card]')) {
            syncDocumentTypeDefaults();
        }
        if (target.closest('[data-tax-row]')) {
            syncTaxCatalog();
        }
    });

    form?.addEventListener('submit', () => {
        syncDocumentTypeDefaults();
        syncTaxCatalog();
    });

    syncDocumentTypeDefaults();
    syncTaxCatalog();

    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
})();
</script>

<script data-fragment-script="configuracion-facturacion-tabs">
(() => {
    const root = document.querySelector('[data-fiscal-tabs-root="1"]');
    if (!(root instanceof HTMLElement) || root.dataset.fiscalTabsBound === '1') return;
    root.dataset.fiscalTabsBound = '1';

    const triggers = Array.from(root.querySelectorAll('[data-fiscal-tab-trigger]'));
    const panels = Array.from(root.querySelectorAll('[data-fiscal-tab-panel]'));
    const storageKey = 'crm-config-facturacion-tab';
    const known = (name) => panels.some((panel) => panel.getAttribute('data-fiscal-tab-panel') === name);
    const select = (name) => {
        const current = known(name) ? name : 'resumen';
        triggers.forEach((trigger) => {
            const isActive = trigger.getAttribute('data-fiscal-tab-trigger') === current;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            trigger.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        panels.forEach((panel) => {
            const isActive = panel.getAttribute('data-fiscal-tab-panel') === current;
            panel.hidden = !isActive;
            // Algunos temas redefinen el atributo hidden: fijamos también el display.
            panel.style.display = isActive ? '' : 'none';
        });
        try { window.sessionStorage.setItem(storageKey, current); } catch (_) {}
    };
    root.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-fiscal-tab-trigger]') : null;
        if (trigger instanceof HTMLElement) select(trigger.getAttribute('data-fiscal-tab-trigger') || 'resumen');
    });
    let initial = 'resumen';
    try { initial = window.sessionStorage.getItem(storageKey) || initial; } catch (_) {}
    select(initial);
})();
</script>
