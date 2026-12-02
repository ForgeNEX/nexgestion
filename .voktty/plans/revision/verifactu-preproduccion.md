# Batería de preproducción VERI*FACTU

## Antes de enviar

1. Desplegar con `APP_ENV=production`, pero mantener **Entorno: Test**.
2. Completar el preflight fiscal y habilitar de forma expresa **Remisión de pruebas**.
   - Una simulación local con entorno **Test** y remisión bloqueada no exige todavía la identidad del productor del SIF. Antes de cualquier envío a AEAT, la plataforma debe definir `VERIFACTU_SOFTWARE_VENDOR_NAME` y `VERIFACTU_SOFTWARE_VENDOR_NIF`; el tenant no puede editar esos datos.
   - La versión fiscal se fija en `VERIFACTU_SIF_VERSION` (por ejemplo, `1.5.0`). No se vincula a pushes, imágenes ni versiones generales del CRM. Solo se cambia tras una revisión del SIF y su declaración responsable correspondiente; las facturas emitidas conservan su snapshot anterior.
3. Configurar un certificado de pruebas o un certificado autorizado para el entorno de preproducción AEAT. No usar la configuración de producción para esta fase.
4. Confirmar que las series `FRA` y `REC` son distintas y que no existen documentos reales en el tenant de ensayo.

## Casos obligatorios

1. Emitir una factura ordinaria y encolarla. Conservar XML, hash, respuesta y CSV de AEAT.
2. Emitir una rectificativa R4 contra la anterior. Confirmar serie `REC`, referencia a la original y respuesta AEAT.
3. Generar una anulación de una factura de prueba distinta. Confirmar `RegistroAnulacion`, encadenamiento y respuesta AEAT.
4. Forzar un caso inválido controlado (por ejemplo, NIF destinatario inválido en borrador) y comprobar que el CRM bloquea la emisión antes de generar XML fiscal.

## Evidencias

Para cada caso, descargar **Facturación → Trazabilidad → Expediente ZIP** y conservar:

- XML original y su SHA-256.
- Hash anterior y hash generado.
- Estado, CSV y respuesta de AEAT.
- PDF/QR de la factura cuando aplique.

No se pasa a producción hasta que los casos 1–3 tengan respuesta AEAT conservada y el caso 4 quede bloqueado localmente.
