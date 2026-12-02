# imprenta_ops

## Proposito
`imprenta_ops` es un modulo externo desinstalable para la operativa de imprenta. No sustituye al CRM ni duplica sus entidades transversales. Su responsabilidad es la capa tecnica y productiva:

- trabajos tecnicos,
- componentes del trabajo,
- ordenes de trabajo,
- maquinas y contadores,
- materiales, tintas y stock propio,
- operaciones y acabados,
- coste tecnico estimado vs real.

## Regla de frontera
El modulo puede consultar, enlazar y escribir sobre componentes del CRM cuando tenga sentido:

- clientes,
- prospectos,
- propuestas/presupuestos comerciales,
- tareas,
- notas,
- actividad.

Pero esas entidades no pertenecen al modulo. Si el modulo se desinstala:

- sus tablas deben desaparecer,
- clientes/prospectos/propuestas del CRM deben permanecer intactos,
- el CRM no debe depender de tablas del modulo para seguir funcionando.

## Estado actual
Version `0.1.0`:

- scaffold completo del modulo,
- maquetacion mockup para dashboard, ordenes, maquinas y materiales,
- `trabajos.php` ya consume datos reales,
- existe ya `trabajo_detalle.php` con persistencia base,
- alta mínima real de máquinas y materiales,
- cálculo técnico simplificado por componente y total de trabajo,
- edición real de componentes ya creados,
- selectores reales para cliente, prospecto y propuesta cuando las tablas del CRM están disponibles,
- SQL minimo para instalar/desinstalar el dominio propio,
- sin motor de calculo avanzado,
- sin flujo real de OT,
- sin integracion fuerte con propuestas/clientes todavia.

## Estructura real
Ruta base: `modules/imprenta_ops`

- `manifest.json`
- `README.md`
- `BITACORA.md`
- `CHANGELOG.md`
- `views/`
- `actions/`
- `mounts/`
- `public/`
- `db/`

## Dominio propio previsto
Tablas iniciales creadas en esta fase:

- `mod_print_jobs`
- `mod_print_job_components`
- `mod_print_work_orders`
- `mod_print_machines`
- `mod_print_materials`
- `mod_print_operations`

Estas tablas ya dejan sitio para:

- `client_id`
- `prospect_id`
- `proposal_id`

como referencias blandas al CRM, sin convertir al modulo en dueño de esas entidades.

## Vistas activas en la maqueta
- `dashboard.php`
- `trabajos.php`
- `trabajo_detalle.php`
- `ordenes.php`
- `maquinas.php`
- `materiales.php`
- `admin.php`

`trabajo_detalle.php` ya no es solo maqueta:

- guarda cabecera del trabajo técnico,
- guarda componentes,
- enlaza opcionalmente con `client_id`, `prospect_id`, `proposal_id`.
- recalcula un snapshot técnico simplificado con:
  - papel,
  - máquina,
  - pliegos,
  - merma base,
  - coste papel,
  - coste máquina.
- permite editar componentes existentes sin recrearlos.

El resto siguen siendo superficies mockup navegables dentro del lenguaje visual del CRM actual.

## Decisiones de arquitectura ya cerradas
- El modulo es externo y totalmente desinstalable.
- No debe crear dependencias inversas desde el CRM hacia sus tablas.
- El stock tecnico de imprenta vive dentro del modulo, no en `inventario`, porque su semantica depende de maquinas, consumos, mermas y mantenimiento propios.
- `imprentacrm` no es base de arquitectura; solo referencia puntual de maquetacion o flujo.
- La entidad base de la operativa sera el `trabajo tecnico`, que puede existir sin propuesta comercial previa y vincularse despues.

## Siguiente iteracion recomendada
1. Añadir helpers comunes del modulo para lectura/escritura del dominio.
2. Enriquecer `trabajo_detalle.php` con:
   - borrado/edicion de trabajo,
   - snapshots más ricos por componente,
   - validaciones cruzadas de compatibilidad.
3. Añadir wizard de trabajo tecnico y componente.
4. Sustituir el cálculo simplificado actual por motor técnico progresivo:
   - papel,
   - máquina,
   - arranque,
   - tinta,
   - operaciones,
   - recomendación con criterios más finos.

## Riesgos conocidos
- Si se intenta meter toda la logica de Logic Print en una sola pasada, el proyecto se atasca.
- El riesgo principal esta en el motor de calculo, no en el scaffold modular.
- Antes de reservas reales o descuentos de stock conviene cerrar bien el modelo estimado vs real.
