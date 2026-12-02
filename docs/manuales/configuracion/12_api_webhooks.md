# Configuración: API & Webhooks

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
