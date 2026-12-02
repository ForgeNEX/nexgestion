# `lista_espera_vehiculos` — Lista de espera de vehículos

Bandeja **previa a la recepción** para talleres y negocios de vehículos (coches,
motos, bicis, patinetes y cualquier otro). Registra al posible cliente y su
vehículo, el motivo, el plazo con semáforo y la prioridad, y lo pasa con un botón
a **Clientes** del CRM y a la **Recepción** del módulo `taller_reparaciones`.

Módulo externo autocontenido (prefijo `lev_`), escrito con las primitivas y los
compositores del core. No modifica a ningún otro módulo: se relaciona con dos
superficies del CRM leyendo su contrato real.

## Superficies

| Pieza | Fichero | Qué hace |
| --- | --- | --- |
| Datos y vocabulario | `lib.php` | Listas blancas (tipos, prioridades, estados, orígenes), validación compartida por alta y edición, consultas del listado, semáforo del plazo, alta adaptativa en `clients` y lectura de ajustes/adjuntos/usuarios. |
| Bandeja | `views/lev_lista.php` | CoreList v2 completo (búsqueda, filtros por tipo/prioridad/estado, orden, paginación, columnas e insignias) + alta/edición en modal CorePines. |
| Ficha | `views/lev_ficha.php` | Detalle de la entrada, adjuntos (subir/listar/eliminar) y las acciones que la mueven fuera del módulo: **Pasar a cliente**, **Enviar a Taller**, abrir la Recepción del Taller y eliminar. |
| Ajustes | `views/lev_ajustes.php` | Título del listado, prioridad y origen por defecto y días de plazo sugeridos, por la vía declarativa de CoreForm. |
| Barra de sección | `views/partials/section_nav.php` | Pestañas Bandeja / Ajustes con `ui_selectable_classes('segment')` y su pista `ui-selectable-track`. |
| Navegación | `mounts/sidebar_link.php` | Entrada primaria en `sidebar.main` (la vista usa `menu:false` para no duplicarse). |
| Dashboard | `mounts/dashboard_widget.php` | Resumen: en espera, con plazo de hoy/vencido y en taller. |
| Perfil de cliente | `mounts/client_panel.php` | Panel en `client.profile.panels` con las entradas vinculadas a ese cliente. |
| Esquema | `db/*.sql` | Las cuatro variantes (instalar/desinstalar × MySQL/SQLite). |
| Trinquete | `tools/lev_render_test.php` | Recorrido de render completo sobre SQLite en memoria. |

## Integraciones (sin tocar a otros módulos)

- **Clientes del core (`clients`).** «Pasar a cliente» lee el esquema REAL de la
  tabla y rellena nombre/apellidos, teléfono, email, NIF, dirección, propiedad,
  estado, etapa (`lifecycle_stage = 'cliente'` para que el Taller lo vea),
  borrado lógico, fechas y cualquier columna NOT NULL sin defecto. Si ya existe
  un cliente con ese teléfono o email, **enlaza** en vez de duplicar. Réplica
  autónoma del patrón de `captacion_vehiculos`.
- **Taller de reparaciones (`taller_reparaciones`).** La acción `marcar_taller`
  marca la entrada como enviada (estado `en_taller`) y arrastra el vínculo de
  cliente; la creación real de la recepción la hace el Taller. La ficha ofrece el
  botón para abrir su Recepción (`tr_recepcion`). `lib.php` trae los adaptadores
  de prioridad, matrícula y apellido de verificación que exige su `save_order`.

## Verificación

```bash
php modules/lista_espera_vehiculos/tools/lev_render_test.php
```

Monta SQLite en memoria, aplica `db/install.sqlite.sql` y renderiza bandeja,
alta, edición, búsqueda, filtro, estado fuera de contrato, feedback, ficha (con y
sin cliente, e inexistente), ajustes y los montajes. No toca la base real ni
instancia `GestorModulos`.

## Reglas del core que este módulo cumple (y rompen en silencio)

1. Los `id` de vista y las claves de permiso solo admiten `[a-z_]` (sin dígitos):
   `lev_lista`, `lev_ficha`, `lev_ajustes` y `lev_lista.gestionar`, etc.
2. La piel sale siempre de una primitiva (`ui_field_*`, `ui_button_*`,
   `ui_badge_*`, `ui_selectable_*`); nunca una clase compuesta por interpolación.
3. `class` va antes de cualquier isla PHP suelta en una etiqueta.
4. Ninguna primitiva dentro de un `<script>` sin imprimirla.
5. Una barra `segment` necesita su pista `ui-selectable-track`.
6. El toast global es la fuente de verdad: las vistas emiten `data-action-feedback`
   y no pintan su propio recuadro.
7. La vista no comprueba permisos; las acciones sí (`actions/_guard.php`).
8. La entrada primaria se declara una vez: el mount de sidebar, con `menu:false`
   en la vista.
9. `install_sql_*` es obligatorio en el manifiesto, y el troceador parte por cada
   `;` de línea (sin literales ni `DELIMITER`).
