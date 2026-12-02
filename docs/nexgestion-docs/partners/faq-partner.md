# FAQ — Partners de NexGestión

---

## Sobre el modelo de negocio

**¿Cuánto gano por cada cliente?**
100 € en la implantación (pago único) + 20 €/mes recurrentes si das el soporte de primer nivel (Opción A).

**¿Qué es la Opción A y la Opción B?**
- **Opción A**: tú das el soporte al cliente → recibes 100 € + 20 €/mes
- **Opción B**: ForgeNEX da el soporte → recibes 100 €, pero no el recurrente

**¿Puedo cambiar de opción después?**
Sí. Puedes decidir cliente por cliente.

**¿Quién factura al cliente final?**
ForgeNEX. Luego te liquida tu parte mensualmente.

**¿Cada cuánto me liquidan?**
Mensualmente, con un ledger detallado generado automáticamente.

**¿Puedo ponerle yo el precio a mis clientes?**
El precio base es 50 €/mes. Si añades tus propios servicios (formación, personalización, soporte extra), los facturas tú aparte.

---

## Sobre la tecnología

**¿Necesito un servidor propio?**
Sí. Necesitas un VPS o servidor dedicado con Docker instalado.

**¿Qué especificaciones mínimas necesita el servidor?**
4 GB RAM, 2 vCPU, 40 GB SSD. Escala según el número de clientes.

**¿Es difícil de instalar?**
No. Está automatizado con scripts Python. `python deploy_crm.py --name "Cliente"` y en 2 minutos está listo.

**¿Puedo usar mi propio dominio?**
Sí. Cada tenant puede tener su propio subdominio o dominio personalizado.

**¿Qué pasa si mi servidor se cae?**
Afecta a tus clientes. Recomendamos monitorización 24/7 y backups automáticos.

**¿Puedo migrar clientes entre servidores?**
Sí. Cada tenant es un contenedor Docker independiente con su propio volumen. Se puede migrar.

---

## Sobre el soporte

**¿Qué soporte me da ForgeNEX a mí como partner?**
Soporte de segundo nivel: bugs, incidencias técnicas, actualizaciones de versión. No damos soporte directo a tus clientes salvo que elijas la Opción B.

**¿Tengo que saber programar para dar soporte?**
Para soporte de primer nivel (dudas de uso, configuración básica) no necesitas programar. Para incidencias técnicas complejas, ForgeNEX te respalda.

**¿Hay SLA de soporte?**
Se acuerda en el contrato de partnership.

---

## Sobre los clientes

**¿A quién va dirigido NexGestión?**
Autónomos y PYMEs que necesitan organizar clientes, ventas y facturación. Cualquier sector.

**¿Hay límite de usuarios por cliente?**
No. La licencia cubre usuarios ilimitados.

**¿El cliente tiene acceso al código fuente?**
Sí. El código es abierto. El cliente puede auditarlo, modificarlo o llevárselo si quiere.

**¿Qué pasa si un cliente deja de pagar?**
- El CRM sigue funcionando (el código y los datos son suyos)
- Pierde soporte y actualizaciones
- No hay bloqueo ni desactivación remota

**¿Puedo tener clientes de prueba?**
Sí. Puedes crear tenants demo para pruebas y demos comerciales.

---

## Sobre módulos y personalización

**¿Puedo crear módulos a medida para un cliente?**
Sí. El sistema de módulos está diseñado para que desarrolladores creen extensiones sin tocar el core.

**¿Puedo vender mis módulos a otros partners?**
Sí. Publicándolos en la tienda de módulos.

**¿Se puede personalizar el diseño?**
Sí. Hay temas visuales y el CSS es editable. Puedes cambiar colores, logo y estilos.

**¿Puedo poner mi marca (white label)?**
Los temas permiten personalizar colores y logo. La referencia "NexGestión by ForgeNEX" se mantiene en el footer.

---

## Sobre la relación con ForgeNEX

**¿Hay contrato de partnership?**
Sí. Regula los términos comerciales, comisiones, soporte y uso de marca.

**¿Hay compromiso de permanencia?**
No. Puedes dejar de distribuir cuando quieras.

**¿Hay cuota de entrada?**
No. El programa de partnership no tiene coste de entrada.

**¿Puedo perder mis clientes si dejo de ser partner?**
No. Tus clientes tienen el código y los datos. Pueden seguir usando el CRM.

---

## Sobre facturación y pagos

**¿Cómo se factura al cliente?**
ForgeNEX emite la factura al cliente final por la licencia (50 €/mes + 150 € implantación).

**¿Cómo recibo yo mi parte?**
ForgeNEX te emite una liquidación mensual con el desglose por cliente.

**¿Qué impuestos se aplican?**
Los vigentes en España (IVA 21%). Si eres autónomo o empresa, recibirás tu liquidación con el IVA correspondiente.

**¿Hay un mínimo de clientes para cobrar?**
No. Se liquida desde el primer cliente.
