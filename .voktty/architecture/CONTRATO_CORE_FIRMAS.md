# Contrato core de firmas digitales

Estado: contrato operativo experimental · proveedor simulado; no apto para firma legal de producción.

## Propósito

`crm.signatures.core` será el contrato común para iniciar firmas, consultar su estado y validar documentos desde módulos externos. El contrato abstrae el proveedor, el canal y el módulo de negocio. No convierte por sí mismo una operación en firma avanzada, cualificada o legalmente equivalente a manuscrita.

La implementación proveedora es `modules/firmas_digitales/` y la primera adopción verificada es `modules/contracts`. El consumidor no depende del módulo proveedor: resuelve `crm.signatures.core` mediante `App\\Modulos\\CapabilityInvoker`.

## Principios

- El documento firmado es un snapshot inmutable: contenido, MIME, nombre, tamaño, hash y versión se fijan antes de iniciar la operación.
- El módulo consumidor aporta `source_type` y `source_id`, pero no conoce tablas ni rutas privadas del proveedor.
- Las claves privadas de los firmantes permanecen bajo el control del firmante o del QTSP; el CRM no las almacena.
- La firma dibujada, el OTP y el enlace de correo son evidencias de un flujo simple salvo que el proveedor demuestre los requisitos del perfil superior.
- La validación técnica y la cualificación legal son resultados distintos y deben exponerse por separado.
- Los callbacks del proveedor son la fuente de verdad del estado remoto; el retorno del navegador solo sirve para continuar la experiencia.
- Los ficheros persistentes se almacenan mediante Medios/core_media, nunca dentro del módulo.

## Vocabulario

### Envelope

Una operación de firma con:

- `tenant_id`;
- `source_type` y `source_id`;
- snapshot documental y `content_sha256`;
- `profile`: `simple`, `advanced` o `qualified`;
- `provider_key` y configuración no secreta;
- firmantes ordenados o paralelos;
- caducidad, idioma y política de autenticación;
- estado local y referencia remota.

### Snapshot documental

Antes de pasar de `draft`, el runtime debe materializar y fijar una referencia a
Medios/core_media junto con estos datos, que ya no pueden cambiar durante la
operación:

- nombre original y MIME permitido;
- tamaño en bytes;
- hash SHA-256 del contenido exacto;
- versión del snapshot;
- referencia al documento original y, cuando exista, al documento final;
- política de autenticación y metadatos necesarios para reproducir la operación,
  sin secretos ni tokens utilizables.

Si el consumidor entrega bytes en vez de `document_media_id`, el runtime debe
crear primero el registro de Medios y continuar usando únicamente su referencia.
El `source_type`/`source_id` identifica el documento de negocio, pero no sustituye
al snapshot ni permite modificarlo después de iniciar la firma.

### Signer

Un firmante con:

- rol y orden;
- nombre y datos de contacto minimizados;
- referencia opcional a cliente, prospecto o usuario staff;
- método de identificación/autenticación requerido;
- estado de firma y timestamps;
- resultado de consentimiento o rechazo.

### Evidence package

Conjunto autorizable que conserva el documento original, documento final, hashes, informes, certificados o referencias de validación, timestamps, eventos, entregas, autenticación, identificador del proveedor y versión de política. No debe incluir secretos ni tokens utilizables.

## Operaciones

La interfaz final podrá exponerse como servicio, hook o capability runtime; los nombres semánticos son estables:

### `createEnvelope(input, idempotencyKey)`

Valida el origen autorizado, toma el snapshot, calcula el hash y crea el envelope en estado `draft`. Repetir la misma clave de idempotencia debe devolver el mismo envelope o un conflicto explícito.

Campos mínimos:

```text
source_type, source_id, document_media_id|document_bytes,
document_name, mime_type, profile, signers[], expires_at,
authentication_policy, locale, metadata
```

### `startSigning(envelopeId, idempotencyKey)`

Comprueba permisos, que el snapshot no ha cambiado y que el perfil es compatible con el proveedor. Crea la operación remota y devuelve solo referencias públicas seguras, nunca secretos ni rutas físicas.

### `getStatus(envelopeId)`

Devuelve el estado local normalizado y el estado de cada firmante. No debe inferir firma completada desde una visita o redirección.

Estados mínimos del envelope:

```text
draft, pending, viewed, partially_signed, signed,
rejected, expired, cancelled, failed, validation_pending,
valid, invalid, indeterminate
```

### `handleProviderWebhook(providerKey, rawBody, headers)`

Verifica la firma/token del proveedor sobre el cuerpo sin modificar, valida timestamp/nonce si el proveedor los ofrece, deduplica por identificador remoto y procesa el evento dentro de una transacción. Un callback repetido debe ser inocuo.

### `validateSignature(envelopeId, policy)`

Comprueba integridad, valor criptográfico, cadena, trusted list, vigencia en la firma, revocación, timestamp, formato, modificaciones y datos de validación disponibles. Devuelve:

```text
status: valid|invalid|indeterminate
technical_checks: [...]
qualification: simple|advanced|qualified|unknown
provider_validation: local|provider|qualified_provider|unknown
reasons: [...]
validated_at, policy_version
```

`qualified_provider` solo podrá usarse cuando el resultado proceda del servicio cualificado del QTSP correspondiente.

### `getEvidencePackage(envelopeId, actor)`

Comprueba autorización y entrega una referencia de descarga o stream temporal. El paquete debe ser reproducible, tener hash propio y no permitir cambiar el documento ya cerrado.

### `cancelEnvelope(envelopeId, reason)`

Solo puede ejecutarse desde estados permitidos por la política y debe conservar el motivo, actor y timestamp. No borra evidencias de una operación ya firmada.

### Resolución para consumidores

Un módulo consumidor declara `consumes: ["crm.signatures.core"]` y solicita una
operación al invocador del core por su nombre semántico. El invocador resuelve el
proveedor habilitado, aplica acceso/permisos y despacha únicamente una acción
declarada en su manifest. El consumidor no usa `require` del proveedor, no conoce
su slug ni consulta sus tablas.

## Canales

- Correo: consumir `crm_core.mail_runtime`; los enlaces tienen un solo uso, caducidad, binding a envelope/firmante y protección contra reenvío.
- Móvil: la firma pública debe funcionar en navegador móvil; si una aplicación consume el contrato, usará la API declarada de su audiencia y no una URL remota incrustada en el manifiesto.
- Webhook: `public_endpoints` propio del módulo, autenticación documentada y sin reutilizar actions staff.
- Notificaciones internas: `crm_core.notifications` para avisos accionables a staff.

## Seguridad y datos

- Tenant, permisos de módulo y ownership se comprueban en cada operación.
- Tokens públicos se almacenan solo como hash; se registran expiración, intentos y revocación.
- Los logs no contienen documentos completos, claves, tokens ni datos de identidad innecesarios.
- El modelo soporta retención, legal hold, supresión y exportación del expediente.
- La identificación biométrica, DNI, selfie o vídeo exige un perfil de privacidad separado, minimización y la revisión RGPD correspondiente.

## Compatibilidad y versionado

- La versión del contrato se negocia en el manifiesto o capability descriptor, no por inspección de tablas.
- Añadir campos opcionales es compatible; cambiar estados, semántica de hashes o significados de validación exige una nueva versión.
- El adaptador legacy de `contracts` debe conservar lectura de firmas existentes y marcar su origen/perfil real; no debe reetiquetarlas como AdES/QES.
- El contrato operativo se publicará en `modules/CORE_CAPABILITIES.md` y `REGISTRO_CAPACIDADES.md` solo cuando exista una implementación adoptada y verificada.
