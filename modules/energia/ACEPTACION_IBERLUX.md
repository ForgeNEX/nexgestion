# Aceptación operativa Iberlux → Energía

Esta matriz se completa en un entorno de ensayo de CRM Dehesa con datos no reales. Es obligatoria antes de preparar el importador `dry-run`; no autoriza una carga histórica ni un corte.

| Escenario | Perfil | Resultado esperado | Resultado | Evidencia | Incidencia / decisión |
| --- | --- | --- | --- | --- | --- |
| Alta de luz | Comercial autorizado | Cliente existente o creado, CUPS, tarifa, comercializadora, gerencia y responsable quedan guardados. | Pendiente | Captura + id de contrato de ensayo | |
| Alta de gas | Comercial autorizado | Se guardan los campos de gas y la tarifa/comercializadora correspondiente. | Pendiente | Captura + id de contrato de ensayo | |
| Alta dual | Comercial autorizado | Luz y gas conservan sus datos independientes en el mismo expediente. | Pendiente | Captura + id de contrato de ensayo | |
| Alta fibra, alarmas y CAES | Comercial autorizado | Cada servicio muestra sus campos específicos y no exige campos ajenos. | Pendiente | Captura + id de contrato de ensayo | |
| Cliente e IBAN | Comercial autorizado | El IBAN del cliente y el del suministro se guardan separados y se muestran identificados. | Pendiente | Captura con datos anonimizados | |
| Jerarquía comercial | Comercial autorizado | Solo se pueden seleccionar comercializadoras permitidas por la gerencia. | Pendiente | Captura + gerencia de ensayo | |
| Documentación y notas | Comercial autorizado | Los adjuntos, notas y cronología siguen vinculados al expediente y al cliente. | Pendiente | Captura + evento de prueba | |
| Incidencia contractual | Administrador o responsable de estado | Se guarda motivo, prioridad y notas; al resolverla se registra el estado de salida y la cronología. | Pendiente | Captura antes/después | |
| Cronología del expediente | Administrador | Los cambios de estado, comentarios, incidencias y reasignaciones se ven con actor, fecha y contexto sin confundirse con las notas del suministro. | Pendiente | Captura de cronología | |
| Etiquetas de contrato | Comercial autorizado | Las etiquetas se crean o seleccionan con Tagify y filtran la tabla avanzada y el Kanban. | Pendiente | Captura de ficha y filtro | |
| Estados y seguimiento | Administrador | Desde la ficha se puede cambiar el estado y registrar fecha de activación o cancelación; tabla y Kanban lo reflejan de forma automática. | Pendiente | Dos capturas temporales | |
| Acción masiva | Responsable autorizado | La selección de la vista avanzada cambia estado o comercial solo dentro de su alcance y deja un evento por contrato. | Pendiente | Captura + cronología de dos contratos | |
| Vencimientos y renovaciones | Comercial autorizado | Filtros y página se preservan durante el refresco; una renovación enlaza padre e hijo. | Pendiente | Captura antes/después | |
| Duplicado / desbloqueo | Administrador | Un CUPS o titular abierto duplicado genera revisión sin fusionar ni borrar contratos. | Pendiente | Captura + id de revisión | |
| Comisiones y calculadora | Perfil económico | La simulación es prospectiva y no modifica liquidaciones ni históricos. | Pendiente | Captura + periodo de ensayo | |
| Distribución de gerencia | Perfil económico | El tramo específico de una gerencia prevalece sobre el general y la explicación muestra su ámbito. | Pendiente | Captura de política de comisión | |
| Permisos | Comercial sin administración | Puede consultar su alcance; no puede crear, editar ni configurar estados. | Pendiente | Captura de ambas sesiones | |
| Catálogos | Administrador | Comercializadoras, tarifas, condiciones y gerencias son consultables y editables conforme al permiso. | Pendiente | Capturas de catálogo | |

## Evidencia visual mínima

Guardar capturas sin IBAN, CUPS, documentos ni nombres reales de clientes: formulario de alta, detalle, tabla avanzada filtrada, Kanban, vencimientos, desbloqueos, comercializadora, tarifa, gerencia y liquidación. En cada una confirmar tema V2, CTAs según rol, modales/pestañas, selectores buscables, adjuntos y consola sin errores.

## Cierre

| Revisión | Responsable | Fecha | Resultado | Observaciones |
| --- | --- | --- | --- | --- |
| Comercial Iberlux |  |  | Pendiente | |
| Administración Iberlux |  |  | Pendiente | |
| Responsable de migración |  |  | Pendiente | |

Solo cuando todos los escenarios estén aceptados o tengan una decisión explícita documentada se puede implementar y ejecutar el importador idempotente en modo `dry-run`.
