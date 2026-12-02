# Plan activo: superficies de decisión para CRUD deliberado

## Objetivo

Eliminar la discrepancia entre modal e in-page en Gestión y convertir la
elección comercial de avatar en una interacción visual útil. Establecer una
frontera reutilizable para que módulos y agentes no introduzcan superficies
rápidas donde el trabajo requiere tiempo y revisión.

## Alcance

- Gestión: Presupuestos, Facturación y Gastos.
- Clientes y Prospectos: elección de preset DiceBear o foto privada.
- Contratos UIX, pruebas focales y bitácora.

No incluye reescribir listados, cambiar endpoints, permisos, persistencia de
identidad ni convertir previsualizaciones o microcatálogos legítimos en rutas.

## Hitos

- [x] SURFACE-001: publicar el contrato de decisión y la guarda de consumidores.
- [x] SURFACE-002: migrar Nuevo presupuesto al composer in-page navegable;
  conservar su vista previa como overlay temporal.
- [x] SURFACE-003: Nuevo/Editar gasto usan el composer in-page con URL
  navegable; se retira el editor modal duplicado y se conservan Categorías y
  Vista previa. Enter añade una línea desde cualquier campo de la línea sin
  enviar el formulario.
- [x] SURFACE-004: reemplazar los selects de estilo de avatar en alta/edición
  de Clientes y Prospectos por tarjetas de elección reutilizables.
- [ ] SURFACE-005: revisar los puntos de configuración que usan overlay y
  clasificar los CRUDes largos para una futura migración in-page sin alterar
  APIs, Webhooks ni MCP.

## Verificación

- pruebas de contrato de superficie y de identidad comercial;
- sintaxis PHP de vistas afectadas;
- pruebas focales de Gastos/Presupuestos/Clientes/Prospectos;
- `git diff --check` y `graphify update .`.
