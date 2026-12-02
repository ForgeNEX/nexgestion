# Bitácora de Implementación CRM (Abril 2026)

Fecha: 2026-04-29
Ámbito: Mejoras CRM core, UX operativa, IA modular, vistas editables, seguimiento prospectos, flujo tareas, launchpad y ajustes de navegación.

## 1) Clientes y Prospectos: navegación y perfil

- Se eliminó la apertura modal inestable para representantes de empresa y se normalizó navegación directa a perfil relacionado.
- En clientes, el click sobre entidades/relaciones ahora redirige correctamente a perfil destino (sin romper contexto).
- Se corrigieron warnings en vista de prospectos por variables indefinidas en entradas a detalle/lista.

Resultado:
- Menos errores de DOM/HTMX.
- Flujo más robusto y predecible para usuarios no técnicos.

## 2) Notas y adjuntos

- Se simplificó la experiencia de adjuntar archivos en notas evitando dependencia de introducir IDs manuales.
- Integración orientada a selección por modal/listado de medios (flujo usuario-centrista).

Resultado:
- Menor fricción operativa y menos errores de entrada manual.

## 3) Automatizaciones (Triggers)

- Se amplió la visión de triggers de “solo crear” a “operar/gestionar” eventos y acciones reutilizando lógica del core.
- Enfoque dual de UX:
  - Vista básica por clicks (usuario estándar).
  - Vista avanzada para operadores técnicos.
- Revisión de términos internos expuestos (ej. `client_type`) para evitar barreras de adopción.

Resultado:
- Base preparada para automatización usable sin necesidad de conocer internals del CRM.

## 4) IA como motor core transversal

- Se consolidó enfoque de IA única a nivel core, activable/desactivable globalmente.
- Módulos internos/externos deben consumir el motor IA del sistema (no IA embebida ad-hoc por módulo).
- Integración inicial validada en perfil cliente y extendida a prospectos.
- Unificación visual del bloque IA:
  - Estilo y color consistentes en todo el CRM.
  - Iconografía unificada configurable desde código base.
  - Efecto de escritura progresiva del texto para mejorar percepción contextual.

Resultado:
- Gobernanza central de IA (proveedor/API configurable por dueño).
- Identidad visual uniforme para todas las superficies IA.

## 5) Optimización de tokens IA

- Se planteó y aplicó estrategia con modos de consumo seleccionables desde core IA:
  - Modo normal (contexto amplio).
  - Modo ahorro de tokens (contexto comprimido/filtrado).
- La selección se aplica como política del core para nuevas integraciones IA.

Resultado:
- Control de coste/rendimiento sin duplicar lógica por módulo.

## 6) Nuevos bloques de contexto en perfiles

- Se añadieron/fortalecieron bloques orientados a enriquecer contexto del lead/cliente:
  - Registro de interacciones.
  - Seguimientos próximos.
  - Mejor aprovechamiento de columna y espacio operativo.

Resultado:
- Más contexto accionable para usuario y para resúmenes IA.

## 7) Constructor de vistas (drag & drop por usuario)

- Se implementó/ajustó constructor para ordenar widgets visualmente.
- Persistencia por usuario activo (no global para todos).
- Correcciones en perfiles donde bloques estaban hardcodeados arriba e impedían reordenación real.
- Ajuste UX: salir de modo edición tras guardar (consistencia con dashboard).

Resultado:
- Personalización real de layout por usuario sin afectar al resto.

## 8) Sidebar y escalabilidad de módulos

- Se habilitó desplazamiento cuando hay muchos módulos instalados.
- La barra se oculta por estética y aparece durante scroll/interacción.

Resultado:
- Se evita pérdida de módulos inferiores en instalaciones grandes.

## 9) Launchpad de módulos (estilo app grid)

- Se creó acceso global tipo launchpad (overlay completo) con:
  - Grid de módulos instalados.
  - Buscador integrado.
  - Cierre por botón y click fuera.
  - Correcciones de centrado sobre viewport completo (sin sesgo por sidebar).
  - Scroll interno cuando hay muchos módulos.

Resultado:
- Navegación rápida entre apps/módulos sin depender de longitud del sidebar.

## 10) Módulo fichador / RRHH (línea funcional)

- Se definió e inició potenciación para lógica RRHH (turnos, jornadas, fichajes, gestión administrativa).
- Base orientada a control de personal y operación diaria desde CRM.

Resultado:
- Hoja de ruta activa para convertir fichador en módulo operativo completo.

## 11) Bugfixs de módulos externos

- Se corrigió residuo de menú superior “Nueva recepción” al desinstalar módulo de taller.
- Revisión de estabilidad JS de módulo hipotecas (intermitencias reportadas).

Resultado:
- Menor acoplamiento residual tras desinstalación.

## 12) Prospectos: nuevo modo Seguimiento (Kanban)

Se implementó `modo=seguimiento` en prospectos con:

- CTA `Seguimiento` en panel (junto a `Ver listado`).
- Kanban por estados/rutas configurables.
- Drag & drop entre columnas.
- Previsualización de caída (placeholder + resaltado de columna).
- Animación snap al soltar tarjeta.
- Estrellas clicables por tarjeta (priorización visual por usuario).
- Acción rápida `+` para abrir modal “Programar actividad” (reusa lógica de interacción de perfil).
- Modal `Ajustar rutas` visual (drag & drop) con guardado de orden y etiquetas.

Backend agregado:
- `actions/prospectos/update_followup_status.php`
- `actions/prospectos/save_followup_rating.php`
- `actions/prospectos/save_followup_routes.php`
- Router actualizado para nuevas acciones y respuestas JSON donde aplica.

Regla de negocio reforzada:
- No se permite eliminar una ruta si aún tiene prospectos asignados. Deben moverse antes en el kanban.

UX simplificada final:
- Usuario ya no ve/edita slug en rutas de prospectos.
- El ID interno se conserva oculto o se autogenera desde etiqueta para nuevas rutas.

## 13) Tareas: Configurar flujo modernizado

- `Configurar flujo` migrado a patrón visual tipo rutas:
  - Lista drag & drop de pasos.
  - Edición inline de nombre.
  - Añadir/Quitar pasos.
  - Guardado único de flujo.
- Se añadió acción masiva:
  - `actions/tareas/save_steps_bulk.php`
- Router actualizado para `save_steps_bulk`.

Regla de negocio reforzada:
- No se permite quitar un paso que tenga tareas asignadas. Primero deben moverse.

UX simplificada final:
- Usuario no ve/edita slug ni activo/oculto en pasos.
- Slug interno oculto (existente) o autogenerado desde nombre al crear.

## 14) Estado actual (resumen ejecutivo)

Completado:
- IA core transversal (base operativa + unificación UI).
- Constructor de vistas por usuario.
- Launchpad modular.
- Seguimiento prospectos en kanban premium.
- Configurar flujo tareas modernizado.
- Reglas de seguridad de borrado con dependencias.

Pendiente recomendado inmediato:
- Mensajería inline dentro de modales para errores de validación (evitar alertas del navegador).
- Telemetría básica de uso (rutas, drag/drop, guardados).
- Tests de regresión HTMX/JS en modales clave.

## 15) Archivos clave tocados en la fase reciente

- `views/prospectos.php`
- `views/tareas.php`
- `router.php`
- `actions/prospectos/update_followup_status.php`
- `actions/prospectos/save_followup_rating.php`
- `actions/prospectos/save_followup_routes.php`
- `actions/tareas/save_steps_bulk.php`

---
Documento generado para continuidad de implementación y handoff técnico.
