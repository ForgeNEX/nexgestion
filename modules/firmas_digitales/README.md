# Módulo `firmas_digitales`

## Estado

Capacidad experimental instalable. Expone el contrato operativo base y un proveedor
simulado para pruebas de integración; no debe anunciarse como servicio de firma
cualificada ni usarse como validación legal de producción.

## Objetivo

Convertirse en la capacidad reutilizable para que otros módulos creen envelopes de firma, envíen invitaciones por el runtime común de correo, permitan completar el proceso desde móvil y obtengan un resultado de validación reproducible.

El contrato publicado es `crm.signatures.core`. El manifiesto declara `provides`
porque la implementación base está probada; `contracts` es el primer consumidor
verificado mediante el invocador del core. El proveedor disponible es solo
`simulated`.

El borrador canónico del contrato está en `PROMPTS/arquitectura/CONTRATO_CORE_FIRMAS.md`.

## Persistencia base

La instalación crea únicamente tablas propias bajo el prefijo `mod_signatures_`.
El binario original, el resultado final, los informes y el paquete de evidencias se
referencian por IDs de `core_media`; no se guardan documentos dentro del módulo ni
como blobs de sus tablas. La separación por tenant la proporciona la base de datos
del tenant, igual que el resto del CRM.

El esquema inicial se instala desde `db/install.mysql.sql` o `db/install.sqlite.sql`.
Las evoluciones posteriores deben entrar como migraciones ordenadas en
`db/migrations/mysql/` y `db/migrations/sqlite/`, usando el runner de módulos del core.

Tablas base:

- `mod_signatures_envelopes`: snapshot, perfil, estado, referencias de medios y retención.
- `mod_signatures_signers`: firmantes, autenticación, consentimiento y estado individual.
- `mod_signatures_idempotency`: claves hashadas y respuestas repetibles.
- `mod_signatures_provider_transactions`: operaciones remotas sin secretos.
- `mod_signatures_events`: cadena append-only de eventos y deduplicación de callbacks.
- `mod_signatures_deliveries`: trazabilidad de invitaciones y entregas por canal.
- `mod_signatures_validations`: resultados técnicos y de cualificación separados.
- `mod_signatures_evidence_packages`: manifiestos reproducibles y hash del expediente.

Los valores de perfil, estado, cualificación y proveedor permanecen como texto
validado por el contrato para permitir nuevos QTSP y formatos sin reescribir el
esquema. La implementación debe impedir actualizaciones destructivas de eventos y
conservar la política de retención/legal hold.

## Adaptador legacy de `contracts`

`lib/legacy_contracts_adapter.php` ofrece una lectura normalizada mediante
`FirmasDigitalesLegacyContractsAdapter::findByContractId()`. El puente consulta
`mod_contracts` de forma explícita, tolera columnas históricas ausentes y busca el
PDF ya registrado en `core_media` cuando existe.

Es deliberadamente solo lectura: no carga `contracts_utils.php`, no llama a
`contracts_ensure_schema()`, no actualiza `mod_contracts` y no exporta el PNG de
`signature_data`. Las firmas gráficas legacy se devuelven como `simple`, con
validación `indeterminate` y motivos de ausencia de firma criptográfica, cadena
de certificados y servicio cualificado. El adaptador se mantendrá durante la
transición para lectura y validación indeterminada de firmas existentes; no se
reutiliza para crear sobres nuevos.

## Hallazgos de la primera auditoría

- `modules/contracts/` ya contiene un flujo específico de enlace por token.
- `contracts_sign.php` permite dibujar una firma en un canvas y guardar el PNG en `mod_contracts.signature_data`.
- El flujo anterior es una aceptación con evidencia propia, no una firma AdES/QES ni un servicio de validación cualificada.
- `src/Mail/smtp_mailer.php`, `system_mail_render()`, `app_media()`, `audit_write()` y `src/Webhook/WebhookDispatcher.php` son capacidades existentes que deben reutilizarse.
- `assets/vendor/signature_pad/` ya existe localmente y no se debe volver a cargar desde CDN.
- La futura migración debe retirar la responsabilidad de firma de `contracts` de forma gradual y conservar compatibilidad con los contratos ya emitidos.

## Contrato operativo para módulos consumidores

El contrato público se definirá antes de implementar acciones:

- `createEnvelope`: documento inmutable, hash, firmantes, perfil de firma, caducidad y política.
- `startSigning`: inicia el proveedor y devuelve únicamente referencias/URLs públicas seguras.
- `getStatus`: devuelve estados normalizados e idempotentes.
- `validateSignature`: separa resultado técnico de cualificación legal.
- `getEvidencePackage`: entrega documento, evidencias, validación y eventos autorizados.
- `cancelEnvelope`: cancela solo si la política y el estado lo permiten.
- `handleProviderWebhook`: verifica autenticación propia del proveedor y procesa reintentos.

Los consumidores relacionarán el envelope con una entidad de negocio mediante `source_type`/`source_id`; no conocerán tablas privadas, rutas físicas, tokens internos ni SDKs del proveedor.

La superficie técnica actual usa las acciones declaradas de
`firmas_digitales_core` con `ajax=1`. Un consumidor declara
`crm.signatures.core` en `consumes` y utiliza únicamente los nombres y payloads
del contrato; no debe hacer `require` de este módulo ni consultar sus tablas.

La primera implementación exige `document_media_id` de un PDF ya registrado en
Medios. `document_bytes`, correo, móvil público, callbacks QTSP y perfiles
`advanced`/`qualified` quedan pendientes de sus adaptadores específicos.

## Reglas de cumplimiento

- La firma cualificada solo se reconocerá cuando la operación proceda de un QTSP y el certificado/servicio sean verificables en las listas de confianza aplicables.
- El módulo no custodiará claves privadas de firmantes.
- Un enlace o un OTP de correo no se etiquetará como firma avanzada o cualificada por defecto.
- La validación técnica devolverá `valid`, `invalid` o `indeterminate`, con motivos y datos de validación.
- La entrega de correo ordinario se tratará como canal de comunicación; no se presentará como entrega electrónica certificada cualificada.
- La identidad, intención, versión exacta del documento, hash, timestamps, autenticación, eventos, certificado y resultado de validación formarán parte del expediente de evidencias.
- DNI, selfie o biometría no se almacenarán salvo necesidad documentada, base jurídica, minimización y revisión de protección de datos.

## Integración NEXGestion

Cuando el módulo tenga UI staff, deberá usar `DESIGN.md`, `module_hero`, CoreList, CoreSelect, CorePines, CoreFilePond, CoreIcons y el feedback global. La firma pública desde móvil no heredará el chrome staff.

El correo consumirá `crm_core.mail_runtime`; los documentos persistentes usarán Medios/core_media cuando deban tener trazabilidad; los módulos consumidores declararán capacidades mediante `provides/consumes` y nunca incluirán ficheros privados de este módulo.

Las librerías reutilizables se incorporarán al pipeline del core con versión fijada, licencia y wrapper público. No se usarán CDN. Un SDK específico de un proveedor solo permanecerá local si no es una capacidad común y queda justificado.

## Fuentes legales y técnicas de trabajo

- Reglamento eIDAS 910/2014 consolidado y modificación 2024/1183.
- Ley española 6/2020 de servicios electrónicos de confianza.
- Formatos ETSI PAdES, XAdES, CAdES, ASiC y JAdES.
- RGPD y criterios de la AEPD cuando se trate identidad documental o biometría.

Estas referencias orientan el diseño; cada perfil documental debe ser validado jurídicamente antes de producción.

## No hacer

- No crear `router.php`, dispatcher, endpoint compartido ni wrapper en la raíz.
- No guardar datos operativos en `modules/firmas_digitales/`.
- No duplicar el flujo de `contracts` para demostrar una variante.
- No modificar todavía `contracts_sign.php` ni migrar datos hasta aprobar el contrato de compatibilidad y la estrategia de transición.
