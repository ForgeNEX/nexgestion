# Contrato CoreDetail

`CoreDetail` normaliza vistas de lectura y configuración sin sustituir el dominio.

## Piezas

- `views/partials/core_detail_section.php`: card con cabecera, descripción, acciones, contenido y pie opcionales.
- `views/partials/core_field_grid.php`: pares semánticos `dt`/`dd`, con valores escapados por el core y columnas declarativas de 1 a 3.
- `views/partials/core_setting_row.php`: ajuste con descripción, estado tonal y acción de dominio autorizada.

Las regiones `*Html` sólo aceptan HTML ya construido y autorizado por la vista. Datos de dominio se entregan como valores a `core_field_grid.php`, que los escapa. El partial no consulta, no aplica permisos, no decide rutas y no monta JavaScript.

## Adopción

Usar `module_hero.php` para identidad de la vista, `core_detail_section.php` para cada bloque de lectura/configuración y Modal CorePines para la edición contextual. La vista conserva formularios, `hx-*`, endpoints, permisos y feedback. No crear un formulario monolítico ni un modal vanilla local cuando estas piezas cubran el caso.

`views/perfil.php` es el consumidor piloto: lectura de identidad, datos, apariencia y acceso. Cada acción abre su Modal CorePines específico; cuando un endpoint heredado exige un payload completo, el modal conserva de forma oculta los valores no editados sin mostrarlos ni mezclarlos en la interacción.
