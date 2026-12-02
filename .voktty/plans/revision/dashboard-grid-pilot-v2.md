# Piloto estable de GridStack en Dashboard

## Objetivo

Validar en `dashboard_main` un contrato de widgets movibles y redimensionables por presets, con contenido adaptable y restauración determinista sin huecos estructurales.

## Tareas

- [x] Definir pruebas para perfiles `kpi`, `panel` y `external`, resize permitido, compactación y reset de fábrica.
- [x] Declarar perfiles explícitos en `views/dashboard.php` y dejar de aplicar altura natural a todo el catálogo.
- [x] Extender `CoreDashboardGrid` con opciones opt-in de presets y acciones separadas de compactar/restablecer.
- [x] Hacer que los gráficos core ocupen el contenedor disponible y clasificar mounts legacy con fallback seguro.
- [x] Migrar solo `dashboard_main`, actualizar contrato/documentación y conservar layouts de otras superficies.
- [x] Ejecutar pruebas JS/PHP, regresiones, permisos, lint, smoke visual posible y `graphify update .`.

## Terminado cuando

- [x] Mover o redimensionar no recorta contenido ni fuerza reflujo automático.
- [x] Compactar conserva tamaños/visibilidad y elimina huecos recuperables.
- [x] Restablecer siempre produce la misma plantilla agrupada por perfiles.
- [x] Recargar conserva exactamente la composición guardada y los presets responsive mantienen límites válidos.

La comprobación visual autenticada no pudo ejecutarse en este entorno porque no hay servidor CRM ni Docker disponibles; queda cubierta la lógica de navegador con JSDOM y el smoke visual se realizará al desplegar el piloto.
