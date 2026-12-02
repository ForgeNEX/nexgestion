# Changelog `store_builder`

## 2026-09-25

### Contratos de catálogo staff
- Las cinco actions de escritura del catálogo y sus guards requieren
  `store_builder_catalog.gestionar`; lectura/listados conservan `.ver`.
- La vista oculta controles mutables en modo lectura, conserva acceso a
  catálogo/filtros y adopta CoreForm, CoreSelect nativo, CoreButton, CoreBadge,
  CoreSelectable y CorePines Modal.
- Rutas AJAX, métodos, campos, payloads y respuestas permanecen iguales.
- Prueba focal: `tests/store_builder_catalog_contract_test.php`.

## 2026-07-06

### Motor de Temas 2.0 y Diseño Glassmorphism
- Refactorización completa del diseño público usando el Motor de Temas 2.0.
- `lib/default_template.php` se ha rescrito a un tema Premium Claro y Neutro (paleta Slate, fondos `#f8fafc`).
- Integración de efectos Glassmorphism (blur, white semi-transparente) en cabecera y componentes flotantes.
- El esquema visual del carro (`store.php`) y del modal de compra se alinea con el nuevo layout Bento Grid y microanimaciones de sombras.
- Documentación y JSON funcionales generados (`help.json`, `changelog.json`) en el directorio `help/` cumpliendo el `DOCUMENTATION_SYSTEM.md`.

## 2026-07-05

### MVP comercial sobre Payments Core
- El módulo deja la fase de landing demo y pasa a storefront comercial reutilizable.
- Se consolida catálogo staff con:
  - productos con `slug`, descripción larga y SEO básico,
  - categorías con descripción, imagen, destacado y SEO básico,
  - pestaña `Ajustes` para identidad comercial, hero y SEO base.
- `public/store.php` se rehace como storefront público con:
  - seed demo más rica,
  - filtros por categoría,
  - ficha pública `?product=<slug>`,
  - slots dinámicos sobre la plantilla base,
  - checkout real conectado al alias `tienda`.
- Persistencia comercial propia:
  - `mod_store_builder_orders`
  - `mod_store_builder_order_items`
- El módulo crea primero su pedido local y después la orden real en `Payments Core`, enlazando ambas capas por `source_ref=store_builder_order_<id>`.

### Pedidos staff
- Nace la vista `store_builder_orders` y la acción `list_orders`.
- La bandeja staff permite:
  - ver pedidos comerciales locales,
  - ver líneas,
  - ver vínculo con `payment_order_id`,
  - resincronizar pasivamente el estado desde `payment_orders`.
- La UI se rehace sobre Alpine con filtros vivos, KPIs y detalle expandible alineado con el lenguaje visual del core.
- El pedido comercial gana ficha operativa propia:
  - `staff_status`
  - `internal_notes`
- Se añade `save_order_staff` para gestión interna del equipo sin contaminar el estado financiero real del core.

### Portada curada y búsqueda pública
- `store_settings` soporta:
  - `home_product_ids`
  - `home_category_ids`
- La home respeta selección manual de productos y categorías; si no existe, mantiene fallback a `featured` y luego a activos.
- La tienda pública añade:
  - barra de búsqueda por `q`
  - ordenación `sort=relevance|price_asc|price_desc|name_asc`

### Catálogo staff con shell Alpine
- `views/catalog.php` deja el render básico y pasa a consola Alpine unificada para:
  - productos,
  - categorías,
  - ajustes.
- Se añaden KPIs, filtros vivos, ordenación, cards operativas y modales conectados a una misma capa de estado.

### Cliente CRM, portal y postventa
- El checkout público resuelve o crea comprador real en `clients` por email.
- Si existía como persona fuera de etapa cliente, se promociona a `lifecycle_stage=cliente`.
- Se sincroniza `client_portal_accounts` y, cuando aplica, se dispara welcome/reset para acceso al portal.
- `mod_store_builder_orders` queda enlazado con `client_id`.
- Nueva superficie pública:
  - `router.php?public_alias=tienda/pedidos`
- Nuevo mount:
  - `client.profile.panels`
- La postventa ya consume snapshot comercial tanto en staff como en el área pública autenticada del módulo.

### Checkout visual CRM-first
- El carrito deja de disparar cobro directo desde un drawer mínimo y deriva a `router.php?public_alias=tienda&checkout=1`.
- El checkout ofrece dos caminos de identidad:
  - login de cliente CRM vía portal,
  - alta rápida enlazada a la compra.
- El endpoint público añade intents auxiliares:
  - `portal_login`
  - `portal_logout`
  - `customer_status`
- El checkout captura además:
  - dirección de envío,
  - facturación opcional,
  - teléfono,
  - NIF/CIF,
  - notas,
  - método de entrega calculado desde ajustes del módulo.
- `mod_store_builder_orders` amplía su snapshot comercial con:
  - `customer_phone`
  - `items_subtotal_cents`
  - `shipping_amount_cents`
  - `shipping_method_code`
  - `shipping_method_label`
  - `shipping_address_json`
  - `billing_address_json`
  - `customer_notes`

## 2026-05-29

### Storefront SPA inicial
- El módulo pasa de landing básica a storefront SPA operativo con:
  - alias canónico `router.php?public_alias=tienda`,
  - modal de producto,
  - carrito lateral,
  - checkout inline inicial sobre `Payments Core`.
- `lib/default_template.php` queda como plantilla base única consumida por editor y storefront.
