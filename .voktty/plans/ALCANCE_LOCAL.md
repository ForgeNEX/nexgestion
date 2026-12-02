# Planes locales fuera del core

Estos documentos son válidos, pero no son planes globales del CRM. Se mantienen junto al producto o módulo que poseen para evitar que el índice central mezcle trabajo no relacionado.

| Ubicación | Ownership |
| --- | --- |
| `app_scrapper/PROMPTS/` | aplicación Scrapper; tiene su propio mando, snapshot y plan de reconversión |
| `modules/<slug>/PROMPTS/` | módulo externo concreto; por ejemplo `inventory_sat` y `taller_reparaciones` |
| `modules/<slug>/BITACORA.md` y `CHANGELOG.md` | continuidad e hitos exclusivos de cada módulo |
| `modules_lab/FORGENEX_MODULE_LAB_PLAN.txt`, `NEXT_MISSION.txt`, `BITACORA.md` | Module Labs |
| `app_android_flutter/BITACORA.md` | aplicación Android |

Si un plan local cambia un contrato compartido, el plan sigue local pero su impacto se resume y enlaza desde el dominio o plan global correspondiente. No duplicar su contenido.
