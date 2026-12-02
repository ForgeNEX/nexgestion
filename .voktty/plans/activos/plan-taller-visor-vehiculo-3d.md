# Plan: visor técnico 3D para `taller_reparaciones`

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Solo queda la parte de `V3D-170`
> que exige MySQL real.
> Evidencia verificable SIN base de datos: `mod_tr_work_order_findings` existe en los
> cuatro sitios que exige un modulo instalable (`db/install.mysql.sql:56`,
> `db/install.sqlite.sql:51`, `db/uninstall.mysql.sql:2` y las dos migraciones emparejadas),
> con FK en cascada y los dos indices prometidos. La prueba
> `tests/taller_reparaciones_vehicle_findings_schema_test.php` NO necesita base real:
> monta `PDO('sqlite::memory:')` (:13-18) y comprueba columnas, indices y cascada (:35-60).
> `V3D-165` verificado por los dos lados: `assets/js/core-asset-loader.js:71` registra
> `three` y el test aserta que el modulo ya no vendoriza three (`find` devuelve vacio).
> HALLAZGO NO PREVISTO POR EL PLAN: `assets/js/core-three.js` quedo HUERFANO. No tiene ni
> un solo consumidor en `views/`, `modules/`, `src/` ni `assets/js/`: `V3D-165` lo extrajo
> al framework y el paso a blueprint 2D lo dejo sin usuarios. Hoy es codigo muerto con
> vendor asociado.
> FALTA: aplicar las migraciones sobre MySQL real (fresh y legacy) -unica parte que ninguna
> prueba del repo puede sustituir-, rendimiento con muchas incidencias, tableta y teclado.
> El punto "fallback sin WebGL" del "Hecho cuando" YA NO APLICA: el renderer es Canvas 2D;
> conviene tacharlo en vez de verificarlo.
> SIGUIENTE PASO EXACTO: aplicar `db/migrations/mysql/20260820_000001_add_vehicle_findings.sql`
> sobre una instalacion MySQL preexistente y sobre una nueva, y decidir si `CoreThree`
> recibe un consumidor o se retira con su vendor.
<!-- /auditoria-planes -->

Estado: activo — `V3D-100` a `V3D-166` cerrados; `V3D-170` en verificación.

Evolución de la superficie: el visor interactivo inicial se simplifica a un
blueprint 2D superior con Canvas para priorizar lectura operativa, selección de
zonas e incidencias. Se conserva el catálogo `component_key`, el endpoint
`vehicle_3d_bundle` por compatibilidad y el runtime Three.js compartido para
otros consumidores del framework; esta ficha ya no requiere WebGL.

## Objetivo

Añadir a la ficha `tr_orden` un turismo genérico rotatable con zonas técnicas
canónicas, coloreadas según sus incidencias, y un panel inferior para registrar
y consultar los problemas detectados después de la recepción.

## Decisiones de alcance

- Uso: staff en escritorio/tablet; no se expone al portal público en esta fase.
- Visual: un único turismo genérico low-poly con contrato de nodos GLTF opcional,
  sin catálogo por marca/modelo.
- Persistencia: cada incidencia cuelga de una orden de trabajo.
- Arquitectura: extender `tr_orden`; no crear una pantalla ni un router paralelo.
- Three.js: runtime local compartido del framework en `assets/vendor/three/`,
  cargado bajo demanda mediante `CRMAssetLoader.load('three')` y
  `CoreThree.load()`. El módulo solo conserva el renderer de dominio y no copia
  la librería. Debe existir lista/fallback accesible si WebGL no está disponible.
- Las zonas del vehículo (`component_key`) son un catálogo estable del módulo;
  no se mezclan con `mod_tr_parts_used`, que representa piezas compradas o
  montadas. La relación con piezas reales queda para una iteración posterior.

## Ficha de decisión

- Alcance permitido: visor, catálogo de componentes, incidencias por orden,
  acciones staff, migraciones MySQL/SQLite, adopción UIX y documentación local.
- Paths permitidos: `assets/vendor/three/**`, `assets/js/core-three.js`,
  `assets/js/core-asset-loader.js`, los contratos core de assets, el renderer y
  vistas de `modules/taller_reparaciones/**`, `tests/core_three_*`,
  `tests/taller_reparaciones_*`, este plan/índice y la entrada de continuidad de
  `.voktty/continuity/BITACORA_SESION.md`.
- Paths excluidos: `src/`, `views/` del core, `router.php`, `admin.php`, otros
  vendors globales ajenos a Three.js, portal público y Flutter móvil.
- Capacidad encontrada: orden, vehículo, recepción, medios, timeline, piezas,
  guard local y wrappers `CoreHero`, `CorePines`, `CoreSelect`, `CoreFilePond`.
- Decisión: componer sobre esas capacidades y crear sólo la entidad local de
  incidencias y el renderer especializado que no existen.
- Comportamiento que se preserva: rutas, parámetros, permisos, estados,
  bloqueo de órdenes entregadas, targets HTMX, respuestas, medios y soporte
  MySQL/SQLite existentes.
- Caracterización actual: `tr_orden` ya muestra `intake_visible_damage`,
  checklist, fotos, timeline, piezas y mano de obra; el módulo tiene la
  regresión `tests/taller_reparaciones_daily_control_test.php`.

## Trabajo

- [x] V3D-100 — cerrar contrato de componentes y dependencia: definir IDs
  canónicos (motor, ruedas por lado, frenos, carrocería, lunas, luces,
  interior y bajos), severidades, estados y mapeo `component_key` ↔ nodo GLTF;
  validar carga local de Three.js, `GLTFLoader` y `OrbitControls`, licencia y
  presupuesto del modelo.
- [x] V3D-110 — añadir migraciones versionadas MySQL/SQLite para incidencias por
  orden (`work_order_id`, `component_key`, severidad, estado, título,
  descripción, autor y resolución), con índices y borrado en cascada; actualizar
  `install`/`uninstall` sólo según el contrato real del instalador.
- [x] V3D-120 — declarar acciones staff en el manifiesto y crear guardadas
  (`save_finding` y `delete_finding`, o equivalente único), validando orden,
  componente permitido, payload, permiso `tr_orden.editar` y bloqueo de órdenes
  entregadas; usar feedback HTMX global.
- [x] V3D-130 — construir el renderer de dominio: escena de bajo peso,
  iluminación simple, cámara orbital sin auto-rotación, selección de zonas,
  resaltado por severidad, reset de vista y destrucción segura al
  abandonar/reemplazar el fragmento HTMX.
- [x] V3D-140 — integrar en `views/orden.php` una sección `Mapa técnico` bajo
  la ficha de recepción: canvas a un lado y detalle/lista de incidencias debajo
  o junto a él; usar CoreHero/CorePines/Theme V2 y mantener un fallback de lista
  por teclado, móvil o ausencia de WebGL.
- [x] V3D-150 — conectar el flujo operativo: alta, edición, resolución y
  eliminación de incidencias; al seleccionar una zona filtrar su detalle;
  preservar `intake_visible_damage` como texto histórico y no duplicar fotos ni
  eventos. Evaluar después un puente explícito entre incidencia y
  `mod_tr_parts_used`.
- [x] V3D-160 — documentar adopción UIX y renderer en el README, actualizar
  ayuda/changelog y dejar el siguiente paso en la bitácora de continuidad.
- [x] V3D-165 — extraer Three.js al runtime compartido del framework, registrar
  `three` en `CRMAssetLoader`, publicar `CoreThree.load()`, retirar el vendor de
  `modules/` y verificar que el bundle del módulo no embebe la librería.
- [x] V3D-166 — tomar como referencia el ejemplo local `car-example.html` para
  materiales físicos y color de carrocería; persistir el color hexadecimal del
  vehículo desde recepción y aplicarlo al turismo procedural o al nodo GLTF
  `body` cuando exista.
- [ ] V3D-170 — verificar: PHP, manifest, migraciones fresh/legacy MySQL y
  SQLite, persistencia tras swap HTMX, orden entregada bloqueada, fallback sin
  WebGL, teclado, tablet y rendimiento con varias incidencias; ejecutar
  `git diff --check` y `graphify update .` tras modificar código.

## Hecho cuando

- Una orden existente permite marcar motor, ruedas y otras zonas del turismo.
- Cada zona afectada cambia de estado/color y muestra sus incidencias técnicas.
- El técnico puede crear, editar, resolver y eliminar incidencias autorizadas.
- La información sobrevive a recargas HTMX y no rompe piezas, medios, timeline,
  presupuesto, cobro ni órdenes entregadas.
- La vista sigue siendo utilizable sin WebGL; Three.js no se carga globalmente y
  se resuelve solo cuando el visor está disponible.
- La instalación nueva y la actualización de instalaciones existentes funcionan
  en MySQL y SQLite.
- README, changelog y bitácora local reflejan el contrato y el siguiente paso.

## Riesgos y límites

- No se inicia todavía un catálogo de modelos exactos ni diagnóstico automático.
- No se expone información técnica al cliente hasta definir privacidad y
  publicación de incidencias.
- Si el modelo GLB o la carga local supera el presupuesto de rendimiento, el
  primer entregable puede usar una geometría low-poly propia manteniendo los
  mismos `component_key` y contrato de incidencias.
