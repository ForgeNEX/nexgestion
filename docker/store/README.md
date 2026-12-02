# Store

La operativa soportada del store vive en el CLI unificado:

```bash
python ops.py store --help
```

Flujo recomendado:

- `python ops.py store install`
  Primera instalación. Fija persistencia fuera del árbol sincronizado y pide el admin raíz.
- `python ops.py store refresh`
  Mantenimiento normal sin reescribir credenciales del admin raíz.

Referencia principal:

- [Operativa completa](../docs/OPERATIONS.md)
- [Arquitectura y convenciones](../docs/ARCHITECTURE.md)

La superficie externa soportada sigue siendo `ops.py`.
