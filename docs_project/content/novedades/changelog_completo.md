# Actualización: 2026-04-25

## Novedades para Usuarios
- **Nueva Vista de Prospectos:** Lanzamiento del módulo de prospectos con vista dual (panel/lista), gráficas de tendencia a 30 días y sistema de etiquetas de colores personalizables.
- **Gestión de Tareas:** Nuevo módulo integrado para alta, edición y filtrado de tareas operativas diarias.
- **Navegación Mejorada:** La barra lateral (sidebar) ahora es colapsable, manteniendo tus preferencias por usuario. La sección de Configuración tiene su propio acceso rápido.
- **Personalización Visual:** Nuevo selector de temas predefinidos con previsualización en tiempo real.
- **Cliente 360:** Mejora en el perfil de cliente con acceso rápido a etiquetas, acciones masivas y enlaces.
- **Buscador Global (Spotlight):** Nuevo buscador transversal accesible desde la cabecera para encontrar rápidamente cualquier entidad del CRM.

## Novedades para Desarrolladores e Integradores
- **Control de Permisos:** Se ha consolidado el sistema de permisos granulares por módulo para gestionar el acceso de los diferentes grupos de usuarios.

---

# Actualización: 2026-04-26

## Novedades para Usuarios
- **Avatares de Usuario:** Ahora puedes seleccionar y personalizar tu avatar desde tu perfil. Será visible en notas, tareas y el buscador global.
- **Vistas Avanzadas de Tareas:** Se incorporan los modos "Kanban" (arrastrar y soltar) y "Plan" (línea de tiempo temporal).
- **Campañas de Email:** Nuevo módulo para envíos masivos. Permite guardar borradores, segmentar audiencias y adjuntar archivos.
- **Hub de Notas 360:** Nueva vista centralizada para revisar todas las notas (de clientes y tareas) en formato lista o cuadrícula.
- **Portal de Clientes:** Lanzamiento oficial del portal para clientes. Sincronización automática de cuentas, acceso seguro y bloqueo manual de accesos.
- **Auditoría Global:** Nuevo registro histórico completo de acciones (quién, cuándo y qué se modificó) visible en Configuración.
- **Recuperación de Contraseñas:** Flujo automatizado para restablecer contraseñas de forma segura vía email.

## Novedades para Desarrolladores e Integradores
- **Motor SMTP Centralizado:** Las integraciones y módulos ahora comparten un motor de envío de correos unificado para garantizar la entregabilidad.

---

# Actualización: 2026-04-27

## Novedades para Usuarios
- **Centro de Notificaciones:** Nueva campana de alertas in-app para avisos del sistema, con opciones de marcado masivo.
- **Automatización (Triggers):** Nuevo panel para gestionar disparadores del sistema y reglas de negocio automatizadas.
- **Biblioteca de Medios:** Gestor centralizado de archivos para subir y enlazar imágenes o documentos en notas, clientes y tareas.
- **Centro de Seguridad:** Nuevo panel para monitorizar sesiones activas de los usuarios, permitiendo cerrar sesiones remotamente en caso de pérdida de dispositivos.
- **Analítica de Conversión:** Nuevos indicadores visuales de embudos de ventas y tiempos de respuesta.

## Novedades para Desarrolladores e Integradores
- **Lanzamiento REST API v1:** API oficial disponible con autenticación por API Key (con prefijo y hash seguro). Soporte CORS, rate limiting configurable y respuestas estándar.
- **Webhooks Salientes:** Sistema de suscripción a eventos en tiempo real con firmas de seguridad HMAC-SHA256 (`X-CRM-Signature`) y reintentos automáticos (backoff escalonado).
- **Endpoints Iniciales:** Disponibles recursos para consultar y mutar Clientes y Prospectos.

---

# Actualización: 2026-04-28

## Novedades para Usuarios
- **Tickets de Soporte Integrados:** El sistema de tickets pasa a ser una función principal del CRM. Incluye respuestas directas, cierre y widget en el panel principal.
- **Campos Personalizados (Fase 1):** Ahora puedes crear campos a medida para los perfiles de clientes. Estos campos se integran de manera natural en los formularios de alta y edición.
- **Despacho de Correos Asíncrono:** Las campañas de email ahora se envían en segundo plano, permitiéndote seguir usando el CRM sin esperar a que termine el envío.
- **Módulo Vertical - Bróker Hipotecario:** Nuevo simulador integrado con gestión de gastos, conversión automática a expedientes reales y panel financiero por cliente.
- **Privacidad y RGPD:** Nuevo flujo que permite a los clientes solicitar la eliminación de sus datos desde el portal, con opción de anonimización automática tras la aprobación del administrador.

## Novedades para Desarrolladores e Integradores
- **Documentación API Pública:** Lanzamiento de guías de integración y contrato OpenAPI (`/api/openapi.json`).
- **Interoperabilidad de Módulos:** El sistema ahora soporta dependencias entre módulos de terceros (`depends_on`, `provides`), bloqueando desinstalaciones que rompan otras integraciones.
- **Hooks de Campos Personalizados:** Disponible el evento `client.form.fields` para inyectar campos en la UI mediante módulos.

---

# Actualización: 2026-04-29

## Novedades para Usuarios
- **Pagos Integrados (Stripe):** Nuevo motor de pagos core. Permite generar cobros, enviar enlaces de pago y registrar transacciones automáticamente.
- **Autenticación en Dos Pasos (2FA):** Máxima seguridad añadida. Los usuarios (y clientes en el portal) pueden activar 2FA usando aplicaciones como Google Authenticator. Incluye códigos de recuperación de un solo uso.
- **App Instalable (PWA):** El CRM ahora puede instalarse como aplicación nativa en escritorio y móviles, con soporte básico para cortes de red (modo offline de lectura).
- **Módulo Vertical - Energía:** Nuevo CRM sectorial para agencias energéticas. Gestión de contratos, estados, liquidaciones, gerencias y comercializadoras.

## Novedades para Desarrolladores e Integradores
- **Core Payments API:** Endpoints habilitados para integraciones (`create_order`, `create_checkout`) y recepción de webhooks de proveedores de pago. Motor agnóstico preparado para extender a otros proveedores como Redsys.
- **Seguridad Endurecida:** Añadida protección anti-fuerza bruta progresiva y validación estricta de orígenes HTTP.

---

# Actualización: 2026-04-30

## Novedades para Usuarios
- **Constructor de Perfiles (Drag & Drop):** Nueva herramienta visual para diseñar cómo se ve la ficha del Cliente o Prospecto. Arrastra widgets (notas, tareas, agenda), cambia su tamaño y guarda plantillas según tu rol (ej. Comercial vs Soporte).
- **Calendario Semanal y Drag & Drop:** El calendario estrena vista semanal. Ahora puedes arrastrar eventos o ajustar su duración directamente con el ratón.
- **Tablas Personalizables:** Estandarización de todas las listas del CRM (clientes, tareas, tickets, etc.). Ahora puedes elegir qué columnas ver, ordenarlas y el sistema recordará tus preferencias.
- **Centro de Ayuda:** Nuevo acceso en la barra superior a manuales funcionales y registro de novedades del sistema.
- **Autocompletado de Direcciones:** Herramienta inteligente al escribir direcciones en clientes o contratos (Módulo Energía).

## Novedades para Desarrolladores e Integradores
- **Eventos Canónicos en Calendario:** Nueva arquitectura unificada (`calendar.providers`) que permite a módulos de terceros inyectar eventos con rangos temporales reales en el calendario global.
- **Layout Widgets API:** Extensibilidad para que módulos externos inyecten sus propios widgets en el editor de perfiles (Cliente/Prospecto).

---

# Actualización: 2026-05-01

## Novedades para Usuarios
- **Salud Operativa:** Nuevo panel visual en el Dashboard principal que monitoriza la carga del sistema y la actividad general.
- **Reuniones Profesionales:** Nuevo formato de evento en el calendario específicamente para reuniones. Incluye soporte para enlaces, duración, canal de la reunión y visualización directa en el Portal del Cliente.
- **Optimización Visual:** Eliminado el parpadeo de carga ("flash") al abrir fichas de clientes llenas de información.

## Novedades para Desarrolladores e Integradores
- **Inbound Engine (Recepción de Datos):** Nace el motor de ingesta de datos. Configura mapeos dinámicos, simula envíos y recibe datos externos de forma segura con soporte para firmas HMAC e Idempotencia (evita registros duplicados).
- **Integraciones móviles:** Mejoras en las capacidades disponibles para aplicaciones móviles y complementarias.

---

# Actualización: 2026-05-02

## Novedades para Usuarios
- **Motor Avanzado de Importación/Exportación (CSV):** Lanzamiento de la nueva herramienta de importación. Permite actualizar registros existentes inteligentemente (por DNI/Email) sin duplicarlos.
- **Modo "Simulacro":** Ahora puedes subir un Excel/CSV y hacer una simulación para ver si habrá errores antes de guardar los datos reales. Disponible en Clientes, Prospectos y Tareas.
- **Interfaz más Limpia:** Hemos reubicado los botones de exportación y configuración de columnas para mantener la pantalla libre de ruido visual, priorizando tu trabajo diario.

## Novedades para Desarrolladores e Integradores
- **DataPort Core:** Estandarización de las rutas de importación/exportación de datos. Las integraciones pueden basarse en contratos de datos estables para ingestas masivas.

---

# Actualización: 2026-05-04

## Novedades para Usuarios
- **Seguridad Pública (Captcha Inteligente):** Integración con Cloudflare Turnstile (captcha invisible) en la pantalla de inicio de sesión y portales para frenar bots sin molestar a los usuarios reales.
- **Módulo Vertical - Escuela de Natación (Preview):** Lanzamiento de la fase inicial del módulo para gestión de alumnos, listas de espera, finanzas y asignación de pistas de nado.

## Novedades para Desarrolladores e Integradores
- **Límites de Peticiones Públicas (Rate Limits):** Administradores pueden definir cuotas de lectura y escritura para endpoints expuestos públicamente, protegiendo las instancias contra abusos.
- **Cifrado en Reposo (At-rest):** Las credenciales de integraciones clave (como contraseñas SMTP y Secretos de Captcha) ahora se guardan cifradas en la base de datos de configuración.

---

# Actualización: 2026-05-05

## Novedades para Usuarios
- **Constructor de Landing Pages:** Nuevo módulo para crear páginas de aterrizaje públicas. Diseña bloques, títulos y captura clientes potenciales (Leads) que entran directamente a tu embudo del CRM.
- **Mapas Interactivos:** La ficha de cliente 360 ahora incorpora un widget de mapa real, que geolocaliza automáticamente la dirección física del cliente para visitas comerciales.

## Novedades para Desarrolladores e Integradores
- **Endpoints de Landing Públicos:** El módulo de landing expone alias de routing protegidos contra abuso (honeypot + server-side validation) para la inyección de leads mediante POST.

---

# Actualización: 2026-05-06

## Novedades para Usuarios
- **Navegación Ultrarrápida (Cliente 360):** Al añadir notas, agendar tareas o modificar datos dentro de la ficha de un cliente, la página ya no recarga. El refresco es instantáneo y localizado.
- **Estabilidad en Tareas:** Mejorado el sistema de filtrado de tareas; ya no perderás el contexto de tu vista actual al navegar rápidamente entre paneles.

## Novedades para Desarrolladores e Integradores
- N/A (Actualización centrada en UX/UI y renderizado asíncrono).

---

# Actualización: 2026-05-07

## Novedades para Usuarios
- **Módulo Vertical - Informática TI:** Gran actualización del módulo operativo para empresas tecnológicas:
  - Inventario de activos y planes de mantenimiento preventivo.
  - Gestión de incidencias e intervenciones.
  - Inventario y venta de licencias de software (suscripción o pago único).
  - Facturación automática de servicios recurrentes por ciclos.
  - Visibilidad integrada de activos y licencias en el portal del cliente TI.
- **Fluidez del Sistema:** Optimizaciones de rendimiento profundo que previenen bloqueos en la interfaz cuando varios usuarios navegan a gran velocidad por el sistema simultáneamente.

## Novedades para Desarrolladores e Integradores
- **Escalabilidad de espacios:** Mejoras de rendimiento y gestión de sesiones para espacios con mayor volumen de actividad.

---

# Actualización: 2026-05-09

## Novedades para Usuarios
- **Asistente de Configuración Rápida:** Los nuevos administradores ahora son recibidos por un asistente paso a paso para configurar el correo, instalar módulos y añadir la identidad visual de la empresa.
- **Trazabilidad Total en Tareas:** Al convertir un seguimiento (interacción) de un cliente o prospecto en una Tarea, el sistema guarda un enlace inteligente y un resumen de lo que se habló. El contexto comercial nunca se pierde.
- **Portal de Partners:** Los distribuidores e integradores de la plataforma ahora cuentan con un panel centralizado para dar de alta instancias de clientes, resetear accesos y monitorizar sus licencias activas.

## Novedades para Desarrolladores e Integradores
- **Tipado de Acciones en Frontend:** Soporte para respuestas de eventos personalizados (ej. `interaction_to_task`) permitiendo disparar notificaciones y banderas visuales asíncronas vía API o integraciones frontend.
