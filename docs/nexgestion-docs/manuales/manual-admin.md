# Manual de Administración — NexGestión CRM

---

## 1. Panel de Administración

Accede desde el menú de usuario (tu nombre) → **Configuración**.

---

## 2. Usuarios (Trabajadores)

### Crear usuario

1. Configuración → Trabajadores → Nuevo
2. Datos obligatorios:
   - Nombre completo
   - Email (será su login)
   - Contraseña inicial
   - Grupo de permisos
3. Guardar

### Grupos de permisos

Los permisos se gestionan por **grupos**, no por usuario individual:

| Grupo por defecto | Acceso |
|-------------------|--------|
| **Administradores** | Acceso total: configuración, usuarios, módulos, API |
| **Usuarios** | CRM diario + perfil. Sin configuración ni módulos |

**Crear un grupo personalizado:**
1. Configuración → Grupos → Nuevo
2. Asígnale un nombre
3. Marca los permisos que tendrá:
   - Vistas accesibles (clientes, tareas, facturación...)
   - Acciones permitidas (crear, editar, eliminar)
   - Módulos activos

### Permisos disponibles

| Permiso | Descripción |
|---------|-------------|
| `clientes.ver` | Ver listado de clientes |
| `clientes.crear` | Crear nuevos clientes |
| `clientes.editar` | Modificar datos de clientes |
| `tareas.ver` | Ver tareas |
| `tareas.editar` | Crear y modificar tareas |
| `calendario.ver` | Ver calendario |
| `calendario.crear` | Crear eventos |
| `facturacion.ver` | Ver facturación |
| `configuracion.ver` | Acceder a configuración |
| `modulos.gestionar` | Instalar/desinstalar módulos |
| ... | ... (más de 100 permisos granulares) |

---

## 3. Módulos

### Instalar un módulo

1. Configuración → Módulos
2. Busca el módulo en el catálogo
3. Pulsa **Instalar**
4. El sistema ejecuta el SQL de instalación y activa el módulo

### Desinstalar

1. Configuración → Módulos
2. Localiza el módulo → **Desinstalar**
3. ⚠️ Se ejecuta el SQL de desinstalación. Los datos pueden perderse.

### Activar / Desactivar

Un módulo instalado puede desactivarse sin perder datos:
- **Desactivar**: el módulo se oculta pero los datos se conservan
- **Activar**: el módulo vuelve a estar visible

---

## 4. API Keys

### Crear API Key

1. Configuración → API
2. Pulsa **Nueva clave**
3. Define:
   - Nombre descriptivo
   - Scopes (qué puede hacer esta clave)
   - Rate limit (peticiones/minuto)
   - Rotación (días hasta que caduque, opcional)
4. Copia la clave generada (solo se muestra una vez)

### Scopes recomendados por uso

| Uso | Scopes |
|-----|--------|
| App móvil staff | `staff:mobile` |
| Integración web | `clients:read`, `tickets:write`, `forms:responses:read` |
| Agente IA | `agent:read`, `agent:memory:write`, `clients:read/write`, `tasks:read/write` |
| Landing forms | `tickets:write` |
| Dashboard externo | `dashboard:read` |

### Ayuda funcional y Module Lab

NexGestión puede delegar el chatbot de ayuda funcional en ForgeNEX Module Lab.
El CRM firma un acceso temporal con el scope `help:read`; Labs utiliza ese
acceso para buscar guías publicadas y responder preguntas de uso del CRM. Este
chatbot no ejecuta cambios en los datos.

La integración se revisa desde **Configuración → Módulos → Labs**:

1. Comprueba que la conexión CRM–Labs aparezca como configurada y que el SSO
   esté listo.
2. Verifica que el usuario tenga permiso para abrir la ayuda o el laboratorio
   que corresponda a su función.
3. Publica las guías funcionales de los módulos para que puedan aparecer en
   las respuestas del chatbot.
4. Para desarrollo de módulos, utiliza el workspace privado de Labs y su chat
   técnico; no entregues al chatbot funcional claves, contraseñas ni código
   sensible.

La ayuda funcional usa la documentación publicada del CRM y del tenant. Si una
respuesta no está documentada, debe indicarlo. No se deben ampliar sus
permisos para convertirla en un agente operativo: las automatizaciones que
leen o modifican datos requieren la API agéntica, scopes `read/write` y las
confirmaciones que correspondan.

---

## 5. Correo (Configuración)

### SMTP saliente

1. Configuración → Correo → Configuración
2. Rellena:
   - Servidor SMTP
   - Puerto (587 recomendado)
   - Usuario y contraseña
   - Email remitente
3. Probar conexión

### IMAP entrante

1. Configuración → Correo → Configuración
2. Rellena:
   - Servidor IMAP
   - Puerto (993)
   - Usuario y contraseña
3. El sistema sincroniza incrementalmente los correos

### Monitorización

En Correo → Dashboard puedes ver:
- Estado del buzón
- Última sincronización
- Errores recientes
- Hilos de conversación

---

## 6. Temas visuales

1. Configuración → Temas
2. Selecciona el tema activo:
   - **Nexo Foundation**: claro, minimalista, empresarial
   - **Motor Bike**: oscuro, técnico, acento turquesa
   - **Forge**: corporativo ForgeNEX

El tema se aplica a todo el staff y al portal cliente.

---

## 7. Facturación

### Configuración fiscal

1. Configuración → Facturación
2. Define:
   - Datos fiscales de la empresa
   - Tipos de IVA por defecto
   - Numeración de facturas
   - Logo para PDFs

### Pagos (Stripe)

1. Configuración → Pagos
2. Conecta tu cuenta de Stripe
3. Los clientes podrán pagar facturas con tarjeta

---

## 8. Formularios

### Crear formulario público

1. Configuración → Formularios → Nuevo
2. Define:
   - Nombre interno
   - Título visible
3. En el **builder**, arrastra los campos:
   - Texto, email, teléfono
   - Select, radio, checkbox
   - Textarea para texto largo
   - Info (texto explicativo entre secciones)
4. **Publicar** para obtener la URL pública

El formulario genera un enlace tipo:
`https://<tu-dominio>/router.php?public_alias=formularios/form&token=xxxx`

### Gestionar submissions

En **Formularios recibidos** ves todas las respuestas. Puedes:
- Ver detalle de cada envío
- Cambiar estado (recibido → leído → contactado)
- Vincular a un cliente/prospecto existente
- Exportar

---

## 9. Base de Conocimiento

### Crear contenido

1. Ve a **Conocimiento**
2. Crea una **Biblioteca** (ej: "Procedimientos internos")
3. Dentro, crea **Artículos** (ej: "Cómo dar de alta un cliente")
4. Dentro, crea **Páginas** con el editor enriquecido
5. Añade **pasos** secuenciales si es un procedimiento

### Publicar en el portal

1. En el artículo o biblioteca → **Acceso portal**
2. Selecciona qué clientes pueden verlo
3. Los clientes lo verán en su portal bajo "Conocimiento"

---

## 10. Copias de seguridad

NexGestión usa el sistema de backups de tu infraestructura:

- **Base de datos**: programa backups diarios de MariaDB
- **Archivos**: incluye `uploads/` y `media/` en tus backups
- **Docker**: cada tenant tiene su propio volumen, backupeable independientemente

---

## 11. Auditoría

En **Configuración → Seguridad** puedes consultar:

- **Registro de auditoría**: todas las mutaciones (quién, qué, cuándo)
- **Sesiones activas**: quién está conectado ahora
- **Cerrar sesiones remotas**: forzar logout a un usuario

---

## Checklist de puesta en marcha

- [ ] Crear grupos de usuarios con sus permisos
- [ ] Dar de alta a los trabajadores
- [ ] Configurar SMTP para envío de correos
- [ ] Configurar datos fiscales de la empresa
- [ ] Activar los módulos necesarios
- [ ] Crear API keys para integraciones
- [ ] Personalizar el tema visual
- [ ] Programar backups automáticos
