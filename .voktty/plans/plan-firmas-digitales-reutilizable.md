# Plan: módulo reutilizable de firmas digitales

Estado: activo · bloque inicial en curso · siguiente decisión: definir el contrato `crm.signatures.core` y el snapshot documental.

## Objetivo

Crear `modules/firmas_digitales/` como módulo externo instalable que permita a otros módulos iniciar, recibir y validar firmas desde correo, web móvil y futuras aplicaciones, conservando un paquete de evidencias verificable y sin duplicar contratos, UI, correo, medios ni librerías del core.

## Decisión de arquitectura

- Exponer la capacidad como `crm.signatures.core` mediante `provides/consumes`; ningún módulo consumidor hará `require` de rutas privadas de otro módulo.
- Mantener en el core el contrato transversal, el registro de capacidades, los wrappers/librerías reutilizables y los puntos públicos de integración; mantener en `firmas_digitales` los adaptadores QTSP, el flujo de firma y la persistencia específica mientras no exista una razón transversal para extraerla.
- No custodiar claves privadas de firmantes ni declarar “firma cualificada” o “validación cualificada” sin un QTSP y servicio cualificado verificables en las listas de confianza.
- Primera entrega: PDF/PAdES, perfiles simple/avanzada/cualificada, invitación por correo, firma web responsive desde móvil, callback seguro, validación y paquete de evidencias. XAdES/CAdES/ASiC/JAdES, entrega certificada y conservación cualificada quedan como extensiones posteriores.

## Tareas

- [~] 1. Cerrar la matriz legal por perfil y tipo de documento: eIDAS vigente, Ley 6/2020, requisitos sectoriales, representación empresarial, intención, identidad, conservación y límites de la firma por correo. → Verificar: cada flujo tiene nivel exigido, proveedor requerido, evidencias mínimas y revisión legal pendiente identificada. El marco inicial está documentado en `modules/firmas_digitales/README.md`; queda pendiente la aprobación jurídica por perfil.
- [x] 2. Auditar capacidades existentes, rutas, módulos, contratos de `mail_runtime`, `contracts`, `clients`, `media`, notificaciones, API y móvil antes de crear piezas. → Verificar: inventario `rg` de equivalentes y decisión documentada de reutilizar/componer/extraer/crear para cada superficie. Se ha localizado el flujo legado de `contracts`, SMTP/core media/auditoría/webhooks y `signature_pad` local.
- [x] 3. Definir y registrar el contrato `crm.signatures.core`: envelope, documento/versionado, firmantes, estado, políticas, validación, evidencias, webhooks, permisos, idempotencia y errores. → Verificar: contrato canónico, capability experimental, catálogo público y primera adopción consumidora desde `contracts` publicados; queda la revisión del contrato con un proveedor real.
- [~] 4. Diseñar el modelo de datos y migraciones MySQL/SQLite: envelopes, signers, document snapshots, hashes, events, deliveries, validations, provider transactions, evidence manifests, retención y referencias a `core_media`; todo aislado por tenant y con auditoría append-only. → Verificar: migraciones versionadas, paridad de drivers, índices y desinstalación segura. El esquema base, los instaladores y la prueba SQLite están creados; falta ejecutar el driver MySQL y fijar la primera migración evolutiva.
- [~] 5. Implementar la abstracción de proveedores: adapter QTSP, firma remota móvil, certificados/listas de confianza, OCSP/CRL, sellos de tiempo, revocación, secretos fuera del código y webhooks autenticados por firma/token. → Verificar: el proveedor simulado produce estados idempotentes y el contrato ya no depende de él; queda el QTSP real en sandbox, callbacks autenticados y validación AdES/QTSP.
- [ ] 6. Implementar los canales: correo mediante `crm_core.mail_runtime`, enlace de un solo uso ligado a envelope/firmante, caducidad, anti-reenvío, autenticación reforzada y página pública móvil; usar la verdad del callback del proveedor, no el retorno del navegador. → Verificar: invitación, acceso móvil, firma, expiración, rechazo, reintento y callback duplicado quedan trazados sin SMTP/IMAP paralelo.
- [ ] 7. Implementar validación y evidencias: integridad, hash, cadena, trusted list, vigencia al firmar, revocación, timestamp, modificaciones, múltiples firmas, resultado `valid|invalid|indeterminate` e informe reproducible; distinguir validación técnica de validación cualificada. → Verificar: documentos válidos, alterados, certificados revocados, firmas caducadas y proveedores no confiables generan diagnósticos correctos.
- [ ] 8. Construir la UI staff/publica sobre `DESIGN.md`, `module_hero`, CoreList, CoreSelect, CoreFilePond, CorePines, CoreIcons, feedback global y tokens Theme V2; no crear hero, tabla, modal, toast, selector o uploader local. → Verificar: accesibilidad AA, teclado, foco, móvil, reducción de movimiento, estados vacío/cargando/error y navegación HTMX sin duplicar chrome.
- [ ] 9. Auditar dependencias: reutilizar wrappers y librerías locales; si falta una librería reutilizable, incorporarla al pipeline/vendor del core con versión fijada, licencia, SBOM, wrapper y contrato universal; no usar CDN ni duplicar vendors dentro del módulo salvo SDK estrictamente específico y justificado. → Verificar: build sin red/CDN, carga diferible mediante `CRMAssetLoader` cuando aplique y documentación de actualización/licencia.
- [~] 10. Integrar manifiesto, permisos, mounts, endpoints públicos, API/agentic/mobile si procede, medios, documentación local (`README.md`, `CHANGELOG.md`, `BITACORA.md`) y contratos globales afectados. → Verificar: `contracts` ya consume la capability mediante el invocador del core, con permisos staff y sin acceso directo a rutas/tablas del proveedor; queda cerrar la integración real de correo/QTSP y sus superficies públicas.

## Verificación final — siempre última

- [ ] Ejecutar `php -l` sobre PHP nuevo, `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php`, `php scripts/audit_module_storage_paths.php` y `php scripts/audit_api_openapi.php` si se toca API core.
- [ ] Ejecutar pruebas de migraciones en MySQL y SQLite, pruebas de validación criptográfica, replay/idempotencia, autorización por tenant/grupo, webhooks falsos, expiración y recuperación ante caída del proveedor.
- [ ] Hacer smoke manual staff + firma pública desde móvil + firma iniciada por correo + descarga del documento y paquete de evidencias; comprobar que el documento firmado conserva integridad y que la UI respeta `DESIGN.md` y el catálogo de patrones.
- [ ] Revisar rutas y referencias con `rg`, actualizar únicamente los dueños canónicos y dejar en `continuidad/BITACORA_SESION.md` el siguiente paso exacto; añadir `CHANGELOG_IMPACTO.md` solo por impacto transversal real.

## No incluido

- Crear un QTSP propio, custodiar claves privadas, tratar un OTP como QES, usar correo ordinario como entrega certificada, guardar documentos en `modules/<slug>`, crear un router paralelo o vender la solución como jurídicamente válida para cualquier sector sin revisión específica.
