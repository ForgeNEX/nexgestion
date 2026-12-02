# Cierre de limpieza del IA Core legacy

## Objetivo

Retirar la superficie operativa y el runtime del IA Core legacy sin borrar snapshots históricos hasta contar con una política de retención aprobada.

## Tareas

- [ ] Retirar campos `ai_*` de configuración general, wizard inicial y defaults del shell.
- [x] Retirar `app_ai()` y las clases/providers de `src/AI/`.
- [x] Mantener las rutas históricas como tombstones `410` durante la ventana de compatibilidad.
- [x] Añadir una migración segura que retire settings y claves legacy, sin eliminar snapshots.
- [x] Añadir un test que bloquee nuevas llamadas y superficies IA legacy.
- [x] Actualizar documentación operativa y plantillas de entorno.
- [ ] Ejecutar lint, pruebas, auditorías y smoke de rutas.

## Cierre

- No existen controles, rutas operativas ni configuración visible del IA Core legacy.
- `reply_ticket` y `reply_mail_thread` siguen siendo las superficies agenticas vigentes.
- Los snapshots históricos permanecen intactos y auditables.
- El runtime no puede reactivarse accidentalmente mediante `app_ai()` o variables de entorno.
