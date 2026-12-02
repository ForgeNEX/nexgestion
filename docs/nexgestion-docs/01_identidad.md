# 01 — Identidad y Posicionamiento

## Marca

**NexGestión** — Suite Empresarial Modular e Ingeniería de Software.
Marca registrada de **ForgeNEX Soluciones Tecnológicas** (Sevilla, España).

## Claim principal

> *"Tu infraestructura IT, tu control"*

## Propuesta de valor

| Pilar | Mensaje |
|-------|---------|
| **Madurez** | +300 empresas han migrado de Excel a NexGestión |
| **Origen** | Tecnología desarrollada íntegramente en España |
| **Resultados** | Incrementa un 40% los cierres B2B |
| **Velocidad** | Implantación en 48 horas |
| **Control** | No es SaaS: el cliente controla su infraestructura |
| **Transparencia** | Código abierto para auditar, extender e integrar |
| **IA nativa** | Capa de inteligencia artificial integrada |

## Diferenciación frente a competidores

### 1. No es SaaS → Control total

A diferencia de Salesforce, HubSpot o Zoho, NexGestión **no es un SaaS** donde los datos viven en servidores de un tercero. El partner o cliente despliega su propia instancia en su infraestructura (VPS, servidor dedicado, cloud propia).

**Implicaciones:**
- Los datos son propiedad real del cliente
- Sin dependencia de un proveedor externo
- Sin límites artificiales de usuarios ni almacenamiento
- Sin incrementos de precio unilaterales

### 2. Open Source → Sin caja negra

El código fuente es accesible. Cualquier desarrollador puede auditar, modificar o extender el CRM.

**Implicaciones:**
- Auditoría de seguridad real
- Personalización sin límites
- Sin vendor lock-in
- Comunidad de desarrolladores

### 3. Modular → Paga por lo que usas

Sistema de **53 módulos** instalables. El core incluye las funcionalidades esenciales. Los módulos añaden capacidades específicas por sector.

**Implicaciones:**
- Un taller mecánico no paga por módulo de energía
- Una correduría de seguros activa solo lo que necesita
- Módulos portables: se instalan/desinstalan sin romper el core

### 4. Multi-tenant nativo → Un panel, muchos clientes

El **Control Plane** permite a un partner gestionar decenas de clientes desde un solo panel, cada uno en su contenedor Docker independiente con base de datos aislada.

### 5. API Agentica → operaciones gobernadas por scopes

Los agentes razonan fuera del CRM y ejecutan operaciones mediante API keys, scopes y acciones declarativas: crear clientes, enviar presupuestos, responder tickets y gestionar tareas.

### 6. Stack moderno sin framework

PHP 8.3 nativo + Alpine.js + HTMX + Tailwind CSS. Sin dependencia de Laravel, Symfony o React. El CRM pesa poco y vuela rápido.

## Público objetivo

### Cliente final
- **Autónomos** que gestionan su cartera de clientes
- **PYMEs** (5-50 empleados) que necesitan CRM + facturación
- **Empresas** que quieren migrar de Excel/Google Sheets
- **Negocios sectoriales** con necesidades específicas (talleres, inmobiliarias, energía, seguros, hostelería)

### Partner distribuidor
- Agencias de desarrollo web/software
- Consultorías TIC con cartera de PYMEs
- Autónomos tech que buscan ingresos recurrentes
- Empresas de soporte técnico

### Desarrollador
- Programadores PHP que quieren crear módulos
- Integradores que necesitan conectar sistemas vía API
- Agencias que quieren personalizar el CRM para sus clientes

## Lo que NO es NexGestión

| No es... | Porque... |
|----------|-----------|
| Un SaaS cerrado | El código es abierto y la infraestructura es del cliente |
| Una plataforma low-code genérica | Es un CRM con arquitectura extensible, no un builder |
| Un CRM con cuota mensual obligatoria | El modelo permite licencia perpetua y autogestión |
| Código propietario | El código fuente se entrega al partner/cliente |

## Versión actual

- **Última versión estable:** 1.9.8 (Julio 2026)
- **Estado:** Desarrollo activo continuo
- **Licencia:** GNU Affero General Public License v3.0 — AGPL-3.0 (ver `LICENSE` en el repositorio)
