# Bitácora — real_estate

## Estado actual

La iteración 0.9.0 está implementada en el branch `feature/real-estate-property-data`.

La normalización de contratos del 24-09-2026 dejó `views/form.php` sin hallazgos
de controles, botones, insignias, selección ni paleta en el auditor UIX. Se
añadieron pruebas de contrato del formulario y ejecución del geocoder. El resto
del módulo conserva deuda UIX y debe priorizarse por auditoría antes de declarar
el módulo completo.

## Roadmap activo

El roadmap completo está en [real-estate-roadmap.md](../../real-estate-roadmap.md). La fase 1 de trazabilidad y seguimiento operativo está implementada:

- línea temporal unificada de eventos propios, notas y tareas;
- notas del core vinculadas mediante `source_type=property`, `source_module=real_estate` y `source_ref`;
- tareas del core vinculadas mediante `source_type=real_estate` y `source_id`;
- registro de cambios de ficha, estado, precio y multimedia;
- formularios rápidos de nota y siguiente acción desde la ficha.

## Verificación realizada

1. Lint PHP de las acciones, vista, librería y `TaskService` modificados.
2. Manifiesto JSON válido.
3. Prueba SQLite de instalación, actividad, nota y tarea vinculadas al inmueble.
4. Contrato existente de creación de tareas (`task_create_contract_test.php`) conservado.

## Siguiente iteración

La fase 2 está implementada: captación, mandato, valoración, comisión y checklist documental del propietario.

La fase 3 está implementada: agenda de visitas vinculada a calendario, cliente/prospecto, agente, recordatorios y feedback.

La fase 4 está implementada: cartera de demanda vinculada a clientes/prospectos, puntuación explicable, oportunidades persistidas, revisión desde la ficha y métricas desde cartera.

La fase 5 está implementada: ofertas con propuesta comercial del core, reservas con control de exclusividad, depósitos, vencimientos y cierre automático como vendido o alquilado.

La fase 6 está implementada: checklist documental por categorías, fechas de emisión y caducidad, validación responsable, cumplimiento calculado, bloqueos de cierre y métricas de cartera.
