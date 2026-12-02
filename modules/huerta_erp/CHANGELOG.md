# CHANGELOG — Grupo Huerta ERP (`huerta_erp`)

## 1.0.0 — 25-sep-2026

Primera versión.

- **Fibra**: centro de control con mapa en tiempo casi real, órdenes por operadora y comercializadora
  (alta manual, importador Excel/CSV plan B, conector API REST configurable por técnico, webhook y cron),
  producción y puntos con hoja «PRODUCCION ORANGE» digital, conciliación con la liquidación mensual de la
  operadora.
- **Técnicos**: fichas, credenciales cifradas de los portales de operadora, cuadrante y guardias con lo
  fichado en el fichador del core.
- **Reformas**: averías Endesa/Teleco (SLA, citas, visitas, partidas, fotos, firma, presupuesto,
  certificación mensual) + clientes, presupuestos, obras y compras del fork de `crm_gestion_obras`.
- **Administración**: RRHH (panel, documentos, evaluaciones), nóminas (importador de la gestoría),
  trabajadores, partes, coste/hora, ausencias, PRL/EPI.
- **Almacén y vehículos**: furgonetas como subalmacén, trazabilidad por nº de serie, traspasos entre
  técnicos, herramientas y EPI; flota con bloqueos y asignaciones (patrón `transfers`), partes diarios
  ligados al fichador, combustible y gastos.
- **Contabilidad, cobros y rentabilidad**: cuenta de resultados de gestión, certificaciones marcables como
  facturadas en el core, tesorería de cobros, dashboard gerencial por cliente/técnico/actividad/obra/mes.
- **App del técnico** (`tec_mi_jornada`): producción con ID + tipo, traspasos de material, órdenes del día,
  parte de reformas con fotos y firma, parte de furgoneta, repostajes, GPS.
- Portada `hue_flujo` con el organigrama interactivo y cifras vivas; sidebar agrupado.
