# Control Plane y Ecosistema Docker

## Objetivo

Este documento resume el estado real del ecosistema multi-tenant tras la migración del `control_plane` a MySQL y la consolidación de despliegues, partners, demos, comisiones y soporte técnico.

Sirve como referencia operativa para:

- instalar desde cero en una VPS nueva
- entender qué hace cada script
- recordar cómo se relacionan admins, partners y tenants
- saber qué automatismos ya existen

## Arquitectura actual

El stack queda dividido en dos capas:

- `docker/infra`
  - MariaDB compartido
  - Redis compartido
  - NPMplus
  - base común del servidor
- `docker/tenant`
  - un stack por cliente
  - su CRM, dominio, env y base de datos propia

Encima de eso existe `docker/control_plane`, que ya actúa como panel central de gobierno.

## Scripts de entrada

La idea actual es no depender de recordar rutas internas sueltas.

Entradas principales:

- `python docker/deploy_crm.py`
  - despliega o actualiza tenants
  - asegura `infra` si no existe
- `python docker/deploy_control.py`
  - instala, arranca o migra el `control_plane`
  - asegura `infra` si no existe

Compatibilidad mantenida:

- `docker/control_plane/bootstrap.py`
  - sigue existiendo como instalador interno
  - `deploy_control.py` es la entrada recomendada hacia fuera

## Base de datos del control plane

Antes el panel dependía de SQLite. Ahora el objetivo operativo es MySQL/MariaDB compartido en `infra`.

Estado actual:

- `CP_DB_DRIVER=mysql` es el modo recomendado
- `sqlite` queda solo como compatibilidad
- el instalador del panel provisiona DB y usuario de aplicación
- el alta se apoya en credenciales raíz de `docker/infra/.env`

Configuración relevante:

- `docker/infra/.env`
  - `MARIADB_ROOT_PASSWORD`
  - `MARIADB_HOST_PORT`
- `docker/control_plane/.env`
  - `CP_DB_DRIVER`
  - `CP_DB_HOST`
  - `CP_DB_PORT`
  - `CP_DB_NAME`
  - `CP_DB_USER`
  - `CP_DB_PASS`

## Migraciones del control plane

Se implantó un sistema de migraciones separado del arranque antiguo de SQLite.

Piezas clave:

- `docker/control_plane/migrations.py`
- `docker/control_plane/run_migrations.py`
- `docker/control_plane/migrations/mysql/`

Comportamiento esperado:

- instalación nueva: ejecuta migraciones pendientes
- actualización: debe volver a ejecutar migraciones pendientes
- SQLite antiguo: puede migrarse a MySQL con script específico

Script de migración histórica:

- `docker/control_plane/migrate_sqlite_to_mysql.py`

## Runtime de producción

El panel no debe operar con el servidor dev de Flask en producción.

Estado actual:

- `systemd` ejecuta `gunicorn`
- se ajustaron workers e hilos por variables
- esto reduce la sensación de lentitud del panel

Variables:

- `CP_GUNICORN_WORKERS`
- `CP_GUNICORN_THREADS`

## Qué gobierna hoy el control plane

El `control_plane` ya no es solo un aprobador de solicitudes.

Cubre:

- superadmin
- admins globales
- partners
- tenants directos y de partners
- demos efímeras
- comisiones mensuales
- soporte técnico por tenant
- backups y restore
- rotación de credenciales DB
- cambio de dominio y `APP_URL`
- dashboards y métricas por rol

## Modelo de roles

Roles reales:

- `superadmin`
- `admin_global`
- `partner`

Estados relevantes:

- usuario activo/inactivo
- partner activo/inactivo
- tenant en `trial`, `demo` o `production`

El `superadmin` se considera raíz del sistema y su alta inicial depende de instalación limpia.

## Jerarquía de partners

Se implantó una jerarquía comercial por niveles:

- `gold`
- `silver`
- `bronze`

Reglas:

- `gold` depende por defecto de administración central
- `gold` puede tener partners `silver` y `bronze`
- `silver` puede tener partners `bronze`
- `bronze` no puede tener hijos
- se validan ciclos y jefes inválidos

Datos de partner ya contemplados:

- nombre
- email
- móvil
- tier
- jefe
- estado del canal

## Visibilidad comercial por partner

Cada partner debe entender qué controla directamente y qué solo cuelga de su red.

Visibilidad prevista/implantada:

- quién es su jefe
- qué partners hijos tiene
- cuántos tenants directos tiene
- cuántos tenants de red tiene
- cuántos están en prueba
- cuántos son demo
- cuántos están en producción

Restricción comercial:

- un partner sí puede ver datos completos de sus clientes directos
- un partner no debe ver nombres de tenants de los partners hijos
- para la red inferior solo debe ver volumen, actividad y señal comercial

## Demos efímeras

Se diseñó un flujo de demo rápida para admins y partners.

Comportamiento:

- creación sin formulario largo
- duración estándar de `48h`
- no se envía correo al supuesto destinatario demo
- sí se notifica a admins

Reutilización de slots:

- `demo`
- `demo1`
- `demo2`
- etc.

La lógica busca el primer slot libre o expirado para no generar infinitos subdominios inútiles.

Límite comercial por partner:

- máximo `3` demos activas simultáneamente

Limpieza:

- se destruye el tenant físico y su carpeta
- el DNS puede quedar reutilizable

Scripts:

- `docker/cleanup_demo_tenants.py`

## Comisiones

Se añadió un ledger de comisiones congelado por periodo.

Objetivo:

- no recalcular histórico con reglas nuevas
- poder exportar
- poder marcar pagos

Reglas actuales:

- `gold`: 20% directo, 5% indirecto
- `silver`: 15% directo, 3% indirecto
- `bronze`: 10% directo, 0% indirecto

Base:

- `CONTROL_PLANE_TENANT_MONTHLY_VALUE`

Script:

- `docker/generate_partner_commissions.py`

## Contacto oficial del tenant

Cuando un tenant lo crea un partner, el cliente final debe ver que su alta proviene de su partner oficial.

Regla:

- si crea un partner, se propagan nombre, email y móvil del partner
- si crea un admin, se usan datos centrales de ForgeNEX

Variables centrales:

- `OFFICIAL_SUPERADMIN_NAME`
- `OFFICIAL_SUPERADMIN_EMAIL`
- `OFFICIAL_SUPERADMIN_PHONE`

Variables escritas al tenant:

- `ADMIN_NAME`
- `ADMIN_EMAIL`
- `ADMIN_CONTACT_NAME`
- `ADMIN_CONTACT_EMAIL`
- `ADMIN_CONTACT_PHONE`
- `OFFICIAL_PARTNER_NAME`
- `OFFICIAL_PARTNER_EMAIL`
- `OFFICIAL_PARTNER_PHONE`

Esto ya afecta a:

- email de bienvenida
- datos de soporte mostrados al tenant
- futuras vistas internas del CRM

## Seguridad del login

Se reforzó el acceso del `control_plane` con protecciones anti-bot.

Capas actuales:

- honeypot
- tiempo mínimo de envío del formulario
- Cloudflare Turnstile server-side

Variables propias del panel:

- `CP_TURNSTILE_SITE_KEY`
- `CP_TURNSTILE_SECRET_KEY`
- `CP_LOGIN_TURNSTILE_ENABLED`
- `CP_LOGIN_HONEYPOT_FIELD`

Fallback:

- si faltan claves `CP_*`, se reutilizan `CAPTCHA_SITE_KEY` y `CAPTCHA_SECRET_KEY` del `.env` raíz

## UX y branding del panel

Mejoras ya metidas:

- `gunicorn` para respuesta más fluida
- favicon propio del panel
- logo ForgeNEX en footer
- gráficas ECharts para dashboards
- vista `Actividad y Riesgo` con filtros persistidos en `localStorage`
- orden por actividad descendente
- paginación de 20 resultados

Assets:

- `docker/control_plane/static/forgenex.png`
- `docker/control_plane/static/favicon.ico`

## Soporte técnico desde control plane

El panel ya puede actuar como consola operativa básica del tenant.

Capacidades previstas/implantadas:

- ver ruta del tenant
- ver contenedor e imagen
- ver dominio y URL
- ver configuración DB
- listar backups
- lanzar backup
- restaurar como nuevo tenant
- cambiar dominio
- rotar credenciales DB

## Correos operativos

Casos cubiertos:

- bienvenida de partner
- reset de clave de partner
- bienvenida del tenant
- aviso de creación de demo a admins

Fuentes:

- `docker/.env.tools`
- variables SMTP del tenant

## Configuración real en producción

Punto importante que ya apareció en operación:

- el panel puede funcionar sin `docker/control_plane/.env` visible en servidor si `systemd` inyecta variables `Environment=...`

Orden de resolución actual documentado:

1. variables inyectadas por `systemd`
2. `docker/control_plane/.env`
3. `.env` raíz

## Archivos clave tocados en esta fase

Infra y despliegue:

- `docker/deploy_control.py`
- `docker/deploy_crm.py`
- `docker/README.md`

Panel:

- `docker/control_plane/app.py`
- `docker/control_plane/bootstrap.py`
- `docker/control_plane/db.py`
- `docker/control_plane/orchestrator.py`
- `docker/control_plane/README.md`
- `docker/control_plane/.env.example`

Migraciones:

- `docker/control_plane/migrations.py`
- `docker/control_plane/run_migrations.py`
- `docker/control_plane/migrations/mysql/`

Operativa nueva:

- `docker/cleanup_demo_tenants.py`
- `docker/generate_partner_commissions.py`
- `docker/bienvenida.html`
- `docker/tenant/.env.crm.example`

Frontend del panel:

- `docker/control_plane/templates/login.html`
- `docker/control_plane/templates/layout.html`
- `docker/control_plane/templates/admin.html`
- `docker/control_plane/templates/partner.html`

Assets:

- `docker/control_plane/static/forgenex.png`
- `docker/control_plane/static/favicon.ico`

## Pendientes naturales después de esta fase

Aunque el sistema ya avanzó bastante, los siguientes pasos lógicos siguen abiertos:

- endurecer aún más el modelo de permisos por acción
- cerrar totalmente el circuito de backups y restore desde UI
- terminar de pulir vistas por pestañas del panel
- ampliar auditoría de acciones administrativas
- automatizar mejor updates del control plane con migración obligatoria
- documentar recuperación ante desastre servidor a servidor

## Lectura recomendada

Para seguir el sistema sin perderse:

- `docker/README.md`
- `docker/control_plane/README.md`
- `docs/DOCKER_PRODUCCION_MULTI_TENANT.md`

