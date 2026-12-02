# Inmobiliaria (`real_estate`)

Módulo externo para gestionar captación, cartera, publicación y multimedia de inmuebles desde el CRM.

## Superficies

- `re_panel`: cartera staff, filtros y estados.
- `re_form`: alta/edición de la ficha completa.
- `re_map`: mapa staff con `CoreGeoMap` y Leaflet bajo demanda.
- `re_followup`: Kanban de seguimiento comercial con estados/rutas configurables.
- `re_demand`: cartera de demanda y matching inmueble–cliente/prospecto.
- `real_estate_listing`: catálogo y ficha pública por `slug`.
- `re_dashboard`: widget de dashboard.
- `re_client_panel`: panel de propiedades en la ficha del cliente propietario.

La ficha incluye una pestaña de seguimiento con línea temporal, notas rápidas y tareas vinculadas al inmueble.

También incluye una pestaña de captación con mandato, valoración, precios internos y comisión, además de un checklist documental privado con estados, vencimientos y adjuntos PDF.

La pestaña de visitas crea reuniones en `core_calendar_events` con `context=module` y `context_id={property_id}`, manteniendo estado, visitante, resultado y feedback en `mod_re_property_visits`.

La cartera de demanda guarda perfiles de búsqueda en `mod_re_demand_profiles` y mantiene oportunidades puntuadas en `mod_re_property_matches`. La ficha del inmueble permite revisar, enviar o descartar cada coincidencia.

La pestaña Ofertas / Cierre usa `mod_re_property_offers` y `mod_re_property_reservations` para controlar ofertas, contraofertas, depósitos, reservas y cierres. Si el core comercial está instalado, cada nueva oferta puede crear una propuesta mediante `CommercialDocumentService`.

## Modelo funcional

`mod_re_properties` conserva los datos nucleares del inmueble y ahora distingue:

- identidad pública y título autorizado para web;
- operación, estado, captación, agente captador, agente comercial y oficina;
- país, dirección, desglose de portal/altura/puerta, zonas y coordenadas;
- superficies útil/construida, habitaciones, baños, aseos, balcones y terrazas;
- certificado energético con consumo y emisiones;
- gastos de comunidad e IBI con visibilidad pública independiente;
- equipamiento validado mediante `features_json`;
- datos operativos internos, llaves, cédula, orientación y uso a la firma;
- control de ubicación exacta frente a ubicación aproximada.

El propietario se relaciona mediante `client_id`; sus teléfonos y correo se leen desde `clients` y no se duplican en el módulo.

## Multimedia

La tabla histórica `mod_re_images` mantiene compatibilidad con fotos existentes y admite `media_kind`:

- `photo`
- `video`
- `tour360`
- `plan`
- `document`

Las nuevas cargas usan `app_module_upload_dir('real_estate', 'media')`. Los documentos internos se guardan como no públicos y se sirven mediante una acción protegida por sesión y permiso, nunca mediante su ruta directa. La galería usa `CoreFilePond` y la portada solo se asigna a fotografías públicas.

## Capacidades del core consumidas

- `CoreSelect` para enums y relaciones staff.
- `CoreTagify` para equipamiento multi-valor.
- `CoreRichEditor` para la descripción comercial, con fallback a textarea.
- `CoreDatepicker` para captación y entrega de llaves.
- `CoreMask` para código postal.
- `CoreFilePond` para multimedia.
- `CoreGeoMap` + `CRMAssetLoader.load('geo')` para mapas.
- HTMX y feedback global del shell staff.

## Contrato UI de la ficha

`views/form.php` consume CoreHero, CorePines para las secciones y CoreForm en
los controles de todos sus formularios. Los botones, pestañas seleccionables e
insignias salen de las primitivas oficiales; el mapa, FilePond, Tagify,
datepicker y selectores se montan dentro de la raíz del fragmento para tolerar
refrescos HTMX.

El autocompletado conserva `re_form&action=search_address` y el mismo mapeo de
dirección/coordenadas. La respuesta del geocoder se crea con nodos y
`textContent`; las sugerencias no concatenan HTML remoto y el evento del pin
vive en el fragmento, no en `window`. El contrato se cubre con
`tests/real_estate_form_uix_contract_test.php` y
`tests/real_estate_form_geocoder_runtime_test.js`.

## Seguimiento Kanban

La vista `re_followup` usa la clave de configuración `real_estate_followup_routes_v1`. Permite mover inmuebles por arrastre y editar etiquetas, orden y nuevas rutas desde el modal de configuración. No permite eliminar una ruta mientras existan inmuebles con ese estado.

## Seguimiento operativo

- `mod_re_property_activity` registra cambios de ficha, estado, precio y multimedia.
- Las notas reutilizan `core_notes` con `source_type=property`, `source_module=real_estate` y `source_ref={property_id}`.
- Las tareas reutilizan `TaskService` y `tasks.source_type=real_estate`, `tasks.source_id={property_id}`.
- La ficha combina los tres orígenes en una línea temporal y permite crear una nota o programar la siguiente acción.

## Captación y documentación

Los datos de mandato viven en `mod_re_properties`. El checklist vive en `mod_re_property_documents` y se inicializa dinámicamente según tipología, mandato y gestión de llaves. Cada elemento tiene categoría legal/técnica/financiera/mandato/cierre, estado, obligatoriedad, fecha límite operativa, fecha de emisión, caducidad real, notas de validación, usuario validador y PDF privado de `mod_re_images`. El cumplimiento se calcula por inmueble y no expone documentación interna en el portal público.

## Contratos públicos

- `GET router.php?view=re_panel`
- `GET router.php?view=re_form&id={id}`
- `GET router.php?view=re_map`
- `GET router.php?view=re_followup`
- `POST router.php?view=re_form&action=save_property`
- `POST router.php?view=re_form&action=save_activity`
- `POST router.php?view=re_form&action=save_document`
- `POST router.php?view=re_form&action=save_visit`
- `POST router.php?view=re_followup&action=update_followup_status`
- `POST router.php?view=re_followup&action=save_followup_routes`
- `POST router.php?view=re_form&action=upload_image`
- `POST router.php?view=re_form&action=delete_image`
- `GET router.php?public_alias=inmuebles`
- `GET router.php?public_alias=inmuebles&slug={slug}`

Las rutas siguen siendo las declaradas en `manifest.json`; no hay router físico ni endpoint paralelo.
