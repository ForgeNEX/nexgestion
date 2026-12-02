# Plan: bienvenida guiada del CRM

## Objetivo

Reemplazar el modal global de primera configuración administrativa por una
bienvenida educativa, personal y reanudable que use las guías contextuales ya
publicadas, enseñe el CRM por áreas y lleve a cada pantalla mediante la
navegación HTMX canónica sin mostrar destinos no permitidos.

## Decisión de arquitectura

- Clasificación: cambio estructural acotado a shell, ayuda y navegación.
- Reutilizar `assets/js/context-guides.js`, Driver.js, el endpoint
  `router.php?view=context_guides`, `user_settings` y `window.crmOpenView`.
- Extraer un catálogo único de guías y destinos desde la definición duplicada
  entre `router.php` y `assets/guides/index.json`; no crear un segundo sistema
  de tours ni usar la burbuja IA como fuente de pasos.
- El nuevo estado será por usuario (`crm_guided_onboarding_v1`), nunca global.
  `completado`, `pospuesto` y progreso deben poder reanudarse; los ajustes de
  negocio, SMTP, captcha y seguridad seguirán exclusivamente en Configuración.
- El estado histórico `first_setup_wizard_state_v1` y su flag global no se
  borran durante la migración, pero dejarán de decidir la visibilidad de la
  nueva bienvenida. La ruta histórica se conserva como compatibilidad hasta
  auditar consumidores y pruebas.

## Alcance y fronteras

- Permitido: `admin.php`, `router.php`, acción de estado de bienvenida,
  catálogo/JSON de guías, runtime de guías, pruebas focales y documentación
  canónica de rutas/capacidades/continuidad.
- Excluido: guardar configuración general desde el modal, modificar permisos,
  alterar rutas de Clientes/Tareas/Configuración, cambiar la burbuja IA,
  reescribir los manuales Markdown o incluir módulos externos en la primera
  entrega.
- Preservar: permisos actuales de cada destino, `HX-Push-Url`, scroll del
  shell, comportamiento de Configuración SPA, accesibilidad de Driver.js y la
  posibilidad de configurar legal, correo y seguridad manualmente.

## Tareas

- [ ] Caracterizar el wizard actual y fijar la matriz de acceso: modal visible
  por usuario, pasos iniciales de Dashboard, Clientes/Prospectos, Tareas y
  Configuración sólo si existe permiso. → Verificar: matriz PHP/JS que no
  expone ninguna ruta sin permiso ni bloquea a usuarios no administradores.
- [ ] Consolidar el catálogo de guías contextuales en una fuente core con
  `id`, permiso(s), archivo, mount, título y rutas `router`/`admin` opcionales.
  → Verificar: `context_guides` sigue entregando el mismo índice y cada JSON
  existente conserva su guía y control de permisos.
- [ ] Extender `CRMContextGuides` para iniciar una guía concreta tras una
  navegación HTMX estable, informar si no hay pasos visibles y cerrar de forma
  limpia al cambiar de vista. → Verificar: una guía de Configuración se abre
  después de su swap, conserva URL/scroll y no duplica listeners tras HTMX.
- [ ] Sustituir el contenido del modal por una bienvenida CorePines con una
  ruta corta de aprendizaje, progreso visible, explicación de cada área,
  acciones «Ver pantalla y continuar», «Saltar por ahora» y «Finalizar».
  → Verificar: no se renderiza ningún campo de empresa/SMTP/captcha ni se crea
  un overlay paralelo al contrato CorePines.
- [ ] Crear el endpoint de estado personal y enrutarlo fuera de Seguridad:
  validar CSRF, identidad de sesión y transiciones `pending/active/paused/
  completed`; conservar compatibilidad de la ruta anterior sin escribir
  `settings`. → Verificar: el estado de un usuario no modifica el de otro ni
  el flag global histórico, y una petición no autenticada o inválida falla.
- [ ] Conectar cada tarjeta del onboarding con `window.crmOpenView` y el
  catálogo autorizado; al terminar el swap arrancar la guía correspondiente y
  persistir el paso alcanzado. → Verificar: Tareas y Configuración actualizan
  `#main-content`, URL y guía sin `window.location` salvo fallback técnico.
- [ ] Añadir reapertura accesible desde Ayuda/menú contextual y reglas de
  rollout para usuarios existentes; la bienvenida debe poder retomarse sin
  obligar a repetirla. → Verificar: un usuario completado puede relanzarla y
  un usuario pospuesto no recibe un bloqueo global.
- [ ] Añadir contratos PHP/JS para catálogo, permisos, estado, navegación y
  ausencia de datos administrativos; ejecutar pruebas, lint, `git diff --check`
  y smoke autenticado desktop/móvil. → Verificar: rutas, permisos, HTMX,
  teclado/Escape/foco, progreso y reanudación funcionan sin regresión de las
  guías existentes.

## Criterios de cierre

- Un usuario nuevo entiende las áreas disponibles y puede abrir una pantalla
  educativa desde el modal sin perder la navegación normal del CRM.
- La ruta nunca enseña ni intenta abrir Clientes, Tareas o Configuración sin
  permiso; la configuración técnica no se solicita en la bienvenida.
- Las guías existentes mantienen su botón «Guía de esta sección» y pasan a ser
  también la fuente del recorrido inicial.
- El estado es individual, reanudable y auditable; no hay un «descartar para
  siempre» global.

## Decisión de producto a validar antes de implementar

La primera entrega se plantea como recorrido común de cuatro áreas del core.
Los módulos externos quedarán fuera hasta que su manifiesto pueda declarar una
guía de onboarding y un destino seguro; así se evita presentar funcionalidades
que un tenant no tiene instaladas.
