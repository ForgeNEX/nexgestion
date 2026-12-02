# Changelog — `lista_espera_vehiculos`

## 1.0.0 — 2026-09-27

Primera versión completa del módulo **Lista de espera de vehículos**.

### Añadido

- **Capa de datos y vocabulario** (`lib.php`): tipos de vehículo (con iconos),
  prioridades y estados con tono semántico, orígenes, ordenaciones y tamaños de
  página; validación compartida por alta y edición; semáforo del plazo
  (verde/rojo); listado filtrado/ordenado/paginado en SQL preparado; conteo por
  estado; lectura de ajustes, adjuntos y usuarios; y alta adaptativa en `clients`
  que lee el esquema real y deduplica por teléfono/email.
- **Bandeja** (`views/lev_lista.php`): CoreList v2 completo (búsqueda, filtros por
  tipo/prioridad/estado, orden, paginación, columnas e insignias) y formulario de
  alta/edición en modal CorePines con las primitivas del core.
- **Ficha** (`views/lev_ficha.php`): detalle de la entrada, gestión de adjuntos y
  botones **Pasar a cliente**, **Enviar a Taller**, abrir la Recepción del Taller
  y eliminar.
- **Ajustes** (`views/lev_ajustes.php`): título del listado, prioridad y origen
  por defecto y días de plazo sugeridos, por la vía declarativa de CoreForm.
- **Montajes**: `sidebar_link.php` (navegación), `dashboard_widget.php` (resumen:
  en espera / plazo vencido / en taller) y `client_panel.php` (entradas
  vinculadas en el perfil de cliente).
- **Acciones** (`actions/*.php`) con guard común: crear, actualizar, eliminar
  (soft-delete), pasar a cliente, marcar como enviado a taller, subir y eliminar
  adjuntos, y guardar ajustes.
- **Esquema** (`db/*.sql`): `lev_entradas`, `lev_adjuntos` y `lev_ajustes` en las
  cuatro variantes (instalar/desinstalar × MySQL/SQLite).
- **Trinquete** (`tools/lev_render_test.php`): recorrido de render completo sobre
  SQLite en memoria contra las primitivas y compositores reales del core.

### Notas

- Módulo autocontenido (prefijo `lev_`): no modifica a ningún otro. Se integra
  con Clientes del core y con `taller_reparaciones` leyendo su contrato real.
- Copiado del esqueleto `_plantilla`; se completaron las tres vistas y los dos
  montajes que faltaban, y se sustituyeron README y CHANGELOG heredados.
