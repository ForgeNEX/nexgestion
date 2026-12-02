# Configuración: Campos personalizados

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
