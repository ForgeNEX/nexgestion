# Plan — módulos externos en la app móvil

Este plan queda integrado en la pasada funcional de expansión de
`plan-expansion-app-android-flutter.md`: primero se consolida el shell y el
contrato común, después se eligen verticales por valor operativo. `fichador` y
`work_reports` ya validan renderers nativos. `taller_reparaciones` queda
seleccionado como primer piloto de módulo externo con trabajo diario; los
siguientes módulos no deben añadirse por disponibilidad técnica, sino por
necesidad demostrable y contrato de permisos/operaciones completo.

## Decisiones cerradas

- La app móvil es un *companion*: expone operaciones rápidas y personales, no la administración completa de cada módulo.
- Los módulos se descubren dinámicamente, pero la app solo interpreta un contrato declarativo y versionado. No cargará HTML, JavaScript ni rutas arbitrarias entregadas por un tenant.
- `list_v1` y `form_v1` usan un esquema `ui` cerrado y validado por el core; el renderer genérico ya permite consulta, búsqueda, alta y edición online básica cuando las operaciones autorizadas lo permiten.
- `fichador` es la referencia de permisos y trabajo personal. El piloto de
  dominio externo es `taller_reparaciones`: tablero diario, ficha de orden,
  estados, planificación con responsable, notas, piezas y recepción básica
  con cliente/vehículo. La recepción con cámara/firma se implementará después
  de cerrar el contrato de medios.

## Plan de ejecución

1. **Definir el contrato `staff_mobile` en los manifiestos.**
   Extender `manifest.json` con una sección opcional y versionada: identidad de navegación, icono de un catálogo cerrado, orden, permiso de acceso, `screen_type` permitido, capacidades y acciones declaradas. Añadir reglas de validación al validador de manifiestos.
   - Verificación: un manifiesto inválido (tipo de pantalla, permiso o acción desconocida) falla en `scripts/validate_module_manifests.php`.

2. **Crear el descubrimiento seguro desde el core.**
   Exponer `GET /staff/modules`, autenticado por `StaffSession`, que use `GestorModulos` y los permisos efectivos del grupo. Solo devolverá módulos físicos, instalados, habilitados, con contrato móvil válido y autorizados para el usuario; nunca secretos, paths locales ni código de UI.
   - Verificación: al instalar, habilitar, deshabilitar o retirar un módulo, la respuesta cambia; un usuario sin permiso no lo recibe.

3. **Establecer un dispatcher de API móvil para módulos.**
   Registrar rutas bajo `/staff/modules/{slug}/…` con autenticación móvil, comprobación de módulo activo, acceso de grupo y permiso granular antes de invocar el adaptador del módulo. Las respuestas seguirán un sobre JSON y errores normalizados del API actual.
   - Verificación: llamadas directas sin sesión, con módulo deshabilitado o permiso insuficiente devuelven `401/403/404` sin ejecutar acción.

4. **Crear el adaptador móvil de `fichador`.**
   Separar de sus actions web el contrato móvil: estado actual y siguiente acción permitida, resumen de jornada, historial propio, acumulados del período, configuración de precisión/geovalla visible para el usuario, y listado/alta de sus propias ausencias. Mantener administración de personal, cierres, horarios y auditoría avanzada exclusivamente en web.
   - Verificación: los datos del endpoint pertenecen solo al usuario autenticado y cada transición de fichaje conserva las reglas existentes de secuencia y auditoría.

5. **Implementar la ubicación nativa con consentimiento.**
   Añadir el permiso Android/iOS y el servicio Flutter de localización de alta precisión. Antes de fichar, consultar el contrato del tenant: si exige GPS, precisión o geovalla, bloquear el envío sin una posición válida; si no lo exige, no pedir ubicación. La validación definitiva seguirá en servidor y no habrá cola offline de fichajes.
   - Verificación: denegar permiso impide fichar solo cuando el tenant lo exige; precisión insuficiente o fuera de geovalla se rechaza también desde el servidor.

6. **Integrar catálogo y sidebar Flutter.**
   Recuperar `/staff/modules` tras iniciar sesión y al volver a primer plano; combinar módulos base con los descriptores remotos. Mostrar `Fichador` únicamente cuando el contrato lo autorice y ocultarlo inmediatamente si el servidor devuelve revocación/403. Cachear únicamente el catálogo visual, nunca permisos como verdad de seguridad.
   - Verificación: activar/desactivar Fichador o cambiar permisos en CRM actualiza el menú tras refrescar sesión y el acceso directo no elude el control.

7. **Construir la vista móvil `time_clock_v1`.**
   Usar un renderer Flutter nativo para el tipo declarado: tarjeta de estado, acción primaria contextual (entrada/salida/pausa), resumen de horas, historial y ausencias. Incluir estados de carga, sin conexión y errores recuperables; permitir crear ausencia, pero no aprobarla ni editar la de terceros.
   - Verificación: cada una de las cuatro transiciones, creación de ausencia y consulta de horas funciona en móvil y refleja el resultado al recargar.

8. **Preparar extensibilidad sin acoplar el core a una vertical.**
   Documentar renderizadores permitidos iniciales (`time_clock_v1`, `route_execution_v1`, `list_v1`, `form_v1` y `workshop_v1`) y la pauta para que futuros módulos registren contrato y adaptador sin modificar el sidebar ni el router Flutter base.
   - Verificación: añadir un manifiesto de ejemplo con un renderer no soportado no aparece en la app y queda señalado por validación/telemetría.

9. **Pruebas, observabilidad y documentación.**
   Cubrir descubrimiento, permisos, lifecycle de módulos, rutas del adaptador, reglas de geolocalización y UI Flutter. Registrar fallos de carga del contrato sin datos sensibles. Actualizar `modules/fichador/README.md` y crear su changelog/bitácora, además de `PROMPTS/docs/MODULOS.md`, `API.md`, `RUTAS_CONTRATOS.md`, `proyectotecnico.txt`, changelog y bitácora globales.
   - Verificación: tests de autorización y contrato pasan; análisis/lint PHP y Flutter sin errores nuevos; la documentación describe las rutas, el manifest y los límites del companion.

## Orden recomendado

Primero 1–4 (contrato y servidor), después 5–7 (app y piloto), y finalmente 8–9. Así Fichador aporta la referencia personal y Taller valida el contrato de dominio antes de abrirlo a otros módulos.
