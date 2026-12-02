# Paquete local firmado para módulos

Este flujo sirve sólo para distribuir un módulo construido localmente. No sube
el ZIP al MCP y no instala ni activa nada en el tenant.

## Flujo

1. Descarga por `resources/read` el resource
   `crm://developer/devkit/module/v1` y guarda su contenido como
   `module-devkit.json`. Contiene los contratos, recetas, SDK y la huella del
   tenant; extrae `sdk.content` en `nexgestion-module.py` y comprueba su
   `sdk.sha256` antes de ejecutarlo.
2. Antes de trabajar sobre un snapshot ya descargado, comprueba que sigue
   vigente contra el tenant:

   ```bash
   MCP_TOKEN='…' python3 nexgestion-module.py compatibility module-devkit.json \
     --endpoint https://tenant.example/api/v1/mcp/developer
   ```

   Si indica `refresh_required`, vuelve a descargar el snapshot y resuelve de
   nuevo la receta; no atestes un paquete contra un contrato caducado.
3. Valida y ejecuta el harness local. No requiere acceso al core ni ejecuta
   PHP del módulo:

   ```bash
   python3 nexgestion-module.py smoke ./mi_modulo ./mi_modulo.zip \
     --snapshot module-devkit.json --module-spec module-spec.json
   ```

4. Crea el ZIP fuera del directorio del módulo cuando no uses `smoke`:

   ```bash
   python3 nexgestion-module.py pack ./mi_modulo ./mi_modulo.zip
   ```

5. Inspecciona el índice local:

   ```bash
   python3 nexgestion-module.py inspect ./mi_modulo.zip
   ```

6. Solicita la atestación global por MCP. El token autoriza la operación, pero
   nunca entrega la clave privada de firma:

   ```bash
   MCP_TOKEN='…' python3 nexgestion-module.py attest ./mi_modulo.zip \
     --endpoint https://tenant.example/api/v1/mcp/developer
   ```

7. Sube el ZIP resultante manualmente en **Módulos** con una sesión que tenga
   permiso para hacerlo. El CRM verifica la firma antes de extraer archivos.

## Reglas

- El ZIP contiene una única raíz `<slug>/` y `manifest.json`.
- La atestación `.nexgestion-package.json` queda dentro de esa raíz y no forma
  parte de su propio índice de hashes.
- Cambiar un archivo, `key_id` o la política vigente invalida la carga.
- No incluir symlinks, rutas absolutas, traversal, archivos duplicados ni el
  ZIP de salida dentro del directorio que se empaqueta.
- Codex, Claude Code y VS Code son pilotos: usa exactamente el snippet de
  conexión publicado por `McpClientCatalog`, descarga el mismo resource y
  realiza su smoke propio antes de declararlo soportado. Antigravity, Kimi,
  DeepSeek y Grok no se anuncian como compatibles hasta repetir ese recorrido.
