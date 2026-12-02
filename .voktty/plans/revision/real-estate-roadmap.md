# Roadmap de evolución del módulo `real_estate`

## Objetivo

Convertir el módulo externo en el espacio operativo diario de una agencia inmobiliaria: datos completos del inmueble, seguimiento trazable, agenda, captación, matching, operaciones, documentación, portales y analítica, reutilizando las librerías y servicios del core.

## Orden de implementación

1. **Trazabilidad y seguimiento operativo** — completada
   - Línea temporal por inmueble.
   - Notas e interacciones rápidas.
   - Tareas vinculadas con responsable, fecha, prioridad y recordatorios.
   - Registro de cambios de estado, precio y multimedia.
   - Accesos desde ficha, listado y Kanban.
2. **Captación, mandato y propietario** — completada
   - Tipo de mandato, exclusividad, vigencia, valoración, precio recomendado, comisión y requisitos del propietario.
   - Checklist de documentación de captación y caducidades.
3. **Agenda y visitas** — completada
   - Visitas ligadas a inmueble, cliente/prospecto y agente.
   - Resultado, feedback, recordatorios y sincronización con calendario.
4. **Matching y cartera de demanda** — completada en v0.7.0
   - Criterios de búsqueda guardados.
   - Coincidencias inmueble–prospecto y avisos accionables.
5. **Ofertas, reservas y cierre** — implementada en v0.8.0
   - Ofertas, contraofertas, reservas, depósitos, estados, vencimientos y documentos.
6. **Documentación y cumplimiento** — completada en v0.9.0
   - Checklists legales, técnicos, financieros, de mandato y cierre según contexto del inmueble.
   - Diferenciación entre fecha límite operativa y caducidad real del documento.
   - Validación responsable, notas de auditoría, puntuación de cumplimiento y bloqueos para cerrar.
   - Protección de documentos internos frente al portal público.
7. **Publicación y sindicación**
   - Estado por portal/canal, exportaciones, feeds, mapeos y errores de publicación.
8. **Métricas y analítica**
   - Días en mercado, tiempo por estado, historial de precio, embudo y rendimiento por agente/oficina.
9. **Automatización e IA**
   - Descripciones, anuncios, alertas de inactividad, recomendaciones y automatizaciones configurables.
10. **Operativa móvil, permisos y calidad**
    - Acciones rápidas, permisos granulares, auditoría completa, pruebas y optimización responsive.

## Criterio de cierre de cada fase

Cada fase debe incluir persistencia compatible con SQLite y MySQL, permisos, integración con los servicios/librerías del core, interfaz usable desde la ficha del inmueble, validación PHP/JS y una prueba funcional reproducible.

## Fase 4 — alcance implementado

- Perfiles de demanda vinculados a prospectos o clientes.
- Criterios de operación, tipología, rangos de precio/superficie/estancias, ubicación y equipamiento.
- Puntuación explicable de coincidencias inmueble–demanda y persistencia de oportunidades.
- Panel de matching en la ficha del inmueble con revisión, envío y descarte.
- Vista diaria de cartera de demanda y métricas de oportunidades nuevas desde la cartera inmobiliaria.
- `CoreSelect`, `CoreTagify`, HTMX y persistencia compatible con SQLite/MySQL.

## Fase 5 — alcance implementado

- Ofertas vinculadas a cliente/prospecto e inmueble, con contraoferta, señal, validez, financiación y condiciones.
- Creación opcional de propuesta en `CommercialDocumentService` del core.
- Reserva única pendiente/activa por inmueble, con depósito y vencimiento.
- Cierre operativo trazable: reserva completada y cambio automático a vendido o alquilado.
- Estados de oferta y reserva, sincronización de estado de propuesta core y eventos en la línea temporal.

## Fase 6 — alcance implementado

- Campos de categoría, emisión, caducidad, notas y usuario validador en el checklist documental.
- Migración compatible con instalaciones existentes en SQLite y MySQL.
- Requisitos documentales dinámicos según tipología, mandato y disponibilidad de llaves.
- Cumplimiento por inmueble y cartera: porcentaje validado, bloqueos, pendientes, rechazados, caducados y fuera de plazo.
- Formulario privado integrado con `CoreSelect` y `CoreDatepicker`; el portal mantiene únicamente recursos públicos.

## Fase 1 — alcance inicial

- Añadir la relación de inmueble a notas y tareas del core de forma compatible con instalaciones existentes.
- Crear una actividad propia del módulo para eventos específicos del inmueble.
- Mostrar una línea temporal unificada en la ficha.
- Añadir formularios rápidos para nota y tarea.
- Registrar cambios relevantes desde las acciones existentes del módulo.
