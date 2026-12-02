# Plan: experiencia de errores empresarial

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO en codigo**. El documento lo declaraba
> "implementacion inicial en curso" y esta terminado.
> Evidencia: `request_id` en las tres rutas del manejador global (`error_handler.php:44`,
> :67, :100) con `display_errors` forzado a `'0'`; endpoint de reporte cerrado
> (`actions/errors/report.php:29` limita a 5 por 900 s por IP, :61 fija el buzon por
> variable de entorno y no desde el navegador, :92 envia por SMTP, :100 degrada a
> `error_log`); prueba de contrato con 15 aserciones en
> `tests/error_experience_contract_test.php:24-38`, que cubre `X-Correlation-Id`, firma HMAC
> del token, los dos botones, salida CLI, catalogo 403, `ErrorDocument` de Apache,
> `error_page` de Nginx y su `COPY` en el Dockerfile; radar no mutante en
> `tests/smoke/http_error_radar.php:1-12`. Siete ficheros usan `crm_error_render` y la
> busqueda de texto crudo (`die('...`, `exit('Error`) en `actions/`, `views/` y `api/`
> devuelve CERO.
> FALTA: solo ejecucion contra staging con reescritura real y el smoke autenticado de sesion
> caducada, 500 de HTMX y fallo SMTP correlacionados por `request_id`. NO EVALUABLE aqui.
> SIGUIENTE PASO EXACTO: ejecutar `php tests/smoke/http_error_radar.php --base-url=<staging> --json`
> y archivar la salida junto a los tres `request_id`.
<!-- /auditoria-planes -->

## Objetivo

Ofrecer una respuesta coherente para fallos web, HTMX y API: pantalla de error
clara para personas usuarias, diagnóstico técnico sanitizado y reporte interno
por SMTP a `bugs@forgenex.com`, sin filtrar secretos ni romper clientes JSON.

## Alcance de la primera entrega

- Manejador global con `request_id`, contexto de ruta, estado y registro interno.
- Renderer común para página completa y fragmento HTMX.
- Contrato JSON estable para API, incluyendo errores no controlados.
- Panel de detalles técnicos con copiar al portapapeles.
- Reporte firmado y limitado por IP, con nota opcional y correo interno.
- Puntos centrales del router y páginas de infraestructura delegados al renderer.

## Límites de seguridad

- Nunca se muestran mensajes SQL, payloads, cookies, tokens, contraseñas ni
  trazas completas con argumentos al navegador.
- Los detalles visibles se reducen a identificador, estado, ruta sin query,
  método, hora y ubicación técnica resumida.
- El endpoint de reporte no acepta destinatarios ni SMTP desde el navegador.

## Estado

Implementación transversal operativa. El barrido aislado del 2026-08-09 validó
404 HTML, error HTMX, errores JSON, IDs de trazabilidad, 133 rutas GET OpenAPI y
assets de las superficies públicas sin nuevos 5xx. Se corrigió además el 500 de
`contracts_sign.php` cuando el módulo no está instalado. La adopción de errores
de dominio específicos continúa de forma incremental sobre el renderer común.

## Verificación y siguiente decisión

La verificación local queda automatizada por
`tests/smoke/http_error_radar.php`. El siguiente paso es ejecutarlo en staging
con rewrite real y completar un smoke autenticado de sesión caducada, 500 HTMX
y fallo SMTP, correlacionando cada caso por `request_id`. Después, ampliar los
puntos de error de dominio que aún emitan texto directo.
