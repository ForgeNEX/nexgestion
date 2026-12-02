# Changelog — Broker Hipotecario

## 2026-09-24
- Reparada la API de guarda compartida: `broker_action_bootstrap()` coincide con la función invocada por las acciones del módulo.
- Alineados el despacho, el permiso y el método POST de `update_expediente_status` con la vista de detalle.
- La vista de detalle oculta los controles de mutación a usuarios sin `broker_expediente_detalle.editar` y adopta CoreSelect y helpers UIX en los formularios.
- Añadida `tests/broker_hipotecario_contract_test.php` para evitar regresiones entre guard, manifest y vista.
