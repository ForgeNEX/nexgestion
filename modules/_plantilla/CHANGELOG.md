# Changelog — `_plantilla`

## 1.1.0

- `tools/plantilla_contract_test.php` acepta un modulo como argumento:
  `php modules/_plantilla/tools/plantilla_contract_test.php modules/modulo-prueba`.
  Las dos referencias de `modules/` pisan ahora **un solo suelo de piel**, en vez
  de una vara de medir por plantilla.
- El suelo se parte en comun + propio: `_plantilla` sigue exigiendo CoreList v2 y
  el formulario declarativo; `modulo-prueba` exige `core_notify()` y las
  primitivas de etiqueta y ayuda.
- `public/` queda fuera del recorrido: un endpoint publico es un documento HTML
  servido por su alias, sin shell staff, sin Theme V2 y sin la hoja compilada de
  Tailwind, asi que las primitivas no tienen donde apoyarse.

## 1.0.0

- Esqueleto inicial: entidad `Servicios` con listado, alta y edicion.
- CoreList v2 completo (busqueda, filtros, orden, paginacion, columnas,
  insignias y accion de fila) en `views/servicios.php`.
- Formulario con las primitivas (`ui_field_classes`, `ui_field_label_classes`,
  `ui_field_help_classes`, `ui_button_classes`) y formulario declarativo con
  `core_form_field.php` / `core_action.php` en `views/ajustes.php`.
- Barra de seccion con `ui_selectable_classes('segment')`,
  `ui_selected_attribute()` y pista `ui-selectable-track`.
- Guard de acciones sobre `GestorModulos::compartido()`.
- Trinquetes propios: `tools/plantilla_contract_test.php` (estatico) y
  `tools/plantilla_render_test.php` (recorrido completo sobre SQLite en
  memoria).
