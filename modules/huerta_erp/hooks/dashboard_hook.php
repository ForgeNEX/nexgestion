<?php
/**
 * Grupo Huerta · KPIs de obras de reforma — hook dashboard_widgets.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable, que el
 * core invoca como (array $stats, array $activeWidgetIds, array $widgetCatalog) y cuyo
 * HTML se emite con echo (referencia: modules/modulo-prueba/hooks/dashboard_hook.php).
 * El mismo widget se sirve por el mount dashboard.widgets (widget_id 'hue_kpis'); si ya está
 * activo en el dashboard, el hook no lo repite.
 */
return static function (array $stats = [], array $activeWidgetIds = [], array $widgetCatalog = []): void {
    if (in_array('hue_kpis', $activeWidgetIds, true)) {
        return;
    }
    include __DIR__ . '/../mounts/dashboard_widget.php';
};
