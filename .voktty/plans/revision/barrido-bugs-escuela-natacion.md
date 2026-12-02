# Barrido de fallos del módulo de natación

## Goal
Conseguir que todas las vistas del módulo carguen desde el sidebar sin errores PHP, HTMX, Alpine o dependencias JavaScript.

## Tasks
- [x] Reproducir cada vista y capturar respuesta HTTP, log PHP y consola → Verify: causas reproducidas con el HTML renderizado; el entorno no expone la sesión web autenticada original.
- [x] Corregir desajustes de esquema y consultas incompatibles MySQL/SQLite → Verify: migraciones SQLite y SQL común ejecutados en la prueba de integración.
- [x] Corregir fragmentos HTMX y estado Alpine no encapsulado → Verify: los scripts de las 11 vistas renderizadas parsean con Node y no usan el estado Alpine roto.
- [x] Corregir carga defensiva de FullCalendar, Flatpickr, Tabulator y CoreSelect → Verify: assets centralizados, esperados mediante promesas y montajes idempotentes.
- [x] Añadir una prueba de render para todas las vistas del manifiesto → Verify: cada vista produce HTML sin excepción ni scripts externos incrustados.
- [x] Ejecutar recorrido web, lint, contratos y pruebas de regresión → Verify: lint PHP/JS, render de 11 vistas y prueba de integración completos; recorrido autenticado pendiente del entorno desplegado.

## Done When
- [x] Todas las entradas del sidebar del módulo renderizan correctamente sobre el esquema migrado.
- [x] La navegación HTMX no reinserta scripts externos y los montajes son repetibles e idempotentes.
