# Configuración: una zona navegable y sin dialecto propio

Estado: activo · Inicio 2026-09-19 · Encargo del usuario: «ajustes fáciles de
navegar, con buscador interno, agrupados, con iconografía y tipografía de SaaS
corporativo, y lo mínimo hardcodeado; reutilizar primitivas compartidas.
Sin dañar nada, aunque haya que mover cosas».

## La medida, tomada antes de tocar (2026-09-19)

17 vistas, **16.354 líneas**. Dos se llevan la mitad: `triggers` (4.751) y
`api` (3.628).

**El hardcodeo NO son literales de color** —casi no hay— sino tres mecanismos:

| mecanismo | Configuración | resto de `views/` |
| --- | --- | --- |
| `style="color:…"` en línea | **218** | 3 |
| `bg-white/70\|80\|90` | **115** | 112 |
| tarjeta propia `crm_config_ui_stat_card()` | **55 usos** | — |
| CoreKpiCard, la primitiva equivalente | **0 usos** | dashboard, topbar, campañas, mini-dashboard |

1. Un estilo en línea gana a CUALQUIER regla: esos 218 no los puede tocar ni
   una primitiva, ni el tema, ni una variante oscura. Es adopción imposible
   por construcción, no por olvido.
2. `bg-white` es blanco literal: esas tarjetas seguirán blancas en modo
   oscuro.
3. La zona se construyó una tarjeta y un tooltip paralelos -87 usos- mientras
   la primitiva equivalente existía y la usaba el resto del CRM.

Geometría propia añadida: 45 `rounded-[1.5rem]`, 17 `rounded-[1.75rem]`,
sombras escritas a mano.

**Navegación**: lista PLANA de 21 entradas, sin grupos, sin iconos y sin
buscador; en modo compacto cada sección se reduce a su inicial. Cuatro de las
21 no son ajustes: `Usuarios`, `Grupos`, `Módulos` y `Etiquetas` son vistas de
15 líneas que incrustan otra zona del CRM cambiando su target HTMX.

**Densidad**: `configuracion_general.php` son 1.114 líneas, UN formulario y
CERO títulos. `configuracion_api.php` son 3.628 líneas con 18 títulos y 22
formularios en una sola página, donde conviven API Keys, webhooks de entrada,
salud del worker, cuotas y la conexión de agentes MCP.

**Vocabulario**: 34 de 265 etiquetas visibles (13 %) llevan jerga técnica
-`Slug`, `Policy de confirmación JSON`, `Inbound Webhooks (entrada)`-,
concentrada en `agentes` y `api`. Tres tooltips nombran tablas y columnas de
la base de datos (`custom_field_definitions`, `schema_json`, `entity_type`).

## Lo que este plan NO hace

- No reescribe `configuracion_triggers.php` ni el constructor visual: es otro
  plan y ya tiene su escalón de primitiva.
- No cambia rutas, permisos, endpoints, payloads ni contratos HTMX. Mover una
  sección significa moverla de SITIO EN EL MENÚ, no de URL.
- No inventa un sistema de diseño: la iconografía sale de `core_icon_attrs()`
  y los grupos siguen la forma de `ClickupSidebarCatalog`, que ya resuelve lo
  mismo para el shell.

## Lotes

### CFG-010 — Los estilos en línea pasan a utilidades  ✔ 2026-09-19

231 `style="color:var(--color-secondary)"` y equivalentes pasan a
`text-secondary`, `text-primary` y `bg-tertiary`. Mismo píxel; la diferencia
es que a partir de aquí una primitiva PUEDE alcanzarlos.

Y en cuanto pudo, alcanzó: al dejar de estar el color en línea, la guarda del
botón vio de golpe **15 botones primarios escritos a mano** que llevaban ahí
desde siempre y que ningún barrido podía detectar, porque su color no estaba
en el atributo `class`. Los quince migran a `ui_button_classes('primary')` en
el mismo lote. Dos `<span>` mas anulaban con estilo en línea el color que les
daba `ui_badge_classes()`: adopción falsa de manual, y se retira la anulación.

Quedan cinco estilos en línea, todos con valor calculado en PHP -las muestras
del estudio de temas y el semáforo de integraciones-: ahí el estilo ES el
dato, no la piel.

### CFG-020 — Las tarjetas dejan de ser blancas  ✔ 2026-09-20

117 `bg-white/*` pasan a `bg-surface/*`, que en el tema publicado resuelve al
mismo `#FFFFFF`: mismo píxel hoy, y el tema oscuro llega mañana. La sombra
literal de la tarjeta -`rgba(15,23,42,0.32)`- pasa a `shadow-sm`. Y el nodo
del constructor de disparadores deja de pintar su caja en `#fff`: sus campos
ya seguían al tema desde el escalón `node` y su contenedor no.

La GEOMETRÍA se queda -radio y relleno propios-: moverla sería un cambio
visible que este lote no pidió.

**LA DELEGACIÓN EN CoreKpiCard NO CABE TODAVÍA, y es un hallazgo del lote.**
Medido: las 55 llamadas a `crm_config_ui_stat_card()` pasan las 55 una línea
`meta`, y CoreKpiCard no tiene campo para ella -sus campos son `id`, `label`,
`value`, `unit`, `tone`, `trend`, `surface`, `href` y `hx`-. Cuatro además
piden densidad compacta, que tampoco existe. Delegar hoy significaría PERDER
la tercera línea en 55 tarjetas. Se separa en su propio lote.

### CFG-021 — CoreKpiCard absorbe la tarjeta de ajustes  ✔ 2026-09-20

La primitiva gana tres capacidades, las tres OPT-IN: `hint` -tercera línea sin
tendencia-, `density` y `emphasis` -el valor toma el acento-. Sin declararlas,
la tarjeta del dashboard rinde byte a byte como antes.

El segundo frente estaba bien visto y se midió: el acento era una CLASE y el
`tone` es semántico. La traducción conserva el color exacto porque los tokens
coinciden -`info` resuelve a `action.primary`, que ES `--color-tertiary`- y
son sólo cuatro:

    text-primary      ->  sin acento, el valor ya es content-primary
    text-tertiary     ->  tone info + emphasis
    text-secondary    ->  tone neutral + emphasis
    text-emerald-700  ->  tone success + emphasis

Y la migración NO toca las 55 llamadas: `crm_config_ui_stat_card()` conserva
su firma y se convierte en ADAPTADOR. Deja de pintar -se va su caja, su
sombra y sus tres tamaños- y pasa a incluir la primitiva. La duplicación
desaparece sin tocar una sola vista.

### CFG-030 — El catálogo de secciones: grupos, iconos y orden  ✔ 2026-09-19

La lista plana pasa a un catálogo declarado -`src/UI/` como el del shell- con
grupo, icono, orden y descripción corta. Grupos propuestos:

    Tu empresa      General · Correo · Facturación · Pagos · Portal clientes
    Operación       Campos · Automatizaciones · Papelera · Solicitudes RGPD
    Apariencia      Temas · Barra lateral
    Equipo          Usuarios · Grupos · Seguridad · Auditoría
    Desarrollo      API & Webhooks · Agentes IA · Módulos

Las tres piezas que el usuario señaló como dispersas -Agentes IA, MCP y APIs-
quedan en el MISMO grupo y contiguas; MCP ya vive dentro de API y conexiones,
y la palabra «mcp» lleva a las DOS secciones que lo tratan.

Entregado en `src/UI/AdminSettingsCatalog.php`, con la misma forma que
`ClickupSidebarCatalog`: el catálogo declara datos -grupo, icono, resumen y
palabras- y la vista sigue siendo dueña del marcado, del activo y de HTMX. El
partial conserva la lista plana para el drawer móvil y publica además la
agrupada, así que `views/sidebar_admin_menu.php` no se entera.

En compacto manda ahora el ICONO: la columna de iniciales no se leía -«C» era
Campos y «C» era Correo-, y el nombre sigue llegando por `title` y por el
lector de pantalla.

### CFG-040 — Buscador interno  ✔ 2026-09-19

Un campo que filtra secciones por nombre, grupo, resumen y palabras clave del
catálogo, en el cliente y sin tocar el enrutado. Normaliza acentos -quien
escribe «auditoria» encuentra «Auditoría»- y un grupo sin resultados se oculta
entero para no dejar cabeceras huérfanas. Escape limpia la búsqueda.

La prueba fija lo que de verdad importa: que «webhook», «api key», «smtp»,
«rgpd», «permiso», «oscuro», «trigger», «zip» y «2fa» lleven cada uno a su
sección aunque el menú no use esa palabra.

### CFG-050 — Índice de la pantalla abierta  ✔ 2026-09-20

**CORRECCIÓN DE LA MEDIDA.** El análisis decía que `configuracion_general.php`
tenía «cero títulos»: falso, y el error fue mío por contar sólo `<h2>` y
`<h3>`. Tiene ONCE secciones con su `<h4>` y su tooltip. Lo mismo pasa en el
resto: la zona está estructurada, y el problema no era la falta de bloques.

El problema real de una pantalla larga es que no hay forma de SALTAR a un
bloque: `api` tiene dieciséis y 3.628 líneas; `general`, once. Así que el lote
entrega un índice de la pantalla abierta, construido en el cliente leyendo los
encabezados que la vista ya escribe. Ninguna de las diecisiete vistas declara
nada, y una sección nueva aparece en el índice sin tocar una línea. Se oculta
por debajo de tres bloques, donde estorba más de lo que ayuda.

### CFG-060 — El vocabulario  ✔ 2026-09-20

De 34 etiquetas con jerga a 24: **13 % a 9 %**. El criterio, escrito para que
la siguiente pasada no deshaga esta:

**Se conserva** el término cuando es la palabra que el usuario de ESA pantalla
tiene que escribir o buscar en la documentación de su proveedor: `Host SMTP`,
`Usuario IMAP`, `API key`, `webhook`, `MCP`, y `JSON` cuando el campo recibe
literalmente JSON. Traducirlos no ayudaría a nadie: los haría imposibles de
cruzar con la guía del proveedor.

**Se reescribe** cuando la palabra es interna nuestra o redundante:

    Salud del Sistema (Worker + Health Score)  ->  Estado del sistema
    Inbound Webhooks (entrada)                 ->  Webhooks de entrada
    Endpoints Webhook                          ->  Webhooks de salida
    Logs inbound                               ->  Registro de entradas
    Slug                                       ->  Identificador
    Policy de confirmación JSON                ->  Reglas de confirmación (JSON)
    Antibot login (Turnstile)                  ->  Protección contra bots en el acceso
    Rate-limit público                         ->  Límite de peticiones públicas
    IMAP → Tickets                             ->  Del buzón a tickets
    Validar certificado TLS/SSL                ->  Validar el certificado del servidor
    GET por token en ventana                   ->  Lecturas por token en la ventana
    POST de firma por token en ventana         ->  Firmas por token en la ventana
    Wallet y credenciales OAuth                ->  Monedero y credenciales de conexión
    Limpiar caché de runtime                   ->  Limpiar la caché del sistema
    Serie, divisa y runtime del borrador       ->  Serie, divisa y numeración del borrador

Y los tres tooltips que nombraban tablas y columnas de la base de datos
-`custom_field_definitions`, `schema_json`, `entity_type`- se reescriben
diciendo lo mismo en términos de lo que el usuario ve. El tercero además
mostraba el identificador interno de la superficie; ahora muestra su nombre.

### CFG-061 — El barrido de vocabulario, ahora completo  ✔ 2026-09-20

**MI MEDIDA DE CFG-060 TENÍA UN HUECO** y lo enseñó una captura de Auditoría:
el barrido sólo miraba `h1`-`h4`, `label` y `legend`. Los BOTONES, los
MARCADORES DE POSICIÓN, las OPCIONES de un select y las PESTAÑAS nunca se
contaron, y ahí estaba lo peor:

    Sort: recientes / Sort: actor        ->  Primero los más recientes / Por quién lo hizo
    Columns                              ->  Columnas
    Scope activo · Scope Labs            ->  Ámbito · Laboratorio
    Compactar                            ->  Borrar los más antiguos
    Conservar últimos N eventos          ->  Cuántos eventos conservar
    Inbound / Crear inbound mapping      ->  Entrada / Crear regla de entrada
    Guardar runtime comercial            ->  Guardar datos del borrador
    Desactivado (solo honeypot + rate-limit) -> Sin comprobación adicional

Y tres marcadores enseñaban identificadores del sistema como si fueran una
ayuda: `staff.login / clientes.update`, `auth / object_action` y
`users / clients / tareas`. Dicen ahora qué escribir: «Buscar por nombre del
evento», «Acceso, cambios, avisos…», «Usuarios, clientes, tareas…».

`Compactar` merece mención aparte: era un botón destructivo cuyo nombre no
decía que borra, y cuya confirmación preguntaba «¿Compactar la auditoría con
este umbral?». Ahora se llama «Borrar los más antiguos» y la confirmación
dice exactamente qué pasa.

Con la red ancha, el barrido queda en CERO en toda la zona.

### CFG-070 — Agrupar las acciones por consecuencia  ✔ 2026-09-20

Mirar, cambiar y destruir se ofrecían con el mismo aspecto. En Auditoría, el
explorador con siete filtros y el borrado masivo del historial compartían
tarjeta, superficie y tamaño de botón. En Papelera era peor: **«Vaciar todo»
vivía en la cabecera, al lado de «Exportar CSV»**, y el borrado por rango se
pintaba con paleta a mano (`border-red-500/15 bg-red-500/5 text-red-700`).

`crm_config_ui_danger_zone($titulo, $aviso, $cuerpo)` -en
`views/partials/config_ui.php`, junto a la tarjeta de estadística- recoge
ahora todo borrado masivo y hace tres cosas, ninguna decorativa:

1. Se anuncia con una insignia `danger` de `ui_badge_classes()`; el rojo sale
   de los tokens `--ds-semantic-status-danger-*`, ya compilados, así que no
   hace falta reconstruir el CSS.
2. **Nace plegada.** Una acción que no se puede deshacer no debe estar a un
   clic de distancia de un filtro. El chevrón gira con `group-open:rotate-180`,
   que también estaba ya compilado.
3. Dice en una línea qué se pierde, antes de que el usuario abra.

Aplicada a las cuatro pantallas que borran a granel:

    Auditoría       purge_audit_range · purge_audit_keep_latest
    Papelera        purge_range · purge_all  (este baja de la cabecera)
    Automatizaciones  purge_run_history_range · purge_run_history_keep_latest
    API             purge_inbound_logs_* · purge_webhook_deliveries_*

De paso caen los últimos restos de jerga y de piel a mano en esos bloques:
«Compactar» -que borraba sin decirlo- pasa a «Borrar las más antiguas» con
una confirmación que explica qué ocurre; «Conservar últimas N ejecuciones» a
«Cuántas ejecuciones conservar»; «Elimina historial de `webhook_deliveries`
solo de tus endpoints» a «Sólo los envíos de tus webhooks, dentro del
intervalo que elijas»; y dos botones con `px-3 py-1.5 … border-neutral`
escritos a mano pasan a `ui_button_classes('secondary', 'md')`.

`tests/config_danger_zone_contract_test.php` (en `composer test:config:catalog`)
fija las dos mitades: cómo se pinta el bloque -insignia de la primitiva,
plegado, sin rojo a mano, cuerpo intacto, vacío si no hay cuerpo- y que **cada
una de las diez acciones de purga del inventario está dentro de una zona**.
Comprobado en rojo: quitar el `ob_start()` de Auditoría da tres fallos.

Las acciones de fila -«Eliminar» de una API key, de un webhook, de un tema-
se quedan donde están: son de un elemento, ya confirman, y sacarlas de su
fila sería perder el contexto de a qué se aplican.

Dos instantáneas de paridad se regraban en este mismo commit: Automatizaciones
por el texto de una confirmación, y Papelera porque `purge_all` cambia de sitio
en el DOM -mismos 21 controles, mismos `name`-.

## Verificación exigible en cada lote

- `composer test:ui` sin un rojo nuevo -los ocho de paridad son ajenos-.
- `php -l` de cada fichero y `git diff --check` sobre los propios.
- Recuento antes/después del mecanismo que el lote retira, medido con el
  mismo comando en los dos estados.
- Ni un `name`, ni una ruta, ni un permiso, ni un target HTMX distinto:
  comprobado por recuento cuando el lote toca marcado.

### Renombres aplicados en CFG-030

El catálogo aprovecha para quitar la jerga de cinco etiquetas. Son visibles y
el usuario puede revocarlas; el resto de CFG-060 sigue pendiente:

    API & Webhooks      ->  API y conexiones
    Agentes IA          ->  Agentes de IA
    Grupos              ->  Grupos y permisos
    Portal clientes     ->  Portal de clientes
    Solicitudes RGPD    ->  Solicitudes de datos

## Siguiente paso exacto

Los ocho lotes del plan están entregados. Queda la verificación que ningún
test cubre: abrir Configuración en el navegador y mirar los grupos, el
buscador, el índice de pantalla, las 55 tarjetas ya rendidas por CoreKpiCard y
las cuatro zonas de borrado plegadas, en claro y en oscuro.
