# Integración de referencias de natación

## Goal
Evolucionar el módulo PHP/HTMX con coordinación de asistencia, programas no clínicos, incidencias operativas y propuestas de pre-horario explicables y congelables.

## Tasks
- [x] Añadir migraciones MySQL/SQLite para programas, modalidad, incidencias y congelación de propuestas → Verify: aplicar todas las migraciones sobre SQLite vacío.
- [x] Validar programas y matrículas con tutela verificada y rechazo explícito de categorías clínicas → Verify: pruebas de dominio con casos válidos e inválidos.
- [x] Crear consola de coordinación con métricas reales, ranking minimizado, tendencia y tareas internas → Verify: consultas sobre sesiones/asistencia y action protegida.
- [x] Implementar cola de incidencias operativas, trazabilidad y avisos solo a personal → Verify: altas/cambios de estado y Tabulator sin vínculos a alumnos.
- [x] Rehacer el cribado con disponibilidad, especialidad, capacidad, motivos explicables y propuestas congeladas → Verify: rerun preserva asignaciones congeladas.
- [x] Reorientar dashboard y manifiesto, manteniendo QR supervisado sin identidad pública → Verify: render seguro y contrato de permisos.
- [x] Añadir pruebas contractuales y ejecutar lint, migraciones, tests y actualización de Graphify → Verify: todos los comandos finalizan sin errores.

## Done When
- [x] No aparecen datos de salud, contacto, pago o tutela en consola, dashboard, cribado ni kiosco.
- [x] Las operaciones nuevas pasan por permisos declarativos y tienen migraciones equivalentes MySQL/SQLite.

## Notes
Se preserva el trabajo previo del módulo (agenda, disponibilidad, pase de lista y QR) y no se modifican cambios ajenos del repositorio.
