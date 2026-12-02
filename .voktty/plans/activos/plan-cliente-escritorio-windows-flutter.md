# Cliente de escritorio Windows sobre la API (Flutter)

Estado: analisis cerrado 2026-09-08. Sin implementacion iniciada.
Origen: los clientes con una aplicacion rigida de Windows no aceptan cambiarla por
una interfaz web. La objecion no es "no quiero un navegador": es "no quiero una
interfaz web", asi que encapsularla no la resuelve, la disfraza.

## Decision tomada: Flutter de escritorio, no Electron ni Tauri

Electron o Tauri renderizarian las vistas PHP existentes. Eso crea una **segunda
superficie** que hay que mantener sincronizada con la web, que es el problema de
doble origen que la serie de unificacion de UI de 2026-09-07/08 retiro de botones,
insignias, estado seleccionado y pestanas — pero a escala de producto. Ademas el
disfraz se cae en cuanto aparece un dialogo con aspecto de web o un scroll que no
se comporta como Windows.

`app_android_flutter/` ya trae el objetivo: `windows/CMakeLists.txt` y `runner`
reales (`BINARY_NAME "NEXGestion"`, `msix_config` con identidad de Store),
`build_windows_app.bat` terminado (version, iconos, `flutter build windows
--release`, `dist-windows/`, `msix:create`), 96 ficheros Dart, 21 areas en
`lib/features/` y capa de red en `lib/core/network/crm_api.dart`.
`macos/` y `linux/` NO existen; `build_macos_app.sh` los regeneraria con
`flutter create` y nunca se ha ejecutado.

El canal de actualizacion de escritorio ya esta pensado: `nexgestion-version.json`
publica claves `windows`/`macos`/`linux` y `AppUpdateService` ya las lee.

## Lo que el analisis cambio respecto a la hipotesis inicial

**La API esta mucho mejor de lo que se daba por hecho.** 339 rutas implementadas,
paginacion y filtros casi en todas partes, y la app movil ya habla con ellas en 11
areas. En presupuestos, gastos y tareas/notas **lo que falta es pantalla, no
integracion**.

**La estimacion no la manda la API.** La mandan tres cosas que no estaban en la
lista inicial:

1. **Los contratos publicados no son contratos.** `external`, `staff` y
   `portal-openapi.json` declaran **0 parametros de consulta y 0 esquemas de
   respuesta**; el base documenta **1** respuesta con esquema de 189 operaciones.
   No se puede generar un cliente Dart: cada modelo se escribe leyendo PHP.
   Son 2-3 semanas que no aparecen en ningun plan.
2. **`/staff/*` comparte un unico cubo de rate limit de 60 req/min para todo el
   tenant** (no lleva API key, asi que `apiKey['id']=0`), mas 180/min por IP y una
   oficina sale por una sola IP. Cinco escritorios lo revientan en el primer minuto.
3. **Los modulos verticales tienen contrato de API en 5 de 86.** `gestion_obras`
   (182 acciones), `correduria_seguros` (128), `sistema_seguimientos` (108), toda la
   suite `gob_*`, `ofta_*` y `erp_logistica_*`: cero superficie. Y ese vertical es
   exactamente la aplicacion rigida que el cliente no quiere soltar.

**La emision fiscal esta fuera de la API a proposito**, no por hueco:
`api/resources/FiscalInvoicesResource.php` y `api/StaffCapabilities.php` lo declaran
por escrito, por la cadena de hash de Verifactu. No es trabajo pendiente.

## Cobertura por flujo

| Flujo | Falta API | Falta pantalla | Ambas |
|---|---|---|---|
| Presupuestos | DELETE, hilo de negociacion, orden, adjuntos, lote | Si | — |
| Gastos | PDF, adjuntos, orden, lote | Si | — |
| Tareas / notas / calendario | editar y borrar calendario, borrar notas | Si | — |
| Clientes / prospectos | — | — | **Si** (staff solo lee y crea) |
| Tickets | — | — | **Si** (staff solo lee) |
| Facturacion fiscal | listado real, PDF, anulacion | — | **Si** (emision excluida por diseno) |
| Fichaje de oficina | todo | todo | **Si** |
| Modulos verticales | 81 de 86 | 81 de 86 | **Si** |

**Asimetria cara**: la audiencia externa (API key) tiene CRUD completo de clientes,
prospectos, tickets y calendario; la audiencia staff — la que usa Flutter — solo lee
y crea. Repartir API keys a los escritorios **no es la salida**: el `group_id` sale
de `groupIdForActor(api_key.user_id)`, asi que todos los puestos actuarian como el
mismo usuario y se pierde auditoria y permisos por persona.

## Capacidades de escritorio que faltan

| Capacidad | Estado |
|---|---|
| Paginacion | Si (`page`+`limit`, tope 100). Salvo facturas fiscales, con `LIMIT 50` fijo |
| Filtros de servidor | Si |
| **Orden de servidor** | **No** — un unico `sort` en toda la API |
| **Busqueda global** | **No** para staff |
| **Operaciones en lote** | **No** — cero endpoints, frente a 13 acciones bulk en la web |
| **Exportar CSV/XLSX** | **No** — `ReportExportService` es solo web |
| Imprimir | Parcial — solo presupuesto y propuesta |
| Adjuntos | Parcial — nada en presupuestos, facturas, gastos, clientes, tareas, tickets |
| **Concurrencia** | **No existe.** Cero `ETag`/`If-Match`/`version` en el repositorio |
| Tiempo real | No. `sse.php` exige cookie web; el push es FCM, sin Windows |

Ya resuelto y no hay que rehacerlo: `crm_api.dart` inyecta `Idempotency-Key` y
`client_operation_id`, y `api/Idempotency.php` los honra. La deduplicacion de
escrituras esta hecha; la concurrencia optimista no.

## Autenticacion: sirve, con tres reservas

`/staff/*` no requiere API key, solo bearer. Token opaco `stf_<48 hex>`, TTL 365
dias **renovado en cada peticion**, asi que una sesion en uso nunca caduca. Cambiar
la contrasena lo invalida al instante. En Windows iria a `flutter_secure_storage`
(DPAPI).

1. **La sesion vive solo en `app_cache()`, no en tabla.** Un reinicio o purga
   desloguea a toda la oficina a la vez.
2. **Google SSO no funciona en Windows**: `login_screen.dart:137` fija
   `callbackUrlScheme: 'nexgestion'`; en escritorio hace falta redireccion a
   `localhost`. Ademas `flutter_web_auth_2` no esta en `pubspec.lock` (lock de julio,
   pubspec de agosto).
3. El rate limit compartido.

**No se traslada del movil**: `firebase_messaging` (sin Windows, sin push),
`geolocator_android` (fichaje con geocerca muerto fuera de Android),
`mobile_scanner` (el alta de tenant por QR hay que ocultarla; la manual ya existe),
`image_picker` (en Windows abre ficheros, sin camara — afecta a `work_reports`).

## Fases

**Fase 0 — que arranque en Windows: 1-2 semanas.** Riesgo bajo, el runner existe.
Quitar `mobile_scanner`, aislar `geolocator_android`, arreglar o desactivar Google
SSO, regenerar el lock, primer `.msix`. La interfaz sigue siendo la de movil.

**Fase 1 — piloto de presupuestos y gastos como aplicacion de escritorio: 6-10
semanas.** Aqui esta el grueso y **no es la API**. La interfaz actual es de telefono:
navegacion inferior, hojas modales, un `home_screen.dart` de 1.654 lineas. Hace falta
rejilla con columnas ordenables y redimensionables, seleccion multiple, menu
contextual, maestro-detalle sin empujar pantallas y teclado (Tab, Intro, F2, F5).
Flutter no trae rejilla de datos: o se compra Syncfusion o se construye.
6 semanas si la API cubre lo del flujo; 8-10 anadiendo DELETE, orden de servidor,
PDF de gasto e hilo de presupuesto.

**Fase 2 — mesa de contactos: +5-7 semanas.** Subir la audiencia staff de "leer y
crear" a CRUD completo en clientes, prospectos, tickets, notas y calendario, mas lote
y exportacion. Con lo que hay hoy la pantalla sale en 3 semanas, pero no se puede
editar un cliente desde ella.

**Fase 3 — capacidades transversales: +3-4 semanas.** Exportacion por API, endpoints
de lote, subida generica de adjuntos, `sort`, subir el rate limit y sacar la sesion de
la cache a una tabla.

**Fase 4 — concurrencia: +2-3 semanas. No es opcional en escritorio.** `ETag` /
`If-Match` sobre `updated_at` en las tablas editables, y anadir `updated_at` a
`clients`, que no lo tiene.

**Fase 5 — el vertical del cliente: 3-6 semanas por modulo, sin techo.** Adaptador
`staff_mobile` mas `screen_type` propio. Con 81 modulos sin contrato esto no se
estima: se prioriza uno, y sale de la tabla de modulos instalados, no del codigo.

## Cifras para decidir

- **Piloto demostrable de presupuestos en Windows: 6-8 semanas.** Es lo que se le
  ensena al cliente que no quiere web.
- **Cliente utilizable para presupuestos y gastos: 2-3 meses.** Supuesto: audiencia
  staff, esos dos flujos, rejilla propia, impresion y teclado, sin lote ni
  exportacion. La API cubre el 85%.
- **Sustituir de verdad la mesa de trabajo: 5-7 meses.** Fases 0-4. La mitad del
  tiempo es interfaz, un tercio API, el resto endurecimiento.
- **Sustituir la aplicacion rigida del cliente: 8-14 meses**, porque su trabajo vive
  en un vertical con 182 acciones y cero superficie de API.

Es un proyecto de meses, no de semanas, **por la interfaz y por los verticales, no
por la API**.

## Siguiente paso exacto

Fase 0: `cd app_android_flutter && flutter pub get && flutter build windows
--release` en una maquina con Visual Studio y "Desktop development with C++", y
anotar que rompe. `pubspec.lock` esta desfasado respecto a `pubspec.yaml`, asi que la
resolucion traera versiones nuevas y `flutter_web_auth_2` puede romper la compilacion.

## Lo que no se puede saber sin arrancar

- Si el rate limit muerde: hay que medir cuantas peticiones hace una sesion de rejilla.
- Rendimiento con volumen real: la paginacion profunda de `commercial-documents` trae
  `offset+limit` filas de cada tabla a PHP y ordena en memoria cuando no se filtra por
  `document_type`. Pagina 50 con `limit=100` son 10.000 filas por peticion.
- Si `windows/` compila.
- Si el PDF de la API y `document_export.php` generan lo mismo.
- Que modulo usa realmente cada cliente. Determina la fase 5 entera.

## Comprobacion pendiente, ajena a este plan

`FiscalInvoicesResource::staffIndex` consulta `billing_invoices` **sin `group_id`**.
En el Docker actual cada tenant tiene contenedor y base propios, asi que
probablemente no haya fuga, pero si algun despliegue comparte base hay un problema de
aislamiento. Merece verificacion aparte.
