# Bitacora `work_reports`

## Estado actual
- El módulo ya tiene planificación de tareas por fecha, miembros, puntos de ruta, formularios generales o por punto, borradores, entregas y revisión.
- La app expone la operativa de lectura y ejecución mínima: rutas asignadas, mapa, navegación externa, formularios y adjuntos.
- El técnico también puede emitir partes libres oficiales desde CRM o Flutter; entran en revisión y las devoluciones se corrigen sobre el mismo parte.
- La portada usa el canvas de dashboard editable del Core y concentra su navegación operativa en la propia vista.
- El planificador adopta CoreField/CoreSelect/CoreButton/CoreBadge y acentos semánticos para estados de ruta; los campos `x-for` conservan selects nativos y sus primitivas visuales.

## Continuidad 2026-09-25 — UIX del planificador
- Vista: `views/planner.php`; prueba: `tests/planner_uix_contract_test.js`.
- El auditor pasa de 139 a 104 hallazgos agregados del módulo; planner queda en cero hallazgos strict de campos/botones/insignias, sin tocar paleta restante, manifest, actions, permisos ni baseline.
- Lint, prueba de contrato, regresiones CoreSelect y `git diff --check` pasan. Pendiente smoke autenticado/visual del mapa y PineUI sobre clientes reales.
- El test y el README explican por qué `availableAssignees()` y `markerIcons` conservan el motor nativo: sus opciones se materializan con Alpine `x-for`.

## Siguiente paso recomendado
1. Compilar localmente Flutter y probar una sesión real contra el endpoint `GET /staff/modules/work_reports/dashboard`; el adaptador y las migraciones ya están verificadas en servidor.
2. Ejecutar el circuito completo con un técnico: parte libre, devolución, corrección, reenvío y aprobación.
3. Añadir filtros específicos de origen y tipo de parte libre al histórico cuando haya volumen operativo.

## Notas de continuidad
- Estado estable: `modules/work_reports/README.md`
- Hitos del módulo: `modules/work_reports/CHANGELOG.md`
- Continuidad local: `modules/work_reports/BITACORA.md`
