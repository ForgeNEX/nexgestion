<?php

declare(strict_types=1);

/**
 * Contrato: adopción de CoreKpiCard en los dos hallazgos "sin confirmar" del
 * lote UIX-71x que sí encajaron sin forzar el partial.
 *
 * - `views/partials/campaigns_email_dashboard.php`: las 4 tarjetas de estado
 *   de entrega (Pendientes/Enviadas/Con fallo/Canceladas) eran un `<div>`
 *   escrito a mano con label + valor, sin color en la cifra ni texto
 *   explicativo: encajaban sin forzar nada.
 * - `views/topbar_icons.php`: las 3 tarjetas del resumen de facturación del
 *   tenant (Mensual total/Contrato/Pagado único) tenían la misma forma
 *   limpia.
 *
 * Antes del lote, ambos bloques repetían `rounded-2xl border ... p-4` +
 * `label-mono` + una cifra grande a mano. Este test falla si esa repetición
 * vuelve.
 */

$root = dirname(__DIR__);
$read = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$campaigns = $read('views/partials/campaigns_email_dashboard.php');
$topbar = $read('views/topbar_icons.php');
$partial = $read('views/partials/core_kpi_card.php');

$assert(
    str_contains($campaigns, "'id' => 'campaign_delivery_pending'")
        && str_contains($campaigns, "'id' => 'campaign_delivery_sent'")
        && str_contains($campaigns, "'id' => 'campaign_delivery_failed'")
        && str_contains($campaigns, "'id' => 'campaign_delivery_cancelled'")
        && str_contains($campaigns, "'label' => 'Pendientes'")
        && str_contains($campaigns, "'value' => (string) (int) \$deliveryStatusMap['pending']")
        && str_contains($campaigns, "\$coreKpiCard['surface'] = true;")
        && str_contains($campaigns, "include __DIR__ . '/core_kpi_card.php';"),
    'Las 4 tarjetas de estado de entrega de Campañas Email adoptan CoreKpiCard con el dato real del dominio.'
);
$assert(
    !str_contains($campaigns, 'font-display text-3xl font-bold tracking-tight text-primary')
        && !str_contains($campaigns, 'rounded-2xl border border-secondary/10 bg-neutral/30 px-4 py-4'),
    'Campañas Email ya no repite la tarjeta KPI a mano (radio, borde y cifra grande escritos en la vista).'
);

$assert(
    str_contains($topbar, "'id' => 'topbar_billing_monthly_total'")
        && str_contains($topbar, "'id' => 'topbar_billing_contract_monthly'")
        && str_contains($topbar, "'id' => 'topbar_billing_one_time_total'")
        && str_contains($topbar, "'label' => 'Mensual total'")
        && str_contains($topbar, "\$topbar_tenant_billing_summary['monthly_total_label'] ?? '0,00 €'")
        && str_contains($topbar, "\$coreKpiCard['surface'] = true;")
        && str_contains($topbar, "include __DIR__ . '/partials/core_kpi_card.php';"),
    'Las 3 tarjetas de facturación del tenant en el topbar adoptan CoreKpiCard con las etiquetas ya formateadas por el dominio.'
);
$assert(
    !str_contains($topbar, 'text-2xl font-black text-primary'),
    'El topbar ya no repite la cifra grande de facturación a mano fuera de CoreKpiCard.'
);

$assert(
    str_contains($partial, "'data-core-kpi-card' => '1'") && str_contains($partial, 'CONTRATO_CORE_KPI_CARD.md'),
    'Ambos consumidores comparten la misma primitive con contrato documentado (no una copia local).'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
