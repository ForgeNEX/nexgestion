# Retirada del IA Core legacy

El motor IA Core legacy se ha retirado del runtime del CRM. No existe un punto de entrada `app_ai()`, no se cargan sus providers y no se procesa su configuración desde Configuración.

## Estado actual

- No hay botones, paneles, resúmenes, asistentes de redacción ni rutas internas que invoquen este motor.
- No se exponen ni se guardan sus credenciales, proveedor, modelos o features.
- Las acciones históricas de resumen responden `410 Gone` durante la ventana de compatibilidad.
- Los módulos verticales que tengan IA propia mantienen sus contratos independientes.

## Superficie agentica vigente

La inteligencia se ejecuta fuera del CRM y opera mediante la API de agentes, scopes y acciones declaradas en `src/Agent/AgentManifestRegistry.php`.

Para correo, el agente puede leer el hilo y construir la respuesta en su propio runtime; el CRM solo recibe la operación final mediante `reply_mail_thread` o `POST /api/v1/mail/threads/{id}/reply`, según los scopes concedidos.

Para tickets, tareas, documentos, conocimiento y entidades, se deben usar las acciones agenticas existentes y sus APIs canónicas. No se reintroducen botones equivalentes en las vistas staff.

## Datos históricos

Las migraciones históricas y las tablas `ai_*` se conservan para no borrar snapshots sin una política de retención aprobada. La migración de retirada elimina los settings obsoletos y cualquier clave almacenada, pero no elimina esos snapshots.
