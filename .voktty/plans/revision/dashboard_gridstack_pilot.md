# Piloto GridStack: dashboard principal

## Goal
Sustituir el editor rígido de tamaños del dashboard principal por un grid interactivo, responsive y persistente con GridStack.

## Tasks
- [x] Inventariar el DOM y los widgets del dashboard principal, incluida la persistencia actual → Verificar: cada widget tiene un id y un tamaño por defecto migrable.
- [x] Crear el runtime reutilizable `CoreDashboardGrid` sobre GridStack con drag, resize, compactación, layouts por breakpoint y guardado con debounce → Verificar: serializa `x/y/w/h` en `core_layouts`.
- [x] Conectar solo el dashboard principal al runtime y preservar el editor heredado en los demás scopes → Verificar: el dashboard carga y muestra todos sus widgets.
- [x] Migrar layouts heredados de orden/span a posiciones GridStack y no dejar huecos al ocultar widgets → Verificar: un layout existente se compacta correctamente.
- [x] Corregir la autorización de layouts globales antes de exponer el runtime compartido → Verificar: un usuario sin permiso no puede guardar defaults globales.
- [x] Ejecutar sintaxis, contratos de layout y prueba manual guiada → Verificar: mover, redimensionar, ocultar, restaurar y cambiar breakpoint persisten.

## Done When
- [x] El dashboard principal se ordena y redimensiona directamente sobre el canvas, sin selector rígido de tamaño.
- [x] Ocultar un widget compacta automáticamente los restantes.
- [x] Los layouts desktop, tablet y móvil se guardan por separado y no alteran otros dashboards.
