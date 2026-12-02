# AI Agentic Runtime for External Modules

Guia publica para modulos que quieran convivir con la IA agéntica del CRM sin conocer internals del core.

## 1. Principio base

La IA del CRM no consume tablas: consume contexto, contratos y acciones comprensibles.

Un modulo externo debe pensar en tres capas:
- contexto que puede aportar;
- acciones IA locales que puede exponer;
- limites de lo que no debe asumir del core.

## 2. Que puede hacer un modulo

### Aportar contexto

Via hooks como:
- `ai.context.customer`
- `ai.context.prospect`
- `ai.context.ticket`

El bloque debe responder:
- que esta pasando en tu dominio;
- que riesgo o oportunidad existe;
- que siguiente accion es razonable.

### Exponer acciones propias

Ejemplos:
- clasificar entidades del modulo;
- redactar mensajes;
- resumir periodos;
- preparar propuestas de respuesta;
- enriquecer registros del modulo.

Regla:
- la accion IA debe vivir dentro del modulo;
- el resultado debe respetar los contratos del router y del manifest.

### Preparar superficies amigables para agentes

Aunque el core no sea visible, el modulo puede:
- declarar bien sus `consumes`;
- escribir README tecnico claro;
- documentar acciones, payloads, permisos y estados;
- exponer textos de ayuda orientados a IA.

## 2.1 Qué debe saber "la IA del módulo" sobre este CRM

Si un equipo externo trabaja con una IA local o aislada dentro de `modules/`, esa IA debe asumir estas reglas:

- no tiene acceso al core completo;
- no debe intentar deducir contratos por tablas o nombres internos;
- debe tratar `clientes` y `prospectos` como centro del modelo de negocio;
- debe usar tareas reales, calendario proyectado y notificaciones del core cuando el caso lo requiera;
- debe preferir wrappers y superficies catalogadas antes que integrar librerías o flujos en paralelo.

En otras palabras:

- la IA del módulo no debe "inventarse un mini CRM";
- debe enchufarse al CRM existente.

## 3. Que no debe hacer un modulo

- no inventar scopes del core;
- no asumir acceso directo al prompt del sistema;
- no depender de tablas del core no documentadas publicamente;
- no pedir a un agente que edite fuera de `modules/<slug>/`;
- no acoplar su logica IA a un proveedor concreto si puede evitarlo.

## 4. Contrato de un buen bloque `ai.context.*`

Debe ser:
- corto;
- estable;
- orientado a negocio;
- explicativo sin depender de UI;
- util incluso si se lee aislado.

Debe incluir, cuando aplique:
- estado actual;
- riesgos;
- proximos vencimientos;
- owner o responsable;
- referencias clave del modulo;
- accion recomendada.

Debe evitar:
- dumps de columnas;
- HTML complejo;
- historicos inmensos;
- frases sin semantica operativa.

## 5. Contrato de una accion IA de modulo

Si el modulo expone una accion IA:
- documentar input esperado;
- documentar output esperado;
- documentar si escribe o solo sugiere;
- documentar permisos requeridos;
- documentar si usa contexto de cliente, prospecto, ticket o entidad propia.

Formato recomendado en README del modulo:

```text
Accion: ai_draft_message
Objetivo: redactar mensaje comercial breve para prospecto
Entrada:
- prospect_id
- tone
- objective
Salida:
- ok
- content
- meta opcional
Efecto:
- no persiste por si misma
Permiso:
- <view>.editar
```

## 5.1 Patrones de acciones IA recomendados

Buenos casos:

- preparar resumen de cliente o prospecto desde la óptica del módulo;
- clasificar severidad o estado de una entidad propia;
- redactar un borrador de correo o mensaje para revisión humana;
- proponer siguiente acción operativa;
- sintetizar hitos o riesgos antes de una reunión.

Malos casos:

- escribir directamente en tablas del core no documentadas;
- disparar acciones destructivas sin permiso explícito;
- mandar correos o notificaciones masivas sin política clara;
- crear entidades paralelas que dupliquen tareas, tickets o calendario.

## 6. Naming recomendado en manifest

### `agent_api` v1

Un módulo que quiera ser descubrible y operable por agentes declara `agent_api` en su `manifest.json`. El bloque describe el contrato; no convierte una action staff ni un archivo PHP en endpoint público.

```json
{
  "agent_api": {
    "version": 1,
    "entities": ["mi_entidad"],
    "read_models": [{"id": "mi_entidad", "supports_list": true, "supports_detail": true}],
    "read_endpoints": [{"id": "list", "method": "GET", "path": "/api/v1/agent/modules/mi_modulo/records?model=mi_entidad"}],
    "actions": []
  }
}
```

- Los endpoints declarados deben permanecer bajo `/api/v1/agent/modules/<slug>/` y contar con adaptador y autorización real.
- Un módulo sin `agent_api` sigue funcionando; se ofrece únicamente como descubrimiento legacy de vistas, actions y capacidades.
- `agent_manifest` solo existe como alias de compatibilidad para módulos ya publicados.

### `consumes`

Usar nombres semanticos y consistentes, por ejemplo:
- `crm_core.ai.context`
- `crm_core.notifications`
- `crm_core.tasks`
- `crm_core.billing`
- `crm_core.mail_runtime`

### acciones IA

Usar ids autoexplicativos:
- `ai_summary`
- `ai_classify`
- `ai_draft_message`
- `ai_customer_brief`
- `ai_ticket_context`

Evitar:
- `ask_ai`
- `magic`
- `assistant_do`

## 7. Relacion con Hermes y otros agentes

Un equipo externo debe asumir:
- el agente consumidor puede no ver el core;
- el agente consumidor puede no ver otros modulos;
- el agente decide mejor si el modulo expone contratos claros.

Por eso el modulo debe documentar:
- entidades del modulo;
- estados validos;
- acciones mutables;
- eventos o vencimientos relevantes;
- contexto que aporta a cliente/prospecto/ticket.

## 8. Superficies especialmente relevantes hoy

Para modulos modernos, tener presente:
- tareas reales del CRM para trabajo operativo;
- calendario como agenda/proyeccion, no como almacén arbitrario;
- contratos y propuestas/presupuestos como dominios reutilizables;
- runtime de correo unificado como capa futura de automatizacion.

## 8.1 Cuando la IA debe escalar a notificación o correo

Regla práctica:

- una mención o microinteracción no implica correo;
- una asignación relevante sí puede implicar notificación interna;
- un recordatorio crítico, evento próximo o bloqueo importante puede requerir correo según política del CRM;
- la IA del módulo debe documentar cuándo solo sugiere y cuándo dispara un flujo real.

Si una acción IA produce un evento para staff:

- usar `core_notify(...)` o la superficie común correspondiente;
- enlazar siempre a un destino donde el usuario pueda actuar.

## 9. Checklist IA para un modulo

- `manifest.json` declara `consumes` y `depends_on` reales.
- Existe `README.md` con entidades, acciones y estados.
- Si hay IA, existe seccion especifica en el README o `PROMPT_IA.md`.
- Si hay hooks `ai.context.*`, están descritos funcionalmente.
- No se inventan contratos del core no catalogados.

## 10. Lectura relacionada

- `modules/CORE_CAPABILITIES.md`
- `modules/HOOKS_AND_MOUNTS_CATALOG.md`
- `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`
