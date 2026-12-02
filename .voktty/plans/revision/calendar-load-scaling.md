# Escalado del calendario

## Objetivo

Mantener el calendario ágil con alta densidad de datos sin perder acceso a la
actividad histórica del CRM.

## Tareas

- [x] Definir fuentes operativas predeterminadas y fuentes históricas opt-in.
- [x] Añadir selector persistente de fuentes y límite visual por día.
- [x] Evitar metadatos repetidos y consultas N+1 en el feed.
- [x] Añadir los índices de rango y participantes necesarios.
- [x] Documentar el contrato y validar PHP/JS y el montaje de la vista mensual. La validación visual final requiere recarga con datos reales en el navegador.
- [x] Corregir el toggle de actividad para que solicite el fragmento `router.php`, nunca el shell `admin.php` dentro de `#main-content`.
- [x] Evitar la recarga de Lucide ya presente en la shell y paralelizar la carga de assets del calendario.

## Criterio de cierre

La vista mensual no renderiza actividad histórica masiva por defecto y el feed
no hace una consulta adicional por cada evento propio.
