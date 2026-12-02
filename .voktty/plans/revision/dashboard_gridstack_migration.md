# Migración GridStack de dashboards

## Goal
Extender el editor interactivo del dashboard principal a los dashboards del core sin cambiar su contenido ni sus flujos; Clientes y Prospectos se migran al final.

## Tasks
- [x] Pizarras: sustituir el editor anterior por `CoreDashboardGrid` y migrar los layouts heredados → Verificar: sus KPIs, gráficos ECharts y actividad se arrastran, redimensionan y guardan.
- [x] Notas y Tickets: migrar cada dashboard y comprobar gráficos/listas tras redimensionar → Verificar: no hay scroll interno ni gráfico vacío.
- [x] Media, Intranet y Extracciones: migrar los dashboards aislados y sus variantes embebidas → Verificar: el editor no se renderiza dentro de Espacios.
- [x] Gestión (gastos y facturación) y Espacios: migrar únicamente los dashboards independientes → Verificar: widgets externos siguen entrando en el empaquetado al reorganizar.
- [x] Clientes y Prospectos: dashboards generales y perfiles individuales migrados; la composición del perfil se guarda por usuario y entidad → Verificar: no se alteran datos, pestañas ni permisos del perfil.
- [x] Facturación: sustituir su editor anterior por `CoreDashboardGrid` → Verificar: KPIs, gráficos y tabla fiscal se redimensionan y guardan.
- [x] Ejecutar contratos, sintaxis y `graphify update .` → Verificar: los layouts heredados se migran a 12 columnas y el guardado persiste por breakpoint.

## Done When
- [x] Ningún dashboard migrado muestra un selector rígido de tamaño.
- [x] Cada tablero permite organizar manualmente sin reflujo automático y ofrece “Reorganizar todo” como recuperación.
