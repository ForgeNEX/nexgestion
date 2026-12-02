<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/configuracion_agentes.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'WHERE user_id = :user_id') && str_contains($view, 'AND is_active = 1') && str_contains($view, '(expires_at IS NULL OR expires_at >= CURRENT_TIMESTAMP)'), 'El catálogo de API Keys enlazables limita ownership y excluye revocadas/caducadas.');
$expectedUserBinding = "':user_id' => " . '$current_user_id';
$assert(str_contains($view, 'La API key seleccionada ya no está activa o ha caducado.') && str_contains($view, 'apiKeyStatusStmt') && str_contains($view, $expectedUserBinding), 'El POST vuelve a validar ownership y estado antes de guardar el enlace.');
$assert(str_contains($view, 'AND ak.user_id = :user_id'), 'Los enlaces existentes no muestran referencias a API Keys de otro usuario.');
$assert(str_contains($view, 'data-core-select') && str_contains($view, 'data-core-select-placeholder="Selecciona una API key activa"'), 'Los selectores de enlace y preview usan CoreSelect con contexto de estado.');
$assert(str_contains($view, 'id="agent-profile-modal"') && str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'aria-labelledby="agent-profile-modal-title"'), 'El alta de perfil declara un Modal CorePines accesible.');
$assert(str_contains($view, "window.CorePines.openModal('agent-profile-modal'") && str_contains($view, "window.CorePines.closeModal('agent-profile-modal')"), 'El alta de perfil delega apertura y cierre en CorePines.');
$assert(str_contains($view, 'value="create_agent_profile"') && str_contains($view, 'hx-target="#config-seccion"'), 'El alta de perfil conserva su acción y target HTMX.');
$assert(!str_contains($view, 'data-agent-profile-close') && !str_contains($view, 'setModalState') && !str_contains($view, 'crm-overlay-active'), 'El modal de perfil no conserva el ciclo de vida vanilla anterior.');
$assert(str_contains($view, 'data-core-pines-tabs="1"') && str_contains($view, 'data-core-pines-tabs-variant="buttons"'), 'La navegación de Agentes IA declara Tabs CorePines con la variante estándar de botones.');
$assert(substr_count($view, 'data-core-pines-tab-trigger="1" data-agent-tab-trigger=') === 5 && substr_count($view, 'data-core-pines-tabs-panel="1" data-agent-tab-panel=') === 5, 'Las cinco pestañas y sus cinco paneles usan el contrato CorePines.');
$assert(str_contains($view, 'aria-controls="agent-tab-panel-resumen"') && str_contains($view, 'aria-labelledby="agent-tab-trigger-resumen"') && str_contains($view, 'tabindex="-1"'), 'Tabs conserva la relación accesible trigger/panel y navegación por teclado.');
$assert(str_contains($view, 'window.CorePines.mountTabs(document)') && str_contains($view, 'window.CorePines.activateTab(coreTrigger)'), 'El estado persistente delega activación y montaje en CorePines.');
$assert(!str_contains($view, 'activeClasses') && !str_contains($view, 'idleClasses'), 'El script local no replica la lógica visual ni el ocultado de paneles de Tabs.');
$assert(!str_contains($view, 'Live knowledge API') && !str_contains($view, 'Ir al preview') && str_contains($view, 'data-ds-component="hero-actions" class="flex flex-wrap items-center gap-2"></div>'), 'El CoreHero no duplica acciones: la guía contextual queda como única acción inyectada.');
$assert(str_contains($view, 'core-pines-tabs__nav') && substr_count($view, 'core-pines-tabs__panel') === 5, 'La navegación queda agrupada en una barra de botones y conserva sus cinco paneles.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
