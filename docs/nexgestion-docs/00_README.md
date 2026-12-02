# NexGestión — Base de Conocimiento

> 📅 Julio 2026 | Versión CRM: 1.9.8
> © ForgeNEX Soluciones Tecnológicas

---

## Índice de documentos

### 📌 Documentos fundamentales

| Documento | Contenido | Usar para |
|-----------|-----------|-----------|
| [01_identidad.md](01_identidad.md) | Marca, claim, propuesta de valor, diferenciación | Presentaciones, correos comerciales, web |
| [02_arquitectura.md](02_arquitectura.md) | Stack técnico, estructura de directorios, multi-tenant, Docker | Conversaciones técnicas, propuestas IT |
| [03_funcionalidades.md](03_funcionalidades.md) | Catálogo completo de funcionalidades core del CRM | Demos, argumentarios, propuestas |
| [04_modulos.md](04_modulos.md) | Arquitectura de módulos, tienda, cómo crear uno | Desarrolladores, partners técnicos |
| [05_api.md](05_api.md) | API REST, capa agéntica, acciones, scopes, autenticación | Integraciones, desarrolladores, agentes IA |
| [06_pricing.md](06_pricing.md) | Modelo de precios, licencias, implantación | Propuestas comerciales, negociación |

### 📖 Manuales

| Documento | Público objetivo |
|-----------|-----------------|
| [manuales/manual-usuario.md](manuales/manual-usuario.md) | Usuario final del CRM |
| [manuales/manual-admin.md](manuales/manual-admin.md) | Administradores del sistema |
| [manuales/manual-portal-cliente.md](manuales/manual-portal-cliente.md) | Clientes que usan el portal |
| [manuales/manual-asistente-ia.md](manuales/manual-asistente-ia.md) | Uso del asistente funcional, Labs y capa agéntica |

### 🤝 Partners

| Documento | Propósito |
|-----------|-----------|
| [partners/guia-partner.md](partners/guia-partner.md) | Guía completa para distribuidores |
| [partners/email-captacion.md](partners/email-captacion.md) | Plantillas de correo para captar partners |
| [partners/faq-partner.md](partners/faq-partner.md) | Preguntas frecuentes de partners |

### 💻 Desarrolladores

| Documento | Propósito |
|-----------|-----------|
| [developers/guia-desarrollador.md](developers/guia-desarrollador.md) | Cómo extender el CRM, crear módulos, usar la API |
| [developers/contrato-modulos.md](developers/contrato-modulos.md) | Especificación técnica de módulos (manifiesto, guards, ciclo de vida) |

### 💰 Ventas

| Documento | Propósito |
|-----------|-----------|
| [ventas/argumentario.md](ventas/argumentario.md) | Argumentos de venta por sector y perfil de cliente |
| [ventas/email-prospeccion.md](ventas/email-prospeccion.md) | Plantillas de correo para prospectar clientes finales |
| [ventas/comparativa.md](ventas/comparativa.md) | NexGestión vs competidores |

---

## Cómo usar esta base de conocimiento

1. **Preparar una demo comercial** → `01_identidad.md` + `03_funcionalidades.md` + `ventas/argumentario.md`
2. **Responder a un partner técnico** → `02_arquitectura.md` + `partners/guia-partner.md` + `06_pricing.md`
3. **Incorporar un desarrollador** → `04_modulos.md` + `05_api.md` + `developers/guia-desarrollador.md`
4. **Enviar propuesta a un cliente** → `ventas/email-prospeccion.md` + `06_pricing.md` + `manuales/manual-usuario.md`
5. **Escribir contenido para la web** → `01_identidad.md` + `03_funcionalidades.md`
6. **Alimentar la ayuda IA de CRM y Labs** → `manuales/manual-asistente-ia.md` + manuales funcionales

## Fuentes

Esta base se construye a partir de:
- Documentación técnica del repositorio CRM (`PROMPTS/`)
- Manual de usuario oficial de NexGestión
- Guía de colaboración para partners
- Contenido web de forgenex.com
- API Reference y skill `nexgestion-crm` de Hermes
- Knowledge base `nexgestion-knowledge-base.md`

**Los documentos fuente originales están en zona roja (`/nas/`). Esta carpeta es nuestra copia de trabajo.**
