# Core Capabilities for External Modules

Referencia publica del core para equipos que solo trabajan dentro de `modules/`.

Objetivo:
- explicar que capacidades del CRM pueden consumirse desde modulos;
- fijar contratos semanticos sin exponer implementacion interna del core;
- reducir integraciones inventadas o dependencias ocultas.

## Regla general

- Un modulo no debe tocar el core para "descubrir" una capacidad.
- Si una capacidad se consume, debe declararse en `manifest.json` usando:
  - `depends_on`
  - `suggests`
  - `consumes`
- Si el modulo necesita una integracion que no aparece aqui, debe documentarla en su `README.md` como "capacidad requerida no catalogada".

## Prioridad funcional del CRM

Para equipos externos, esta es la jerarquía conceptual correcta:

1. `clientes` y `prospectos` son el eje principal.
2. `tareas`, `tickets`, `calendario`, `presupuestos`, `contratos`, `facturación` y `correo` orbitan ese eje.
3. un módulo sano amplía el CRM; no compite con sus dominios troncales.

Regla práctica:

- si una entidad del módulo no puede relacionarse con cliente, prospecto o trabajo interno del staff, probablemente necesita mejor modelado.

## Capacidades base

### `crm_core.clients`

Entidad de cliente del CRM.

Un modulo puede asumir:
- existe ficha de cliente;
- existe perfil de cliente accesible por mounts tipo `client.profile.panels`;
- el cliente es una entidad transversal de negocio, no una tabla privada del modulo.

Casos tipicos:
- paneles propios en ficha de cliente;
- vincular pedidos, contratos, expedientes, reservas o incidencias;
- aportar contexto a IA sobre un cliente.

Integraciones relacionadas:
- `client.profile.panels`
- `ai.context.customer`
- `dashboard.widgets`

Regla operativa:
- si el módulo crea valor después de la conversión comercial, normalmente debe colgar de cliente.

Campos de perfil extensibles:
- el core almacena definiciones y valores mediante `CustomFieldService`;
- un módulo debe identificar cada definición con su propio `owner_module_slug` y no alterar definiciones ajenas;
- los campos que deban sobrevivir a `prospect -> client` se declaran en ambas entidades con la misma `field_key` y `settings.transfer_on_conversion=true`;
- datos financieros o identificativos sensibles deben permanecer ocultos de listados, búsquedas y contexto IA salvo contrato de permisos específico.
- para que tu entidad aparezca en la **zona de campos** y se le puedan diseñar campos desde ahí, decláralo con `custom_field_surfaces` en tu `manifest.json`; una entidad no declarada no aparece aunque ya tenga definiciones, y una declarada aparece aunque no tenga ninguna. El contrato completo está en `EXTERNAL_DEV_GUIDE.md` §3.3.
- esa declaración lleva el **permiso que protege tu superficie**: quien gestione los campos de Clientes no gestiona por eso los tuyos.
- si hoy tienes tabla propia de campos personalizados, esa clave es la vía de vuelta al almacén del core: no hacía falta pagarse una tabla, faltaba dónde declararse.
- el almacén del core **agrupa por sección**: cada definición lleva `section_key` (por defecto `general`) y la ficha pinta un encabezado por sección. La etiqueta y el orden —y nada más— de una sección se declaran aparte, en `custom_field_sections`, y son opcionales: una sección existe porque un campo la nombra, y sin fila declarada se muestra con la etiqueta derivada de su clave.
- **la clave sigue siendo única por entidad**, no por sección: `UNIQUE (entity_type, field_key)`. Dos campos con la misma `field_key` en dos secciones distintas **no** conviven, y el segundo se rechaza con mensaje. El motivo no es el índice: el almacén está direccionado por clave en todas sus capas —el `name` del control es `custom_fields[<field_key>]`, y por esa misma clave leen `saveEntityValues()`, `getEntityValues()` y el JSON de `data-custom-fields`—, así que dos definiciones con la misma clave caerían en una sola casilla del POST. Si tu tabla propia permitía repetir clave entre secciones, renómbralas al volver (`datos_superficie`, `valoracion_superficie`).
- el almacén acepta **validación declarativa** por definición, en `validation_json`: `min_length`, `max_length` y `pattern` para `text`, `textarea`, `email`, `tel` y `url`; `min` y `max` para `number` e `integer`. El resto de tipos no admite reglas y declararle una **se rechaza con su motivo** en vez de guardarse sin efecto. Sin `validation_json` no hay ninguna regla, que es como quedan todas las definiciones que ya existían.
- el tipo **`file`** guarda una **referencia a `core_media`**, no una copia: el valor es el `id` de la fila de medios, viaja bajo el mismo `custom_fields[<clave>]` que los demás y el core comprueba que exista antes de escribirlo. El control lo rellena con el selector de Medios que ya existe (`views/partials/media_picker_modal.php`); no hay un segundo sistema de ficheros ni un endpoint nuevo.

### `crm_core.prospects`

Entidad de prospecto/lead del CRM.

Un modulo puede asumir:
- existe ficha de prospecto;
- el prospecto puede convertirse en cliente;
- puede usarse como contexto comercial previo a cliente.

Integraciones relacionadas:
- `ai.context.prospect`
- mounts/paneles de perfil si el modulo los expone

Regla operativa:
- si el flujo es precliente, discovery, cualificación o seguimiento comercial, normalmente debe colgar de prospecto.

Los módulos pueden persistir campos propios en `entity_type=prospect`; el core solo los transfiere al cliente resultante cuando la definición lo autoriza explícitamente.

### `crm_core.tasks`

Sistema nativo de tareas del CRM.

Un modulo puede asumir:
- una tarea real vive en el dominio de tareas del CRM;
- si el modulo necesita trabajo operativo, debe crear o vincular tareas reales, no eventos falsos;
- las tareas soportan estado, prioridad, fechas y asignados.

Semantica importante:
- si una UI del modulo ofrece "crear tarea", esa tarea debe ser una tarea real del CRM;
- no modelar tareas como notas o como eventos de calendario del propio modulo salvo que sea una proyeccion visual.

Integraciones relacionadas:
- `crm_core.tasks`
- `ai.context.customer`
- `ai.context.prospect`

### `crm_core.calendar`

Calendario operativo del CRM.

Un modulo puede asumir:
- el calendario agrega eventos propios y proveedores de modulos;
- un modulo puede aportar eventos al calendario via `calendar.providers`;
- el calendario distingue entre agenda/eventos y tareas reales.

Contrato funcional actual:
- `meeting` y `event` son eventos nativos de agenda;
- `task` debe representar una tarea real del CRM cuando se use como alta operativa;
- `note` no debe usarse como alta rapida de calendario salvo necesidad muy justificada.

Participantes:
- los eventos y reuniones pueden tener participantes internos del CRM;
- los invitados externos por email son un concepto distinto y complementario.

Integraciones relacionadas:
- `calendar.providers`

Buenas prácticas para módulos:

- proyectar hitos reales del módulo en vez de duplicar agenda;
- añadir enlaces útiles al detalle del módulo o a cliente/prospecto;
- no usar el calendario como repositorio de estados.
- el provider debe consultar y devolver exclusivamente eventos que intersecten el rango recibido en `month_start` y `month_end`; nunca debe cargar el histórico completo para filtrarlo en el navegador.
- el calendario operativo muestra por defecto agenda, tareas y proyecciones de módulos. La actividad histórica masiva del CRM se solicita explícitamente desde la interfaz.

### `crm_core.notes`

Sistema nativo de notas del CRM.

Un modulo puede asumir:
- las notas viven como entidad propia del CRM;
- una nota no debe modelarse como evento solo por tener fecha;
- las notas pueden usarse como bitacora, conocimiento operativo o contexto de cliente/prospecto/tarea.

Uso recomendado:
- crear notas reales cuando el objetivo sea registrar conocimiento o comentario;
- no usar notas para simular tareas.

### `crm_core.proposals_budgets`

Dominio comercial de propuestas y presupuestos.

Un modulo puede asumir:
- existen documentos comerciales de propuesta y presupuesto;
- pueden estar asociados a cliente o prospecto;
- el perfil de cliente/prospecto puede mostrar estos artefactos;
- los presupuestos soportan chat interno/comentarios operativos en el core.

Uso recomendado:
- si el modulo necesita presupuestacion propia, primero evaluar si basta con montar sobre este dominio;
- si crea su propio documento, documentar claramente diferencias funcionales.

### `crm_core.contracts`

Dominio de contratos visible para modulos externos.

Un modulo puede asumir:
- existe un modulo `contracts` mantenido como superficie reusable;
- cliente y otros dominios pueden mostrar contratos asociados;
- contratos es una capacidad separada de propuestas/presupuestos, aunque pueda depender de ellos.

Uso recomendado:
- preferir dependencia declarada a `contracts` si el modulo necesita ciclo contractual;
- no duplicar una entidad paralela si basta con montar o extender `contracts`.

### `crm_core.billing`

Facturacion y documentos economicos del CRM.

Un modulo puede asumir:
- existe superficie de facturacion del core;
- cliente/prospecto pueden estar relacionados con facturas y presupuestos;
- un modulo puede necesitar reflejar su operativa economica sobre esta superficie, no duplicarla.

Uso recomendado:
- usar esta capacidad cuando el modulo necesita vincular cobros, ordenes o consumos al ciclo economico global.

### `crm.signatures.core` (experimental)

Capacidad reusable publicada por `modules/firmas_digitales` para crear envelopes,
iniciar una operación, consultar estado, validar integridad, obtener evidencias y
cancelar una operación.

Contrato canónico:
- `PROMPTS/arquitectura/CONTRATO_CORE_FIRMAS.md`

Superficie actual:
- vista técnica `firmas_digitales_core` con acciones `create_envelope`,
  `start_signing`, `get_status`, `validate_signature`, `get_evidence_package` y
  `cancel_envelope`;
- consumidor: declarar `crm.signatures.core` en `consumes` y usar los payloads del
  contrato con `ajax=1`;
- entrada documental: `document_media_id` de un PDF ya registrado en `core_media`;
- proveedor: `simulated`, únicamente para integración y pruebas.

Garantías y límites:
- idempotencia por clave hashada;
- snapshot PDF con hash SHA-256 y referencia a `core_media`;
- eventos encadenados, validación técnica y paquete de evidencias reproducible;
- no custodia claves privadas, no procesa aún callbacks QTSP y no convierte una
  firma gráfica, OTP o simulación en firma avanzada o cualificada;
- perfiles `advanced` y `qualified`, correo/móvil públicos y proveedores reales
  requieren adaptadores y revisión específica antes de producción.

### `crm_core.notifications`

Notificaciones internas del CRM.

Un modulo puede asumir:
- existe runtime de notificaciones internas;
- es preferible emitir feedback y alertas por los canales del core antes que inventar toasters aislados.

Uso recomendado:
- avisos operativos;
- notificaciones a staff;
- estados asincronos de acciones de modulo.

Contrato público mínimo:

```php
core_notify(?int $userId, string $message, string $type = 'info', ?string $href = null, array $meta = []): void
```

Semántica:

- `userId`: destinatario interno;
- `message`: texto breve y accionable;
- `type`: severidad visual (`info`, `success`, `warning`, `error`);
- `href`: destino para actuar;
- `meta`: contexto semántico ligero para enriquecer el evento.

Entrega por correo:

- `meta['delivery'] = 'urgent'` añade un email SMTP transaccional directo al destinatario concreto y registra su resultado en `notification_deliveries`;
- el valor por defecto es `in_app`;
- para varios integrantes usar `core_notif_push_users(...)`, que aplica `urgent` por defecto; pasar `in_app` solo para actividad no accionable;
- no usar cron, workers ni una cola local para estos avisos.

Regla:
- si el módulo menciona, asigna o bloquea a un miembro del equipo, debe preferir este canal común frente a soluciones aisladas.

### `crm_core.ai.context`

Superficie de contexto para IA agéntica.

Un modulo puede asumir:
- el core puede solicitar bloques de contexto para cliente, prospecto, ticket u otros anchors disponibles;
- un modulo puede enriquecer ese contexto mediante hooks bien declarados;
- la IA consumidora no tiene por qué conocer tablas ni internals del modulo: el bloque debe ser autosuficiente.

Anchors observados de forma estable:
- `ai.context.customer`
- `ai.context.prospect`
- `ai.context.ticket`

Regla:
- un bloque IA debe devolver contexto util de negocio, no dumping de columnas.

### `crm_core.mail_runtime`

Runtime de correo del CRM.

Un modulo puede asumir:
- el correo no es solo SMTP saliente;
- el CRM evoluciona hacia un runtime de comunicaciones con SMTP, IMAP, hilos y operativa agéntica;
- un modulo no debe pedir credenciales remotas ni gestionar correo "por libre" si puede integrarse con la capa comun.

Uso recomendado:
- campañas, notificaciones, respuestas operativas, hilos de seguimiento o ingestiones;
- documentar si el modulo necesita salida, entrada o ambas.

Ver tambien:
- `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`

## Capacidades de runtime UI

Capacidades ya reutilizables en shell staff:
- `core.ui.pine`
- `core.ui.table_toolbar`
- `core.geo.leaflet` (bajo demanda: `await CRMAssetLoader.load('geo')` antes de usar `CoreGeoMap` o `L`)
- `core.qr`
- `core.visual.three` (bajo demanda: `await CRMAssetLoader.load('three')` y después `await CoreThree.load()`)

Referencia:
- `modules/STACK_CORE_UI.md`

## Assets diferibles de la shell staff

Declarar una capacidad en el manifiesto no inyecta vendors globales. Las vistas deben preferir los wrappers del core; si usan una API raw, deben esperar el asset indicado.

| Necesidad | Wrapper preferido | Asset raw bajo demanda |
|---|---|---|
| Editor rico | `CoreRichEditor.createEditor()` | `editorjs` |
| Uploads | `CoreFilePond.mount()` | `filepond` |
| Select de catálogo | `CoreSelect.mount()` sobre `<select>`; motor native o PineUI buscable según el catálogo | `assets/css/core-pines.css` para el motor PineUI |
| Fechas | `CoreDatepicker.mount()` | `flatpickr` |
| Máscaras | `CoreMask.mount()` | `imask` |
| Gráficas avanzadas | `CRMECharts` / `data-crm-chart="echarts"` | `echarts` |
| Grid editable | — | `gridstack` |
| Mapas | `CoreGeoMap` | `geo` |
| Escenas 3D especializadas | `CoreThree.load()` | `three` |
| Animación | `CoreMotion` | `motion` |
| Celebración | `CoreConfetti` | `confetti` |

Para un asset raw: `await window.CRMAssetLoader.load('<asset>')`. El loader deduplica solicitudes y carga estilos/scripts en el orden requerido. `CoreThree` es el contrato compartido para escenas 3D y mantiene Three.js local en el core; un módulo aporta solo su renderer de dominio. `Tagify` y `Lucide` siguen globales actualmente. Apache ECharts mediante `CRMECharts` es el único contrato de gráficas disponible.

## Capacidades de shell y experiencia

Un módulo staff puede asumir:

- navegación parcial HTMX;
- shell SPA progresivo;
- wrappers JS del core para selects, máscaras, editores, uploads, animación y feedback;
- soporte PWA y push gestionado por el runtime común.

Un módulo no debe asumir:

- control del shell global;
- recarga completa por cada interacción;
- permiso para registrar service workers propios;
- acceso a internals privados del core para "forzar" integración.

## Capacidades de proyeccion publica

Un modulo puede exponer:
- `public_endpoints`
- `public_alias`
- iframes publicos
- webhooks propios

Pero debe seguir estas reglas:
- contrato publico canonico via `router.php?public_alias=<alias>`;
- autenticacion o firma propia cuando aplique;
- no usar acciones staff como endpoints publicos.

## Lo que no debe asumir un modulo

- no debe asumir acceso a `PROMPTS/`;
- no debe asumir visibilidad de `src/` del core;
- no debe inferir contratos por nombres de tablas;
- no debe depender de hacks locales fuera de `modules/<slug>/`.

## Recomendacion de lectura

1. `modules/README.md`
2. `modules/EXTERNAL_DEV_GUIDE.md`
3. `modules/HOOKS_AND_MOUNTS_CATALOG.md`
4. `modules/AI_AGENTIC_RUNTIME.md`
5. `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`
