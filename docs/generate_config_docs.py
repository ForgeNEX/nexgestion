import os

docs_dir = r"Y:\proyectos\webs\www\crm_dehesa\docs\manuales\configuracion"
os.makedirs(docs_dir, exist_ok=True)

docs = {
    "01_general.md": """# Configuración: General

## Propósito
Esta sección centraliza los ajustes básicos y globales de NEXGestión. Afecta transversalmente a todos los módulos y define la identidad básica de la plataforma.

## Campos y Opciones
- **Nombre de la Empresa:** Se utiliza en correos, facturas y encabezados del sistema.
- **Idioma por defecto:** Idioma en el que se inicializan los nuevos usuarios.
- **Zona Horaria (Timezone):** Fundamental para que los registros de auditoría y fechas de creación coincidan con la operativa local.
- **Formato de Fecha y Hora:** Ej. `DD/MM/YYYY` o `YYYY-MM-DD`.
- **Formato de Moneda:** Moneda principal operativa (ej. EUR, USD).
- **Logotipos:** Subida de logo principal (header) y logo compacto (favicon o sidebar plegado).

## Casos de uso comunes
- **Cambio de razón social:** Si la empresa cambia de nombre, se actualiza aquí y todas las comunicaciones futuras usarán el nuevo nombre.
- **Ajuste de huso horario:** Si el servidor está en UTC pero la empresa opera en CET, ajustar aquí evita descuadres en el calendario (FullCalendar).
""",

    "02_campos_personalizados.md": """# Configuración: Campos personalizados

## Propósito
NEXGestión permite extender el modelo de datos sin alterar la estructura base de la base de datos (tablas core), utilizando un motor de campos dinámicos.

## Tipos de Campos Soportados
- **Texto Corto / Largo:** Para anotaciones simples.
- **Numéricos:** Para KPIs, límites o metas.
- **Selector (Dropdown):** Lista de opciones predefinidas.
- **Booleano (Sí/No):** Casillas de verificación.
- **Fecha / Fecha y Hora:** Fechas límite, cumpleaños, aniversarios.

## Asignación a Entidades
Se pueden crear campos para:
- Clientes
- Prospectos (Leads)
- Pedidos / Proyectos

## Paso a paso para crear un campo
1. Entrar en **Configuración > Campos Personalizados**.
2. Hacer clic en **Nuevo Campo**.
3. Seleccionar la **Entidad** (ej. Cliente).
4. Definir el **Nombre interno** (ej. `nivel_riesgo`) y el **Nombre visible** (ej. "Nivel de Riesgo").
5. Elegir el **Tipo** (Selector).
6. (Opcional) Si es selector, introducir las opciones separadas por comas.
7. Guardar. El campo aparecerá automáticamente en el formulario de clientes y en la vista de detalle.
""",

    "03_temas.md": """# Configuración: Temas (Motor 2.0)

## Propósito
Controlar la estética y la experiencia de usuario (UX) tanto en el panel de administración como en las vistas públicas (tiendas, portal de clientes) mediante el Motor de Temas 2.0.

## Capacidades del Motor 2.0
- **Paletas de color:** Definir Color Primario, Secundario, Peligro, Éxito y Advertencia.
- **Estilo de Layout:** Elegir entre bordes rectos o redondeados (border-radius variables).
- **Glassmorphism:** Activación de fondos translúcidos con efecto desenfoque (backdrop-blur) en modales, cabeceras y menús flotantes.
- **Modos de Color:** Soporte estricto para Modo Claro (Light Theme neutro profesional) o Modo Oscuro (Studio Pro dark theme).
- **Tipografía:** Selector de fuente principal (ej. Inter, Roboto).

## Flujo de actualización
1. Acceder a **Configuración > Temas**.
2. Elegir el entorno (Staff UI o Portal Público).
3. Modificar la variable visual (ej. cambiar el color primario de azul a verde).
4. Al guardar, las variables CSS se regeneran globalmente e inyectan en tiempo real sin requerir recargar la página gracias al binding de Alpine.js.
""",

    "04_modulos.md": """# Configuración: Módulos

## Propósito
NEXGestión está diseñado como un core monolítico pero modular. Aquí se administran las extensiones de funcionalidad (Módulos) que adaptan el CRM a diferentes nichos o sectores.

## Gestión del Ciclo de Vida
- **Instalar:** Carga un módulo desde el directorio `modules/` e inyecta sus tablas en la base de datos (ejecutando migraciones).
- **Activar / Desactivar:** Un módulo desactivado oculta sus rutas, botones y lógicas del sistema sin perder los datos de la base de datos.
- **Desinstalar:** (Acción destructiva) Elimina las tablas del módulo y lo retira del sistema.

## Módulos de Ejemplo
- **Store Builder:** Crea una tienda comercial pública.
- **Taller / SAT:** Gestión de reparaciones, estados y técnicos.
- **Peluquería / Citas:** Gestión de agendas, turnos y servicios.
- **Inmobiliaria:** Fichas de inmuebles, portales web.

## Resolución de dependencias
Si un módulo depende de otro (ej. Store Builder requiere Payments Core), el sistema impedirá activar el primero sin el segundo.
""",

    "05_sidebar.md": """# Configuración: Sidebar (Navegación)

## Propósito
La estructura del menú lateral puede volverse compleja a medida que se instalan módulos. Esta sección permite a los administradores organizar qué ven los usuarios.

## Funciones principales
- **Reordenar:** Sistema drag-and-drop para mover opciones hacia arriba o abajo.
- **Agrupar:** Crear carpetas/acordeones (ej. "Ventas", "Operaciones") para anidar opciones.
- **Ocultar:** Esconder opciones nativas que no aplican al negocio.
- **Cambiar Iconos:** Seleccionar iconos de la librería (ej. Phosphor Icons o Heroicons) para representar la opción visualmente.

## Impacto en Usuarios
Los cambios en el Sidebar son globales, pero el sistema de roles/grupos (Configuración > Grupos) se aplica después. Si un usuario no tiene permiso para ver "Facturación", esa opción no se renderizará, independientemente de cómo se configure el Sidebar global.
""",

    "06_seguridad.md": """# Configuración: Seguridad

## Propósito
Proteger el entorno de NEXGestión contra accesos no autorizados y fugas de información.

## Políticas disponibles
1. **Reglas de Contraseña:** Obligar a una longitud mínima, uso de mayúsculas, números y símbolos.
2. **Expiración de Sesión:** Tiempo máximo de inactividad (ej. 30 minutos) antes de que el token JWT expire o se cierre la sesión en PHP.
3. **Bloqueo tras reintentos (Brute Force):** Bloquear temporalmente una IP o cuenta tras X intentos fallidos.
4. **Doble Factor de Autenticación (2FA):** Obligar a todos los usuarios staff a escanear un QR (Google Authenticator / TOTP) para iniciar sesión.
5. **Lista Blanca de IPs:** Restringir el acceso al panel staff únicamente a direcciones IP específicas (ej. la IP fija de la oficina).

## Riesgos y mitigaciones
- Activar la lista blanca de IPs requiere cuidado: si la IP dinámica del administrador cambia, podría quedarse fuera. Hay un comando por consola (`php bin/reset_ip_whitelist.php`) en caso de emergencia.
""",

    "07_papelera.md": """# Configuración: Papelera (Soft Delete)

## Propósito
NEXGestión emplea borrado lógico (Soft Delete) en sus entidades críticas (clientes, pedidos, facturas). Los registros "borrados" siguen en la base de datos pero marcados como `deleted_at = YYYY-MM-DD`.

## Operativa de la Papelera
- **Visualización:** Lista todos los registros eliminados, indicando quién los eliminó y cuándo.
- **Restauración:** Permite devolver el registro a su estado activo con un clic.
- **Purga Definitiva (Hard Delete):** Elimina el registro físicamente de la base de datos. ¡Atención! Esta acción rompe dependencias (si se purga un cliente, se purgarán en cascada o quedarán huérfanas sus notas/pedidos dependiendo de la clave foránea).

## Políticas Automáticas
Se puede configurar la "Purga Automática" para que el sistema elimine físicamente los registros que lleven más de X días (ej. 30 días) en la papelera, aliviando el espacio de almacenamiento.
""",

    "08_portal_clientes.md": """# Configuración: Portal clientes

## Propósito
NEXGestión cuenta con una extranet (`router.php?public_alias=portal`) donde los clientes finales pueden iniciar sesión para ver sus datos, descargar facturas o ver el estado de sus pedidos.

## Opciones configurables
- **Auto-registro:** Permite que cualquier persona se cree una cuenta en el portal de clientes sin intervención del staff.
- **Acceso por defecto:** Definir si los clientes dados de alta en el staff reciben automáticamente un correo de bienvenida con su clave.
- **Visualización de Facturas:** Habilitar o deshabilitar la pestaña "Mis Facturas" en el portal.
- **Soporte/Tickets:** Activar un formulario para que los clientes envíen solicitudes directas vinculadas a su ficha en el CRM.

## Apariencia
El portal de clientes hereda el "Tema" configurado en el Motor 2.0 para el área pública, garantizando que el cliente final experimenta una transición limpia (mismos logos, mismos colores).
""",

    "09_auditoria.md": """# Configuración: Auditoría (Activity Log)

## Propósito
Visibilidad y cumplimiento normativo. El sistema rastrea de forma silenciosa todas las operaciones `INSERT`, `UPDATE` y `DELETE` en tablas críticas.

## Qué se registra
- **Actor:** ¿Quién hizo el cambio? (ID del usuario o del sistema automatizado).
- **Acción:** Creación, Actualización, Eliminación.
- **Entidad:** ¿Qué tabla se modificó? (ej. `clients`, `invoices`).
- **Data (Payload):** El estado anterior (before) y el estado nuevo (after) en formato JSON, para ver exactamente qué campos cambiaron.
- **Fecha y Hora:** Timestamp exacto del suceso.

## Uso en Troubleshooting
Si un cliente desaparece o el precio de un pedido cambia misteriosamente, el administrador puede buscar en Auditoría por el ID del registro y ver la historia completa de alteraciones.
""",

    "10_usuarios.md": """# Configuración: Usuarios

## Propósito
Gestión de las cuentas de acceso del equipo de trabajo interno (Staff).

## Funciones
- **Alta de usuario:** Crear nuevas credenciales (Email y Contraseña).
- **Gestión de perfil:** Asignar foto de perfil, nombre, cargo y departamento.
- **Estado de la cuenta:** Activar o suspender un usuario (si un empleado deja la empresa, se suspende, NO se elimina, para mantener la integridad de los registros vinculados a él).
- **Asignación de Grupo:** Se vincula al usuario a un rol (ej. "Ventas", "Soporte", "Administrador").

## Forzar acciones de seguridad
El administrador puede, desde aquí, forzar el reseteo de contraseña de un usuario o desconectar todas sus sesiones activas remotamente.
""",

    "11_grupos.md": """# Configuración: Grupos (Roles y Permisos - ACL)

## Propósito
Aplicar el principio de mínimo privilegio. Los grupos definen exactamente qué puede hacer un empleado en el sistema.

## Matriz de Permisos
Por cada módulo o área (Clientes, Facturación, Ajustes), se puede conceder permisos granulares:
- **Ver (Read):** Puede listar y ver detalles.
- **Crear (Create):** Puede añadir nuevos registros.
- **Editar (Update):** Puede modificar registros existentes.
- **Eliminar (Delete):** Puede borrar registros (enviarlos a la papelera).

## Permisos de Nivel de Registro (Avanzado)
Existen permisos específicos como "Ver solo lo propio" (el comercial solo ve sus propios clientes) vs "Ver todos" (el director comercial ve todo).

## Importante
El grupo "Administrador Principal" tiene acceso irrestricto (`*`) por defecto y no puede ser restringido.
""",

    "12_api_webhooks.md": """# Configuración: API & Webhooks

## Propósito
Conectar NEXGestión con herramientas externas (ERP, Make, Zapier, n8n, etc.).

## 1. Claves API (Tokens)
- Permiten que sistemas externos interactúen con el CRM vía HTTP REST.
- **Gestión:** Se generan tokens `Bearer`. Se les asigna un nombre (ej. "Integración Zapier") y pueden tener permisos reducidos (ej. "Solo lectura en clientes").
- **Revocación:** Los tokens pueden ser revocados en cualquier momento en caso de brecha.

## 2. Webhooks
- El CRM notifica proactivamente a un sistema externo cuando algo ocurre.
- **Configuración:** Se define una URL de destino (Endpoint POST).
- **Eventos soportados:** `client.created`, `invoice.paid`, `order.updated`.
- El CRM enviará un JSON con la carga útil del evento (payload) y una firma (signature) para que el receptor valide la autenticidad.
""",

    "13_agentes_ia.md": """# Configuración: Agentes IA

## Propósito
Control de la integración de inteligencia artificial dentro de NEXGestión (ecosistema Antigravity y LLMs).

## Proveedores de Modelos
- Configuración de API Keys para proveedores (OpenAI, Anthropic, Gemini, Mistral).
- Selección del modelo predeterminado para tareas de texto (ej. GPT-4o o Claude 3.5 Sonnet) y para tareas rápidas (GPT-4o-mini).

## Prompts y Comportamientos Base
- Ajustes de los prompts de sistema que utilizan las herramientas automáticas del CRM (ej. resumir un ticket de soporte, analizar el tono de un correo de cliente, autocompletar descripciones de productos).
- Nivel de "creatividad" (Temperature) por defecto.

## Cuotas y Límites
Si aplica, definir límites de uso mensual de IA por usuario staff para controlar el coste de la API externa.
""",

    "14_pagos.md": """# Configuración: Pagos (Payments Core)

## Propósito
Gestión centralizada del motor financiero (Payments Core) del que dependen módulos como Store Builder o Facturación para cobrar.

## Pasarelas soportadas
- **Stripe:** Configuración de claves (Publishable, Secret, Webhook Secret).
- **PayPal:** Client ID, Secret.
- **TPV Virtual (Redsýs):** Claves de comercio (Firma SHA256).
- **Transferencia Bancaria:** Instrucciones y cuenta IBAN.

## Entornos
- Toggle global para cambiar entre **Modo Pruebas (Test/Sandbox)** y **Modo Producción (Live)**. En modo test, las transacciones no mueven dinero real.

## Monedas y Formatos
Definir si los pagos son en Euros (EUR), Dólares (USD), etc. Esto afecta la generación de intenciones de pago en las pasarelas.
""",

    "15_facturacion.md": """# Configuración: Facturación

## Propósito
Ajustes fiscales y documentales para la emisión legal de facturas, presupuestos y abonos.

## Datos Fiscales
- CIF/NIF emisor, Razón Social, Domicilio Fiscal. Se imprimen en los PDFs.

## Series Numéricas
- Formato de número de factura (ej. `F-{YYYY}-{00000}`). El sistema gestiona correlatividad.
- Definición de serie para Presupuestos, Facturas y Facturas Rectificativas.

## Impuestos predeterminados
- IVA (21%, 10%, 4%).
- Retenciones (IRPF 15%, 7%, etc.) y Recargo de Equivalencia.

## PDF y Legalidad
- Texto predeterminado para el pie de página de la factura (ej. Ley de Morosidad, registro mercantil, LOPD).
- Subida de un sello/firma escaneada opcional.
""",

    "16_solicitudes_rgpd.md": """# Configuración: Solicitudes RGPD

## Propósito
Cumplimiento normativo del Reglamento General de Protección de Datos (RGPD / GDPR) europeo y similares.

## Trazabilidad de Consentimiento
- Configuración de los textos legales mostrados en formularios públicos (Políticas de Privacidad, Cookies).
- El sistema guarda qué versión exacta del texto aceptó el cliente, con qué IP y timestamp.

## Derechos del Interesado
Bandeja de gestión de solicitudes formales de clientes:
- **Derecho al Olvido (Borrado):** Flujo de anonimización o purga total de los datos personales de un cliente, manteniendo los datos contables legalmente exigibles anónimos (ej. factura).
- **Portabilidad (Exportación):** Generación automática de un fichero ZIP/JSON legible por máquina con toda la historia del cliente para su descarga.
- **Rectificación:** Registro de incidencias donde el cliente solicita alterar registros base.
"""
}

for filename, content in docs.items():
    filepath = os.path.join(docs_dir, filename)
    with open(filepath, "w", encoding="utf-8") as f:
        f.write(content)
    print(f"Created: {filepath}")
