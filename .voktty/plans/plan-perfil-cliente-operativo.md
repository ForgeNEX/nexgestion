# Perfil operativo de Cliente

## Objetivo

Reorganizar el detalle SPA de Cliente en un perfil visual persistente, actividad central sin formularios visibles y un rail derecho de contexto vivo.

## Alcance acordado

- Solo Clientes en esta primera entrega; Prospectos reutilizará la composición validada.
- La columna izquierda contiene identidad, etiquetas, rating, contacto, responsable y acciones inline.
- El botón `+` registra exclusivamente una interacción mediante modal mínimo.
- El centro conserva actividad y widgets visuales compactos; no calendarios ni formularios grandes.
- El rail derecho «Datos adicionales» se expande empujando el centro, muestra datos CRM y tarjetas externas de solo lectura, plegables y con enlace.
- Toda navegación y mutación mantiene el shell SPA/HTMX, sin hard refresh.

## Tareas

- [x] Auditar el detalle actual de Cliente, las acciones de interacción y el slideover reutilizable.
- [x] Extraer la composición base de perfil y aplicar la columna izquierda fija con edición inline.
- [x] Sustituir el alta visible de interacción por modal mínimo desde el botón `+`.
- [x] Implementar el slideover de contexto CRM con secciones colapsables y datos vivos.
- [x] Definir el punto `client_profile_signals` para tarjetas externas de solo lectura en el slideover.
- [x] Reducir el centro a actividad, widgets visuales y paneles `client.profile.panels` existentes; mapa, calendario y formularios auxiliares quedan fuera de la composición.
- [ ] Verificar navegación HTMX, responsive, permisos, accesibilidad y ausencia de hard refresh.

## Hecho cuando

- [x] La ficha se puede operar sin formularios persistentes.
- [x] Una interacción se registra desde modal y actualiza el historial SPA.
- [x] El contexto lateral se abre bajo demanda y no ocupa el centro.
- [x] Un módulo puede publicar una señal compacta sin acoplarse a la vista mediante `client_profile_signals`.

## Contrato de señales

Los módulos pueden emitir HTML de solo lectura con `client_profile_signals($clientId, ['surface' => 'quick_activity'])`. Debe ser una tarjeta compacta, sin formulario ni scripts, con prioridad visual, resumen y enlace de navegación propio. El core la encapsula en la sección plegable «Señales conectadas» del slideover.
