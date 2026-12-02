<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/partials/config_ui.php';

$payments_flash = null;
$payments = app_payments();
$config = $payments->getConfig();
$canManagePaymentsConfig = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'configuracion_pagos.gestionar', $current_group_id);

if (!function_exists('payments_collect_form_config')) {
    /**
     * @param array<string,mixed> $source
     * @param array<string,mixed> $current
     * @return array<string,mixed>
     */
    function payments_collect_form_config(array $source, array $current): array
    {
        $enabled = ((string) ($source['enabled'] ?? '0')) === '1';
        $defaultProvider = strtolower(trim((string) ($source['default_provider'] ?? 'stripe')));
        if ($defaultProvider === '') {
            $defaultProvider = 'stripe';
        }

        $currentStripe = is_array($current['providers']['stripe'] ?? null) ? $current['providers']['stripe'] : [];
        $currentRedsys = is_array($current['providers']['redsys'] ?? null) ? $current['providers']['redsys'] : [];
        $currentPaypal = is_array($current['providers']['paypal'] ?? null) ? $current['providers']['paypal'] : [];

        $stripeSecret = trim((string) ($source['stripe_secret_key'] ?? ''));
        $stripeWebhookSecret = trim((string) ($source['stripe_webhook_secret'] ?? ''));
        $redsysSecret = trim((string) ($source['redsys_secret_key'] ?? ''));
        $paypalClientSecret = trim((string) ($source['paypal_client_secret'] ?? ''));

        if ($stripeSecret === '' && trim((string) ($currentStripe['secret_key'] ?? '')) !== '') {
            $stripeSecret = (string) $currentStripe['secret_key'];
        }
        if ($stripeWebhookSecret === '' && trim((string) ($currentStripe['webhook_secret'] ?? '')) !== '') {
            $stripeWebhookSecret = (string) $currentStripe['webhook_secret'];
        }
        if ($redsysSecret === '' && trim((string) ($currentRedsys['secret_key'] ?? '')) !== '') {
            $redsysSecret = (string) $currentRedsys['secret_key'];
        }
        if ($paypalClientSecret === '' && trim((string) ($currentPaypal['client_secret'] ?? '')) !== '') {
            $paypalClientSecret = (string) $currentPaypal['client_secret'];
        }

        $redsysAllowCard = ((string) ($source['redsys_allow_card'] ?? '1')) === '1';
        $redsysAllowBizum = ((string) ($source['redsys_allow_bizum'] ?? '0')) === '1';
        if (!$redsysAllowCard && !$redsysAllowBizum) {
            $redsysAllowCard = true;
        }
        $redsysDefaultMethod = strtolower(trim((string) ($source['redsys_default_method'] ?? 'card')));
        if (!in_array($redsysDefaultMethod, ['card', 'bizum'], true)) {
            $redsysDefaultMethod = 'card';
        }
        if ($redsysDefaultMethod === 'bizum' && !$redsysAllowBizum) {
            $redsysDefaultMethod = $redsysAllowCard ? 'card' : 'bizum';
        }
        if ($redsysDefaultMethod === 'card' && !$redsysAllowCard) {
            $redsysDefaultMethod = $redsysAllowBizum ? 'bizum' : 'card';
        }

        return [
            'enabled' => $enabled,
            'default_provider' => $defaultProvider,
            'providers' => [
                'stripe' => [
                    'enabled' => ((string) ($source['stripe_enabled'] ?? '0')) === '1',
                    'publishable_key' => trim((string) ($source['stripe_publishable_key'] ?? '')),
                    'secret_key' => $stripeSecret,
                    'webhook_secret' => $stripeWebhookSecret,
                ],
                'redsys' => [
                    'enabled' => ((string) ($source['redsys_enabled'] ?? '0')) === '1',
                    'test_mode' => ((string) ($source['redsys_test_mode'] ?? '1')) === '1' ? '1' : '0',
                    'merchant_code' => trim((string) ($source['redsys_merchant_code'] ?? '')),
                    'terminal' => trim((string) ($source['redsys_terminal'] ?? '1')) !== '' ? trim((string) ($source['redsys_terminal'] ?? '1')) : '1',
                    'currency_num' => trim((string) ($source['redsys_currency_num'] ?? '978')) !== '' ? trim((string) ($source['redsys_currency_num'] ?? '978')) : '978',
                    'secret_key' => $redsysSecret,
                    'merchant_name' => trim((string) ($source['redsys_merchant_name'] ?? '')),
                    'allow_card' => $redsysAllowCard ? '1' : '0',
                    'allow_bizum' => $redsysAllowBizum ? '1' : '0',
                    'default_method' => $redsysDefaultMethod,
                ],
                'paypal' => [
                    'enabled' => ((string) ($source['paypal_enabled'] ?? '0')) === '1',
                    'test_mode' => ((string) ($source['paypal_test_mode'] ?? '1')) === '1' ? '1' : '0',
                    'client_id' => trim((string) ($source['paypal_client_id'] ?? '')),
                    'client_secret' => $paypalClientSecret,
                    'webhook_id' => trim((string) ($source['paypal_webhook_id'] ?? '')),
                ],
            ],
        ];
    }
}

if (!function_exists('payments_test_provider_config')) {
    /**
     * @param array<string,mixed> $config
     * @return array{ok:bool,msg:string}
     */
    function payments_test_provider_config(string $providerCode, array $config): array
    {
        $providers = is_array($config['providers'] ?? null) ? $config['providers'] : [];
        $provider = is_array($providers[$providerCode] ?? null) ? $providers[$providerCode] : [];

        if ($providerCode === 'stripe') {
            $missing = [];
            if (!((bool) ($provider['enabled'] ?? false))) {
                $missing[] = 'activar Stripe';
            }
            if (trim((string) ($provider['publishable_key'] ?? '')) === '') {
                $missing[] = 'publishable key';
            }
            if (trim((string) ($provider['secret_key'] ?? '')) === '') {
                $missing[] = 'secret key';
            }
            if (!empty($missing)) {
                return ['ok' => false, 'msg' => 'Stripe incompleto: ' . implode(', ', $missing) . '.'];
            }
            return ['ok' => true, 'msg' => 'Stripe listo a nivel de configuración local. Faltaría test transaccional real.'];
        }

        if ($providerCode === 'redsys') {
            $missing = [];
            if (!((bool) ($provider['enabled'] ?? false))) {
                $missing[] = 'activar Redsys';
            }
            if (trim((string) ($provider['merchant_code'] ?? '')) === '') {
                $missing[] = 'merchant code';
            }
            if (trim((string) ($provider['terminal'] ?? '')) === '') {
                $missing[] = 'terminal';
            }
            if (trim((string) ($provider['currency_num'] ?? '')) === '') {
                $missing[] = 'moneda numérica';
            }
            if (trim((string) ($provider['secret_key'] ?? '')) === '') {
                $missing[] = 'secret key';
            }
            $allowCard = ((string) ($provider['allow_card'] ?? '1')) === '1';
            $allowBizum = ((string) ($provider['allow_bizum'] ?? '0')) === '1';
            if (!$allowCard && !$allowBizum) {
                $missing[] = 'al menos un método activo';
            }
            if (!empty($missing)) {
                return ['ok' => false, 'msg' => 'Redsys incompleto: ' . implode(', ', $missing) . '.'];
            }
            $mode = ((string) ($provider['test_mode'] ?? '1')) === '1' ? 'test' : 'live';
            return ['ok' => true, 'msg' => 'Redsys/' . strtoupper((string) ($provider['default_method'] ?? 'card')) . ' coherente en modo ' . $mode . '. Faltaría test real contra la pasarela.'];
        }

        if ($providerCode === 'paypal') {
            $missing = [];
            if (!((bool) ($provider['enabled'] ?? false))) {
                $missing[] = 'activar PayPal';
            }
            if (trim((string) ($provider['client_id'] ?? '')) === '') {
                $missing[] = 'client id';
            }
            if (trim((string) ($provider['client_secret'] ?? '')) === '') {
                $missing[] = 'client secret';
            }
            if (!empty($missing)) {
                return ['ok' => false, 'msg' => 'PayPal incompleto: ' . implode(', ', $missing) . '.'];
            }
            return ['ok' => true, 'msg' => 'PayPal listo a nivel de credenciales locales. Faltaría test transaccional real.'];
        }

        return ['ok' => false, 'msg' => 'Proveedor no soportado para test rápido.'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim((string) ($_POST['_action'] ?? '')));
    if (in_array($action, ['save_payments_config', 'test_payments_provider'], true)) {
        $nextConfig = payments_collect_form_config($_POST, $config);

        if ($action === 'save_payments_config') {
            $ok = $payments->saveConfig($nextConfig);
            if ($ok) {
                $config = $payments->getConfig();
                $payments_flash = ['ok' => true, 'msg' => 'Configuración de pagos guardada.'];
            } else {
                $config = $nextConfig;
                $payments_flash = ['ok' => false, 'msg' => 'No se pudo guardar la configuración de pagos.'];
            }
        }

        if ($action === 'test_payments_provider') {
            $config = $nextConfig;
            $providerCode = strtolower(trim((string) ($_POST['_provider_test'] ?? '')));
            $payments_flash = payments_test_provider_config($providerCode, $config);
        }
    }
}

$stripe = is_array($config['providers']['stripe'] ?? null) ? $config['providers']['stripe'] : [];
$redsys = is_array($config['providers']['redsys'] ?? null) ? $config['providers']['redsys'] : [];
$paypal = is_array($config['providers']['paypal'] ?? null) ? $config['providers']['paypal'] : [];
$baseWebhook = rtrim((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . app_base_path(), '/');
$webhookUrlStripe = $baseWebhook . '/payments_webhook.php?provider=stripe';
$webhookUrlRedsys = $baseWebhook . '/payments_webhook.php?provider=redsys';
$webhookUrlPaypal = $baseWebhook . '/payments_webhook.php?provider=paypal';

$providersMeta = [
    'stripe' => [
        'label' => 'Stripe',
        'eyebrow' => 'Checkout hosted',
        'status' => ((bool) ($stripe['enabled'] ?? false)) ? 'Activo' : 'Inactivo',
        'status_class' => ((bool) ($stripe['enabled'] ?? false)) ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('neutral', 'soft', 'sm'),
        'summary' => trim((string) ($stripe['publishable_key'] ?? '')) !== '' ? 'Credenciales cargadas' : 'Sin credenciales',
    ],
    'redsys' => [
        'label' => 'Redsys + Bizum',
        'eyebrow' => 'Banco / TPV',
        'status' => ((bool) ($redsys['enabled'] ?? false)) ? 'Activo' : 'Inactivo',
        'status_class' => ((bool) ($redsys['enabled'] ?? false)) ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('neutral', 'soft', 'sm'),
        'summary' => 'Default: ' . strtoupper((string) ($redsys['default_method'] ?? 'card')),
    ],
    'paypal' => [
        'label' => 'PayPal',
        'eyebrow' => 'Wallet / redirect',
        'status' => ((bool) ($paypal['enabled'] ?? false)) ? 'Activo' : 'Inactivo',
        'status_class' => ((bool) ($paypal['enabled'] ?? false)) ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('neutral', 'soft', 'sm'),
        'summary' => trim((string) ($paypal['client_id'] ?? '')) !== '' ? 'Client ID definido' : 'Sin client ID',
    ],
];

$enabledProvidersCount = 0;
foreach (['stripe', 'redsys', 'paypal'] as $providerCodeCount) {
    $providerCountCfg = is_array($config['providers'][$providerCodeCount] ?? null) ? $config['providers'][$providerCodeCount] : [];
    if ((bool) ($providerCountCfg['enabled'] ?? false)) {
        $enabledProvidersCount++;
    }
}
$paymentsInitialView = strtolower(trim((string) ($_POST['_payments_active_view'] ?? '')));
if (!in_array($paymentsInitialView, ['dashboard', 'stripe', 'redsys', 'paypal'], true)) {
    $paymentsInitialView = '';
}
if ($paymentsInitialView === '') {
    $paymentsInitialView = strtolower(trim((string) ($_POST['_provider_test'] ?? '')));
}
if (!in_array($paymentsInitialView, ['dashboard', 'stripe', 'redsys', 'paypal'], true)) {
    $paymentsInitialView = 'dashboard';
}
?>

<div class="p-6 space-y-6">
    <section data-ds-component="module-hero" class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
        <div class="grid grid-cols-1 xl:grid-cols-[1.35fr_.9fr] gap-0">
            <div class="p-6 md:p-8 space-y-4">
                <p class="text-xs uppercase tracking-[0.28em] text-secondary">Consola de cobros</p>
                <div class="space-y-2">
                    <h2 class="text-4xl font-semibold leading-none text-primary">Pagos Core</h2>
                    <?php
                    echo crm_config_ui_tooltip(
                        'Consola de cobros',
                        'Gobierna proveedores, métodos, webhooks y pruebas rápidas desde un único runtime. La meta es separar el ajuste global del detalle de cada pasarela para no mezclar credenciales ni reglas.'
                    );
                    ?>
                    <div class="flex" data-context-guide-slot></div>
                </div>
            </div>
            <div class="border-t xl:border-t-0 xl:border-l border-neutral/70 bg-[linear-gradient(135deg,rgba(249,115,22,0.06),rgba(255,255,255,0.92))] p-6 md:p-8">
                <div class="grid grid-cols-2 gap-3">
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Motor</p>
                        <p class="mt-3 text-2xl font-semibold text-primary"><?php echo ((bool) ($config['enabled'] ?? false)) ? 'Activo' : 'Pausado'; ?></p>
                        <p class="mt-2 text-xs text-secondary">Estado global del runtime.</p>
                    </article>
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Default</p>
                        <p class="mt-3 text-2xl font-semibold uppercase text-primary"><?php echo s((string) ($config['default_provider'] ?? 'stripe')); ?></p>
                        <p class="mt-2 text-xs text-secondary">Proveedor por defecto del core.</p>
                    </article>
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Providers</p>
                        <p class="mt-3 text-2xl font-semibold text-primary"><?php echo (int) $enabledProvidersCount; ?>/3</p>
                        <p class="mt-2 text-xs text-secondary">Proveedores activos ahora mismo.</p>
                    </article>
                    <article class="rounded-2xl border border-neutral bg-surface/90 p-4">
                        <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Webhooks</p>
                        <p class="mt-3 text-2xl font-semibold text-primary">3</p>
                        <p class="mt-2 text-xs text-secondary">Endpoints listos para Stripe, Redsys y PayPal.</p>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <?php if ($payments_flash): ?>
    <div class="rounded-2xl border px-4 py-3 text-sm <?php echo $payments_flash['ok'] ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200'; ?>">
        <?php echo s((string) $payments_flash['msg']); ?>
    </div>
    <?php endif; ?>

    <form id="payments-config-form" hx-post="router.php?view=configuracion_pagos" hx-target="#config-seccion" class="space-y-6" data-payments-initial-view="<?php echo s($paymentsInitialView); ?>">
        <input type="hidden" name="_action" value="save_payments_config">
        <input type="hidden" name="_provider_test" value="">
        <input type="hidden" name="_payments_active_view" value="<?php echo s($paymentsInitialView); ?>">

        <section class="rounded-[28px] border border-neutral bg-surface/90 shadow-xs overflow-hidden">
            <div class="border-b border-neutral/70 p-6 space-y-5">
                <div class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
                    <div class="space-y-2">
                        <p class="text-xs uppercase tracking-[0.22em] text-secondary">Navegación de pagos</p>
                        <h3 class="text-2xl font-semibold text-primary">Un tab por sistema, un panel visible</h3>
                        <?php
                        echo crm_config_ui_tooltip(
                            'Navegación por proveedor',
                            'El panel principal gobierna el runtime global. Cada proveedor se edita en su propio workspace para mantener aisladas credenciales, modo de operación y endpoints de callback.'
                        );
                        ?>
                    </div>
                    <?php echo crm_config_ui_tooltip('Modo de edición', 'Trabaja un sistema cada vez. Así reduces errores al probar, activar o rotar credenciales entre Stripe, Redsys y PayPal.'); ?>
                </div>

                <?php
                /*
                 * PISTA HUNDIDA Y SELECCIONADA ELEVADA: forma `segment`.
                 *
                 * Esta barra usaba `tab`, cuya marca es un filete inferior que
                 * se alinea con la LINEA BASE del contenedor. Aqui el
                 * contenedor era un `flex` pelado -ni `border-b` ni pista-, asi
                 * que el filete caia dentro de una pildora `rounded-full` y no
                 * tocaba nada: el sitio no habia elegido patron.
                 *
                 * El criterio esta escrito en `assets/css/src/app.css`, junto a
                 * `.ui-selectable--tab`. Se elige `segment` -y no linea base-
                 * porque estos botones son pildoras dentro de una tarjeta de
                 * configuracion, no una navegacion apoyada en un borde. La
                 * pista la pinta el CONTENEDOR y la geometria se queda en el
                 * marcado, copiando el patron de `views/notas.php`; los botones
                 * dejan de escribir `border` porque un segmento no lo lleva.
                 */
                ?>
                <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-full p-1">
                    <button type="button" role="tab" aria-selected="false" class="payments-view-tab <?php echo ui_selectable_classes('segment'); ?> rounded-full px-5 py-2.5 text-sm transition-all" data-payments-view-tab="dashboard">
                        Principal
                    </button>
                    <button type="button" role="tab" aria-selected="false" class="payments-view-tab <?php echo ui_selectable_classes('segment'); ?> rounded-full px-5 py-2.5 text-sm transition-all" data-payments-view-tab="stripe">
                        Stripe
                    </button>
                    <button type="button" role="tab" aria-selected="false" class="payments-view-tab <?php echo ui_selectable_classes('segment'); ?> rounded-full px-5 py-2.5 text-sm transition-all" data-payments-view-tab="redsys">
                        Redsys / Bizum
                    </button>
                    <button type="button" role="tab" aria-selected="false" class="payments-view-tab <?php echo ui_selectable_classes('segment'); ?> rounded-full px-5 py-2.5 text-sm transition-all" data-payments-view-tab="paypal">
                        PayPal
                    </button>
                </div>
            </div>

            <div class="p-6">
                <section class="payments-view-panel space-y-6" data-payments-view-panel="dashboard">
                    <div class="rounded-[24px] border border-neutral bg-surface p-6 space-y-6">
                        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                            <div class="space-y-2">
                                <p class="text-xs uppercase tracking-[0.22em] text-secondary">Principal</p>
                                <h4 class="text-2xl font-semibold text-primary">Estado general y proveedor por defecto</h4>
                                <?php echo crm_config_ui_tooltip('Runtime global', 'Aquí decides si el motor de pagos está activo y qué proveedor usará el CRM cuando un módulo no fuerce uno concreto.'); ?>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <?php if ($canManagePaymentsConfig): ?>
                                    <button type="button" data-payments-submit="test-global" class="rounded-full border border-neutral px-4 py-2 text-sm font-medium transition-colors hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]">
                                        Probar consistencia
                                    </button>
                                    <button type="submit" data-payments-submit="save" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">
                                        Aplicar ajustes globales
                                    </button>
                                <?php else: ?>
                                    <p class="text-sm text-secondary">Solo lectura. Necesitas `configuracion_pagos.gestionar` para guardar o probar.</p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                            <article class="rounded-2xl border border-neutral bg-slate-50/80 p-4">
                                <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Motor</p>
                                <p class="mt-3 text-2xl font-semibold text-primary"><?php echo ((bool) ($config['enabled'] ?? false)) ? 'Activo' : 'Pausado'; ?></p>
                                <p class="mt-2 text-xs text-secondary">Runtime global de cobros.</p>
                            </article>
                            <article class="rounded-2xl border border-neutral bg-slate-50/80 p-4">
                                <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Default</p>
                                <p class="mt-3 text-2xl font-semibold uppercase text-primary"><?php echo s((string) ($config['default_provider'] ?? 'stripe')); ?></p>
                                <p class="mt-2 text-xs text-secondary">Fallback automático del core.</p>
                            </article>
                            <article class="rounded-2xl border border-neutral bg-slate-50/80 p-4">
                                <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Activos</p>
                                <p class="mt-3 text-2xl font-semibold text-primary"><?php echo (int) $enabledProvidersCount; ?>/3</p>
                                <p class="mt-2 text-xs text-secondary">Proveedores habilitados.</p>
                            </article>
                            <article class="rounded-2xl border border-neutral bg-slate-50/80 p-4">
                                <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Bridge</p>
                                <p class="mt-3 text-2xl font-semibold text-primary">OK</p>
                                <p class="mt-2 text-xs text-secondary">Redsys usa checkout público intermedio.</p>
                            </article>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="space-y-2 text-sm">
                                <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Motor de pagos</span>
                                <select name="enabled" data-core-select data-core-select-search="false" data-core-select-placeholder="Motor de pagos" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="1" <?php echo ((bool) ($config['enabled'] ?? false)) ? 'selected' : ''; ?>>Activo</option>
                                    <option value="0" <?php echo !((bool) ($config['enabled'] ?? false)) ? 'selected' : ''; ?>>Inactivo</option>
                                </select>
                            </label>

                            <label class="space-y-2 text-sm">
                                <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Proveedor por defecto</span>
                                <select name="default_provider" data-core-select data-core-select-search="false" data-core-select-placeholder="Proveedor por defecto" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="stripe" <?php echo strtolower((string) ($config['default_provider'] ?? 'stripe')) === 'stripe' ? 'selected' : ''; ?>>Stripe</option>
                                    <option value="redsys" <?php echo strtolower((string) ($config['default_provider'] ?? 'stripe')) === 'redsys' ? 'selected' : ''; ?>>Redsys</option>
                                    <option value="paypal" <?php echo strtolower((string) ($config['default_provider'] ?? 'stripe')) === 'paypal' ? 'selected' : ''; ?>>PayPal</option>
                                </select>
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <?php foreach ($providersMeta as $providerCode => $providerMeta): ?>
                        <article class="rounded-[24px] border border-neutral bg-surface p-5 shadow-xs">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] uppercase tracking-[0.22em] text-secondary"><?php echo s($providerMeta['eyebrow']); ?></p>
                                    <h5 class="mt-2 text-xl font-semibold text-primary"><?php echo s($providerMeta['label']); ?></h5>
                                </div>
                                <span class="<?php echo s($providerMeta['status_class']); ?>">
                                    <?php echo s($providerMeta['status']); ?>
                                </span>
                            </div>
                            <p class="mt-3 text-sm text-secondary"><?php echo s($providerMeta['summary']); ?></p>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="payments-view-panel hidden space-y-6" data-payments-view-panel="stripe">
                    <div class="grid grid-cols-1 xl:grid-cols-[1.1fr_.9fr] gap-6">
                        <article class="rounded-[24px] border border-neutral bg-surface p-6 space-y-5">
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div class="space-y-2">
                                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Stripe</p>
                                    <h4 class="text-2xl font-semibold text-primary">Checkout y credenciales públicas</h4>
                                    <?php echo crm_config_ui_tooltip('Stack Stripe', 'Configura publishable key, secret key y webhook secret del mismo entorno para no mezclar test y live dentro del checkout.'); ?>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <?php if ($canManagePaymentsConfig): ?>
                                        <button type="button" data-payments-submit="test-provider" data-provider="stripe" class="rounded-full border border-neutral px-4 py-2 text-sm font-medium transition-colors hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]">Probar Stripe</button>
                                        <button type="submit" data-payments-submit="save" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Aplicar Stripe</button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Estado</span>
                                    <select name="stripe_enabled" data-core-select data-core-select-search="false" data-core-select-placeholder="Stripe" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((bool) ($stripe['enabled'] ?? false)) ? 'selected' : ''; ?>>Activo</option>
                                        <option value="0" <?php echo !((bool) ($stripe['enabled'] ?? false)) ? 'selected' : ''; ?>>Inactivo</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Publishable key</span>
                                    <input type="text" name="stripe_publishable_key" value="<?php echo s((string) ($stripe['publishable_key'] ?? '')); ?>" placeholder="pk_live_... / pk_test_..." class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm md:col-span-2">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Secret key</span>
                                    <input type="password" name="stripe_secret_key" value="" placeholder="Dejar vacío para conservar la existente" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm md:col-span-2">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Webhook secret</span>
                                    <input type="password" name="stripe_webhook_secret" value="" placeholder="Dejar vacío para conservar el existente" class="<?php echo ui_field_classes('text'); ?>">
                                </label>
                            </div>
                        </article>

                        <aside class="rounded-[24px] border border-neutral bg-slate-50/80 p-6 space-y-4">
                            <p class="text-xs uppercase tracking-[0.22em] text-secondary">Operación</p>
                            <h5 class="text-lg font-semibold text-primary">Checklist Stripe</h5>
                            <div class="space-y-3 text-sm text-secondary">
                                <p>1. Activa el proveedor sólo cuando la publishable y la secret key correspondan al mismo entorno.</p>
                                <p>2. Reutiliza este endpoint para los eventos del checkout.</p>
                            </div>
                            <div class="rounded-2xl border border-neutral bg-surface p-4 text-xs break-all text-secondary">
                                <span class="block text-[11px] uppercase tracking-[0.22em] mb-2">Webhook Stripe</span>
                                <code><?php echo s($webhookUrlStripe); ?></code>
                            </div>
                        </aside>
                    </div>
                </section>

                <section class="payments-view-panel hidden space-y-6" data-payments-view-panel="redsys">
                    <div class="grid grid-cols-1 xl:grid-cols-[1.15fr_.85fr] gap-6">
                        <article class="rounded-[24px] border border-neutral bg-surface p-6 space-y-5">
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div class="space-y-2">
                                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">Redsys / Bizum</p>
                                    <h4 class="text-2xl font-semibold text-primary">TPV, métodos y firma bancaria</h4>
                                    <?php echo crm_config_ui_tooltip('Stack Redsys', 'Agrupa credenciales del TPV, método por defecto y activación separada de tarjeta y Bizum sin dispersar la firma bancaria en varias subzonas.'); ?>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <?php if ($canManagePaymentsConfig): ?>
                                        <button type="button" data-payments-submit="test-provider" data-provider="redsys" class="rounded-full border border-neutral px-4 py-2 text-sm font-medium transition-colors hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]">Probar Redsys</button>
                                        <button type="submit" data-payments-submit="save" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Aplicar Redsys</button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Estado</span>
                                    <select name="redsys_enabled" data-core-select data-core-select-search="false" data-core-select-placeholder="Redsys" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((bool) ($redsys['enabled'] ?? false)) ? 'selected' : ''; ?>>Activo</option>
                                        <option value="0" <?php echo !((bool) ($redsys['enabled'] ?? false)) ? 'selected' : ''; ?>>Inactivo</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Modo</span>
                                    <select name="redsys_test_mode" data-core-select data-core-select-search="false" data-core-select-placeholder="Modo Redsys" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((string) ($redsys['test_mode'] ?? '1')) === '1' ? 'selected' : ''; ?>>Test</option>
                                        <option value="0" <?php echo ((string) ($redsys['test_mode'] ?? '1')) === '0' ? 'selected' : ''; ?>>Live</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Método por defecto</span>
                                    <select name="redsys_default_method" data-core-select data-core-select-search="false" data-core-select-placeholder="Método por defecto" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="card" <?php echo strtolower((string) ($redsys['default_method'] ?? 'card')) === 'card' ? 'selected' : ''; ?>>Tarjeta</option>
                                        <option value="bizum" <?php echo strtolower((string) ($redsys['default_method'] ?? 'card')) === 'bizum' ? 'selected' : ''; ?>>Bizum</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Merchant code</span>
                                    <input type="text" name="redsys_merchant_code" value="<?php echo s((string) ($redsys['merchant_code'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Terminal</span>
                                    <input type="text" name="redsys_terminal" value="<?php echo s((string) ($redsys['terminal'] ?? '1')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Moneda numérica</span>
                                    <input type="text" name="redsys_currency_num" value="<?php echo s((string) ($redsys['currency_num'] ?? '978')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm xl:col-span-2">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Nombre comercio</span>
                                    <input type="text" name="redsys_merchant_name" value="<?php echo s((string) ($redsys['merchant_name'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Tarjeta</span>
                                    <select name="redsys_allow_card" data-core-select data-core-select-search="false" data-core-select-placeholder="Tarjeta" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((string) ($redsys['allow_card'] ?? '1')) === '1' ? 'selected' : ''; ?>>Permitida</option>
                                        <option value="0" <?php echo ((string) ($redsys['allow_card'] ?? '1')) !== '1' ? 'selected' : ''; ?>>Desactivada</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Bizum</span>
                                    <select name="redsys_allow_bizum" data-core-select data-core-select-search="false" data-core-select-placeholder="Bizum" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((string) ($redsys['allow_bizum'] ?? '0')) === '1' ? 'selected' : ''; ?>>Permitido</option>
                                        <option value="0" <?php echo ((string) ($redsys['allow_bizum'] ?? '0')) !== '1' ? 'selected' : ''; ?>>Desactivado</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm md:col-span-2 xl:col-span-3">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Secret key Redsys (base64)</span>
                                    <input type="password" name="redsys_secret_key" value="" placeholder="Dejar vacío para conservar la existente" class="<?php echo ui_field_classes('text'); ?>">
                                </label>
                            </div>
                        </article>

                        <aside class="rounded-[24px] border border-neutral bg-slate-50/80 p-6 space-y-4">
                            <p class="text-xs uppercase tracking-[0.22em] text-secondary">Entrega</p>
                            <h5 class="text-lg font-semibold text-primary">Bridge y callback</h5>
                            <div class="grid grid-cols-1 gap-3">
                                <div class="rounded-2xl border border-neutral bg-surface p-4">
                                    <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Webhook Redsys</p>
                                    <code class="mt-2 block text-xs break-all text-secondary"><?php echo s($webhookUrlRedsys); ?></code>
                                </div>
                                <div class="rounded-2xl border border-neutral bg-surface p-4">
                                    <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Reglas</p>
                                    <p class="mt-2 text-sm text-secondary">Activa al menos un método. Si Bizum está deshabilitado, el core fuerza tarjeta automáticamente.</p>
                                </div>
                                <div class="rounded-2xl border border-neutral bg-surface p-4">
                                    <p class="text-[11px] uppercase tracking-[0.22em] text-secondary">Checkout</p>
                                    <p class="mt-2 text-sm text-secondary">Los cobros salen por `payments_checkout.php` con payload firmado persistido por intento.</p>
                                </div>
                            </div>
                        </aside>
                    </div>
                </section>

                <section class="payments-view-panel hidden space-y-6" data-payments-view-panel="paypal">
                    <div class="grid grid-cols-1 xl:grid-cols-[1.1fr_.9fr] gap-6">
                        <article class="rounded-[24px] border border-neutral bg-surface p-6 space-y-5">
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div class="space-y-2">
                                    <p class="text-xs uppercase tracking-[0.22em] text-secondary">PayPal</p>
                                    <h4 class="text-2xl font-semibold text-primary">Monedero y credenciales de conexión</h4>
                                    <?php echo crm_config_ui_tooltip('Stack PayPal', 'Mantén separado sandbox/live y la pareja client id + client secret; el webhook ID se conserva como referencia opcional del canal.'); ?>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <?php if ($canManagePaymentsConfig): ?>
                                        <button type="button" data-payments-submit="test-provider" data-provider="paypal" class="rounded-full border border-neutral px-4 py-2 text-sm font-medium transition-colors hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]">Probar PayPal</button>
                                        <button type="submit" data-payments-submit="save" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Aplicar PayPal</button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Estado</span>
                                    <select name="paypal_enabled" data-core-select data-core-select-search="false" data-core-select-placeholder="PayPal" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((bool) ($paypal['enabled'] ?? false)) ? 'selected' : ''; ?>>Activo</option>
                                        <option value="0" <?php echo !((bool) ($paypal['enabled'] ?? false)) ? 'selected' : ''; ?>>Inactivo</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Modo</span>
                                    <select name="paypal_test_mode" data-core-select data-core-select-search="false" data-core-select-placeholder="Modo PayPal" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="1" <?php echo ((string) ($paypal['test_mode'] ?? '1')) === '1' ? 'selected' : ''; ?>>Sandbox</option>
                                        <option value="0" <?php echo ((string) ($paypal['test_mode'] ?? '1')) === '0' ? 'selected' : ''; ?>>Live</option>
                                    </select>
                                </label>

                                <label class="space-y-2 text-sm md:col-span-2">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Client ID</span>
                                    <input type="text" name="paypal_client_id" value="<?php echo s((string) ($paypal['client_id'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm md:col-span-2">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Client Secret</span>
                                    <input type="password" name="paypal_client_secret" value="" placeholder="Dejar vacío para conservar el existente" class="<?php echo ui_field_classes('text'); ?>">
                                </label>

                                <label class="space-y-2 text-sm md:col-span-2">
                                    <span class="block text-[11px] uppercase tracking-[0.22em] text-secondary">Webhook ID</span>
                                    <input type="text" name="paypal_webhook_id" value="<?php echo s((string) ($paypal['webhook_id'] ?? '')); ?>" placeholder="Opcional" class="<?php echo ui_field_classes('text'); ?>">
                                </label>
                            </div>
                        </article>

                        <aside class="rounded-[24px] border border-neutral bg-slate-50/80 p-6 space-y-4">
                            <p class="text-xs uppercase tracking-[0.22em] text-secondary">Operación</p>
                            <h5 class="text-lg font-semibold text-primary">Checklist PayPal</h5>
                            <div class="space-y-3 text-sm text-secondary">
                                <p>1. Mantén separado sandbox y live para no mezclar credenciales.</p>
                                <p>2. Si activas webhooks específicos, guarda aquí también el `webhook_id` de referencia.</p>
                            </div>
                            <div class="rounded-2xl border border-neutral bg-surface p-4 text-xs break-all text-secondary">
                                <span class="block text-[11px] uppercase tracking-[0.22em] mb-2">Webhook PayPal</span>
                                <code><?php echo s($webhookUrlPaypal); ?></code>
                            </div>
                        </aside>
                    </div>
                </section>
            </div>
        </section>
    </form>
</div>
<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }

    const root = document.getElementById('payments-config-form');
    if (!root) {
        return;
    }

    const tabs = Array.from(document.querySelectorAll('[data-payments-view-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-payments-view-panel]'));
    const actionInput = root.querySelector('input[name="_action"]');
    const providerTestInput = root.querySelector('input[name="_provider_test"]');
    const activeViewInput = root.querySelector('input[name="_payments_active_view"]');

    const activateView = (view) => {
        const nextView = ['dashboard', 'stripe', 'redsys', 'paypal'].includes(view) ? view : 'dashboard';
        if (activeViewInput) {
            activeViewInput.value = nextView;
        }
        tabs.forEach((tab) => {
            const active = tab.getAttribute('data-payments-view-tab') === nextView;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panels.forEach((panel) => {
            panel.classList.toggle('hidden', panel.getAttribute('data-payments-view-panel') !== nextView);
        });
    };

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => activateView(tab.getAttribute('data-payments-view-tab') || 'dashboard'));
    });
    activateView(root.getAttribute('data-payments-initial-view') || 'dashboard');

    document.querySelectorAll('[data-payments-submit]').forEach((button) => {
        button.addEventListener('click', () => {
            const mode = button.getAttribute('data-payments-submit') || 'save';
            const provider = button.getAttribute('data-provider') || '';
            if (mode === 'test-provider') {
                if (actionInput) {
                    actionInput.value = 'test_payments_provider';
                }
                if (providerTestInput) {
                    providerTestInput.value = provider;
                }
                root.requestSubmit();
                return;
            }
            if (mode === 'save') {
                if (actionInput) {
                    actionInput.value = 'save_payments_config';
                }
                if (providerTestInput) {
                    providerTestInput.value = '';
                }
            }
            if (mode === 'test-global') {
                if (actionInput) {
                    actionInput.value = 'test_payments_provider';
                }
                if (providerTestInput) {
                    const activeView = root.querySelector('[data-payments-view-panel]:not(.hidden)')?.getAttribute('data-payments-view-panel') || 'dashboard';
                    providerTestInput.value = activeView === 'dashboard' ? 'stripe' : activeView;
                }
                root.requestSubmit();
                return;
            }
        });
    });

    root.addEventListener('submit', () => {
        if (actionInput && actionInput.value !== 'test_payments_provider') {
            actionInput.value = 'save_payments_config';
        }
        if (actionInput && actionInput.value === 'save_payments_config' && providerTestInput) {
            providerTestInput.value = '';
        }
    });
})();
</script>
