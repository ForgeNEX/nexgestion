# Barrido UIX v2 de Energia

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Falta solo `UIX-500B`, y no es
> una formalidad.
> Evidencia: `modules/energia/tools/uix_v2_contract_test.php` (268 lineas) enumera
> NOMINALMENTE 17 selects PineUI de catalogo extenso (:100-114) y 24 selects nativos
> compactos (:121-141), exige la anatomia de modal prohibiendo `__content` (:180-205),
> aserta los tabs (:208-231), la matriz Fibra/Electricidad/Gas con el listener en `form`
> y no en `root` (:233-262) y el alta inline de Gerencias (:264). Las excepciones de
> CoreList (`panel.php`, `table.php`, renovaciones/vencimientos) estaban escritas en el
> plan ANTES de la auditoria y coinciden con el arbol.
> FALTA:
> - `UIX-500B`: los dos smokes anteriores encontraron defectos reales (recorte de modales,
>   `grid` anulando `hidden`, secciones electricas y de gas visibles para todo suministro).
>   El historico dice que este smoke destapa cosas. NO EVALUABLE sin la app corriendo.
> - Deuda medible que el test no prohibe: 21 apariciones de paleta fisica en
>   `contract_detail.php` y 43 en `liquidacion_detalle.php`.
> - Tres de las cuatro vistas que bloquean el cierre de `core-pines-tabs` en el core
>   son de este modulo.
> SIGUIENTE PASO EXACTO: repetir el smoke autenticado en el orden que fija el propio plan:
> tabs de Crear comercializadora, matriz Fibra/Electricidad/Gas de Nueva Tarifa,
> Nueva Gerencia, y despues Contrato/Expediente, Estados, Desbloqueos y Liquidaciones.
<!-- /auditoria-planes -->

## Objetivo

Actualizar las superficies staff de `modules/energia` para consumir las primitives
UI vigentes del framework sin cambiar rutas, permisos, datos, acciones, payloads ni
semantica HTMX.

## Alcance y limites

- Escritura funcional limitada a `modules/energia/views/`,
  `modules/energia/mounts/`, pruebas focales en `modules/energia/tools/` y la
  expectativa UI obsoleta de `tests/energia_catalog_contract_test.php`.
- Documentacion estable y continuidad en `modules/energia/README.md`,
  `CHANGELOG.md` y `BITACORA.md`.
- Se reutilizan `module_hero.php`, CoreList/CoreTable, CoreSelect nativo,
  CorePines, CoreFloatingView y atributos semanticos Theme V2.
- Quedan fuera core, router, actions, manifest, esquema, migraciones y cambios de
  producto.
- Se preservan nombres de campos, permisos, URLs, filtros, paginacion, respuestas,
  `HX-Target`, `HX-Retarget`, `HX-Reswap` y `HX-Push-Url`.

## Bloques

- [x] UIX-100: inventariar cada vista y clasificar `reutilizar`, `componer`,
  `mantener` o `excepcion` para hero, listados, selects, overlays y tema.
- [x] UIX-200: normalizar shell, heroes, navegacion contextual, estados y acentos
  Theme V2 en las superficies de entrada.
- [x] UIX-300: migrar selects cortos/dependientes al motor nativo y reemplazar
  modales locales por CorePines, conservando formularios y HTMX.
- [x] UIX-400: adoptar CoreList/CoreTable en bandejas operativas sin mover SQL,
  permisos, filtros, paginacion ni renderizadores de dominio; las excepciones
  incompatibles con el compositor v2 quedan declaradas abajo.
- [x] UIX-500A: revisar por contrato formularios, expediente, liquidaciones,
  mounts y estados
  responsive, vacios, loading, foco y reduccion de movimiento.
- [ ] UIX-500B: ejecutar smoke visual autenticado en escritorio y móvil.
- [x] UIX-600: ejecutar contratos, lint, auditoria UI, `git diff --check`, actualizar
  documentacion local y regenerar Graphify.

## Terminado cuando

- No quedan overlays vanilla sin excepcion documentada.
- Todo select aplicable usa `CoreSelect` con motor nativo y montaje HTMX-safe.
- Las vistas de menu tienen un unico hero compartido.
- Las bandejas operativas usan la composicion CoreList/CoreTable adecuada.
- Estados, badges, KPI e indicadores expresan intencion mediante Theme V2.
- La prueba focal y las regresiones relacionadas pasan; los smokes no ejecutados
  quedan declarados con su siguiente paso exacto.

## Excepciones preservadas

- `panel.php` + `table.php` conservan el adaptador CoreList v1 porque la bandeja
  carga su fragmento autorizado con `hx-trigger="load"` y `outerHTML`; migrarla
  al compositor completo exige una fase propia de consulta, URL y preferencias.
- `renovaciones.php` y `vencimientos.php` conservan sus colas paginadas y tablas
  semanticas Theme V2: sus filtros actuales aplican HTMX sin `HX-Push-Url` y, en
  Vencimientos, de forma automática. El compositor v2 actual cambiaría ambas
  semánticas.
- `contract_detail.php` mantiene la cabecera de entidad y tabs Alpine locales;
  los cuatro diálogos, sus selects y su foco sí pasan a CorePines/CoreSelect.
- `calculadora.php` y `calendar.php` mantienen la excepción de hero cuando se
  renderizan dentro de CoreFloatingView.

## Siguiente decision

Los primeros smokes de UIX-500B detectaron recorte y ausencia de scroll en los
modales de Catálogos. Un smoke posterior confirmó que el runtime de tabs sí se
montaba, pero `grid` anulaba visualmente `hidden` y las clases activas estaban
codificadas en el consumidor. La composición quedó corregida con `core-pines-modal__form`,
`core-pines-modal__body` y `core-pines-modal__footer` en todos los formularios
modales; los diálogos de lectura usan también el cuerpo desplazable y la prueba
focal cubre ya este contrato. CorePines garantiza que sus paneles `hidden` no
sean reabiertos por utilidades de display y los tres catálogos usan sus clases
canónicas; la regresión ejecutable cubre el cambio de panel. Comercializadoras
y Tarifas remontan sus tabs al abrir y el alta inline de Gerencias pasa al modal
compartido. El smoke de Tarifas detectó también secciones eléctricas y de gas
visibles para todos los suministros; ahora cada ficha muestra y persiste sólo el
bloque técnico aplicable, manteniendo condiciones generales y datos avanzados
para Fibra, Móvil, Alarmas y CAEs. Repetir el smoke autenticado, primero en los
tabs de Crear comercializadora, la matriz Fibra/Electricidad/Gas de Nueva Tarifa
y Nueva Gerencia, y
después en Contrato/Expediente, Estados, Desbloqueos y Liquidaciones. Si queda limpio,
marcar UIX-500B y archivar este plan. La migración de la bandeja principal a
CoreList v2 será otra fase sólo si se aprueba cambiar su composición lazy sin
alterar la URL visible.

## Matriz UIX-100

| Superficies | Hero | Listado | Select | Overlay | Decision |
| --- | --- | --- | --- | --- | --- |
| `panel`, `table`, `kanban` | compartido en `panel` | bandeja operativa existente | nativo | estados | componer CoreList/CoreTable sin mover consulta ni HTMX |
| `form`, `contract_detail` | cabecera local | expediente/formulario | nativo | cliente, estado, incidencias, etiquetas | migrar cabecera y CorePines conservando Alpine local |
| `comercializadoras`, `tarifas`, `comisiones` | compartido | tarjetas de catalogo | nativo | cinco dialogos | migrar tabs, tema y CorePines |
| `liquidaciones`, `liquidacion_detalle` | compartido o cabecera de expediente | tablas operativas | nativo | sin overlay local | componer CoreTable y tema sin alterar calculo |
| `desbloqueos`, `renovaciones`, `vencimientos` | compartido | colas paginadas | nativo | sin overlay local | componer CoreTable/CoreList por cola |
| `estados`, `gerencias`, `admin` | compartido | catalogos auxiliares | nativo | sin overlay local | mantener formularios; normalizar tabla y tema |
| `operaciones`, `informes` | compartido | informes estaticos | nativo | sin overlay local | CoreTable para datos y Theme v2 para KPI |
| `calculadora`, `calendar` | compartido salvo mount flotante | no aplica | nativo | CoreFloatingView | mantener excepcion de hero en modo flotante |
| `mounts/*` | no aplica | fragmentos host | no aplica | no aplica | mantener sin hero ni chrome duplicado |
