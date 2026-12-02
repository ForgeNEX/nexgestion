# Fichador: registro laboral y kiosco

## Objetivo

Conservar evidencia de jornada observada, cubrir tramos horarios y resúmenes de tiempo parcial, y permitir fichaje desde CRM, kiosco o ambos según la política del tenant.

## Alcance y límites

- Módulo `modules/fichador/`, pruebas focalizadas y contratos afectados. Se reutilizan el manifest, el dispatcher público del core y `fichador_record_clock_entry()`.
- Permanecen las rutas staff, permisos de lectura, exportaciones y registros históricos. No se modifican otros módulos.
- Las reglas de descanso, horas complementarias, extraordinarias y jornadas especiales se parametrizan según convenio/contrato; el software no presume que un exceso diario sea legalmente «hora extra».

## Entregas

- [x] Separar fichajes reales, autocierres y correcciones auditadas. Un autocierre no acredita la hora efectiva de salida. Verificada jornada abierta, corrección y cadena hash.
- [x] Modelar pausas retribuidas/no retribuidas y tramos horarios de ausencia, con fechas y horas precisas. Verificadas jornadas continuas, partidas, nocturnas y varios tramos en SQLite.
- [x] Distinguir tiempo parcial y totalizar ordinarias/complementarias por mes; preparar copia y constancia de recepción. Verificado el cálculo mensual y bloqueo de registros incompletos; no se clasifica automáticamente el exceso como extraordinario.
- [x] Añadir política de canales CRM/kiosco en administración y exigirla en web, móvil y kiosco. Los tres estados admitidos son solo CRM, solo kiosco y ambos; las lecturas permanecen disponibles.
- [x] Declarar un `public_endpoint` de kiosco accesible por URL pública, sin alta de tablets. Identificación con código de empleado y PIN personal, sin DNI como secreto ni biometría. El kiosco reutiliza validación, geopolítica y persistencia transaccional.
- [x] Mostrar seis meses de jornadas y ausencias propias en un mapa de calor con navegación temporal dentro de Reportes.
- [ ] Añadir regresiones de permisos, aislamiento, carreras, credenciales, fechas/horas, exportación y MySQL/SQLite; actualizar documentación y verificar rutas, lint, manifest, `git diff --check` y Graphify.

## Decisiones de implementación

- Credencial del trabajador: código de empleado y PIN personal desde cualquier tablet que abra el alias público. El empleador activa o desactiva el canal kiosco.
- «CRM» agrupa web y companion móvil; decisión asumida al no haber respuesta todavía a la consulta de producto.

## Verificación pendiente

- Probar instalación/migraciones y alias HTTPS en un tenant MySQL. No hay `docker` disponible en este entorno.
- Revisar convenio, descansos, pactos de horas complementarias y política de conservación del cliente antes de uso laboral real; esos parámetros jurídicos no se pueden inferir del código.

## Referencias legales

- Estatuto de los Trabajadores, arts. 12.4.c, 34.9 y 35: `https://www.boe.es/buscar/act.php?id=BOE-A-2015-11430`.
- Guía del Ministerio de Trabajo sobre registro de jornada: `https://www.mites.gob.es/ficheros/ministerio/GuiaRegistroJornada.pdf`.
- Guía AEPD de protección de datos en relaciones laborales: `https://www.aepd.es/guias/la-proteccion-de-datos-en-las-relaciones-laborales.pdf`.
