# Plan: Partner como canal de onboarding asistido y cliente directo

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. `PEC-100` a `PEC-160` y `PEC-180`
> verificados en codigo; `PEC-170` solo cerrable con base de datos.
> Evidencia: las cuatro migraciones `20260814_0028..0031` existen con backfill aditivo y
> prueba de esquema (`tests/test_partner_ecosystem_schema.py`); la cortesia no es
> autoservicio (`app.py:7197-7199`, `/partner/courtesy` es `abort(404)`); la delegacion es
> real y probada (`bin/sync_partner_delegate.php`, comando `crm sync-partner-delegate`,
> revocacion en `app.py:6908`, contrato en `tests/test_partner_delegate_contract.py:6-40`
> que verifica idempotencia y ausencia de `force-recreate`); `/order` retirado
> (`app.py:6485-6504`); la regresion crecio de 141 a 154 pruebas.
> FALTA:
> - `PEC-170`: migraciones fresh y legacy contra MySQL real y el smoke de los cinco
>   escenarios. EXIGE BASE VIVA, no verificable desde el repositorio.
> - Inventariar invitaciones `direct_public` y Checkouts historicos antes de borrar el
>   adaptador `/order`: requiere consultar produccion.
> - Limpieza de codigo muerto: todo lo que sigue a `app.py:6506` es inalcanzable tras el
>   `return` anterior.
> - Incoherencia menor: `templates/partner_v2.html:5` renderiza "Bronze/Silver/Gold" en
>   ingles, mientras la decision 6 del plan dice "Bronce".
> SIGUIENTE PASO EXACTO: en staging con base real, ejecutar `python ops.py control refresh`
> sobre un dump fresh y otro legacy y comprobar que 0028-0032 aplican y que
> `legacy_billing_starts_at` sin fecha no factura.
<!-- /auditoria-planes -->

## Estado

Revisado el 2026-08-14. PEC-120 a PEC-160 y PEC-180 están implementados y
cubiertos por regresión automatizada. PEC-170 incorpora la regularización
administrativa de runtimes legacy: propietario explícito y comienzo de pago
programable, sin cobro automático. El repositorio incorpora las migraciones
0030 y 0031 para legacy y el snapshot de próximo pago; queda aplicarlas en
fresh/legacy y ejecutar el smoke de despliegue comercial.

## Objetivo

Mantener a Partner como canal que crea y configura CRM para sus clientes, sin
convertirlo en reseller ni pagador. El cliente es siempre titular y pagador;
Partner obtiene un acceso administrativo externo, limitado y revocable para
realizar el onboarding.

## Decisiones comerciales cerradas

1. Una misma cuenta puede ser Partner, administración y cliente. `/account`
   es el espacio comprador de toda identidad activa y conserva el ownership por
   `requester_user_id`. La cuenta puede registrarse/acceder con contraseña o
   con Google; vincular Google es opcional y no sustituye el acceso local.
2. Partner puede iniciar un CRM para un cliente: aporta empresa, contacto y
   configuración inicial; el cliente invitado será el titular de la solicitud,
   del tenant y de su facturación. `partner_id` sólo atribuye la operación y su
   comisión directa.
3. El cliente recibe una invitación de activación de un solo uso. Puede crear o
   acceder a su cuenta con contraseña, o usar Google si lo tiene vinculado; no
   se le entrega ni comparte una contraseña creada por Partner. Desde su cuenta
   puede ver el CRM, contratarlo y gestionar su facturación.
4. Partner queda asociado al tenant como **administrador delegado externo**
   para configurarlo. El cliente propietario puede revocar esa delegación desde
   su lista de administradores; Partner no puede restaurarse, cambiar la
   titularidad, ver Stripe/facturación ni eliminar el tenant.
5. La cortesía no es autoservicio Partner: Administración crea primero el CRM
   manualmente desde Tenants y después lo selecciona y asigna desde la ficha
   Partner. Es un único CRM base, sin facturación
   mientras el canal siga activo, propiedad de esa misma identidad y visible en
   `/account`. Al desactivar Partner pasa una vez a prueba directa de 14 días y
   luego se factura como CRM cliente.
6. El portal Partner muestra de forma visible su categoría comercial: Bronce,
   Silver o Gold. No habrá jerarquía de partners, comisión indirecta ni regalos
   comerciales Partner → Tenant nuevos.
7. Partner puede preparar la configuración y módulos del cliente mediante su
   delegación. Los módulos de pago requieren autorización/Checkout del
   propietario; el permiso exacto para activar módulos gratuitos se define con
   el contrato de delegación, no como grant o regalo Partner.
8. Los contratos reseller, jerarquías, grants y liquidaciones ya existentes se
   conservan legibles como histórico. No se cambia automáticamente el pagador
   de una suscripción Stripe ya existente.
9. Un tenant legacy puede asignarse desde Administración a una cuenta activa
   cliente o Partner como propietario. Esto crea, sólo si falta, el vínculo
   comercial mínimo para verlo en `/account`; no recrea el CRM ni confunde la
   titularidad con `partner_id`.
10. El inicio de pago de un legacy es una fecha administrativa opcional. Sin
    fecha no hay cobro. Al llegar la fecha se habilita la contratación directa
    para el propietario desde `/account`, que decide abrir Checkout; no se
    crea Stripe ni se carga automáticamente.

## Alcance

- Control Plane: flujo Partner → cliente, invitación de activación, ownership,
  delegación revocable, cortesía administrativa y read-model del portal.
- CRM tenant y autenticación: alta y revocación segura de la cuenta externa
  delegada, sin ampliar al Partner permisos económicos del cliente.
- MySQL, pruebas y documentación: migraciones aditivas, invariantes de
  propiedad/delegación y backfill histórico sin destruir datos.

Quedan fuera el reparto de ingresos entre partners, un árbol de partners, la
migración automática de Stripe, la eliminación física histórica y cualquier
compra de módulos de pago sin consentimiento del cliente.

## Evidencia de identidad y acceso (2026-08-14)

- `tenant_account_memberships` pertenece al Control Plane. Hoy sólo registra
  `owner` después del provisioning y sólo se consulta para determinar el
  bootstrap Google del administrador titular; no inicia sesión ni autoriza a
  nadie dentro del CRM.
- El deployer invoca `bin/provision_tenant.php` con un único
  `admin_name`/`admin_email`/`admin_password`. Ese bootstrap crea o reemplaza
  el usuario local Administrador del CRM; no puede reutilizarse para añadir un
  segundo administrador porque sobrescribiría la cuenta existente.
- El CRM soporta contraseña local como acceso primario y Google como identidad
  opcional vinculada a un usuario local. Google sólo puede hacer bootstrap del
  titular cuando su email coincide con el administrador inicial; el resto debe
  vincularse desde una sesión local ya autorizada.

**Decisión de diseño:** `partner_delegate` necesita dos proyecciones
coordinadas y auditables: una delegación comercial en Control Plane, distinta
de `owner`, y un usuario local explícito en el CRM. La proyección al tenant se
hará mediante la operación privilegiada e idempotente del deployer local para
crear/actualizar/desactivar ese usuario, nunca reutilizando el bootstrap ni
compartiendo credenciales. No se expone una API de administración entre redes.
La revocación deberá desactivar la cuenta local y sus accesos Google vinculados
sin borrar historial. La elección exacta del grupo y permisos locales queda en
PEC-140 después de inventariar las capacidades de configuración necesarias.

## Evidencia y decisión de permisos locales (2026-08-14)

- El grupo stock `Administrador` omite la matriz de permisos y conserva acceso
  total a todos los módulos; queda excluido para un delegado.
- El grupo stock `Usuarios` es el mínimo operativo: CRM core, clientes,
  prospectos, tareas, calendario, mensajes, media y perfil. No puede gestionar
  usuarios, grupos, permisos ni módulos, y no accede a módulos opcionales.
- Los grupos personalizados sí permiten una instantánea de permisos y accesos,
  pero las acciones actuales de Usuarios sólo verifican `usuarios.*`: no
  distinguen propietario, delegado ni el grupo objetivo. Conceder esa familia
  permitiría actualmente modificar cuentas privilegiadas o crear una nueva.

**Decisión comercial:** un Partner activo es un colaborador cualificado y
recibe el grupo local stock `Administrador` del CRM, con todas sus capacidades.
Es necesario para configurar desde cero el CRM de clientes que le han confiado
el onboarding; no se creará un perfil reducido ni se bloquearán usuarios,
grupos, permisos o módulos dentro del tenant. El administrador principal del
cliente puede retirarlo desde la administración local del CRM cuando lo
considere.

La separación se conserva fuera del tenant: `partner_delegate` no convierte al
Partner en titular comercial. Sólo el propietario de la cuenta controla desde
Control Plane facturación, Stripe, ownership y la revocación central de la
delegación. Al revocarse, el sistema desactiva el usuario Administrador local
del Partner y sus accesos Google vinculados; el historial operativo permanece.
Como dos administradores locales tienen capacidad de gestionarse mutuamente,
no se promete una jerarquía técnica adicional dentro del CRM en esta entrega.

## Entrega propuesta

- [x] **PEC-100 · Simplificación comercial.** Se cerró que no habrá red nueva,
  comisión indirecta ni gifts comerciales; la venta propia continúa en
  `/account` y la comisión nueva es directa.
  Verificar: matriz de propiedad/pagador/atribución separa cliente, Partner y
  legado.
- [x] **PEC-110 · Base comercial aditiva.** La migración 0028 introduce régimen
  comercial y registro de cortesía, sin tocar contratos Stripe ni ledger
  histórico.
  Verificar: migración fresh/legacy distingue los regímenes y conserva el
  histórico.
- [x] **PEC-120 · Cortesía asignada por Administración.** Sustituir la ruta de
  autoservicio `/partner/courtesy` por la asignación administrativa de un CRM
  previamente creado desde Tenants, tanto para un Partner nuevo como existente.
  Registrar el único CRM
  base bajo esa misma cuenta, sin cobro mientras el canal esté activo. Si deja
  de ser Partner, conservar el mismo tenant y convertirlo inmediatamente en
  prueba directa de 14 días; al terminar, su titular continúa el pago desde
  `/account`.
  Verificar: Partner no puede solicitarla; Administración no puede asignar una
  segunda; la cortesía aparece en `/account`; desactivar Partner inicia sólo
  una prueba de 14 días sobre el mismo tenant.
  Verificado por contrato: la ficha administrativa sólo selecciona una cortesía
  administrativa existente sin titular; el portal Partner ya no expone ni
  admite el autoservicio.
- [x] **PEC-130 · Alta asistida de cliente y delegación.** Reemplazar el mero
  enlace de referido por un flujo donde Partner inicia el CRM de un cliente,
  crea la invitación de activación y queda como `partner_delegate`. El cliente
  reclama su cuenta/tenant y conserva Checkout directo.
  Verificado por contrato: Partner configura sin ser propietario; cliente invitado sólo ve su
  propio tenant y factura; correo equivocado/no invitado no puede reclamarlo;
  no hay contraseñas compartidas. La preparación vencida/revocada se purga.
- [x] **PEC-140 · Contrato de administración delegada en tenant.** Definir e
  implementar la representación y sincronización de `partner_delegate` entre
  Control Plane y CRM. Proyectar al Partner como usuario local del grupo
  `Administrador`, con todas las capacidades CRM necesarias para onboarding;
  registrar auditoría y revocarlo centralmente al desactivar la delegación. La
  titularidad, facturación, Stripe y ownership continúan fuera de su alcance en
  Control Plane.
  Verificar: el cliente revoca y el Partner pierde acceso; Partner no puede
  reañadirse ni consultar economía; administración global conserva su alcance;
  las sesiones/tokens delegados revocados dejan de funcionar.
  Avance 2026-08-14: migraciones aditivas y `crm sync-partner-delegate`
  preparadas; el comando proyecta/revoca por `docker compose exec`, sin
  recrear runtime y sin tocar al administrador inicial. Las altas asistidas
  registran la delegación y proyectan al Partner como `Administrador` local.
  El titular la retira desde Cuenta: se elimina inmediatamente la membresía
  Google `partner_delegate` y se sincroniza la desactivación local; si ésta
  falla queda `revoke_failed` para reintentar sin reactivar el acceso central.
  Pendiente sólo de smoke: comprobar en un tenant desplegado el acceso local/
  Google del delegado y que su revocación invalida el usuario local.
- [x] **PEC-150 · Módulos durante onboarding.** Separar la administración
  delegada de los antiguos `partner_module_grants`: Partner puede preparar el
  catálogo permitido, los módulos de pago quedan pendientes de aprobación y
  Checkout del cliente, y los gratuitos sólo se activan conforme al permiso
  delegado que se acuerde.
  Verificar: ningún módulo de pago se concede sin propietario; revocar Partner
  no altera entitlements ya del cliente; no se recrea el tenant en caliente.
  Verificado por contrato: el Administrador Partner reclama sólo módulos de
  precio 0 como `free_claim` del tenant; cualquier módulo de pago exige la
  membresía `owner` activa para crear el Checkout y conservar facturación
  directa del cliente. Los grants legacy siguen sólo como histórico.
- [x] **PEC-160 · Portal Partner por intención.** Ajustar las pestañas a
  `Resumen`, `Clientes en onboarding`, `Demos`, `Comisiones` y `Módulos privados`;
  mostrar el nivel Bronce/Silver/Gold y separar acciones de cliente, cortesía y
  compra propia.
  Verificar: la categoría es visible; Partner puede iniciar y seguir onboardings
  de sus clientes; `/account` sigue siendo la única superficie de facturación
  propia/directa.
  Verificado por contrato: las pestañas HTMX muestran `Resumen`, `Clientes en
  onboarding`, `Demos`, `Comisiones` y `Módulos privados`; `tab=referrals` se
  conserva como alias. El resumen no duplica el CRM base de Cuenta; preparar
  un CRM y enviar su correo son acciones separadas, y Demos omite purgados. El
  nivel Bronce/Silver/Gold es visible en el encabezado y la facturación propia
  permanece en `/account`.
- [ ] **PEC-170 · Regresión y despliegue.** La regresión automatizada está
  cerrada (141 pruebas Control Plane); quedan la migración fresh/legacy y el
  smoke de despliegue de los escenarios comerciales.
  ownership, invitación, revocación, Stripe/ledger e histórico; actualizar
  contratos, mapa técnico y runbook.
  Verificar: suites Control Plane/tenant, migraciones fresh/legacy, smoke de
  los escenarios comerciales, `git diff --check` y Graphify.
  Alcance añadido 2026-08-14: comprobar que un runtime sin `request_id` puede
  regularizarse como `legacy_regularized` para un cliente o Partner, conserva
  el CRM y su atribución comercial, y sólo habilita Checkout en la fecha
  `legacy_billing_starts_at`; sin fecha no factura.
- [x] **PEC-180 · Convergencia y retirada del alta pública legacy.** Unificar
  todos los puntos de entrada en Cuenta autenticada: el alta directa crea su
  solicitud tras registro/login local o Google; la invitación Partner permite
  reclamar una solicitud ya preparada y conserva la delegación; la invitación
  directa histórica también exige identidad antes de continuar. Convertir
  `/order` en compatibilidad temporal sólo para enlaces heredados con token y
  retirarlo cuando no queden invitaciones/Checkouts pendientes. No volverá a
  crear pruebas, clientes Stripe ni tenants desde datos anónimos.
  Verificar: una visita pública sin token acaba en `/account`; cada enlace con
  token reclama únicamente por la cuenta invitada, ya sea local o Google
  vinculado; no hay provisioning sin `requester_user_id`; inventario y cierre
  de enlaces legacy sin afectación a Checkouts históricos.
  Implementado: las invitaciones nuevas usan `/refer/{token}` y la Cuenta
  autenticada crea siempre una prueba de 14 días. `/order?token=…` conserva
  únicamente enlaces heredados y los redirige al mismo onboarding; sin token
  redirige a `/account` y no ejecuta Checkout, Stripe ni provisioning.

## Matriz objetivo

| Caso | Titular | Paga | Partner | Comisión |
| --- | --- | --- | --- | --- |
| CRM de cortesía asignado | Cuenta Partner | Nadie mientras canal activo | Propietario | Ninguna |
| Ex-Partner desactivado | Misma cuenta | Tras 14 días de prueba | Sin canal | Ninguna |
| CRM adicional propio | Cuenta Partner | Misma cuenta en `/account` | No aplica | Ninguna |
| CRM creado por Partner para cliente | Cuenta cliente invitada | Cliente en `/account` | Delegado revocable | Directa |
| Contrato reseller histórico | Se conserva | Se conserva | Histórico | Ledger histórico |

## Siguiente paso

Ejecutar PEC-170: migraciones fresh/legacy y smoke de despliegue de los
escenarios comerciales. Antes de retirar físicamente el adaptador `/order`,
inventariar invitaciones `direct_public` y Checkouts históricos pendientes;
no alterar esos registros.
