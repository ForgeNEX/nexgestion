# Plan de salida VERI*FACTU básica

## Objetivo

Emitir facturas sencillas para pequeñas pymes con trazabilidad fiscal, QR y envío VERI*FACTU, activable por tenant únicamente tras superar preproducción AEAT.

## Alcance inicial

- Factura completa y simplificada cuando proceda, cliente nacional, IVA habitual y una o varias líneas.
- Rectificación/corrección mediante documentos nuevos; nunca alterar una factura ya emitida.
- Fuera inicialmente: TicketBAI, SII, divisas, regímenes especiales, facturación electrónica B2G y casuísticas fiscales no verificadas.

## Tareas

- [x] Definir la matriz funcional soportada: factura ordinaria nacional en EUR, IVA, destinatario identificado y sin IRPF/rectificativas inicialmente. → Verificar: validaciones asociadas en la emisión.
- [x] Restaurar y completar las validaciones del motor integrado desde `PROMPTS/Verifactu-PHP-main`, sin emitir ni construir XML si faltan NIF, nombre fiscal, serie/número, fecha, desglose o datos de software. → Verificar: validador interno independiente de Symfony ejecutado antes de XML/QR y prueba integrada de emisión/cola correcta.
- [x] Convertir la emisión en una transición atómica: borrador → numeración definitiva → registro inalterable con hash/XML/encadenamiento. → Verificar: bloqueo transaccional de borrador y serie al emitir.
- [x] Incorporar una cola fiscal persistente: en modo VERI*FACTU, la emisión crea el registro y programa su entrega AEAT; se guardan solicitud, respuesta, código y reintentos idempotentes. → Verificar: factura de prueba encola un único trabajo fiscal y queda pendiente sin enviar desde HTTP.
- [x] Implementar rectificativas y anulaciones según el caso soportado, enlazadas a la factura original y sin borrar historial. → Rectificativa R4 por diferencias y RegistroAnulacion independiente, ambos encadenados y auditables.
- [x] Integrar la representación documental: QR fiscal local, etiqueta según entorno y huella en PDF/vista de factura. → Verificar: el exportador recibe QR y hash tras emitir.
- [x] Añadir un panel de estado fiscal por factura: borrador, emitida pendiente, enviada, aceptada, aceptada con avisos, rechazada y error recuperable; acciones limitadas por estado. → La lista refleja también anulaciones y solo expone reintentos compatibles.
- [x] Preparar el alta fiscal por tenant: identidad del obligado, certificado, entorno, serie y fecha de activación; bloquear producción si el preflight falla. → Preflight visible y reutilizado por la cola; un tenant incompleto no puede remitir a AEAT.
- [x] Exponer continuidad fiscal ante baja: expediente ZIP descargable, explicación de custodia del obligado tributario y referencias oficiales AEAT en la zona de trazabilidad. → Verificar: el tenant puede descargar sus evidencias y consultar el alcance antes del cierre.
- [x] Automatizar la baja fiscal del tenant: suspensión efectiva, ventana contractual de 90 días con actividad fiscal o 30 sin ella, aviso semanal y purga posterior de datos operativos. → Verificar: política unitaria probada; el webhook real de prueba queda pendiente de validación controlada antes de operar contra un tenant comercial.
- [~] Ejecutar batería en preproducción AEAT con casos normales, errores y rectificativa; documentar evidencias y procedimiento operativo. → Procedimiento en `verifactu-preproduccion.md`; pendiente certificado y respuestas reales de AEAT.
- [ ] Activar un piloto controlado en producción para un tenant apto, con monitorización y plan de reversión operativo (sin borrar registros). → Verificar: una factura real aceptada, PDF/QR válidos y trazabilidad completa.

## Hecho cuando

- El CRM solo permite emitir los supuestos declarados como soportados.
- Cada emisión deja una evidencia inmutable y recuperable.
- AEAT puede aceptar el flujo en preproducción y el QR/PDF coincide con el registro fiscal.
- Producción se habilita por tenant y no por una bandera global.

## Decisiones pendientes antes de ejecutar

- Confirmar qué tipos concretos entran en la primera versión: solo facturas completas ordinarias o también simplificadas y rectificativas.
- Definir quién custodia y renueva el certificado: Nexgestion o cada pyme/partner.
- Validar con asesoría fiscal la declaración responsable y el momento exacto de activación comercial.
