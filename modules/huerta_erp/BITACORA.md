# BITÁCORA — Grupo Huerta ERP

## 25-sep-2026 — estado de relevo

- Publicada la 1.0.0 (manifest.json). Pendiente en el CRM real: pulsar Instalar, asignar permisos por grupo
  (grupo Técnicos → solo `tec_mi_jornada.ver`), enlazar cada técnico con su usuario del CRM y, si se quiere
  enseñar, cargar la demostración en Ajustes técnicos › Demostración.
- Por confirmar con la clienta / el core:
  - id real de la vista de facturación del core (ajuste `core_facturacion_vista`, por defecto `invoices`);
  - quién envía la liquidación «MasOrange» (Teleco u Obremo) → mapear la operadora en el importador;
  - regla de precio de la columna «Extra Fest. Altas» de la liquidación;
  - especificación real de las APIs de Teleco y Obremo cuando las den (el conector genérico ya lo admite).
- Deuda conocida: tablas heredadas del fork que el motor aún referencia (`hue_oportunidades`, `hue_riesgos`,
  `hue_paneles`, `hue_etapas`) sin pantalla propia; `includes/jobs.php` no lo invoca nadie.
- Regenerar SQL y manifiesto: `python3 tools/gen_sql.py` y `python3 tools/gen_manifest2.py`
  (este último escribe `manifest.draft.json`; copiar a `manifest.json` al publicar, sin subir versión salvo
  cambios de manifiesto).
