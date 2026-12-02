# Guía Operativa Para IA (Módulo `clientes_peludos`)

## Contexto de trabajo
- Este módulo lo desarrolla una IA sin acceso al CRM ejecutándose.
- Solo puede editar archivos dentro de `modules/clientes_peludos`.
- No puede depender de rutas físicas tipo `/clientes_peludos/actions/*.php`.

## Regla crítica de rutas
- Todas las acciones internas deben invocarse vía router:
- `router.php?view=<view_id>&action=<action_id>`
- Nunca usar `fetch('clientes_peludos/actions/...')`.

## Contratos que debes respetar
- `manifest.json` es la fuente de verdad.
- Si agregas una acción nueva:
1. crear archivo en `actions/`
2. registrar entrada en `manifest.json.actions[]`
3. definir `view`, `permission`, `methods`
- Si agregas vista nueva:
1. crear archivo en `views/`
2. registrar en `manifest.json.views[]`

## Evitar duplicados en sidebar
- Si una `view` del módulo tiene `"menu": true`, no montes también un link en `sidebar.main`.
- Usar ambos genera doble entrada visual.

## Checklist antes de entregar cambios
1. Validar JSON de `manifest.json`.
2. Revisar que `fetch()` y formularios apunten a `router.php?...`.
3. Confirmar que cada `action` usada en frontend existe en `manifest.json`.
4. No tocar archivos fuera de `modules/clientes_peludos`.

## Diagnóstico rápido de errores típicos
- `404` + HTML (`<!DOCTYPE ...`) en `resp.json()`:
  - ruta mal construida o acción no registrada en manifest.
- `403`:
  - permiso insuficiente para la acción declarada.
- acción no ejecuta:
  - falta `id` en manifest o `methods` no coincide (GET/POST).
