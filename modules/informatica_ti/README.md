# Modulo: Informatica TI

Estado actual: `fase_1_en_marcha` (v0.2.0)

## Documentacion local del modulo

- Estado tecnico y alcance: `modules/informatica_ti/README.md`
- Hitos del modulo: `modules/informatica_ti/CHANGELOG.md`
- Continuidad inmediata del modulo: `modules/informatica_ti/BITACORA.md`

## Objetivo
Extender el CRM para operativa de proveedor TI sin duplicar la ficha del cliente.

Regla base:
- La ficha del cliente (empresa/persona, representante, contacto) se obtiene del core CRM.
- Este modulo solo añade capa TI (servicios, credenciales, docs, cobros, soporte).

## Estado implementado actualmente

Sidebar del modulo:
- `IT Servicios`
- `IT Mantenimiento` (inventario de activos + planes/intervenciones/incidencias)
- `IT Licencias`
- `IT Credenciales`
- `IT Proveedores`
- `IT Software`
- `IT Documentos`

Implementado en datos:
- `mod_it_meta`
- `mod_it_client_services`
- `mod_it_quick_access`
- `mod_it_credentials`
- `mod_it_assets` (con campos de inventario: fabricante, modelo, etiqueta,
  IP/MAC, compra, garantia, responsable, proveedor)
- `mod_it_suppliers`
- `mod_it_client_software`
- `mod_it_documents`

Implementado en operativa:
- Widgets en dashboard core (editables desde layout principal):
  - `IT KPIs`:
    - clientes con servicios TI
    - servicios activos
    - cobros proximos (7 dias)
    - accesos rapidos activos
  - `IT Accesos`:
    - accesos directos a servicios/mantenimiento/licencias/credenciales
- `IT Servicios`:
  - alta de servicio recurrente con cliente obligatorio
  - ciclo configurable por intervalo/unidad (`dia|semana|mes|año`)
  - listado global por cliente con precio, recurrencia y proxima facturacion
  - cierre automatico de ciclos vencidos y registro en historial `facturado`
- `IT Credenciales`:
  - alta de credencial con cliente obligatorio
  - listado global y filtro por cliente
  - copiar usuario/secreto al portapapeles
  - abrir URL rapida si existe
  - borrar credencial

- `IT Mantenimiento` + companion Windows:
  - los activos técnicos pueden generar un `settings.ini` de pairing ligado al activo
  - gestión global de equipos con filtros por cliente, búsqueda técnica, tipo, estado del activo y estado online/offline del companion
  - listado operativo con hostname, sistema operativo, estado de conexión y acceso directo a la ficha del equipo
  - edición de la ficha funcional y reasignación de cliente protegida cuando no hay companion asociado
  - sincronización manual y conservadora de nombre/serie/SO desde la identidad recibida del companion
  - el pairing caduca y solo se utiliza una vez
  - el agente Windows envía telemetría, inventario y eventos mediante la API companion
  - el token permanente se protege localmente con DPAPI y no se guarda en `settings.ini`
  - detalle de inventario, snapshots, procesos, discos y eventos desde el CRM
  - revocación y rotación del token desde el detalle del activo
  - alertas persistentes de offline, CPU/RAM/disco/batería y eventos críticos
  - retención configurable de snapshots, eventos y alertas resueltas
  - filtros históricos por fecha, estado de alerta y límite de registros
  - conversión manual de una alerta abierta en incidencia TI vinculada al activo, sin duplicados
  - conversión manual de una alerta abierta en tarea CRM vinculada, con prioridad derivada de la severidad
  - exportación CSV del histórico filtrado de snapshots, eventos y alertas
  - protocolo companion versionado y rechazado si el agente no declara una versión soportada
  - rate limit separado por credencial de dispositivo y CORS deshabilitado para la superficie companion

## Inventario tipo GLPI (2026-09)

- `IT Mantenimiento`:
  - alta y ficha de activo con catalogo cerrado de tipos (ordenador,
    dispositivo de red, telefono, monitor, impresora, bastidor/rack,
    servidor, otro), fabricante/modelo, etiqueta de inventario, IP/MAC,
    fecha y coste de compra, fin de garantia, responsable y proveedor de
    compra
  - la tabla global de equipos muestra responsable y proveedor
- `IT Proveedores`:
  - CRUD de proveedores generales (categoria, contacto, telefono, email,
    web, notas), con desactivacion en vez de borrado para no dejar
    huerfano el `supplier_id` de un activo ya guardado
- `IT Software`:
  - CRUD del software instalado por cliente (fabricante, version,
    categoria, tipo de instalacion, puestos, expiracion), enlazable a un
    activo, a una entrada de `IT Licencias` y a un responsable
  - filtro global por cliente y por categoria
- `IT Documentos`:
  - indice de documentacion tecnica (titulo, tipo, cliente, activo
    relacionado, responsable, enlace externo, notas)
  - el archivo real se adjunta con el mismo selector de medios que ya usan
    activos/incidencias/credenciales

Las tres vistas nuevas funcionan en modo global (listado + filtro + `Nuevo`)
con el mismo patron ya acordado para el resto del modulo (ver "Decision UX
de navegacion" mas abajo).

Pendiente de hardening:
- cifrado fuerte de `secret_value` (actualmente almacenamiento directo para MVP)
- auditoria de lectura/copia de credenciales
- permisos finos separados para vault (`vault_ver`, `vault_rotar`)

## Alcance funcional previsto
1. Servicios TI contratados por cliente (hardware, soporte, cloud, dominios, licencias, etc.).
2. Vault de credenciales (passwords/accesos) con control de permisos y auditoria.
3. Documentacion tecnica y archivos de configuracion del cliente.
4. Fechas de cobro, renovaciones y vencimientos.
5. Accesos rapidos operativos (portales, enlaces, RDP, herramientas remotas).
6. Incidencias/tareas TI vinculadas a cliente y servicio.

## Tipos de servicio a cubrir (catalogo funcional)
- Hardware y reparaciones:
  - mantenimiento preventivo
  - reparaciones puntuales
  - venta/instalacion de equipos
- Soporte remoto IT:
  - bono de horas
  - tarifa por hora
  - servicio urgente/prioritario
- Servicios web e internet:
  - hosting
  - dominios
  - correo profesional
  - mantenimiento web
- Licencias de software:
  - Microsoft 365 / suites
  - software vertical
  - plataformas de signage/pantallas
- Infraestructura y cloud gestionado:
  - UniFi (wifi/red)
  - Azure cloud
  - backups
  - seguridad endpoint

## Operativa por cliente (vision de uso real)
Al abrir un cliente (ficha core), la pestaña TI debe permitir:
- Ver todos sus servicios activos/inactivos y su modalidad de cobro.
- Ver proximos cobros y renovaciones.
- Acceder a accesos rapidos de administracion:
  - portales web (Azure, UniFi, registrador, hosting, paneles varios)
  - conexiones RDP
  - enlaces de herramientas remotas
- Abrir vault de credenciales del cliente por sistema.
- Abrir/documentar archivos de configuracion asociados (exportes, cfg, notas tecnicas, scripts).

## Decision UX de navegacion (acordada)
- No usar selector de cliente como punto inicial obligatorio en cada vista.
- Cada area del modulo TI funciona en modo global con:
  - listado global,
  - filtros,
  - accion principal `Nuevo`.
- En cada formulario `Nuevo`, el campo clave es `Cliente` (obligatorio).
- Si se entra desde ficha cliente core, el formulario recibe `client_id` preseleccionado.
- En ficha cliente core, el panel TI muestra las mismas entidades filtradas por cliente.

Resumen de patron:
- Global por area para operar en volumen.
- Contextual por cliente para operar en detalle.
- Mismo backend, solo cambia el filtro.

## Roadmap

### Fase 1.5 - Companion Windows
- Enrolamiento de equipos gestionados desde `mod_it_assets`.
- Estado, último heartbeat e inventario del companion por activo.
- Filtros históricos básicos por fecha y límite de snapshots/eventos.
- Alertas filtrables por estado y proyección manual, única y vinculada de una alerta a una incidencia.
- Proyección manual de alertas a incidencias o tareas y exportación CSV del histórico filtrado.
- Pendiente: filtros históricos agregados por métricas y exportes especializados por tipo de dato.

### Fase 1 - MVP operativo
- Catalogo de servicios TI:
  - tipo de servicio
  - precio
  - periodicidad (mensual, trimestral, anual)
  - fecha de inicio y proximo cobro
- Instancias de servicio por cliente:
  - estado (activo, pausa, baja)
  - tecnico responsable
  - modalidad de cobro:
    - recurrente
    - por horas
    - urgente
    - puntual
- Alertas basicas:
  - proximos cobros
  - renovaciones proximas
  - vencimientos de dominio/licencia

### Fase 2 - Vault y documentacion
- Credenciales por cliente/sistema:
  - titulo del acceso
  - usuario
  - secreto cifrado
  - URL de acceso
  - fecha de rotacion
- Seguridad vault:
  - cifrado fuerte
  - permisos por rol
  - log de accesos/cambios
- Documentacion tecnica:
  - runbooks
  - inventario de sistemas
  - datos de red y proveedores
  - archivos de configuracion (adjuntos y versionados)
  - procedimientos de recuperacion

#### Fase 2.1 (inicio rapido acordado) - Credenciales operativas
- Vista `IT Credenciales` con listado global y boton `Nueva credencial`.
- Campos minimos:
  - cliente (core)
  - etiqueta (ej. Router principal, RDP servidor, Portal Azure)
  - tipo (`equipo`, `router`, `url`, `rdp`, `ssh`, `otro`)
  - usuario (opcional)
  - secreto / password (opcional, segun tipo)
  - URL acceso rapido (opcional)
  - comentarios
- Acciones en listado:
  - copiar usuario/secreto al portapapeles
  - abrir URL rapida si existe
- Nota:
  - en esta primera version puede almacenarse simple para velocidad de arranque;
    en fase posterior se migra a vault cifrado + auditoria de acceso.

### Fase 2.5 - Accesos rapidos y conexiones
- Gestor de accesos por cliente:
  - tipo: portal, web admin, RDP, remoto, ssh, otro
  - etiqueta visible
  - URL/host/puerto
  - sistema relacionado (Azure, UniFi, cPanel, etc.)
  - requiere vault (si credencial sensible)
- Botones de accion rapida desde ficha cliente:
  - "Abrir portal"
  - "Copiar usuario"
  - "Abrir credencial"
- Soporte de favoritos/orden para priorizar accesos usados en el dia a dia.

### Fase 3 - Cobros y automatizacion
- Agenda de cobros integrada con calendario.
- Reglas de aviso:
  - vencimientos
  - impagos
  - rotacion de contraseñas
- Reglas por modalidad:
  - aviso de consumo de bono de horas
  - aviso de soporte urgente facturable
- KPIs:
  - MRR de servicios TI
  - renovaciones del mes
  - riesgo operativo por cliente

### Fase 4 - Integraciones y hardening
- Integracion con proveedores (dominios, cloud, backup, antivirus).
- Trazabilidad completa de cambios sensibles.
- Políticas de backup y recuperación del vault.

## Modelo de datos objetivo (orientativo)
- `mod_it_client_services` (implementada)
- `mod_it_credentials` (implementada)
- `mod_it_documents` (implementada, 2026-09)
- `mod_it_suppliers` (implementada, 2026-09)
- `mod_it_client_software` (implementada, 2026-09)
- `mod_it_quick_access` (implementada)
- `mod_it_services_catalog` (pendiente: hoy el catalogo vive inline en el
  alta de `IT Servicios`, sin tabla propia de catalogo)
- `mod_it_remote_endpoints` (pendiente: cubierto de forma parcial por
  `mod_it_quick_access`)
- `mod_it_billing_cycles` (pendiente: la recurrencia vive en
  `mod_it_client_services` / `mod_it_service_billing_history`)
- `mod_it_time_buckets` (pendiente: bonos/consumo de horas)
- `mod_it_audit_log` (pendiente)

## Contratos y UX
- Sin dashboard propio: los widgets TI se enganchan al dashboard principal (`dashboard.widgets`) cuando el modulo está activo.
- Panel cliente: mount `client.profile.panels` como entrada contextual.
- El panel cliente TI muestra servicios activos, proxima facturacion e historial facturado.
- Acciones de baja frecuencia deben ir en menus secundarios, no saturar cabecera.

### Primitivas UI del core

- `views/mantenimiento.php` usa `CoreSelect` para las listas dependientes de
  cliente, activo y plan. El filtrado conserva el catálogo maestro con
  `CoreSelect.getOptions()` / `setOptions()` y el nodo `<select>` sigue siendo
  la fuente de verdad para valor y `FormData`.
- El formulario de intervenciones usa `ui_field_classes()` para campos, fecha,
  select y textarea, y `ui_button_classes()` para guardar. `CoreDatepicker` y
  las acciones HTMX existentes se conservan.
- Auditoría focal actual: `php scripts/audit_module_ui_primitives.php
  informatica_ti` informa 173 hallazgos del paquete; el resto de superficies,
  campos, botones e insignias sigue bajo el trinquete y sin rebaseline.

Vistas recomendadas:
- Cliente TI (contexto por cliente):
  - Servicios
  - Accesos rapidos
  - Credenciales
  - Documentacion/archivos
  - Cobros y renovaciones
- Operativa global TI:
  - cola de vencimientos
  - cola de cobros
  - consumo de horas
  - incidencias abiertas por cliente

Contratos internos activos (MVP actual):
- `GET router.php?view=it_servicios`
- `GET router.php?view=it_credenciales`
- `POST router.php?view=it_servicios&action=create_service`
- `POST router.php?view=it_servicios&action=delete_service`
- `POST router.php?view=it_servicios&action=create_access`
- `POST router.php?view=it_servicios&action=delete_access`
- `POST router.php?view=it_credenciales&action=create_credential`
- `POST router.php?view=it_credenciales&action=delete_credential`

Persistencia adicional activa:
- `mod_it_service_billing_history` para registrar ciclos cerrados como `facturado`.

## Checklist de implementacion futura
- Definir permisos finos (`ver`, `gestionar`, `vault_ver`, `vault_rotar`).
- Añadir migraciones reales mysql/sqlite.
- Implementar acciones CRUD con validacion.
- Integrar alertas con tareas/calendario core.
- Documentar contratos en `PROMPTS/docs/RUTAS_CONTRATOS.md`.
- Definir estandar de enlaces rapidos:
  - validacion de URL/host
  - politicas de apertura segura
  - logging de acceso a enlaces sensibles.
