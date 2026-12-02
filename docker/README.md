# NEX OPS

Sistema unificado de operación, despliegue y mantenimiento del ecosistema CRM bajo `docker/`.

## Entrada única

```bash
python ops.py --help
```

Áreas soportadas:

- `infra`
- `crm`
- `control`
- `labs`
- `store`
- `maintenance`
- `global`
- `doctor`

## Documentación

- [Operativa completa](docs/OPERATIONS.md)
- [Arquitectura y convenciones](docs/ARCHITECTURE.md)
- [Contexto AI / LLM](llms.txt)

## Resumen rápido

- `infra` levanta MariaDB, Redis y NPMplus.
- `control`, `labs` y `store` son servicios singleton.
- `crm` gestiona tenants múltiples con puerto y DB propios.
- `global update` refresca servicios comunes, no tenants.
- La superficie soportada es `ops.py`.
