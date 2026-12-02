# Bitacora

## Estado actual
- `informatica_ti` ya funciona como capa sectorial TI sobre el cliente core.
- El primer flujo de companion Windows ya está integrado en el CRM: pairing temporal por activo, API modular y almacenamiento protegido del token en el agente.
- La continuidad detallada del modulo deja de vivir en `PROMPTS/*` y pasa a esta bitacora local.

## Integraciones que importan
- Panel 360 del cliente mediante `client.profile.panels`.
- Widgets en dashboard principal mediante `dashboard.widgets`.
- Reutilizacion del cliente core como entidad maestra para servicios, licencias, mantenimiento y credenciales.

## Ultimo tramo consolidado

### 1. Servicios recurrentes
- Servicios por cliente con recurrencia, proxima facturacion e historial facturado.
- Pendiente natural: validar mejor escenarios multiperiodo atrasados.

### 2. Mantenimiento
- Inventario tecnico, planes preventivos, intervenciones e incidencias ya operativos.
- Pendiente natural: sustituir ids manuales por selectores relacionales mas comodos.

### 3. Licencias
- Inventario de licencias, proveedores y venta al cliente ya operativos.
- Pendiente natural: CRUD completo y alertas de vencimiento mas automaticas.

### 4. Dashboard y navegacion
- El dashboard propio fue retirado.
- La entrada general del modulo se apoya en widgets del dashboard core y en el panel contextual del cliente.

## 2026-09-20 - Inventario tipo GLPI, tres CRUDs nuevos

- `mod_it_assets` gano diez campos (fabricante, modelo, etiqueta, IP/MAC,
  compra, garantia, responsable, proveedor) via migracion, nunca via
  `db/install.sql` -mismo patron que las tablas companion-, y un catalogo
  cerrado y extensible de tipos de activo en vez de texto libre.
- Nacen tres vistas globales con CRUD completo: `IT Proveedores` (nueva
  tabla, desactivacion en vez de borrado), `IT Software` (inventario de lo
  instalado por cliente, distinto de la venta/facturacion de
  `IT Licencias`) e `IT Documentos` (indice tecnico que se apoya en el
  selector de medios ya existente para el archivo real).
- Se aprovecho para pasar a las primitivas del core (`ui_field_classes()`,
  `ui_button_classes()`, `ui_badge_classes()`, `data-core-select`,
  `data-core-datepicker`) los formularios tocados -alta y ficha de
  activo-, que hasta ahora eran Tailwind escrito a mano. La linea base de
  conformidad de UI del modulo se actualizo de 202 a 182 desvios
  (`scripts/module_ui_primitives_baseline.json`).
- De paso, un aviso PHP preexistente en la ficha de companion
  (`$device['device_name'] ?: $device['hostname'] ?: '-'` con `$device`
  potencialmente `null`) se corrigio al pasar por esa seccion; no estaba
  en el alcance pedido pero se encontro al verificar.
- Verificado sin tocar la base de datos real del proyecto: las tres
  migraciones nuevas se aplicaron sobre sqlite en memoria con el esquema
  base real; las doce acciones se ejecutaron con su cuerpo autentico (sin
  pasar por `_guard.php`, que instanciaria `GestorModulos` contra la raiz
  real del repo); las cinco vistas -tres nuevas y dos extendidas- se
  renderizaron completas (dato + HTML) contra esa misma base.
- `php scripts/validate_module_manifests.php` no reporta nada para
  `informatica_ti` tras el cambio.

Pendiente natural:
- `IT Software` y `IT Documentos` aun no aparecen en el panel de cliente
  (`mounts/client_panel.php`), que hoy solo resume servicios, licencias,
  mantenimiento e incidencias. Encajarian ahi como dos bloques mas de
  resumen por cliente.
- El catalogo de tipos de activo es cerrado en el formulario pero el
  filtro de `IT Mantenimiento` sigue leyendo valores distintos existentes
  en la tabla (por compatibilidad con datos historicos/companion); si se
  quiere forzar el catalogo cerrado tambien ahi, es un cambio deliberado
  aparte.
- Sin verificacion en navegador (fuera de alcance de este entorno): falta
  probar en vivo los selects `data-core-select`/`data-core-datepicker` de
  los formularios nuevos y la apertura de los modales CorePines de edicion.

## 2026-09-20 (2) - IT Mantenimiento: de un scroll largo a cuatro pestañas

- El usuario señalo "reguero visual" con un ejemplo concreto: el «Registro
  rápido de intervención» aparecia al fondo de las cuatro tablas de la
  pantalla, dejando de ser rapido. Causa: la vista apilaba KPIs, filtros,
  dos formularios y cuatro tablas en una sola columna sin agrupar por
  dominio.
- Se reorganizo en pestañas (Activos / Incidencias / Planes /
  Intervenciones), cada una con su propio alta junto a su propia tabla.
  El unico filtro compartido por las cuatro (cliente) se queda arriba,
  fuera de las pestañas; los filtros solo-de-activos se quedan dentro de
  esa pestaña.
- De paso se lleno un hueco que llevaba desde el origen del modulo:
  `create_maintenance_plan.php` no tenia ningun formulario que lo llamara.
  Ahora "Planes" tiene su "Nuevo plan preventivo", con el mismo patron
  cliente->activo en cascada que ya usaban Incidencias e Intervenciones.
- Se aplico el mismo arreglo de persistencia de pestaña que ya se hizo
  para `booking_panel.php` en el core: sin `<input type="hidden"
  name="tab">` viajando en cada envio, guardar cualquier alta devolvia
  siempre a la primera pestaña.
- Incidente durante el trabajo, sin daño final: un `git checkout --` sobre
  este mismo fichero sin stash previo revirtio momentaneamente el lote
  anterior (los diez campos de inventario). Se recupero completo porque
  los fragmentos reutilizables ya se habian extraido a un pickle antes del
  checkout; no hizo falta rehacer nada a mano. Leccion aplicada: stash
  antes de cualquier `git checkout/restore` sobre un fichero con cambios
  sin commitear, sin excepciones.
- Verificado igual que el resto del lote (sqlite en memoria, sin tocar la
  base de datos real), con comprobaciones nuevas especificas: las cuatro
  pestañas existen, «Registro rápido» cae dentro del panel de
  Intervenciones antes que su tabla, y la pestaña activa sobrevive a un
  POST simulado con `tab=incidencias`.

## 2026-09-20 (3) - Mismo patron de pestañas en IT Servicios e IT Licencias

- Se replico el arreglo anterior (pestañas por dominio, alta pegada a su
  tabla) en las dos vistas que tenian el mismo sintoma: `IT Licencias`
  (tres formularios arriba, tres tablas abajo -el peor caso, "Vender
  licencia a cliente" quedaba a dos tablas de distancia de la suya-) e
  `IT Servicios` (menos grave: el formulario ya estaba pegado a su
  tabla, pero el historial de solo lectura colgaba del mismo scroll sin
  separacion).
- `IT Licencias` -> pestañas Proveedores / Catálogo / Ventas a cliente.
  El filtro de cliente NO es global aqui (solo afecta a las ventas), asi
  que se quedo dentro de la pestaña Ventas en vez de arriba de las tres,
  a diferencia de Mantenimiento.
- `IT Servicios` -> pestañas Servicios / Historial facturado.
- Se trabajo con mas cuidado que en el lote anterior: los fragmentos se
  guardaron en pickle ANTES de cualquier modificacion sobre el fichero
  real, y no se ejecuto ningun `git checkout` en ningun momento.
- Un hallazgo de la propia verificacion: `licencias.php` usa CRLF en dos
  saltos de linea finales (el resto del fichero es LF). Se conservaron
  al reconstruir el bloque para no dejar un diff de finales de linea sin
  sentido.
- Verificado igual que el resto del lote (sqlite en memoria, sin tocar
  la base de datos real): 63 comprobaciones en total sobre las cinco
  vistas del modulo que ya usan pestañas, 0 fallos.

## Pendiente de mas valor
- Validar en local filtros históricos y creación de incidencias/tareas desde alertas del companion.
- Revisar exportación CSV y, si hace falta, separar exportes por tipo de dato.
- El transporte ya separa el rate limit por dispositivo, bloquea CORS para companion y exige `protocol_version` en los envíos.
- IT Mantenimiento ya permite localizar equipos por cliente, tipo, estado, hostname, serie y presencia del companion.
- La ficha companion permite editar el activo y sincronizar de forma conservadora los datos estables recibidos del agente.
- Hardening de credenciales y vault si el modulo sigue creciendo.
- Refinar UX relacional de mantenimiento y licencias antes de seguir anadiendo mas dominios TI.
- Separar mas adelante docs locales por subdominio si aparecen nuevas capas grandes (`vault`, `documentacion tecnica`, `cobros TI`).

## 2026-09-25 - UIX: mantenimiento e intervenciones

- El formulario de intervenciones adopta primitivas de campos y botón, y
  CoreSelect en cliente, activo y plan. El filtro dependiente usa el catálogo
  maestro y conserva la correspondencia cliente-opción después de
  `CoreSelect.setOptions()`.
- La prueba `tests/maintenance_uix_runtime_test.js` cubre perfiles de cliente,
  dependencias, FormData, CoreSelect PineUI y sustitución HTMX sin handlers
  duplicados. Lint PHP/JS y las regresiones CoreSelect del core pasan.
- Queda deuda UIX en el resto de esta vista y del módulo; el auditor informa
  173 hallazgos totales y no se ha rebaselineado.
