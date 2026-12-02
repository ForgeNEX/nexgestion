# Modulo `store_builder`

## Resumen
- Nombre: `Store Builder`
- Slug: `store_builder`
- Objetivo: constructor visual de tienda + catalogo (productos/categorias) + publicacion en endpoint publico.
- Estado actual: operativo en fase MVP con storefront comercial reutilizable, checkout real via Payments Core y persistencia comercial propia.

## Documentacion local del modulo

- Estado técnico estable: `modules/store_builder/README.md`
- Hitos del módulo: `modules/store_builder/CHANGELOG.md`
- Continuidad inmediata del módulo: `modules/store_builder/BITACORA.md`

## Alcance actual implementado

### 1) Diseno visual (GrapesJS)
- Vista principal de diseno: `store_builder_design` (`views/editor.php`).
- Guarda proyecto (`html/css/components/styles`) en `mod_store_builder_sections` con key `grapes_project`.
- Boton de acceso a catalogo desde la propia vista de diseno.

### 2) Catalogo (productos/categorias)
- Vista unificada: `store_builder_catalog` (`views/catalog.php`).
- UI actual:
  - pestañas `Productos / Categorias / Ajustes`.
  - KPIs, filtros vivos y cards operativas por tab.
  - alta/edicion via modales (no formulario gigante en pagina).
  - toasts de exito/error integrados con `crmToast` o `showToast`.
  - implementacion Alpine alineada con el shell visual del core.
- Permisos de catálogo:
  - `store_builder_catalog.ver` permite lectura, filtros y refresco.
  - `store_builder_catalog.gestionar` habilita altas, cambios, borrados y ajustes;
    las cinco actions POST y sus guards exigen esa misma clave.
- Soporte de:
  - `is_featured` y `sort_order` en productos.
  - `slug`, `long_description`, `seo_title`, `seo_description` en productos.
  - jerarquia en categorias (`parent_id`) con validacion anti-ciclos.
  - `description`, `image_url`, `is_featured`, `seo_title`, `seo_description` en categorias.
  - relacion N:M producto-categoria.
  - ajustes comerciales de tienda persistidos en `store_settings`:
    - nombre comercial,
    - claim,
    - hero principal,
    - CTA,
    - SEO base,
    - selección manual de productos y categorías para portada.

### 3) Pedidos staff
- Vista operativa: `store_builder_orders` (`views/orders.php`).
- Soporte actual:
  - lectura de hasta 200 pedidos comerciales recientes,
  - lectura de líneas por pedido,
  - lectura del snapshot comercial ampliado:
    - subtotal,
    - coste de envío,
    - método de entrega,
    - dirección de envío,
    - dirección de facturación,
    - notas del comprador,
  - KPI rápidos de volumen y estados,
  - filtros vivos por búsqueda, estado, proveedor y orden,
  - detalle expandible por pedido con líneas,
  - ficha staff con:
    - `staff_status` propio del módulo,
    - `internal_notes` para seguimiento comercial,
  - sincronización defensiva del estado comercial local contra `payment_orders`,
  - trazabilidad visible de:
    - `order_code` local,
    - `payment_order_id` del core,
    - `client_id` del CRM enlazado,
    - proveedor y método de pago cuando existen.
 - Implementación UI:
   - superficie Alpine alineada con el shell visual del core,
   - estilo PineUI-like en cards, badges y paneles.

### 4) Publico (`public_alias=tienda`)
- Endpoint publico declarado en manifest: `store_public` -> `public/store.php`.
- Render:
  - si existe proyecto GrapesJS, lo renderiza e inyecta slots dinamicos:
    - `data-sb-slot="home-products"`
    - `data-sb-slot="home-categories"`
  - si no existe proyecto, renderiza plantilla base de tienda navegable.
- Arquitectura de plantilla:
  - `lib/default_template.php` es la fuente unica para demo base.
  - `editor.php` y `public/store.php` consumen la misma plantilla (espejo 1:1 en estado base).
- Navegacion por categoria:
  - `router.php?public_alias=tienda`
  - `router.php?public_alias=tienda&cat=<slug>`
- Busqueda/ordenacion:
  - `router.php?public_alias=tienda&q=<texto>`
  - `router.php?public_alias=tienda&sort=relevance|price_asc|price_desc|name_asc`
- Ficha publica de producto:
  - `router.php?public_alias=tienda&product=<slug>`
- Demo de arranque automatica:
  - cuando categorias y productos estan vacios, crea categorias + productos demo + relaciones.
  - seed con imagenes remotas placeholder para impacto visual inicial.
- Curación de portada:
  - si `store_settings.home_product_ids` o `store_settings.home_category_ids` tienen selección manual, la home usa ese orden;
  - si no, cae a `featured` y después a los primeros activos.

### 5) Storefront SPA (Alpine)
- Sin recargas en flujo principal:
  - filtros de categorias con `history.pushState`.
  - buscador por texto libre sobre nombre, SKU y descripciones.
  - ordenacion `relevance / price_asc / price_desc / name_asc`.
  - modal de producto (ver detalle rapido).
  - carrito lateral (drawer) con cantidades y salto a checkout completo.
- Persistencia de carrito:
  - `localStorage` key `sb_store_cart_v1`.
- Checkout:
  - `POST` al propio alias publico `router.php?public_alias=tienda` (`intent=checkout`).
  - validacion server-side de lineas/productos/precio/total.
  - persistencia comercial previa en:
    - `mod_store_builder_orders`
    - `mod_store_builder_order_items`
  - creacion de orden en `Payments Core` con `app_payments()->createOrder(...)`.
  - enlace entre ambos dominios mediante:
    - `payment_orders.source_module = store_builder`
    - `payment_orders.source_ref = store_builder_order_<id_local>`
  - lanzamiento checkout proveedor con `app_payments()->createCheckoutForOrder(...)`.
  - retorno con:
    - `?payment=success&order_id=<id>&store_order_id=<id_local>`
    - `?payment=cancel&order_id=<id>&store_order_id=<id_local>`
- UX post-pago:
  - banner sticky de estado.
  - panel inline de "gracias por tu compra" (success) o reintento (cancel).
  - sincronizacion del estado comercial local desde `payment_orders`.
  - limpieza automatica de carrito en `success`.
  - CTA directo a `router.php?public_alias=tienda/pedidos`.
- Vinculacion CRM/portal:
  - cada compra resuelve o crea un `clients` real del core usando el email del checkout.
  - si el email ya existe en un cliente persona, el pedido se asocia a esa ficha.
  - si el registro existia como no-cliente, se promociona a `lifecycle_stage=cliente`.
  - la cuenta del portal se sincroniza con `client_portal_accounts`.
  - cuando procede, se dispara email de bienvenida/reset para que el comprador acceda al portal cliente con su propia clave.

### 6) Checkout visual CRM-first
- Ruta enriquecida:
  - `router.php?public_alias=tienda&checkout=1`
- UX actual:
  - el drawer deja de ejecutar cobro directo y deriva al checkout completo,
  - el checkout abre dos caminos de identidad:
    - `Ya soy cliente` -> login contra el portal CRM,
    - `Crear acceso con la compra` -> alta/enlace de cliente durante la compra.
  - recoge además:
    - dirección de envío,
    - dirección de facturación opcional,
    - método de entrega calculado desde ajustes del módulo.
- Intents públicos soportados dentro de `public/store.php`:
  - `intent=portal_login`
  - `intent=portal_logout`
  - `intent=customer_status`
  - `intent=checkout`
- Regla funcional:
  - si el email ya existe como cliente CRM con portal disponible, la vista empuja a iniciar sesión;
  - si no existe, el pedido crea o enlaza la ficha y activa el acceso cuando aplica.
  - el checkout valida en servidor la dirección, recalcula métodos de envío y no confía en importes enviados por el navegador.

### 7) Area cliente de pedidos
- Endpoint publico adicional: `store_portal_orders` -> `public/account.php`.
- Alias canonico:
  - `router.php?public_alias=tienda/pedidos`
- Comportamiento:
  - reutiliza la sesion del portal cliente del core,
  - muestra los pedidos de `store_builder` asociados al `client_id` autenticado,
  - muestra también el snapshot comercial útil para postventa:
    - subtotal y envío,
    - método de entrega,
    - dirección de envío/facturación,
    - notas del pedido,
  - si el portal actua como representante/empresa, intenta fallback al cliente persona autenticado si ahi viven los pedidos.

### 8) Integracion en ficha CRM
- Mount: `client.profile.panels` -> `mounts/client_panel.php`.
- La ficha del cliente muestra:
  - KPI de pedidos,
  - volumen acumulado,
  - ultimos pedidos,
  - acceso rapido a la bandeja staff del modulo.

## Vistas del modulo

- `store_builder_design` -> `views/editor.php` (menu: si)
- `store_builder_catalog` -> `views/catalog.php` (menu: si)
- `store_builder_orders` -> `views/orders.php` (menu: si)
- `store_builder_editor` -> `views/editor.php` (legacy/no menu)
- `store_builder_products` -> `views/products.php` (legacy/no menu)
- `store_builder_categories` -> `views/categories.php` (legacy/no menu)
- `store_builder_landing` -> `views/landing.php` (legacy/no menu)

## Acciones disponibles

Todas declaradas en `manifest.json` y ejecutadas via:
- `router.php?view=<view>&action=<action>&ajax=1` para JSON.

Nota:
- El checkout publico no pasa por `view=payments`; usa `app_payments()` directamente en endpoint publico del modulo para mantener contrato `public_alias=tienda`.

### Diseno
- `save_project` (POST, `store_builder_design.ver`)

### Catalogo
- `list_products` (GET, `store_builder_catalog.ver`)
- `save_product` (POST, `store_builder_catalog.ver`)
- `delete_product` (POST, `store_builder_catalog.ver`)
- `list_categories` (GET, `store_builder_catalog.ver`)
- `save_category` (POST, `store_builder_catalog.ver`)
- `delete_category` (POST, `store_builder_catalog.ver`)
- `list_settings` (GET, `store_builder_catalog.ver`)
- `save_settings` (POST, `store_builder_catalog.ver`)

### Pedidos
- `list_orders` (GET, `store_builder_orders.ver`)
- `save_order_staff` (POST, `store_builder_orders.ver`)

### Legacy landing
- `save_section` (POST)
- `reset_demo` (POST)
- `reset_section` (POST)

## Estructura de datos

Tablas principales:
- `mod_store_builder_sections`
- `mod_store_builder_products`
- `mod_store_builder_categories`
- `mod_store_builder_product_categories`
- `mod_store_builder_orders`
- `mod_store_builder_order_items`

Campos operativos recientes en pedidos:
- `mod_store_builder_orders.client_id`
- `mod_store_builder_orders.staff_status`
- `mod_store_builder_orders.internal_notes`
- `mod_store_builder_orders.customer_phone`
- `mod_store_builder_orders.items_subtotal_cents`
- `mod_store_builder_orders.shipping_amount_cents`
- `mod_store_builder_orders.shipping_method_code`
- `mod_store_builder_orders.shipping_method_label`
- `mod_store_builder_orders.shipping_address_json`
- `mod_store_builder_orders.billing_address_json`
- `mod_store_builder_orders.customer_notes`

DDL:
- MySQL: `db/install.mysql.sql`
- SQLite: `db/install.sqlite.sql`
- Desinstalacion: `db/uninstall.*.sql`

Compatibilidad runtime:
- `lib/schema.php` aplica `store_builder_ensure_schema($pdo)` para:
  - crear tablas faltantes,
  - asegurar columnas evolutivas del catalogo y SEO,
  - bootstrap de persistencia comercial de pedidos,
  - enlace pedido -> cliente CRM,
  - backfill defensivo de `slug` en productos existentes.

## Contratos y reglas tecnicas

### UIX v2 del catálogo staff

- CoreHero: adopted en `views/catalog.php`.
- CoreForm, CoreSelect nativo, CoreButton, CoreBadge y CoreSelectable: adopted
  en `views/catalog.php`.
- Overlays: adopted con CorePines; el montaje se limita al root Alpine de la
  vista y conserva el fallback nativo si el runtime no está disponible.
- Permisos: `ver` mantiene lectura; `gestionar` controla la superficie de
  escritura. No se cambia el contrato de lectura de las actions.
- Listado: cards operativas Alpine; no declara CoreList porque no es una tabla
  de datos ni reemplaza un listado tabular del core.
- Prueba: `tests/store_builder_catalog_contract_test.php`.

- No exponer rutas directas `modules/store_builder/public/*.php` como contrato.
- Contrato publico canonico: `router.php?public_alias=tienda`.
- Contrato publico adicional autenticado: `router.php?public_alias=tienda/pedidos`.
- El contrato publico soporta `GET` para navegacion y `POST` para checkout.
- `tienda/pedidos` soporta `GET` y depende de la sesion del portal cliente del core.
- Contrato interno SPA del catalogo: siempre `ajax=1` en acciones.
- Ajustes comerciales nuevos:
  - `shipping_enabled`
  - `shipping_flat_rate_cents`
  - `shipping_free_over_cents`
  - `shipping_pickup_enabled`
  - `shipping_pickup_label`
  - `shipping_allowed_countries`
- Permisos:
  - `store_builder_design.ver`
  - `store_builder_catalog.ver`
  - `store_builder_catalog.gestionar`
  - `store_builder_landing.ver` (legacy)
- Los grupos existentes reciben las claves nuevas denegadas por defecto; para
  conservar edición, un administrador debe habilitar explícitamente
  `store_builder_catalog.gestionar` en la matriz de permisos.
- Pagos:
  - no integrar SDKs de Stripe/PayPal/Redsys dentro del modulo.
  - toda transaccion sale por `app_payments()` y `Payments Core`.
- Clientes/portal:
  - `store_builder` no mantiene maestro de compradores propio.
  - la verdad del comprador vive en `clients` y `client_portal_accounts`.
  - el modulo solo persiste snapshot comercial (`customer_name`, `customer_email`) y referencia `client_id`.
- Pedidos staff:
  - `status` sigue representando el estado comercial sincronizado con el cobro core.
  - `staff_status` representa el seguimiento interno del equipo sobre preparación/cierre.

## Notas de implementacion recientes

- Se corrigio inyeccion DOM en publico para evitar warning:
  - `DOMNode::appendChild(): Document Fragment is empty`
  - ahora hay guardas + fallback seguro cuando el fragmento no es XML valido.
- Placeholders de imagen:
  - se usa SVG inline `data:` para evitar dependencia externa.
- Flujo de UX:
  - catalogo en formato moderno (filtros + cards + modal) para evitar formularios extensos en pantalla.
- Editor con bloques:
  - se agregan bloques comerciales reutilizables (hero, logos, features, testimonials, faqs, pricing, footer).
- Storefront:
  - evita saltos de pagina (SPA) y mantiene continuidad de compra.
  - permite detalle publico por `slug` sin romper el alias canonico.

## Pendientes recomendados (siguiente iteracion)

1. Paginacion real del catalogo publico.
2. Bloques configurables adicionales de portada fuera de la plantilla base.
3. Acciones staff sobre pedidos comerciales del modulo (notas, cambios operativos, export o apertura a ficha propia).
4. SEO basico ampliado a categoria/OG/canonicals.
5. Integrar pedidos de tienda dentro del portal central `portal.php` si se decide unificar superficies en vez de mantener endpoint dedicado del modulo.

## Verificacion minima tras cambios

1. Abrir `admin.php?view=store_builder_design`.
2. Abrir `admin.php?view=store_builder_catalog`.
3. Crear/editar/eliminar producto y categoria (confirmar toasts).
4. Guardar ajustes en pestaña `Ajustes`.
5. Abrir `router.php?public_alias=tienda`.
6. Probar filtro por categoria `&cat=<slug>`.
7. Probar ficha de producto `&product=<slug>`.
8. Probar checkout y retorno `success/cancel` con proveedor ya configurado en core.
9. Confirmar alta o vinculacion del comprador en `clients`, envio de bienvenida al portal y lectura en `router.php?public_alias=tienda/pedidos`.
