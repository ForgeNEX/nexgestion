# Correcciones del sidebar ClickUp

## Goal
Corregir navegación, personalización y ciclo de vida del sidebar sin alterar los módulos alojados en Espacios.

## Tasks
- [x] Unificar las URLs HTMX de CTAs e hijos → conservar modo y parámetros en historial.
- [x] Restringir pines al conjunto realmente visible y saneado → evitar personalizaciones invisibles.
- [x] Montar listeners globales una sola vez y limpiar los de Alpine → evitar acumulación tras swaps.
- [x] Cerrar “Más” al perder foco exterior y notificar errores de personalización → interacción predecible.
- [x] Añadir contrato de regresión y ejecutar sintaxis y pruebas relevantes.

## Done When
- [x] Todas las rutas del sidebar actualizan una URL reproducible.
- [x] Los pines guardados se corresponden con iconos que el usuario puede ver.
- [x] Refrescar el sidebar no añade handlers globales repetidos.
