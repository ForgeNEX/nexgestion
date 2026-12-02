# Autorización de agentes IA por usuario, perfil y registro

Estado: activo · análisis cerrado 2026-09-13 · implementación no iniciada
Documento relacionado: `.voktty/plans/revision/API_AGENTES_BACKLOG.md`
Contrato de dominio: `.voktty/domains/API_AGENTES.md`

## Objetivo

Permitir que un agente IA asignado a un trabajador opere únicamente dentro de la
intersección de su tenant, identidad, permisos staff, scopes de API, perfil IA y
permisos del registro. Facturación fiscal, documentos comerciales, correo y
medios deben quedar separados y auditables.

## Diagnóstico confirmado

- `api_keys.scopes` es la autorización efectiva de la API key; `Auth` no
  intersecta esos scopes con los permisos staff del usuario.
- `agent:read` protege descubrimiento, búsqueda, contexto y navegación. La
  búsqueda global incluye documentos comerciales y `SearchService` no recibe
  actor ni `group_id`.
- Las acciones agenticas de propuestas, presupuestos y gastos exigen
  `commercial_documents:read|write`, pero los servicios filtran principalmente
  por el grupo resuelto desde `api_keys.user_id`, no por una ACL transversal del
  trabajador.
- El perfil IA enlazado a una key aporta instrucciones y confirmaciones. Sus
  `default_scopes` no son todavía un límite superior obligatorio.
- Una key creada desde Configuración se guarda con el `current_user_id`. Si un
  administrador la entrega a un trabajador, las operaciones pueden actuar y
  auditarse como el administrador.
- La facturación fiscal está en `/staff/fiscal-invoices`, protegida por
  `StaffSession` y `StaffCapabilities`; no debe quedar incluida en el plano
  agentic genérico.

## Decisiones de diseño

1. La autorización efectiva será:

   `tenant ∩ actor_user ∩ staff_permissions ∩ api_key_scopes ∩ agent_policy ∩ record_acl`.

2. Una API key tendrá propietario de administración separado del sujeto que
   representa. Una key compartida no podrá convertir a un trabajador en
   administrador.

3. El perfil IA podrá reducir capacidades, nunca ampliarlas. Sus scopes
   permitidos serán una allowlist superior a la key, no un valor informativo.

4. `agent:read` no será sinónimo de acceso transversal a datos. Se separarán
   descubrimiento, lectura por dominio y acceso a contexto sensible.

5. La confirmación explícita seguirá siendo un segundo control para operaciones
   de riesgo, pero nunca sustituirá a la autorización.

6. Se conservarán las rutas y payloads publicados siempre que sea posible. Los
   rechazos nuevos serán `403` JSON controlados y las capacidades anunciarán el
   permiso efectivo.

## Alcance y límites

### Incluido

- Identidad de actor humano/agente y asociación API key-perfil.
- Resolución común de scopes, permisos staff y políticas IA.
- Filtrado de búsqueda, contexto, colecciones relacionadas y módulos.
- Protección de documentos comerciales, gastos, correo, media y calendario.
- Separación de facturación fiscal y contrato staff.
- Auditoría, capabilities, migración de keys existentes y pruebas negativas.

### Excluido

- Cambios de proveedor LLM, prompts de negocio o memoria semántica.
- Reescritura de la API agentica funcional descrita en el backlog existente.
- Cambios de emisión fiscal o de la cadena Verifactu; solo se revisará su
  frontera de acceso.
- Compartir credenciales con trabajadores como solución de compatibilidad.
- Cambios en Control Plane, Google OAuth o la aplicación Flutter salvo que una
  prueba demuestre una dependencia directa.

### Rutas iniciales permitidas

`api/`, `src/Agent/`, `src/Api/`, `src/Search/`,
`src/Application/Service/`, `views/configuracion_api.php`,
`views/configuracion_agentes.php`, `db/migrations/mysql/`,
`db/migrations/sqlite/`, `tests/`, `api/openapi.json`,
`.voktty/domains/API_AGENTES.md`, `.voktty/architecture/` y documentación
agentica relacionada.

## Hitos reanudables

### AUTHAG-010 — Matriz de amenaza y contrato de actor

- [ ] Congelar una matriz `ruta/acción → scope → permiso staff → ACL → datos`
  para `agent:read`, clientes, tareas, correo, media, documentos comerciales,
  gastos y facturación fiscal.
- [ ] Definir `ActorContext` con tenant/grupo, `subject_user_id`,
  `api_key_id`, `agent_profile_id`, scopes, permisos y procedencia.
- [ ] Decidir la compatibilidad de claves legacy: mantenerlas con su sujeto
  actual, exigir reemisión o aplicar una migración segura y explícita.

Checkpoint: la matriz identifica qué puede leer y mutar un trabajador agente;
ninguna decisión de autorización queda implícita en nombres de scopes.

### AUTHAG-020 — Identidad y delegación de API keys

- [ ] Añadir a MySQL y SQLite propietario, sujeto/identidad agentica, perfil
  asignado, estado y metadatos de propósito sin perder `api_key_id` ni hashes.
- [ ] Separar creación/rotación/revocación administrativa de la identidad que
  ejecuta la operación.
- [ ] Impedir asociar una key a un perfil o sujeto que el administrador no
  pueda gestionar.
- [ ] Rechazar o marcar como legacy las keys compartidas sin sujeto explícito.

Checkpoint: una key creada por un administrador para un trabajador se audita y
resuelve como el trabajador; una key revocada o expirada no puede resolver
actor.

### AUTHAG-030 — Resolución de autorización efectiva

- [ ] Crear un resolver único que calcule la intersección de scopes de key,
  allowlist del perfil, permisos staff y políticas del dominio.
- [ ] Reutilizar `StaffCapabilities` y servicios de permisos existentes; no
  duplicar tablas o reglas de autorización en `AgentActionService`.
- [ ] Separar scopes de descubrimiento, lectura, escritura, envío y borrado.
- [ ] Mantener `commercial_documents:*` separado de `billing:*` y de
  `emails:send`.
- [ ] Hacer que `default_scopes` del perfil sirva como valor inicial/plantilla,
  nunca como ampliación silenciosa.

Checkpoint: una key con scope de dominio pero sin permiso staff recibe `403`;
una key con permiso staff pero sin scope también recibe `403`; solo la
intersección habilita la operación.

### AUTHAG-040 — Aplicación en acciones y servicios sensibles

- [ ] Pasar `ActorContext` a `AgentActionService` y a los servicios que hoy
  reciben solo `user_id` o `group_id`.
- [ ] Aplicar ownership, asignación y permisos de registro en propuestas,
  presupuestos, gastos, tareas, calendario, correo y media.
- [ ] Mantener facturación fiscal exclusivamente bajo `StaffSession` +
  `StaffCapabilities`, sin exponer emisión fiscal desde Agent API.
- [ ] Revisar confirmaciones de envío, borrado, conversión y publicación para
  que se evalúen después de autorizar, no en lugar de autorizar.

Checkpoint: las pruebas de un trabajador con permisos limitados no pueden leer,
mutar, enviar ni borrar un registro fuera de su alcance aunque conozca el ID.

### AUTHAG-050 — Cierre de fugas de descubrimiento

- [ ] Hacer que `SearchService` reciba el contexto de actor y aplique tenant,
  grupo, dominio, permiso y ACL antes de devolver resultados.
- [ ] Proteger `search`, `entityContext`, `relatedCollection`, `moduleRecords`
  y `moduleRecord` con el mismo resolver.
- [ ] No devolver `raw`, totales, contenido, nombres de clientes ni metadatos de
  una entidad que el actor no pueda abrir mediante su recurso canónico.
- [ ] Revisar el catálogo de capabilities para publicar capacidades efectivas,
  no únicamente los scopes crudos de la API key.

Checkpoint: buscar por nombre, email o número de documento no revela datos de
otro grupo, dominio no autorizado o registro no asignado; un ID directo tampoco
permite saltarse el filtro.

### AUTHAG-060 — Gestión visual de perfiles y claves

- [ ] Mostrar claramente sujeto, propietario, propósito, perfil, scopes
  efectivos, caducidad, cuota y último uso.
- [ ] Permitir que el administrador seleccione una allowlist de acciones y
  dominios, no solo scopes técnicos.
- [ ] Separar el flujo de “crear agente para trabajador” del de “crear key de
  integración externa”.
- [ ] Advertir y bloquear la entrega de claves compartidas o con permisos
  financieros excesivos.

Checkpoint: desde Configuración se puede crear un agente limitado a tareas y
clientes, sin conceder documentos comerciales, correo, media o facturación.

### AUTHAG-070 — Auditoría, compatibilidad y documentación

- [ ] Registrar siempre `agent_identity_id`, `subject_user_id`, `api_key_id`,
  perfil, operación, recurso, objetivo y decisión de autorización.
- [ ] Distinguir en logs `scope_denied`, `staff_permission_denied`,
  `record_acl_denied` y `confirmation_required`.
- [ ] Actualizar OpenAPI, `API_AGENTES.md`, capabilities y el contrato de
  auditoría sin duplicar reglas en documentos secundarios.
- [ ] Documentar migración y revocación de keys legacy antes de desplegar.

Checkpoint: una operación permitida y tres denegadas dejan trazabilidad útil
sin secretos, prompts ni payloads sensibles.

## Verification final

- [ ] Ejecutar pruebas MySQL y SQLite de resolución de actor, scopes, permisos,
  grupo y ACL.
- [ ] Probar matriz mínima: administrador, trabajador limitado, trabajador con
  documentos comerciales, agente sin perfil, key legacy, key expirada y key
  revocada.
- [ ] Probar `agent:read` contra búsqueda, contexto y relaciones para confirmar
  que no filtra documentos comerciales ni datos de otros grupos.
- [ ] Probar facturación fiscal desde `/staff/fiscal-invoices` con y sin
  `invoices:read|write`, verificando que Agent API no la expone.
- [ ] Verificar acciones de lectura, escritura, envío, borrado y confirmación
  con IDs propios y ajenos.
- [ ] Ejecutar los tests agenticos existentes, auditoría OpenAPI, `git diff
  --check` y `graphify update .` después de modificar código.
- [ ] Ejecutar smoke autenticado en un tenant de desarrollo con dos usuarios y
  dos grupos, dejando evidencia de cada `403` esperado.

## Hecho cuando

- Un trabajador puede usar su agente sin acceder a facturación, correo,
  documentos o registros fuera de su autorización.
- Un administrador puede revocar el agente sin rotar credenciales de otros
  agentes.
- Las capacidades publicadas coinciden con el acceso efectivo real.
- Todas las lecturas y mutaciones agenticas conservan aislamiento de tenant,
  identidad y registro.
- La documentación y la matriz de permisos permiten retomar el trabajo sin
  depender de esta conversación.

## Siguiente paso exacto

Comenzar por `AUTHAG-010`: inventariar el contrato real de autorización y
convertirlo en una matriz de pruebas antes de tocar migraciones o runtime.
