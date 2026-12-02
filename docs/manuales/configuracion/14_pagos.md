# Configuración: Pagos (Payments Core)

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
