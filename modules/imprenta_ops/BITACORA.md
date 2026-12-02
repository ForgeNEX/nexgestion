# Bitacora `imprenta_ops`

## Cerrado en esta sesion
- creado el modulo externo `imprenta_ops` con scaffold compatible con el runtime modular real;
- creado `manifest.json` con:
  - views,
  - mounts,
  - action staff minima,
  - endpoint publico `status`;
- creadas tablas base del dominio propio de imprenta;
- creada maquetacion mockup navegable para:
  - dashboard,
  - trabajos tecnicos,
  - ordenes de trabajo,
  - maquinas,
  - materiales y stock,
  - admin;
- documentadas reglas de frontera entre modulo y CRM.
- `trabajos.php` deja de ser solo mockup y ya lista `mod_print_jobs`.
- creado `trabajo_detalle.php` como primera superficie funcional real.
- creadas acciones:
  - `save_job`
  - `save_component`
  - `delete_component`
  - `recalculate_job`
  - `save_machine`
  - `save_material`
- un trabajo técnico ya puede:
  - existir sin propuesta previa,
  - vincularse opcionalmente por `client_id`, `prospect_id`, `proposal_id`,
  - guardar componentes técnicos básicos.
- `maquinas.php` y `materiales.php` ya permiten altas mínimas reales.
- el detalle ya genera snapshot técnico simplificado por componente y por trabajo.
- el detalle ya usa selectores reales de:
  - clientes,
  - prospectos,
  - propuestas,
  cuando sus tablas existen.
- los componentes ya pueden editarse reutilizando `save_component`.

## No cerrado todavia
- no existe wizard;
- no existe recomendacion de maquina;
- no existe OT real;
- no existe consumo real ni mantenimiento operativo;
- no existe panel en cliente/prospecto;
- no existe edición/borrado de máquinas y materiales.
- el cálculo actual no contempla tinta, operaciones ni escenarios complejos.

## Siguiente paso exacto recomendado
Subir un nivel el cálculo técnico dentro de `trabajo_detalle.php`:

- parámetros avanzados por componente,
- coste de tinta,
- coste de operaciones,
- recomendación de máquina más defendible.

## Nota de continuidad
La siguiente sesión no debe volver a discutir el scaffold ni la entidad base. Eso ya está fijado. La prioridad ahora es pasar de persistencia simple a lógica técnica útil.
