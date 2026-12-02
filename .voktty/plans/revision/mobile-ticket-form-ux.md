# Experiencia móvil de tickets y formularios

## Goal
Mostrar tickets y respuestas de formularios como información legible y accionable, sin metadatos internos.

## Tasks
- [x] Localizar las rutas, modelos y renderizadores afectados.
- [x] Crear texto reutilizable para enlaces web, correo y teléfono.
- [x] Presentar respuestas de formularios desde su esquema y valores enviados.
- [x] Traducir estados/prioridades y ocultar identificadores técnicos en tickets y detalles genéricos.
- [x] Ejecutar formato y comprobación de diferencias; el análisis Flutter queda bloqueado por enlaces de plugins de Windows.

## Done When
- [x] Los valores de formularios se muestran con sus etiquetas, sin JSON ni `schema_snapshot`.
- [x] Teléfonos, correos, URLs y direcciones abren su aplicación correspondiente.
- [x] La interfaz no expone estados internos ni IDs de asignación en tickets, formularios y los estados detectados en el barrido.
