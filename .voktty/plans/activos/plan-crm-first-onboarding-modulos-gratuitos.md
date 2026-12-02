# Plan: CRM-first por perfil de negocio y módulos incluidos

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **VIGENTE**. Cero de diez tareas. Los checkboxes no mienten.
> Verificado por ausencia: `solo_fichaje`, `taller_vehiculos` y `negocio_no_catalogado` no
> aparecen en ningun `.php`, `.py` ni `.json` del arbol. Ningun `modules/*/manifest.json`
> declara `business_profiles` ni `profiles`. El unico "onboarding" del core es un tour
> guiado por usuario (`actions/onboarding/save_state.php` sobre
> `user_settings.crm_guided_onboarding_v1`, ruta en `router.php:3872-3876`), no el gate de
> modulos que el plan describe.
> La infraestructura reutilizable SI preexiste y ninguna pieza se ha modificado para este
> plan: `.allowmodules`, `docker/prepare_allowed_modules.py`, `docker/export_module_catalog.py`,
> `src/Auth/TenantOwnerResolver.php`, `src/Marketplace/TenantModuleCatalog.php`.
> SIGUIENTE PASO EXACTO: ejecutar `CRM-ONB-100` COMO DOCUMENTO -redactar la matriz
> publicado / disponible / concedido / instalado / habilitado / accesible / visible
> contrastando `.allowmodules`, `tenant_owned_modules` y `GestorModulos`- antes de escribir
> una sola linea de codigo.
> TAMANO HONESTO del primer corte: 1 documento de matriz, contrato de perfil en ~15
> manifiestos, un onboarding externo de 3-4 pantallas, un gate en `admin.php`, cambios en el
> provisioning del Control Plane y ~6 pruebas nuevas. Iniciativa multi-sesion intacta.
<!-- /auditoria-planes -->

Estado: propuesto, no iniciado. Iniciativa estructural multi-sesión.

## Objetivo

Entregar cada tenant como un CRM adaptado a su negocio: `.allowmodules` define
qué módulos oficiales se distribuyen en la imagen; todos esos módulos son
gratuitos y elegibles; un onboarding externo obligatorio identifica el perfil,
instala las capacidades elegidas y prepara la navegación antes de liberar el
CRM.

## Decisiones de arquitectura

- `.allowmodules` es la matriz de publicación/distribución, no el estado de
  instalación ni la preferencia de navegación de un tenant.
- La distribución física, la disponibilidad gratuita, la instalación, la
  activación, el acceso por grupo y la visibilidad en sidebar son estados
  separados.
- En producción, la gratuidad debe conservar el modelo de ownership existente:
  el provisioning concede los módulos publicados al tenant y proyecta sus
  entitlements; no se salta `tenant_owned_modules`, el Control Plane ni la
  reconciliación de `MODULES_ALLOWED`.
- El perfil y las recomendaciones se declaran en los manifiestos de módulos;
  el core no hardcodea la lógica de cada sector.
- El onboarding externo guarda perfil y selección, instala únicamente lo
  elegido y sus dependencias, y libera el acceso al CRM solo tras completar o
  reintentar correctamente el proceso.
- Los módulos elegidos forman los accesos iniciales del tenant. Las vistas core
  genéricas permanecen accesibles desde `Más`; los pins personales siguen
  siendo una preferencia del usuario.
- La tienda de módulos deja de ser el canal principal para los módulos oficiales
  gratuitos, pero se conserva para futuras extensiones privadas, premium o
  distribución de paquetes/actualizaciones.

## Alcance y límites

Paths previstos: `.allowmodules`, `docker/prepare_allowed_modules.py`,
`docker/export_module_catalog.py`, provisioning y entitlements del Control
Plane, `GestorModulos`, `TenantModuleCatalog`, `admin.php`, `router.php`,
acciones/vistas de onboarding, `sidebar_clickup.php`, Launchpad, `ClickupSidebarPins`,
manifiestos y documentación de los módulos piloto, y pruebas asociadas.

Quedan fuera de la primera entrega: instalar todos los módulos por defecto,
rediseñar la lógica de negocio de cada módulo, cambiar la app móvil, crear
recomendaciones basadas en IA, eliminar el backend de la tienda, o forzar el
flujo a tenants existentes sin migración/opt-in explícito.

## Tareas

- [ ] `CRM-ONB-100` Cerrar la matriz de estados y ownership: publicado,
  disponible gratis, concedido, instalado, habilitado, accesible y visible.
  Verificar que no quedan dos fuentes de verdad entre Control Plane, tenant y
  `.allowmodules`.

- [ ] `CRM-ONB-110` Definir el contrato declarativo de perfil en los manifiestos:
  perfiles compatibles, recomendado, opcional, dependencia y estado de
  publicación. Incluir perfiles mínimos como `solo_fichaje`, `taller_vehiculos`
  y `negocio_no_catalogado`.

- [ ] `CRM-ONB-120` Adaptar provisioning/Control Plane para enviar la selección
  de módulos, conceder gratuitamente los módulos publicados y mantener la
  reconciliación de entitlements y `MODULES_ALLOWED`. Verificar reintentos,
  rollback lógico y compatibilidad con tenants legacy.

- [ ] `CRM-ONB-130` Crear el onboarding externo previo al CRM: preguntas breves,
  recomendación revisable, selección manual, opción “solo quiero fichaje” y
  salida “mi negocio no está aquí”. Persistir el estado de forma reanudable y
  mostrar soporte/recuperación sin abrir el shell principal.

- [ ] `CRM-ONB-140` Implementar el gate de primer acceso para el administrador
  principal real del tenant, reutilizando `TenantOwnerResolver`; no depender
  solo del nombre del grupo ni mostrar la bienvenida a todos los usuarios.
  Liberar `admin.php` únicamente cuando el bootstrap esté listo.

- [ ] `CRM-ONB-150` Componer la instalación mediante `GestorModulos`: resolver
  dependencias, ejecutar migraciones, conceder acceso al grupo inicial,
  informar progreso y permitir reintento por módulo. Nunca marcar instalado un
  módulo cuyo esquema no haya terminado correctamente.

- [ ] `CRM-ONB-160` Separar catálogo accesible, navegación inicial del tenant,
  “Más” y pins personales. Mantener rutas, permisos, HTMX y refresco
  `sidebarActualizado`; los módulos seleccionados entran en el sidebar y las
  vistas core no seleccionadas siguen descubiertas en “Más”.

- [ ] `CRM-ONB-170` Pilotar con `taller_reparaciones`, `flota` y `fichador`.
  Validar que el perfil de taller recomienda reparación, que compraventa
  recomienda inventario y que el perfil de solo fichaje no presenta el CRM
  genérico como superficie principal.

- [ ] `CRM-ONB-180` Retirar del flujo visible de la tienda los módulos oficiales
  gratuitos sin eliminar el backend. Mantener un camino futuro para módulos
  privados/premium y actualizaciones, con mensajes comerciales coherentes.

- [ ] `CRM-ONB-900` Verificación final: tests de contratos PHP/Python, instalación
  fresh y legacy, entitlement gratuito sin Checkout, dependencia fallida y
  reintento, gate de ownership, selección “no catalogado”, navegación desktop y
  legacy/móvil, regresión de permisos/rutas, `git diff --check` y `graphify
  update .` tras cualquier modificación de código.

## Comportamiento que debe preservarse

No cambiar sin decisión específica las rutas existentes, permisos, contratos
HMAC, respuestas HTMX, ciclo `installed/enabled`, revocación comercial,
fallback de navegación ni la posibilidad de que un usuario personalice sus
accesos después del onboarding.

## Criterio de terminado

Un tenant nuevo completa el onboarding antes de entrar al CRM, recibe solo la
experiencia correspondiente a su perfil, puede instalar gratuitamente cualquier
módulo publicado y conserva acceso seguro a capacidades no fijadas mediante
“Más”. Un fallo de módulo no deja el tenant bloqueado ni crea estados
comerciales o técnicos contradictorios.
