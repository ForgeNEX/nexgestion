# Bitácora — Broker Hipotecario

## 2026-09-24
- Lote: normalización contractual de acciones y `views/expediente_detalle.php`.
- Evidencia previa: las acciones invocaban `broker_action_bootstrap()` pero `_guard.php` declaraba solamente `broker_hipotecario_action_bootstrap()`; además, `update_expediente_status` estaba declarado bajo `broker_expedientes` aunque su formulario enviaba `view=broker_expediente_detalle`.
- Resolución: unificar el nombre de la guarda con sus consumidores y alinear manifest/handler/formulario bajo el permiso de edición del detalle. Los controles de escritura se ocultan si ese permiso falta.
- Siguiente paso: ejecutar pruebas/lints y reauditar el ranking UIX global para seleccionar el siguiente módulo limpio de mayor impacto.
