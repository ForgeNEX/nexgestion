# Plan activo — Familia ERP multipropósito

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Cuatro fases cerradas de doce;
> ocho pendientes.
> La cifra de tablas es CORRECTA y no necesita base viva: `modules/ERP_DATA_CONTRACT.json`
> tiene exactamente 43 entradas en `table_ownership`, corroborado contra el SQL de instalacion
> (38 tablas `erp_*` distintas en `modules/erp_logistica_*/db/` mas 5 tablas meta = 43).
> La discrepancia 42/43 del documento es real pero benigna: 42 corresponde a `ERP-200A/200B`
> y `ERP-300C` la corrige a 43 al anadir `erp_units_of_measure`. Conviene unificarla.
> Verificado sin base de datos: los 11 ficheros de prueba ERP existen todos en `tests/`;
> `ERP-F-003` cerrado (`ls modules/erp_logistica_*/mounts/` devuelve exactamente tres
> ficheros; los 28 sidebars huerfanos ya no estan); `ERP-200B` con migraciones emparejadas
> `mysql`/`sqlite` en los siete modulos; `ERP-300C` consumido de verdad en runtime
> (`api/resources/ErpLogisticsResource.php:43` expone `stock_by_unit` y :71 hace el `LEFT JOIN
> erp_units_of_measure`); `ERP-300D` no iniciado, confirmado por el propio
> `modules/ERP_CATALOG_CONTRACT.json`, que lista `erp_product_identifiers` en
> `explicitly_absent.tables`.
> NECESITA BASE VIVA, y solo eso: la convergencia fresh/legacy MySQL de `ERP-200B`/`ERP-F-005`
> y el ciclo funcional de `ERP-100C`. `tests/erp_mysql_lifecycle_integration_test.php` existe
> tras el opt-in `ERP_MYSQL_CERTIFY=1`.
> `ERP-F-006` sigue abierto y es real: `ErpLogisticsResource.php:71` usa `LIMIT 500` y :77,
> :83, :89 usan `LIMIT 200`, sin contrato de paginacion.
> SIGUIENTE PASO EXACTO: ejecutar `ERP-300D` acotado a `erp_product_identifiers` -tipos,
> normalizacion, unicidad y resolucion en Catalogo y POS- con migraciones emparejadas y sin
> tocar variantes, tarifas ni packs.
<!-- /auditoria-planes -->

Estado: activo. `ERP-000`, `ERP-100`, `ERP-200`, `ERP-300A`, `ERP-300B` y
`ERP-300C` cerrados el 2026-08-09; siguiente checkpoint pendiente de
autorización manual: `ERP-300D`.

Goal rector: `PROMPTS/goal_familia_Erp.txt`.

## Objetivo

Evolucionar los siete módulos `erp_logistica_*` como una base ERP universal,
cerrando primero invariantes y pruebas y ampliando después catálogo, stock,
compras, ventas, POS e integración vertical sin duplicar capacidades del core.

## Decisiones vigentes

- Un cliente equivale a una instancia Docker y base aisladas: no se añaden
  columnas ni filtros `tenant_id` al ERP.
- Se preservan los siete slugs históricos.
- Finanzas core es la única fuente fiscal conforme a `ADR-001`.
- Cada tabla tiene un módulo propietario; otro módulo escribe mediante contrato.
- La ejecución es manual por fase cerrada. No se inicia una fase sin revisión de
  la anterior y no se realizan commits desde el agente.

## Línea base ERP-000

| Superficie | Estado verificado |
| --- | --- |
| Familia | 7 manifests, 32 vistas y 36 actions declaradas |
| UI/integración | 3 mounts declarados, todos en Ventas: cliente, prospecto e informes |
| Código | 114 PHP y 179 funciones `erp_*` en las siete librerías |
| Datos | 43 tablas en install MySQL, con los mismos nombres en SQLite; 38 de dominio y 5 meta |
| Dependencias | Catálogo → Almacenes → Compras/Recepción y Ventas → Envíos/POS; declaradas en manifests y `require_once` |
| Permisos | `ver`/`gestionar` en la familia; Ventas añade `exportar` para informes |
| API | `GET /api/v1/erp/{resource}`, scope `erp:read`, recursos dashboard/stock/ventas/compras/envíos |
| Finanzas | pedido → presupuesto core y factura real de proveedor → gasto core ya implementados |
| Schema | install/uninstall y migraciones locales MySQL/SQLite; fresh/legacy convergentes por driver |
| Tests propios | contratos centrales en `tests/`; no hay suites dentro de cada módulo |

## Roadmap y estado

| ID | Fase | Estado | Compuerta resumida |
| --- | --- | --- | --- |
| ERP-000 | Reanudación y línea base | cerrada | inventario, plan único y evidencia reproducible |
| ERP-100 | Hardening existente | cerrada (`100A/100B/100C`) | MySQL, HTMX, invariantes, guards y operaciones fallidas |
| ERP-200 | Contratos y evolución de datos | cerrada (`200A/200B`) | ownership, writers, migrations y update/install convergentes |
| ERP-300 | Catálogo universal | en curso (`300A/300B/300C` cerradas) | contrato, política inventariable, unidad base y precisión cerrados; evolución por capacidades pequeñas |
| ERP-400 | Inventario y reposición | pendiente | stock reconciliable, lotes/series, valoración y mínimos |
| ERP-500 | Compras y recepción | pendiente | parciales, diferencias, backorders y gasto explícito |
| ERP-600 | Ventas y reservas | pendiente | reserva/consumo/devolución idempotentes |
| ERP-700 | POS, caja y tickets | pendiente | venta, recibo, cierre y devolución end-to-end |
| ERP-800 | Envíos, garantías y soporte | pendiente | expedición/albarán únicos y ticket core enlazable |
| ERP-900 | Lectura e interconexión | pendiente | informes, API, búsqueda y permisos coherentes |
| ERP-1000 | Contrato para verticales | pendiente | consumidores reales sin duplicar catálogo/stock |
| ERP-1100 | Certificación | pendiente | escenarios universales y seguridad verdes |

## Hallazgos vigentes

### ERP-F-001 — MySQL funcional

- Estado: cerrado en `ERP-100C`.
- Evidencia: `erp_mysql_lifecycle_integration_test.php`, bajo opt-in explícito,
  crea una base `nexgestion_erp100c_*`, instala los siete esquemas MySQL, exige
  InnoDB en 18 tablas críticas y completa compra/recepción, venta/reserva,
  expedición, devolución y TPV/caja con 31 aserciones.
- Seguridad: nunca abre `DB_NAME`, no imprime credenciales y elimina la base en
  `finally`; la comprobación posterior dejó cero bases temporales.
- Decisión: MySQL funcional sí queda probado; carreras concurrentes paralelas no
  se infieren de este ciclo secuencial y permanecen en las fases de dominio.

### ERP-F-002 — Smoke HTTP/HTMX autenticado

- Estado: cerrado en `ERP-100C`.
- Evidencia: `erp_http_htmx_integration_test.php` arranca el router real con base
  SQLite y sesiones de archivos efímeras. Las 32 vistas devuelven fragmento 200;
  sin sesión devuelve 401, permiso `ver` denegado devuelve 403, método inválido
  devuelve 405 y una action física devuelve 404.
- Mutaciones: producto, entrada de stock y pedido confirmado atraviesan
  manifests, router, guards, Same-Origin, feedback HTML/JSON y persistencia; una
  mutación sin `gestionar` no escribe.
- Límite: es smoke funcional de servidor, no revisión visual de navegador ni
  prueba del proxy perimetral.

### ERP-F-003 — 28 mounts sidebar no declarados

- Prioridad: media.
- Estado: cerrado en `ERP-100A`.
- Evidencia: hay 28 ficheros `mounts/sidebar_*.php` sin referencia en manifests
  ni código; `GestorModulos::obtenerMontajes()` solo devuelve mounts declarados
  y ClickUp Show deriva sus enlaces de `views[].menu`/`clickup_show.links`.
- Decisión: retirados los 28 ficheros; se conservan únicamente
  `client_panel.php`, `prospect_panel.php` y `reports_catalog.php`, declarados
  por Ventas.
- Verificación: el contrato ERP rechaza cualquier mount físico no declarado.

### ERP-F-004 — Falso positivo del auditor de maestros CRM

- Prioridad: informativa.
- Estado: cerrado.
- Evidencia: `audit_module_crm_entities.php` clasifica por nombre
  `erp_customer_loyalty_accounts` y `erp_customer_loyalty_movements`, pero ambas
  son entidades de fidelización propiedad de Ventas y referencian `clients.id`;
  no replican el maestro de clientes.
- Decisión: conservar las entidades y registrar el exit 2 del auditor como
  resultado global que requiere interpretación, no como defecto ERP.
- Verificación: esquema y queries enlazan por `client_id` con `clients`.

### ERP-F-005 — Evolución de schema apoyada en ensure-schema

- Prioridad: media.
- Estado: diagnóstico cerrado en `ERP-200A`; corrección pendiente en `ERP-200B`.
- Evidencia: cada módulo posee install/uninstall MySQL/SQLite, pero ninguno tiene
  `db/migrations/{mysql,sqlite}`; las ampliaciones viven también en `lib.php`.
  El instalador de Envíos omite `source_location_id` y las FKs de albaranes que
  sólo aparecen en su ensure runtime; SQLite omite índices secundarios MySQL.
- Decisión: `ERP_DATA_CONTRACT.json` fija propietarios, writers, servicios y la
  deuda real. `ERP-200B` añadirá migraciones locales inmutables sin usar
  `ensure_schema` como sustituto del proceso de actualización.
- Verificación pendiente: instalación nueva y actualización histórica producen
  columnas, FKs, uniques, índices y datos equivalentes en ambos drivers.

### ERP-F-006 — API readonly acotada, sin paginación contractual

- Prioridad: baja hasta `ERP-900`.
- Estado: abierto.
- Evidencia: cinco recursos readonly usan límites fijos de 200/500 registros.
- Decisión: conservar `erp:read` y no añadir escritura durante hardening.
- Verificación pendiente: contrato de paginación, filtros y permisos aprobado y
  probado antes de ampliar la API.

## ERP-100 cerrado

- [x] ERP-101: preparar MySQL aislado y ejecutar el ciclo funcional ERP.
- [x] ERP-102: construir smoke HTMX autenticado para las 32 vistas y actions
  representativas, incluyendo denegación de permisos.
- [x] ERP-103: regresiones de fallos/reintentos para stock, reserva, recepción,
  caja, expedición, devolución y puentes financieros verdes sobre SQLite.
- [x] ERP-104: siete guards fail-closed, actions físicas declaradas, descarga de
  albarán en router y 28 mounts sidebar huérfanos retirados con evidencia de
  runtime.
- [x] ERP-105: repetir validadores, lint, SQLite/MySQL y cerrar la matriz de
  hardening.

### Cierre ERP-100A — SQLite, guards y navegación

- `erp_failure_invariants_test.php` cubre operaciones inválidas, reintentos y
  fallos inyectados; corrige atomicidad en POS/Recepción y reserva agregada por
  producto.
- `erp_capability_contract_test.php` exige que toda action/mount físico esté
  declarado, que los guards precedan a la lógica de dominio y que router/Docker
  mantengan el cierre de rutas físicas.
- El paquete queda en 37 actions declaradas y 86 PHP tras declarar la descarga
  y retirar los 28 sidebars sin consumidor.
- La familia pasa suites ERP, Finanzas y permisos y las auditorías de endpoints,
  aliases, dispatchers, almacenamiento y superficies externas. El validador
  global de manifests queda rojo exclusivamente por el esqueleto concurrente
  `modules/coaching`, cuyos ficheros declarados aún no existen; el contrato ERP
  valida sus siete manifests y ficheros en verde.
- Límite explícito: SQLite y pruebas contractuales no sustituyen MySQL ni un
  smoke HTTP/HTMX autenticado.

### Cierre ERP-100B — expediciones y devoluciones atómicas

- Expedición agrega requests por línea, producto y ubicación antes de mutar:
  permite splits válidos, impide sobreexpedir y no invade reservas ajenas.
- Expedición, creación de devolución y transición de devolución poseen una
  frontera transaccional propia cuando el llamador no aporta otra; los fallos
  tardíos revierten cabeceras, líneas, reservas, stock, movimientos, estados,
  fidelización y contadores derivados.
- `returned_quantity` se deriva de devoluciones no rechazadas; reintentar tras
  rollback materializa una sola operación y repetir una transición recibida no
  duplica stock ni puntos.
- El contrato no promete idempotencia universal de creates después de una
  respuesta HTTP ambigua: para ello hará falta una clave de idempotencia.
- Suite focal, capacidad, ciclo de stock, puente financiero, Finanzas y permisos
  verde. Manifests, endpoints, aliases, almacenamiento y superficies externas
  verdes; la auditoría global de dispatchers también termina verde con sus tres
  aliases activos materializados.

### Cierre ERP-100C — MySQL y HTTP/HTMX

- El test MySQL requiere `ERP_MYSQL_CERTIFY=1`, crea y elimina su propia base y
  certifica los instaladores reales, InnoDB y el ciclo operativo transversal.
- El test HTTP usa `php -S`, `router.php`, SQLite y sesiones efímeras; cubre las
  32 vistas, autenticación, permisos, método, bloqueo físico y tres mutaciones.
- Ambos arneses son locales y reproducibles, no dependen de un tenant existente
  ni dejan bases, sesiones o servidores al finalizar.
- ERP-100 cierra sin afirmar concurrencia paralela, E2E visual de navegador ni
  idempotencia universal sin clave.
- Las compuertas ERP y las auditorías finales de manifests, endpoints, aliases,
  dispatchers, storage y superficies externas quedan verdes.

## Cierre ERP-200A — ownership y línea base de evolución

- Las 42 tablas quedan asignadas a un único propietario en
  `modules/ERP_DATA_CONTRACT.json`: 37 de dominio y 5 meta sin uso runtime.
- El contrato registra seis fronteras de mutación mediadas por servicios del
  propietario y una sola excepción SQL directa: Envíos proyecta
  `shipped_quantity` sobre una línea propiedad de Ventas.
- `erp_data_ownership_contract_test.php` comprueba instaladores MySQL/SQLite,
  propietarios únicos, writers literales, excepciones cruzadas, servicios y el
  estado real de migraciones locales.
- Los helpers de taxonomías del Catálogo validan el nombre dinámico de tabla
  contra una allowlist cerrada antes de interpolarlo.
- La auditoría de convergencia confirma que `ensure_schema` no es un upgrade
  administrable: Envíos instala albaranes sin sus FKs, añade
  `source_location_id` sólo en runtime y SQLite carece de índices secundarios
  presentes en MySQL.

## Cierre ERP-200B — migraciones y convergencia

- Envíos dejó de escribir directamente `erp_sales_order_lines`; Ventas expone
  un incremento atómico que impide superar la cantidad pedida.
- Seis módulos incorporan historiales locales emparejados MySQL/SQLite. Ventas
  converge columnas/tablas legacy; Envíos converge ubicación origen, FKs,
  índices y la retirada de `UNIQUE(order_id)`; los otros cuatro convergen sus
  índices operativos. Catálogo no requiere migración vacía.
- Los instaladores representan el esquema final y `ensure_schema` queda como
  fallback, no como sustituto del actualizador.
- SQLite compara las 42 tablas fresh/legacy con datos centinela. MySQL crea dos
  bases efímeras, compara columnas, FKs, uniques e índices, conserva los datos y
  ejecuta además el ciclo funcional completo; ambas se eliminan en `finally`.

## Cierre ERP-300A — caracterización del catálogo universal

- `modules/ERP_CATALOG_CONTRACT.json` separa garantías observables de
  capacidades previstas y referencia `ERP_DATA_CONTRACT.json` sin duplicar
  ownership.
- `erp_products` queda fijado como maestro y `product_id` como referencia
  intermodular/vertical estable; SKU y slug son las únicas claves únicas de
  negocio/técnica actuales.
- `simple` conserva el flujo inventariable vigente. `service` es sólo un tipo y
  aún cae en supuestos implícitos de stock; `pack` conserva composición sin
  explosión de componentes.
- categorías y marcas son planas; atributos, etiquetas y tarifas son
  definiciones parciales. Unidades, conversiones, variantes e identificadores
  alternativos están explícitamente ausentes.
- Se documentan los snapshots reales de ventas, devoluciones, compras,
  recepciones, expediciones y albaranes y la regla de extensión vertical sin
  maestro paralelo.
- La fase no modifica DDL, migraciones, UI ni comportamiento operativo.

No iniciar `ERP-300B` sin guardar y revisar este checkpoint. Debe seleccionar
una sola capacidad fundacional del catálogo, con migraciones y pruebas de
convergencia si cambia el esquema; no agrupar unidades, variantes, tarifas,
packs e importadores en una entrega.

## Cierre ERP-300B — política inventariable explícita

- `erp_products.is_stock_managed` separa la logística del tipo comercial; el
  alta permite elegir `1/0` y conserva `1` cuando un consumidor legacy omite el
  campo.
- Ventas y Compras fotografían la política en cada línea. Cambiar el maestro no
  reinterpreta pedidos emitidos; Envíos decide por el snapshot de venta y
  Recepción por el snapshot de compra.
- Un no inventariable participa en precio, impuesto, pedido, cobro, compra,
  recepción administrativa, devolución y fidelización, pero no reserva, no se
  expide y no crea saldos ni movimientos.
- Almacenes aplica una guardia central a todas sus mutaciones y filtra sus
  selectores/lecturas. API, dashboard e informes físicos excluyen productos no
  inventariables.
- Las migraciones emparejadas de Catálogo, Ventas y Compras convergen fresh y
  legacy. El default `1` evita reclasificar silenciosamente servicios históricos
  que pudieran tener stock o reservas.
- `erp_non_stock_service_integration_test.php` certifica servicio puro, mezcla,
  POS, expedición rechazada, recepción, devolución, auditoría y snapshots
  estables.

No iniciar `ERP-300C` sin guardar y revisar este checkpoint. La propuesta
prioritaria es fijar unidad base y precisión de cantidad con snapshots
documentales, dejando conversiones avanzadas, variantes, códigos, tarifas,
packs e importadores en fases separadas.

## Cierre ERP-300C — unidad base y precisión de cantidad

- Catálogo posee `erp_units_of_measure` y `erp_products.base_unit_id`; las
  unidades iniciales cubren unidad legacy, pieza, kilogramo, litro, metro y
  hora con precisión configurable entre 0 y 4.
- Un normalizador único rechaza cantidades con escala incompatible sin
  redondearlas. Las cantidades operativas MySQL usan `DECIMAL(18,4)` y SQLite
  conserva `NUMERIC`; el writer limita el rango seguro a `99.999.999,9999` e
  importes e impuestos no cambian.
- Ventas, devoluciones, compras, recepciones, expediciones y albaranes guardan
  snapshots de código, nombre, símbolo y precisión. Los documentos derivados
  copian su línea origen y no reinterpretan el maestro modificado.
- Instaladores, fallback y migraciones MySQL/SQLite convergen tanto en bases
  nuevas como legacy. El ownership pasa a 43 tablas: 38 de dominio y 5 meta.
- Ventas, POS, Almacenes, Compras, Recepción, Envíos y API consumen el contrato;
  una pieza rechaza fracciones y una magnitud en kg conserva milésimas durante
  el ciclo transversal.
- El lector de contexto de cantidad evita ejecutar DDL dentro de una
  transacción activa, preservando la atomicidad en MySQL del ciclo POS.
- El actualizador global ordena migraciones por `depends_on`; Ventas converge
  antes de que Envíos lea sus snapshots. Dashboard, informes y listados agrupan
  por unidad o cuentan líneas en vez de sumar magnitudes incompatibles.
- `/api/v1/erp/dashboard` sustituye deliberadamente `stock_units` por
  `stock_by_unit[]`; el breaking correction está documentado en el contrato de
  rutas y no conserva el escalar semánticamente incorrecto.
- Evidencia final: cantidad `30/30`, contrato `63/63`, ownership `320/320`,
  convergencia SQLite `110/110`, MySQL real `71/71`, no inventariables `30/30`,
  ciclo, invariantes, HTTP/HTMX, capacidades y finanzas verdes.

No iniciar `ERP-300D` sin guardar y revisar este checkpoint. La propuesta es
limitarla a identificadores alternativos y códigos de barras, definiendo tipos,
normalización, unicidad y resolución para Catálogo/POS; no incluir conversiones,
variantes, tarifas, packs avanzados ni importadores.

## Evidencia de cierre ERP-000

- `php -l`: 114/114 PHP ERP correctos.
- `erp_capability_contract_test.php`: verde.
- `erp_stock_lifecycle_integration_test.php`: verde en SQLite.
- `erp_sales_finance_bridge_test.php`: verde.
- `finance_module_regressions_test.php`: verde.
- manifiestos, endpoints públicos, aliases y dispatchers: verdes.
- almacenamiento modular y superficies externas: verdes.
- contratos/regresiones de permisos: verdes.
- auditor de entidades CRM: exit 2 global; hallazgo ERP revisado y cerrado como
  falso positivo semántico en `ERP-F-004`.
- MySQL y HTMX: no ejecutados, registrados en `ERP-F-001/002`.

Siguiente decisión exacta: guardar el checkpoint acumulado hasta `ERP-300C` y,
sólo tras autorización manual, ejecutar `ERP-300D` limitado a identificadores
alternativos y códigos de barras con resolución en Catálogo/POS; sin
conversiones, variantes, tarifas, packs avanzados ni importadores.
