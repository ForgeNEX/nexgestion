# Plan: Observatorio visual de actividad del CRM

**Estado:** activo · MVP inicial implementado; pendiente smoke autenticado y medición con datos reales  
**Origen:** análisis de `agent-villaje` frente al core NEXGestion  
**Objetivo:** ofrecer una lectura visual, deliberadamente retrasada y de solo lectura, de la actividad de la oficina: personal conectado/ausente, notas, acciones staff, cambios de permisos y operaciones de agentes IA. Cada personaje representa de forma estable e inequívoca a un usuario del CRM.

## Veredicto

Sí merece la pena, pero como una capacidad de observabilidad del core y no como un clon permanente de `agent-villaje` dentro del shell. `agent-villaje` aporta una buena referencia de escena, taxonomía de eventos, adaptadores y feed; su v1 no aporta persistencia, permisos, multi-tenant ni un contrato fiable de presencia.

La primera entrega debe reutilizar la auditoría existente y presentar un “Modo oficina” dentro de `Configuración > Auditoría`, con acceso directo en el topbar junto a `Automatizar`. La escena será una proyección ligera 2.5D/SVG o DOM acotado, con la auditoría legible como fuente de verdad y un feed accesible paralelo. La versión 3D/R3F queda como mejora opt-in después de medir rendimiento.

## Capacidades que se reutilizan

- `active_sessions` y `App\Auth\SessionTracker` para presencia estimada; no afirmar “conectado” sin mostrar la antigüedad de `last_seen_at`.
- `core_audit_log` y `src/Audit/audit.php` para acciones staff, sistema, API y cambios de permisos; reutilizar `audit_humanize_*` y las URLs de recursos conocidas.
- `agent_activity_log`, `AgentMemoryService` y `RequestContext` para operaciones de agentes por API, estado HTTP, recurso, agente y `correlation_id`.
- `views/configuracion_auditoria.php` y su permiso `configuracion_auditoria.ver` como primera superficie anfitriona; no crear otra fuente de auditoría.
- `admin.php` como punto de acceso rápido junto a `Automatizar`; la visibilidad inicial reutilizará `configuracion_auditoria.ver`, que ya puede asignarse a grupos y viene concedido al perfil administrador. Solo se separará un permiso propio si la auditoría completa y el observatorio necesitan audiencias distintas.
- `ProfileActivityService`/Centro de actividad solo para resolver contexto de cliente/lead cuando un evento lo necesite, no para duplicar el feed global.
- Del proyecto externo: contrato de adaptador/taxonomía, separación entre evento y comportamiento, estado efímero de escena y feed lateral. No trasladar el `MockAdapter` ni sus eventos ficticios al CRM.

## Alcance MVP

- Read model único que devuelva un snapshot acotado: personas, presencia estimada, contadores visibles, últimas actividades normalizadas y cursores de auditoría/API.
- Actualización por polling de 10 segundos como valor inicial, pausado si la pestaña está oculta; una sola petición por observatorio. Sin WebSocket/SSE en la primera fase.
- Estados visuales MVP: `presente`, `ausente reciente` y `fuera de línea`; los eventos muestran además marcas de atención y procedencia agentica. Los estados derivados deben indicar “actualizado hace …”.
- Escena de oficina configurable por categorías de actividad, no por cada endpoint: puestos por usuario/grupo, recepción para entradas, archivadores para notas, zona de atención para errores/bloqueos y mesa IA para operaciones agenticas.
- Cada personaje tendrá una identidad estable basada en `users.id`: nombre visible, departamento real, estado, avatar/semilla determinista y puesto persistente. El sexo opcional del perfil solo resolverá la apariencia del avatar en servidor. Las personas conectadas mostrarán desde cuándo están online; las ausentes conservarán nombre y última conexión, pero no avatar.
- Los perfiles IA activos asignados a API keys se proyectarán como personajes adicionales con identidad basada en `agent_profiles.id`, nombre del perfil, departamento `Agentes de IA`, avatar robot y eventos limitados a `agent_activity_log`.
- La interacción primaria será seleccionar un personaje para abrir su detalle contextual con `CorePines.openSlideover(...)`: presencia, sesiones, estado derivado, notas y actividad reciente, enlaces a registros permitidos y origen humano/sistema/agentico. El escenario permitirá pan/zoom y desplazamiento general sin convertir cada movimiento en una petición.
- Los eventos de notas se representan como contadores acotados por ventana y actor; no crear una animación por cada fila histórica.
- El feed conserva resumen funcional, actor, hora y enlace cuando existe; el detalle técnico/payload queda bajo demanda y sigue sanitizado.
- Pausa/reanudar del observatorio. Los filtros por ventana temporal, actor y origen quedan como siguiente incremento cuando exista volumen real que justifique el coste de UI/consulta.

## Tareas

- [x] **Contrato y alcance:** cerrar audiencia, permisos, umbrales de presencia, ventana de contadores y lista de eventos visuales; verificarlo contra `CORE.md`, `FRAMEWORK.md` y `CATALOGO_PATRONES_UI.md`.
- [x] **Read model:** diseñar `ActivityObservatoryService` o equivalente core para combinar sesiones, auditoría y actividad agentica sin mezclar tablas ni exponer payloads completos; devolver cursores independientes y límite estricto.
- [ ] **Consulta incremental:** medir las consultas SQLite/MySQL con datos representativos; añadir solo los índices compuestos necesarios y migraciones equivalentes si el benchmark lo justifica.
- [x] **Acceso y permiso:** añadir en `admin.php` el acceso rápido junto a `Automatizar`, reutilizando `configuracion_auditoria.ver`, con navegación HTMX a `Configuración > Auditoría > Modo oficina`; verificar el contrato de permiso y dejar el smoke de grupos no administradores para entorno autenticado.
- [x] **Endpoint staff readonly:** exponer snapshot/incremental bajo el contrato interno existente, protegido por el permiso acordado, con `Cache-Control: private, no-store` y errores JSON controlados. La respuesta 304 queda fuera del MVP.
- [x] **Taxonomía visual:** mapear acciones auditadas a resúmenes funcionales; separar “observado por log” de “inferido por estado” y no inventar actividad de pensamiento o herramientas que el CRM no registra.
- [x] **Identidad y escena:** proyectar todos los usuarios relevantes con identidad estable, pan/zoom, estados visuales y selección; al hacer click, abrir el detalle con `CorePines.openSlideover(...)` y mantener un feed textual accesible.
- [x] **Modo oficina:** añadirlo dentro de Auditoría reutilizando el shell SPA, primitives visuales y navegación existentes; incluir leyenda, estado de conexión de datos y fallback a tabla/listado.
- [x] **Seguridad y privacidad:** proteger el endpoint, ocultar metadata sensible, escapar la proyección HTML y mantener la vista sin mutaciones ni cierre de sesiones; el aislamiento tenant hereda el `$pdo` autenticado del CRM.
- [ ] **Verificación transversal:** tests SQLite del read model, permisos y cursores y lint PHP/JS están cubiertos; queda el smoke autenticado de polling, pestaña oculta, sesión stale, fallo del endpoint y auditoría visual en escritorio/móvil.

## Decisiones técnicas propuestas

| Tema | Propuesta inicial | Motivo |
| --- | --- | --- |
| Transporte | Polling de 10 s, ajustable a 15–30 s | protege el servidor y cumple la necesidad de “en vivo con retraso” |
| Fuente | Tablas actuales + read model en memoria por request | evita duplicar logs antes de demostrar volumen real |
| Escena | 2.5D/SVG/DOM acotado; 3D opt-in posterior | menor bundle, mejor accesibilidad e integración con PHP/HTMX |
| Identidad | `users.id` como clave estable de personaje | evita ambigüedad y permite abrir el contexto correcto |
| Acceso | Botón del topbar junto a `Automatizar` + `configuracion_auditoria.ver` | reutiliza el permiso de lectura de auditoría y el acceso por grupos |
| Historial | Incremental por cursores y ventana corta | evita recalcular toda la auditoría en cada refresco |
| Presencia | `active_sessions` + umbral explícito | distingue presencia observada de sesión abierta pero inactiva |
| IA | actividad API registrada; sin “pensamientos” no observables | fidelidad y seguridad del producto |

## No hacer en la primera versión

- No guardar un segundo log ni copiar `core_audit_log`/`agent_activity_log` a una tabla paralela.
- No emitir un evento de animación por cada request ni hacer polling por trabajador.
- No conectar directamente el navegador a la API agentica ni mostrar secretos, payloads completos o prompts sensibles.
- No añadir una aplicación React/R3F independiente al CRM hasta validar que la proyección 2.5D aporta valor y no penaliza el dashboard.
- No representar personajes genéricos sin `user_id`, ni abrir un detalle que mezcle registros de usuarios parecidos por nombre.

## Preguntas que deben cerrarse antes de implementar

1. **Audiencia:** resuelto: visible por defecto para administradores y delegable mediante `configuracion_auditoria.ver`, salvo que después se necesite separar el permiso.
2. **Semántica de presencia:** resuelto para el MVP: sesión activa y `last_seen_at` con umbral de 90 s para “Presente”, 10 min para “Ausente reciente” y después “Fuera de línea”; la etiqueta siempre comunica que es una lectura retrasada.
3. **Dirección visual:** resuelto: 2.5D como MVP, con navegación general y selección de personajes; 3D queda para una segunda fase.

## Hecho cuando

- La vista permite entender en pocos segundos quién está presente, qué actividad reciente existe y qué procede de agentes IA.
- La información se actualiza con retraso explícito sin consultas continuas por actor ni re-render completo del shell.
- Cada elemento visual puede abrir su actividad legible y, si corresponde, el detalle técnico protegido.
- La auditoría existente sigue siendo la única fuente de verdad y los contratos de permisos, tenant y privacidad permanecen intactos.
