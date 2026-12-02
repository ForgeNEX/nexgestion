# Compatibilidad y Requerimientos de Modulos Externos

Matriz manual validada para instalacion asistida y recomendaciones de compatibilidad.

## Reglas
- `depends_on`: requerimientos obligatorios para instalar.
- `suggests`: modulos complementarios recomendados (no obligatorios).
- `conflicts_with`: incompatibilidades funcionales o de solapamiento.

## Matriz por dominio

### Comercial y contratos
| Modulo | depends_on | suggests | conflicts_with |
|---|---|---|---|
| proposals | crm_core | contracts, real_estate, broker_hipotecario, energia |  |
| contracts | crm_core | proposals, broker_hipotecario, real_estate, servicios_recurrentes |  |
| broker_hipotecario | crm_core | contracts, proposals, real_estate |  |
| real_estate | crm_core | proposals, contracts, broker_hipotecario |  |
| energia | crm_core | contracts, proposals, servicios_recurrentes |  |
| servicios_recurrentes | crm_core | contracts, gastos, energia |  |

### Operacion y productividad
| Modulo | depends_on | suggests | conflicts_with |
|---|---|---|---|
| fichador | crm_core | time_tracker, work_reports, escuela_natacion |  |
| time_tracker | crm_core | fichador, work_reports, booking, taller_reparaciones |  |
| work_reports | crm_core | time_tracker, fichador, taller_reparaciones |  |
| gastos | crm_core | servicios_recurrentes, energia, work_reports |  |
| chat_interno | crm_core | work_reports, time_tracker |  |

### Web y captacion
| Modulo | depends_on | suggests | conflicts_with |
|---|---|---|---|
| landing_builder | crm_core | wp_connector, booking, proposals |  |
| wp_connector | crm_core | landing_builder, booking, hestiacp, tarjeta_presentacion |  |
| tarjeta_presentacion | crm_core | landing_builder, wp_connector, proposals |  |
| booking | crm_core | time_tracker, work_reports, wp_connector, servicios_recurrentes |  |

### Verticales y SAT
| Modulo | depends_on | suggests | conflicts_with |
|---|---|---|---|
| inventory_sat | crm_core | taller_reparaciones, informatica_ti, erp_logistica_almacenes |  |
| taller_reparaciones | crm_core | inventory_sat, time_tracker, work_reports |  |
| informatica_ti | crm_core | inventory_sat, time_tracker, work_reports |  |
| horeca | crm_core | booking, erp_logistica_catalogo, erp_logistica_pos |  |
| peluqueria_canina | crm_core | booking, fichador, gastos |  |
| escuela_natacion | crm_core | booking, fichador, time_tracker |  |

### ERP Logistico
| Modulo | depends_on | suggests | conflicts_with |
|---|---|---|---|
| erp_logistica_ventas | crm_core | erp_logistica_catalogo, erp_logistica_envios, erp_logistica_pos |  |
| erp_logistica_catalogo | crm_core | erp_logistica_ventas, erp_logistica_almacenes, erp_logistica_pos |  |
| erp_logistica_almacenes | erp_logistica_catalogo | erp_logistica_envios, erp_logistica_catalogo |  |
| erp_logistica_envios | erp_logistica_almacenes | erp_logistica_ventas, erp_logistica_almacenes |  |
| erp_logistica_pos | crm_core | erp_logistica_ventas, erp_logistica_catalogo |  |

### Otros
| Modulo | depends_on | suggests | conflicts_with |
|---|---|---|---|
| hestiacp | crm_core | wp_connector, landing_builder |  |
| elearning | crm_core | booking, time_tracker, work_reports |  |
| modulo_prueba | crm_core | landing_builder |  |