# Changelog — real_estate

## 0.10.0 — 2026-09-24

- Normalizada `views/form.php` con CoreHero, CorePines, CoreForm, CoreButton,
  CoreSelectable y CoreBadge, conservando los formularios y acciones existentes.
- Aislados los mounts de primitivas y los listeners en la raíz del fragmento
  para soportar render y refrescos HTMX repetidos.
- Endurecido el autocompletado: datos remotos renderizados con `textContent`,
  sin `innerHTML` ni eventos globales para las coordenadas.
- Añadidas pruebas de contrato PHP/SQLite y runtime JSDOM para pestañas, mapa y
  respuesta hostil del geocoder.

## 0.9.0 — 2026-08-01

- Ampliado el checklist documental con categorías, fecha de emisión, caducidad real y notas de validación.
- Registrado el usuario que valida cada documento y diferenciada la fecha límite operativa de la vigencia documental.
- Añadido cálculo de cumplimiento por inmueble con bloqueos, pendientes, rechazados, caducados y documentos fuera de plazo.
- Añadido checklist dinámico según tipo de inmueble, mandato y gestión de llaves.
- Añadidas métricas de bloqueos documentales en la cartera.
- Protegida la apertura de PDFs internos mediante descarga autorizada del módulo.

## 0.8.0 — 2026-08-01

- Añadidas ofertas vinculadas a inmueble, cliente/prospecto, contraoferta, depósito, financiación y validez.
- Integradas las ofertas con `CommercialDocumentService` para crear propuestas del core cuando está disponible.
- Añadidas reservas con control de exclusividad, depósito, vencimiento y referencia contractual.
- Añadido cierre de operación con cambio automático a vendido o alquilado.
- Añadida pestaña Ofertas / Cierre y métricas operativas en la cartera.

## 0.7.0 — 2026-08-01

- Añadida la vista `re_demand` para gestionar cartera de demanda de clientes y prospectos.
- Añadidos perfiles con rangos de presupuesto, superficie, estancias, ubicación y características.
- Añadido matching explicable y persistido entre demandas e inmuebles.
- Añadida pestaña Matching en la ficha y métricas de oportunidades en la cartera.
- Añadidos estados de oportunidad: nueva, revisada, enviada y descartada.

## 0.6.0 — 2026-08-01

- Añadida agenda de visitas por inmueble.
- Vinculadas las visitas a cliente, prospecto y agente.
- Sincronizadas las visitas con `core_calendar_events` usando contexto de módulo.
- Añadidos estados, resultado, valoración, feedback y recordatorios.
- Añadido acceso al evento desde la ficha y desde el calendario general.

## 0.5.0 — 2026-08-01

- Añadidos datos de captación y mandato: tipo, estado, vigencia, firma, referencia y condiciones.
- Añadidos precio del propietario, precio recomendado, valoración, mínimo interno y condiciones de negociación.
- Añadida configuración de comisión porcentual/fija y pagador.
- Añadido checklist documental con estados, obligatoriedad, fechas límite, notas y enlace a PDFs privados.
- El checklist se inicializa automáticamente al crear un inmueble.

## 0.4.0 — 2026-08-01

- Añadida línea temporal operativa por inmueble.
- Integradas notas y tareas del core con enlaces de origen inmobiliario.
- Añadido registro de eventos para cambios de ficha, estado, precio y multimedia.
- Añadidos formularios rápidos de nota y siguiente acción en la ficha.
- Preparada la relación de tareas reutilizando `TaskService` y los recordatorios existentes.

## 0.3.0 — 2026-08-01

- Añadido `re_followup`, Kanban de seguimiento de inmuebles con arrastre entre estados.
- Añadidas rutas configurables: alta, edición, reordenación y eliminación protegida si tienen inmuebles asignados.
- El estado pasa a ser texto controlado por las rutas, manteniendo los estados inmobiliarios actuales como valores iniciales.
- Añadidos botones de seguimiento desde cartera y ficha del inmueble.

## 0.2.0 — 2026-08-01

- Ampliada la ficha con superficies útil/construida, aseos, balcones, terrazas, gastos, cédula, entrega de llaves, orientación, uso, detalles de anexos y notas internas.
- Añadido certificado energético detallado con consumo y emisiones.
- Añadidos país, desglose de dirección, precio a consultar y visibilidad de título/ubicación exacta.
- Añadidos agente captador y oficina, manteniendo el agente comercial existente.
- Añadido equipamiento multi-valor con `CoreTagify`.
- Añadida descripción enriquecida con `CoreRichEditor` y fallback seguro.
- Generalizada la galería para fotos, vídeo, tour 360, planos y documentos internos.
- El portal muestra solo recursos públicos y redondea las coordenadas cuando la ubicación exacta no está autorizada.
- Actualizado el mapa de la ficha para consumir `CoreGeoMap` y cargar Leaflet mediante el loader del core.
