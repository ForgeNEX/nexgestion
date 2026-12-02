# Contrato Core de superficies de decisión

Este contrato decide **dónde** vive una interacción. Evita que una vista
elija un modal, un selector o un panel desplegable sólo porque requiere menos
marcado. Se aplica antes de elegir CoreForm, CoreSelect o CorePines.

## Regla de decisión

| Naturaleza del trabajo | Superficie obligatoria | Ejemplos |
| --- | --- | --- |
| Crear o editar un registro con líneas, adjuntos, varios bloques o revisión previa | Vista in-page con ruta propia | factura, presupuesto, gasto, configuración de integración completa |
| Cambio puntual, reversible y de una sola intención | Overlay CorePines | confirmar una acción, actividad rápida, asignar una etiqueta |
| Consulta temporal del contenido que ya se está editando | Overlay de vista previa | previsualización de presupuesto o gasto |
| Elegir una opción pequeña y visual con alternativas conocidas | `core_form_choice.php` o tarjetas de elección | preset de avatar, tipo de identidad |
| Elegir uno o varios valores de un catálogo de datos | CoreSelect, CoreTagify o selector remoto | cliente, prospecto, responsable |

Un selector no es una pantalla de configuración abreviada. Si seleccionar una
opción exige comprender consecuencias, completar más campos o revisar datos,
la opción abre una superficie in-page; no se deja como un `<select>` sin
resultado visible.

## Composer in-page

Un composer es una ruta operativa, no un modal ancho. Debe:

- tener URL navegable y botón explícito para volver al listado;
- conservar el Hero y el contexto del área;
- concentrar datos del documento, líneas, opciones y guardado en una única
  región de trabajo; y
- reservar overlays para vista previa, confirmación, archivos o una
  microconfiguración independiente.

La vista que inicia el composer usa HTMX con `hx-push-url`; el POST conserva
su endpoint de dominio y vuelve al listado al guardar salvo que el caso de uso
requiera continuar editando. No se cambia el contrato de datos ni permisos por
migrar la superficie.

## Excepciones y prueba de necesidad

Un modal puede contener un formulario sólo si cabría y se resolvería sin
scroll secundario, sin líneas repetibles y sin abandonar mentalmente la vista
de origen. La vista debe documentar la excepción en un comentario o contrato
de dominio cuando no sea evidente.

Antes de introducir una nueva superficie, quien implementa declara: intención,
duración esperada, reversibilidad, navegación de retorno y primitive existente
que reutiliza. Dos consumidores con la misma responsabilidad justifican una
primitive core; antes de eso, el contrato común prevalece sobre una abstracción
prematura.

## Pilotos adoptados

- Facturación: `gestion&section=facturacion&mode=composer`.
- Presupuestos: `views/propuestas_presupuestos.php` compone `core_document_quick_preview.php` para consultar el borrador, incluidas contraparte y liquidación estimada, antes de guardar.
- Documentos persistidos: el botón `Ver` de Presupuestos y Facturación compone `core_document_export_quick_preview.php`; carga el payload protegido de `document_export.php?format=json` y muestra datos, líneas y liquidación ya calculada en CorePines. La acción PDF conserva el visor/exportador documental.
- Gastos y Facturación: conservan composer in-page y sus salidas documentales, y componen la misma vista previa breve sin duplicar un visor PDF.
- Identidad comercial: elección visual de preset o foto privada, sin selector
  de estilo aislado.
