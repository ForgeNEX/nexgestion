# Módulos de NEXGestión

Guía de entrada para desarrolladores externos que crean módulos sin tocar el core.

## Entrada canónica para agentes MCP

Un agente conectado al MCP del tenant debe empezar por `resources/list` y
`list_contracts`. Las URIs siguientes son el SDK público versionado; este árbol
Markdown se conserva como índice distribuible compatible, no como permiso para
inferir rutas, código o reglas privadas del core.

| Recurso MCP | Documento compatible |
| --- | --- |
| `crm://developer/guides/overview` | Este índice |
| `crm://developer/guides/agent-start` | `modules/INICIAR_IA.md` |
| `crm://developer/guides/integration` | `modules/EXTERNAL_DEV_GUIDE.md` |
| `crm://developer/guides/ui-stack` | `modules/STACK_CORE_UI.md` |
| `crm://developer/guides/core-capabilities` | `modules/CORE_CAPABILITIES.md` |
| `crm://developer/guides/module-api` | `modules/CONTRATO_MODULE_API.md` |
| `crm://developer/guides/mcp-connection` | `modules/MCP_DEVELOPER_GUIDE.md` |
| `crm://developer/guides/erp-data` | `modules/ERP_DATA_CONTRACT.md` |
| `crm://developer/guides/hooks-and-mounts` | `modules/HOOKS_AND_MOUNTS_CATALOG.md` |
| `crm://developer/guides/agent-runtime` | `modules/AI_AGENTIC_RUNTIME.md` |
| `crm://developer/guides/communications` | `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md` |
| `crm://developer/guides/ux-animation` | `modules/UX_ANIMATION_MAP.md` |
| `crm://developer/guides/media` | `modules/README_MEDIOS.md` |
| `crm://developer/guides/packaging` | `modules/MCP_MODULE_PACKAGING.md` |

## Empieza aquí

- Prompt corto listo para pegar en otra IA: `modules/INICIAR_IA.txt`
- Punto de arranque único para IA externa: `modules/INICIAR_IA.md`
- Guía principal: `modules/EXTERNAL_DEV_GUIDE.md`
- Conexión para agentes MCP sin acceso al host: `modules/MCP_DEVELOPER_GUIDE.md`
- Capacidades publicas del core para modulos: `modules/CORE_CAPABILITIES.md`
- Contrato de ownership y mutación de datos ERP: `modules/ERP_DATA_CONTRACT.md`
- Catalogo de hooks y mounts: `modules/HOOKS_AND_MOUNTS_CATALOG.md`
- Runtime IA agéntico visible para modulos: `modules/AI_AGENTIC_RUNTIME.md`
- Contrato de correo y comunicaciones: `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`
- Stack UI del core y cómo reutilizarlo: `modules/STACK_CORE_UI.md`
  - Incluye iconografía Lucide autoalojada (`core-icons` + helper `core_icon_attrs`).
  - Incluye el contrato publicable de adopción UIX por familia
    (`adopted`, `compatible`, `legacy`, `exception`).
- Mapa UX (animaciones por módulo/pantalla): `modules/UX_ANIMATION_MAP.md`
- Esqueleto que se copia para arrancar un módulo: `modules/_plantilla/`
- Catálogo de toda la superficie que un manifiesto puede declarar: `modules/modulo-prueba/`
- Medios/archivos del core: `modules/README_MEDIOS.md`

## Las dos referencias, y por qué no compiten

- **`modules/_plantilla/`** responde *cómo se escribe un módulo hoy*: una entidad
  con listado, alta y edición, escrita entera con las primitivas del core, con
  guard, SQL por motor, trinquete propio y prueba de recorrido. Es lo que se
  copia (`cp -r modules/_plantilla modules/mi_modulo`).
- **`modules/modulo-prueba/`** responde *qué puede declarar un módulo*: recorre
  toda la superficie del manifiesto —vistas, acciones, `public_endpoints`,
  mounts, hooks IA, `integration_points`, calendario, widgets—. Se lee para
  copiar la pieza concreta que falte.

**Ningún otro módulo del catálogo es ejemplo de UI**: ninguno de los 86 usa las
primitivas del core. Se leen para entender un dominio, nunca para copiar
marcado.

## Reglas no negociables

- Todo vive dentro de `modules/<slug>/`.
- `modules/` no admite PHP ejecutable compartido. No crear `modules/router.php`, `modules/<slug>/router.php`, proxies, dispatchers ni front controllers: el core despacha únicamente lo declarado en el manifiesto.
- `modules/db.php` es un harness legado de preview y no forma parte del contrato de módulos; no debe consumirse ni extenderse en código nuevo.
- No tocar `router.php`, `admin.php` ni `src/*` para que un módulo funcione.
- No usar rutas legacy `?module=<slug>`; usar siempre:
  - `router.php?view=<view_id>`
  - `router.php?view=<view_id>&action=<action_id>`
- No exponer URLs directas tipo `modules/<slug>/public/*.php` como contrato externo.
- Reutilizar el stack UI del core antes de agregar librerías nuevas.
- Declarar en el README del módulo la adopción UIX de vistas staff y sus
  excepciones antes de crear variantes locales de hero, tabla, selector, modal,
  toolbar, estado, badge o KPI.
- No asumir vendors globales: las dependencias diferibles se solicitan desde la vista mediante `CRMAssetLoader`. Consultar la matriz `modules/CORE_CAPABILITIES.md#assets-diferibles-de-la-shell-staff`; para mapas, declarar `core.geo.leaflet` y esperar `CRMAssetLoader.load('geo')`.
- Si el módulo crea `actions/*.php` staff, debe incluir guard común local alineado con el core real.
- `public_endpoints`, webhooks y callbacks no se mezclan con actions staff: deben declarar autenticación o firma propia.
- Si un `public/*.php` acepta formularios o mutaciones desde navegador, debe exigir `Same-Origin` en `POST/PUT/PATCH/DELETE` con el helper del core y no quedar abierto a envíos cruzados.
- Un `public/*.php` no debe depender implícitamente de entrar por `router.php` para tener bootstrap básico: si necesita `db.php` o `helpers.php`, debe cargarlos de forma segura por sí mismo.
- Un módulo no puede reclamar aliases reservados del core como `api/v1`, `api/openapi.php`, `api/docs.php`, `portal` o `admin`.
- No crear carpetas wrapper en raíz tipo `/<alias>/index.php` para exponer un módulo; el contrato canónico es `router.php?public_alias=<alias>` y, si existe URL bonita, debe venir del rewrite del servidor.
- Las rutas del manifiesto son relativas a su superficie: `views[].file`→`views/`, `actions[].file`→`actions/`, `mounts[].file`→`mounts/`, `hooks[].file`→`hooks/`. No duplicar el prefijo ni usar `..`.
- **`public_endpoints[].file` es la excepción y va al revés: debe empezar por `public/`** (`"file": "public/landing.php"`). Su ruta se resuelve contra la raíz del módulo; sin ese prefijo el core descarta el endpoint en silencio.
- El `id` de una vista y la clave de permiso de una acción sólo admiten `[a-z_]`: con dígitos, la vista devuelve HTTP 400 en cada petición y la acción queda denegada para siempre. `views[].permissions` vacío descarta la vista, y un módulo sin ninguna vista válida desaparece del CRM sin log. Detalle en `modules/EXTERNAL_DEV_GUIDE.md`, sección 3.1.
- La piel de botones, campos, insignias y seleccionables sale de las primitivas del core (`ui_button_classes()`, `ui_field_classes()`, `ui_badge_classes()`, `ui_selectable_classes()`) y de los parciales `core_form_field.php` / `core_action.php` / `module_hero.php`, nunca de utilidades escritas a mano ni de matices de la paleta de Tailwind. Contrato en `modules/STACK_CORE_UI.md`.
- El campo tiene cuatro ejes: `ui_field_classes($variant, $size, $width, $family)`. Migrar campos ya escritos a mano tiene sus propias reglas —poner la clase no basta si una hoja propia le sigue decidiendo la caja—: `modules/STACK_CORE_UI.md#migrar-un-campo-escrito-a-mano`.

## Estructura mínima

```text
modules/<slug>/
├── manifest.json
├── views/
├── actions/
├── mounts/                       (opcional)
└── db/                           (si hay persistencia propia)
```

## Contrato comercial del manifest

Los módulos internos declaran su oferta por tenant en `billing`. El precio se expresa
en céntimos, no incluye IVA y actualmente es de pago único:

```json
"billing": {
  "sale_enabled": true,
  "type": "one_time",
  "amount_cents": 4900,
  "currency": "EUR",
  "channels": ["direct", "partner"],
  "developer_share_percent": 0
}
```

`sale_enabled: false` conserva el precio previsto pero lo mantiene fuera del catálogo
publicable hasta validarlo. Los costes de terceros —por ejemplo IA, WhatsApp, telefonía
o APIs— no se incluyen en este importe.

## Flujo operativo corto

1. Crear carpeta y `manifest.json`.
2. Crear `views` y `actions`.
3. Instalar/activar en `Configuración > Módulos`. En el CRM local `MODULES_COMMERCIAL_MODE=development` mantiene todos los módulos disponibles para pruebas. Los tenants Docker usan `production`: sólo los módulos internos incluidos en `MODULES_ALLOWED` se pueden instalar o activar. Los módulos ZIP/Labs quedan en `modules_custom` y no se restringen.
4. Asignar permisos por grupo.
5. Validar con:
   - `php -l`
   - `php scripts/validate_module_manifests.php` — incluye el **trinquete de conformidad de UI** (ver abajo): un paquete nuevo con marcado a mano lo pone rojo
   - `php scripts/audit_public_endpoints.php`
   - `php scripts/audit_public_aliases.php`
   - `php scripts/audit_public_dispatchers.php`
   - `php scripts/audit_external_surfaces.php` si también se tocaron endpoints públicos del core fuera del módulo

## Trinquete de conformidad de UI

`modules/` arrastra hoy **24.893 desvíos de las primitivas de UI del core repartidos en 79 de los 82 paquetes**. Nadie va a migrar eso de golpe, y exigirlo hoy sería levantar un muro delante de quien está trabajando en esos paquetes ahora mismo. Lo que sí se exige es **que no crezca**.

La cifra de cada paquete está grabada en `scripts/module_ui_primitives_baseline.json`, versionada y legible. Es un techo por paquete, no un objetivo.

### Los comandos

```bash
# Censo: la tabla de los 82 paquetes por tipo de desvío.
php scripts/audit_module_ui_primitives.php

# Detalle de un paquete, con fichero y línea de cada desvío.
php scripts/audit_module_ui_primitives.php <slug>
php scripts/audit_module_ui_primitives.php <slug> --all     # volcado completo

# La puerta: compara contra la línea base y sale 1 si algo empeora.
php scripts/audit_module_ui_primitives.php --linea-base

# Actualizar la línea base. Es el ÚNICO gesto que la mueve.
php scripts/audit_module_ui_primitives.php --escribir-linea-base
```

Y la puerta ya está enchufada al validador que se ejecuta al cerrar un módulo:

```bash
php scripts/validate_module_manifests.php
```

### Qué pasa y a quién

| Situación | Qué hace la puerta |
| --- | --- |
| Paquete que ya está en la línea base y no ha empeorado | **aviso**, no bloquea. Puedes seguir trabajando con tu deuda actual. |
| Paquete que **empeora** (más desvíos que su techo) | **error** |
| Paquete **nuevo** con un solo desvío | **error**. Lo que no figura en la línea base arranca con techo cero. |
| Paquete que **mejora** | **aviso**: baja su techo con `--escribir-linea-base`. La línea base no baja sola. |
| Paquete borrado o renombrado | **aviso** de fila huérfana; se retira con `--escribir-linea-base`. Un renombrado se lee como borrado + estreno, así que el nombre nuevo arranca con techo cero. |

### Qué se compara

Dos cifras por paquete, no las siete:

- **`total`**, la suma de los siete tipos. Por total y no tipo a tipo porque migrar **convierte** unos tipos en otros —recolocar un chip a mano como campo mueve el desvío de `insignia` a `campo`— y un trinquete por tipo se pondría rojo en mitad de una mejora. El desglose por tipo se graba igual, porque es la evidencia que se lee; lo que no se hace es exigirlo casilla a casilla.
- **`roto`**, `script` + `interpolacion`. Éstos no son estética: una primitiva sin imprimir dentro de un `<script>` revienta el bloque entero con un `ReferenceError`, y una clase compuesta por interpolación no llega a existir en el CSS y deja el elemento sin piel y **sin ningún error visible**. Llevan techo propio para que no se puedan cambiar por un desvío cosmético.

### Subir un techo se escribe

Bajar un techo (un paquete que mejora) no pide nada. **Subirlo exige un motivo, y el motivo queda grabado en el fichero:**

```bash
php scripts/audit_module_ui_primitives.php --escribir-linea-base \
  --motivo="rediseño del listado de X; se migra a primitivas en el lote siguiente"
```

Sin `--motivo` el comando se rechaza y el fichero queda intacto. Así la deuda que se acepta queda escrita y versionada en `deuda_aceptada`, en vez de colarse como un `-1 +1` en un diff.

### Dónde se ejecuta hoy

**A mano, y sólo a mano.** Este repositorio no tiene integración continua (`.github/`, `.gitlab-ci.yml`, `Makefile` no existen) y los dos únicos ganchos de git instalados (`post-commit`, `post-checkout`) son de Graphify. La puerta existe, pero nadie la cruza si no la llama:

```bash
composer guard:modulos   # validador de manifiestos (con el trinquete de UI) + su guarda
```

Para que se cruce sola, ese comando es el que hay que colgar de un `pre-commit` o del primer paso de una CI cuando la haya. Cuesta ~1,3 s sobre los 82 paquetes, así que cabe en un `pre-commit` sin molestar.

La guarda de todo esto es `php tests/module_ui_primitives_ratchet_test.php` (`composer test:modulos:ui-trinquete`).

## Nota

Este README y los archivos enlazados arriba son autosuficientes para desarrollo externo de módulos. La documentación interna de plataforma puede ampliar contexto, pero un módulo no debe depender de ella para que otro desarrollador pueda instalarlo, entenderlo o extenderlo.

## Foto funcional del core relevante para modulos

Hoy, un modulo externo debe asumir al menos estas superficies:
- clientes y prospectos como entidades transversales;
- tareas reales del CRM para trabajo operativo;
- calendario como agenda/proyeccion, no como sustituto de tareas o notas;
- propuestas, presupuestos y contratos como dominios reutilizables;
- correo como runtime comun de comunicaciones;
- contexto IA via hooks `ai.context.*`.

Referencia detallada:
- `modules/CORE_CAPABILITIES.md`

## Documentacion local del modulo

Para módulos externos u opcionales, la continuidad no debe vivir en la bitácora global del CRM salvo impacto transversal.

Estructura recomendada dentro de `modules/<slug>/`:

```text
modules/<slug>/
├── README.md        # estado técnico estable del módulo
├── CHANGELOG.md     # hitos y cambios del módulo
└── BITACORA.md      # continuidad inmediata del módulo, si hace falta
```

Regla:
- si el cambio solo importa al volver a trabajar en ese módulo, documentarlo aquí;
- solo subir a `PROMPTS/*` lo que afecte a contratos compartidos, auth, portal, pagos, mounts globales o arquitectura del core.
- si cambia una vista, acción, endpoint público, permiso, manifest, migración, entidad, integración core o procedimiento útil para otro desarrollador, actualizar en el mismo cambio el `README.md` y/o `CHANGELOG.md` local correspondiente.
