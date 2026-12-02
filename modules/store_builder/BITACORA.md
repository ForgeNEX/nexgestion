# Bitacora `store_builder`

## Estado actual
- El módulo ya tiene:
  - storefront público bajo `router.php?public_alias=tienda`,
  - checkout visual `?checkout=1`,
  - catálogo staff,
  - bandeja de pedidos staff,
  - integración con `Payments Core`,
  - alta/enlace automático con `clients` y `client_portal_accounts`,
  - área pública autenticada `router.php?public_alias=tienda/pedidos`,
  - snapshot comercial ampliado del pedido con envío, direcciones y notas.
  - nuevo Motor de Temas 2.0 (Glassmorphism + Tema Claro Neutro profesional).

## Verificación manual pendiente
- Validar en navegador una compra real con email nuevo.
- Validar una compra con email ya existente como cliente persona.
- Confirmar:
  - login desde `?checkout=1`,
  - cálculo de envío estándar/recogida,
  - alta/enlace de cliente con dirección y teléfono,
  - snapshot de pedido en `mod_store_builder_orders`,
  - lectura posterior en `tienda/pedidos`,
  - detalle visible en `store_builder_orders`,
  - panel del cliente en CRM.

## Siguiente paso recomendado
- Decidir una de estas dos rutas:
  1. integrar `tienda/pedidos` dentro de `portal.php` como sección nativa;
  2. cerrar capa comercial MVP con impuestos, cupones o reglas adicionales de checkout.

## Notas de continuidad

- 2026-09-25: catálogo staff normalizado con CoreForm/CoreSelect/CoreButton/
  CoreBadge/CoreSelectable/CorePines. Las cinco actions de escritura requieren
  `store_builder_catalog.gestionar`; lectura conserva `.ver`. En grupos ya
  existentes, el core siembra la clave nueva denegada por defecto, por lo que
  un administrador debe habilitarla en la matriz de permisos. Smoke visual y
  autenticado pendiente; la cobertura automática está en
  `tests/store_builder_catalog_contract_test.php`.
- La documentación estable del módulo vive en `modules/store_builder/README.md`.
- Los hitos cerrados del módulo viven en `modules/store_builder/CHANGELOG.md`.
- En `PROMPTS/*` debe quedar solo el impacto transversal con core:
  - `clients`
  - `client_portal_accounts`
  - `payment_orders`
  - contratos públicos del alias `tienda`
