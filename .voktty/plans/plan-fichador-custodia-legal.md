# Custodia legal de Fichador

## Objetivo

Garantizar que Fichador conserva y puede devolver al tenant responsable registros de jornada verificables, incluso tras baja de usuarios o desinstalación.

## Tareas

- [x] Añadir migraciones MySQL/SQLite de identidad laboral inmutable, contacto mutable e instantáneas de fichaje.
- [x] Exigir identidad completa y DNI/NIE válido antes del primer fichaje, con transición limitada de NIE a DNI.
- [x] Mantener exportaciones operativas cuando el usuario core ya no exista, usando la instantánea legal del fichaje.
- [x] Convertir la desinstalación en retención no destructiva y documentar la reinstalación.
- [x] Integrar en Control Plane el cierre legal de tenant: archivo cifrado y verificable previo a la purga operativa.
- [x] Actualizar contratos, documentación y validación estática del módulo.
- [ ] Ejecutar la prueba de cierre con un tenant de ensayo, `CP_LEGAL_ARCHIVE_KEY` configurada y verificación independiente del paquete entregado.

## Hecho cuando

- [x] Ningún fichaje se crea sin identidad laboral validada.
- [x] Ningún registro de jornada nuevo depende de que el usuario core siga existiendo.
- [x] Desinstalar y reinstalar Fichador mantiene su historial.
- [x] El cierre de tenant bloquea el borrado operativo hasta generar evidencia cifrada y verificable.

## Dependencia abierta

La entrega material al responsable debe probarse y documentarse en el DPA/procedimiento operativo; el código genera y conserva el expediente, pero no sustituye esa obligación contractual.
