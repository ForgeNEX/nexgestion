# Plan: web pública Flask sobre Control Plane

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **VIGENTE**, y con el punto de partida DESTRUIDO.
> Ninguna de las seis entregas (`WEB-100` a `WEB-600`) tiene codigo: en
> `docker/control_plane/app.py` no existe ningun `Blueprint`, ni `robots.txt`, ni sitemap,
> ni referencia a `www.nexgestion`; la raiz `/` (:6675-6691) siempre redirige a login,
> admin, `/account` o `/partner`; `static/` no contiene assets de marketing.
> HALLAZGO CRITICO: el arbol que este plan manda inventariar,
> `docker/control_plane/nexgestion` (152 ficheros, incluido el analisis de SEO programatico),
> fue BORRADO del repositorio en `690e0a5` el 2026-08-15, UN DIA DESPUES de aprobarse el
> plan el 2026-08-14. Lo unico vivo es `nexgestion/webhook.php`, un solo fichero.
> El "siguiente paso" original ya no se puede ejecutar sobre el arbol de trabajo.
> SIGUIENTE PASO EXACTO: decidir primero si la iniciativa sigue viva; si sigue, reconstruir
> el inventario `WEB-100` desde el historial con
> `git ls-tree -r --name-only df80898 docker/control_plane/nexgestion`.
> TAMANO: grande, semanas. BLOQUEOS DUROS: NPMplus/Cloudflare/DNS, Search Console y saber
> si el host PHP sigue sirviendo `www.nexgestion.es`.
<!-- /auditoria-planes -->

## Estado

Activo. Dirección aprobada el 2026-08-14; implementación no iniciada.

## Objetivo

Sustituir `docker/control_plane/nexgestion` por una web pública server-rendered
en Flask que comparta código, despliegue y capacidades comerciales con Control
Plane, manteniendo `www.nexgestion.es` como fachada pública y
un área de cuenta y administración configurada.

## Decisiones cerradas

- La web pública es una superficie del mismo proyecto Flask, no un segundo
  sistema comercial ni una migración del CRM multi-tenant.
- `www.nexgestion.es` sirve marketing, documentación y SEO; el área de cuenta
  configurada conserva Google, onboarding, Stripe, partners y administración.
- No se comparte una cookie con `Domain=.nexgestion.es`: los tenants permanecen
  subdominios aislados. La web pública enlaza al panel; una sesión ya existente
  allí se reutiliza por su cookie host-only.
- El checkout PHP heredado no se migra ni se repara. Los CTA públicos derivan al
  flujo canónico de cuenta/onboarding del Control Plane.
- Markdown, datos SEO y recursos migran como contenido publicado/saneado; no
  conservan las consultas ni la API placeholder de la web PHP.
- `nexgestion.es` redirige de forma canónica a `www.nexgestion.es`; los tenant
  `*.nexgestion.es` no cambian.

## Alcance y exclusiones

- Incluye: rutas públicas Flask, templates/assets, contenido documental,
  redirecciones SEO, NPMplus/Cloudflare, observabilidad y retirada ordenada del
  host PHP.
- Excluye: cambios en datos de tenants, cookies de tenants, Google OAuth de
  tenant, checkout/Stripe de negocio, API pública heredada y rediseño del panel.

## Entregas

- [ ] **WEB-100 · Inventario y contrato de destino.** Catalogar rutas, canonicals,
  sitemap, assets, Markdown y CTA de `nexgestion`; clasificar cada URL como
  migrar, redirigir o retirar. Definir la ruta exacta de inicio de cuenta para
  visitante anónimo y autenticado. Verificar: matriz completa de URL origen →
  destino y ninguna CTA apunta al checkout PHP.
- [ ] **WEB-200 · Frontera pública Flask.** Crear un paquete/blueprint público,
  layout y registro de host que no carguen datos administrativos ni requieran
  sesión. Reutilizar los assets estáticos versionados del Control Plane.
  Verificar: `www` responde landing, `panel` conserva sus rutas y un host tenant
  no puede resolver páginas del panel.
- [ ] **WEB-300 · Contenido y SEO.** Migrar primero portada, producto, precio,
  recursos, documentación Markdown y páginas de mayor tráfico; generar
  `robots.txt`, sitemap y canonical por host. Verificar: render Jinja,
  enlaces internos, metadatos y mapa SEO contra el inventario WEB-100.
- [ ] **WEB-400 · Conversión canónica.** Conectar los CTA públicos con login,
  `/account` y onboarding existentes, conservando Google, ownership, prueba y
  Stripe. Verificar: visitante → Google → onboarding; cliente con sesión de
  panel → cuenta; no se crean usuarios, requests ni Checkouts desde el contenido
  público.
- [ ] **WEB-500 · Edge y capacidad.** Publicar `www` y `panel` hacia Flask en
  NPMplus/Cloudflare con reglas de host, TLS, caché de assets y healthchecks.
  Medir si el tráfico público requiere un pool Gunicorn dedicado antes de abrir
  la migración general. Verificar: ambos hosts, redirección raíz → `www`,
  aislamiento de tenant y cabeceras de caché/CSP.
- [ ] **WEB-600 · Corte reversible.** Activar redirecciones 301 de la web PHP,
  observar 404/5xx, conversión y carga; mantener rollback de edge al host PHP
  hasta completar la ventana acordada. Verificar: smoke de rutas críticas,
  Search Console/sitemap y rollback probado sin tocar tenants.

## Riesgos y controles

- La web PHP actual contiene checkout/API heredados no canónicos: se bloquean
  como destinos y se sustituyen por enlaces al panel antes de retirar el host.
- Compartir cookies con el dominio padre expondría el panel a tenants: se prohíbe
  expresamente; el estado comercial continúa sólo en `panel`.
- La migración SEO no puede depender de redirecciones genéricas: WEB-100 es
  requisito previo a WEB-600.
- La web pública no debe competir con operaciones del panel: WEB-500 mide y
  separa workers si el perfil de tráfico lo exige.

## Hecho cuando

- `www` publica el contenido acordado desde Flask y `panel` mantiene su UX y
  autorización actuales.
- Cada CTA comercial usa la identidad, onboarding y Stripe canónicos.
- Las URLs SEO tienen destino, canonical y redirección verificables.
- No hay cookie compartida con tenants ni checkout PHP accesible como flujo de
  venta.

## Siguiente paso exacto

Ejecutar WEB-100: inventariar el árbol `docker/control_plane/nexgestion`, sus
URLs indexadas y los hosts/redirects activos de NPMplus antes de crear rutas o
modificar DNS.
