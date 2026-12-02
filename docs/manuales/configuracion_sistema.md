# Manual de Configuración del Sistema

Este documento detalla las 16 áreas de configuración del CRM. Estas secciones permiten adaptar el comportamiento, la seguridad y el aspecto del sistema sin necesidad de modificar el código.

## 1. General
Ajustes básicos del CRM como el nombre de la empresa, el idioma por defecto, zona horaria, formatos de fecha/moneda y logotipos principales. Afecta transversalmente a todos los módulos.

## 2. Campos personalizados
Permite extender el modelo de datos de las entidades principales (Clientes, Prospectos, etc.) añadiendo campos de texto, selectores, fechas o booleanos. Estos campos se inyectan automáticamente en los formularios de edición y vistas de detalle.

## 3. Temas
Gestión del Motor de Temas 2.0. Permite ajustar la identidad visual del CRM y sus módulos (colores primarios, logos, tipografías, y activar modos oscuros/claros o efectos como el Glassmorphism) tanto para el área de administración como para interfaces públicas.

## 4. Módulos
Administración de los módulos del sistema (activación, desactivación, desinstalación). Aquí se pueden habilitar funcionalidades extendidas (ej. `store_builder`, `taller`, `peluqueria`) según las necesidades del negocio.

## 5. Sidebar
Controla la estructura del menú lateral de navegación. Permite reorganizar los accesos directos, ocultar módulos inactivos y ajustar la jerarquía visual para los usuarios del CRM.

## 6. Seguridad
Gestión de políticas de acceso, expiración de sesiones, reglas de contraseñas, doble factor de autenticación (2FA) y bloqueos de IP para proteger el entorno.

## 7. Papelera
Sistema de retención (Soft Delete). Permite visualizar los registros eliminados temporalmente, restaurarlos si hubo un error o purgarlos de forma definitiva de la base de datos.

## 8. Portal clientes
Configuración de la extranet para clientes. Define qué información pueden ver, si pueden auto-registrarse, descargar facturas o interactuar con módulos que tengan área pública autenticada.

## 9. Auditoría
Registro de actividad del sistema (Activity Log). Permite trazar qué usuario realizó qué acción (creación, edición, eliminación) y cuándo, fundamental para la trazabilidad y la depuración de incidencias.

## 10. Usuarios
Gestión de los empleados o colaboradores que acceden al panel de control. Permite dar altas, bajas, forzar reseteos de contraseña y asignar grupos de permisos.

## 11. Grupos
Roles y perfiles de acceso (ACL). Define los niveles de permiso (lectura, escritura, borrado) sobre las diferentes áreas y módulos del CRM para aplicar el principio de mínimo privilegio.

## 12. API & Webhooks
Gestión de integraciones con terceros. Permite generar tokens API (Bearer) para acceso programático y configurar endpoints de webhooks para recibir notificaciones en tiempo real cuando ocurran eventos en el CRM.

## 13. Agentes IA
La operación agentica se configura mediante API keys, scopes y perfiles de agente. El razonamiento ocurre fuera del CRM y las acciones se ejecutan mediante la API; el motor IA Core legado no se expone en esta configuración.

## 14. Pagos
Configuración del `Payments Core`. Define las pasarelas (Stripe, PayPal, TPV Virtual), credenciales, modos de prueba/producción, divisas y reglas para el cobro de pedidos desde módulos como `store_builder`.

## 15. Facturación
Ajustes para la emisión de documentos fiscales. Incluye numeraciones y series, impuestos por defecto (IVA, IRPF), plantillas PDF y pies de página legales obligatorios.

## 16. Solicitudes RGPD
Área de cumplimiento legal. Gestiona las peticiones de los clientes para el derecho al olvido, exportación de datos y trazabilidad de consentimientos aceptados.
