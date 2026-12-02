# Configuración: General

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
