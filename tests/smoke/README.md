# Smokes manuales

Este directorio reúne dos tipos de comprobación, ambos solo para CLI y fuera de
las imágenes Docker:

- Los smokes que mutan datos exigen `--execute` y no deben usarse contra
  producción.
- El radar HTTP es estrictamente no mutante: utiliza solo `GET` y `HEAD`, no
  admite credenciales y es apto para un barrido de staging o de un tenant de
  prueba.

`tests/` está excluido por `.dockerignore`, por lo que estos smokes no forman
parte de las imágenes Docker del CRM.

## Radar HTTP de errores

Comprueba rutas públicas, respuestas JSON y de error, redirecciones locales y
assets locales referenciados por las páginas HTML. Marca respuestas `5xx`,
assets con `404`, cadenas de redirección rotas y contratos JSON/errores sin los
IDs de trazabilidad esperados. No requiere Playwright ni la extensión cURL.

```bash
php tests/smoke/http_error_radar.php --base-url=https://crm.example.test
```

El perfil por defecto consulta `/`, login, recuperación de contraseña,
privacidad, `GET /api/v1/ping`, un error API controlado y `error.php?code=404`.
Los `4xx` se aceptan solo para los perfiles de error. Las redirecciones se
siguen únicamente dentro del mismo origen; una redirección externa se informa
pero no se visita.

Para un conjunto específico de rutas, se desactiva el perfil por defecto y se
declara cada contrato:

```bash
php tests/smoke/http_error_radar.php \
  --base-url=https://staging.example.test/crm \
  --no-defaults \
  --page=/login.php \
  --json-path=/api/v1/ping \
  --error-json-path=/api/v1/no-existe \
  --error-page=/error.php?code=404 \
  --json
```

Opciones útiles: `--skip-assets`, `--timeout=15` y `--max-redirects=5`.
El código de salida es `0` sin hallazgos, `1` con hallazgos y `2` si falta una
opción o es inválida.

## CoreChat

Muestra la creación de un canal con el usuario administrativo de smoke:

```bash
php tests/smoke/corechat_create_channel_smoke.php --execute
```

## Consumibles de imprenta

Ejecuta el SQL puntual de `modules/imprenta_ops/db/consumables_update.sql`:

```bash
php tests/smoke/imprenta_consumables_schema_smoke.php --execute
```
