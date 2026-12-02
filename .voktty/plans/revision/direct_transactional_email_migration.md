# Correo transaccional directo y campañas Brevo

## Goal
Separar el envío SMTP inmediato de eventos operativos del motor de campañas, que solo usa Brevo por API.

## Tasks
- [x] Inventariar llamadas a cola SMTP y rutas de proveedor de campañas → Verificar: mapa de llamadas y tests existentes identificados.
- [x] Convertir el helper central de `core_notify` a SMTP directo y conservar auditoría de entrega → Verificar: no crea jobs genéricos de email.
- [x] Migrar los emisores transaccionales restantes del core desde `smtp_mailer_queue` a envío directo → Verificar: búsqueda sin llamadas de cola fuera de compatibilidad histórica.
- [x] Restringir campañas a Brevo y retirar opciones SMTP/Resend de validación, jobs y UI → Verificar: una campaña con otro proveedor se rechaza.
- [x] Añadir contratos de regresión y ejecutar sintaxis/pruebas → Verificar: tests de transporte, notificaciones y campañas pasan.
- [x] Retirar la campaña gestionada por plataforma y guiar la conexión de la cuenta Brevo del cliente → Verificar: no existe modo ni credencial de plataforma y el formulario explica la configuración mínima.

## Done When
- [x] Ningún evento transaccional nuevo depende del worker de email.
- [x] Campañas solo resuelven y envían por Brevo API.
- [ ] Los jobs históricos de email pueden seguir procesándose sin que se creen nuevos.
- [x] Las campañas solo pueden ejecutarse con una cuenta Brevo configurada por el cliente.
