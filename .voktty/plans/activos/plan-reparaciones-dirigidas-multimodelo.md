# Plan operativo: reparaciones dirigidas multi-modelo

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **SUPERADO en la practica — REQUIERE DECISION DEL USUARIO,
> no lo cierro yo.**
> El protocolo dejo de ser el metodo de trabajo real, y su maquinaria apunta a cosas que ya
> no existen:
> - Enruta por modelos concretos: `gpt-5.6-luna`, `gpt-5.6-terra`, `gpt-5.6-sol`. Esos
>   nombres NO aparecen en `AGENTS.md`, `CLAUDE.md` ni en `.voktty/continuity/`. Solo
>   sobreviven citados dentro de entradas historicas de agosto.
> - Su esquema de identificadores `RPR-AAAAMMDD-NNN` no se usa desde el 2026-08-10: los 24
>   aciertos de `RPR-` en `BITACORA_SESION.md` estan todos fechados el 2026-08-09/10. El
>   trabajo de septiembre usa `CRMUI-051`, `MD4-200`, `MD4-020`.
> - Ningun commit del historial menciona RPR.
> - Enlaza `.voktty/plans/revision/REFACTOR_MONOLITOS.md` como coordinacion obligatoria; ese
>   fichero esta a 2026-05-07 y cita una vista inexistente.
> MATIZ IMPORTANTE: el ESPIRITU del protocolo si sigue vivo -las entradas de septiembre
> conservan guarda automatizada, "no se toco X" y "siguiente paso exacto"-. Lo que murio es
> la maquinaria: niveles Pequeno/Medio/Complejo, plantilla de delegacion y separacion
> coordinador/implementador.
> DECISION PENDIENTE (una linea): retirarlo, o reescribirlo sobre el metodo real
> (identificador de dominio + guarda contractual + siguiente paso exacto en la bitacora) y
> borrar la tabla de modelos `luna/terra/sol`.
> Hoy conviven cinco esquemas de identificador sin registro unico: RPR-*, MNT-*, ERP-*,
> CRMUI-*, MD4-*.
<!-- /auditoria-planes -->

## Estado y forma de invocación

Activo como protocolo reutilizable para estabilidad, seguridad, búsqueda de
bugs, corrección funcional, adopción de primitives y reducción incremental de
monolitos. No sustituye los contratos de cada dominio ni autoriza cambios en
producción.

Invocación recomendada:

> Aplica el plan de reparaciones dirigidas multi-modelo a `<síntoma, archivo,
> superficie o dominio>`.

También aplica cuando se pida una reparación crítica, auditoría de seguridad,
búsqueda de bugs, migración de código vanilla a primitives, reducción de un
monolito, corrección de navegación/HTMX/modal o reparación de un cálculo con
varios datos interrelacionados.

## Objetivo

Convertir síntomas o riesgos en hallazgos reproducibles, corregir la causa raíz
con el modelo proporcional a la complejidad y aceptar el cambio sólo con
evidencia ejecutada. El coordinador mantiene el contexto, asigna una única
implementación y verifica de forma independiente el resultado.

## Enrutamiento de modelos

La clasificación depende del riesgo, acoplamiento e incertidumbre, no sólo del
número de líneas.

| Nivel | Responsable | Criterios habituales |
| --- | --- | --- |
| Pequeño | `gpt-5.6-luna`, razonamiento `high` | causa conocida y localizada; una responsabilidad; hasta tres archivos estrechamente relacionados; sin migración, contrato público ni frontera de seguridad; regresión directa |
| Medio | `gpt-5.6-terra`, razonamiento `high` | varios archivos de un dominio; interacción UI/HTMX/API acotada; lógica de datos moderada; extracción incremental; exige nuevas pruebas pero conserva contratos |
| Complejo | coordinador `gpt-5.6-sol`, razonamiento `high` | causa incierta o transversal; autenticación/autorización; datos sensibles; migraciones; API pública; concurrencia/idempotencia; lógica fiscal/económica; varios dominios; cambio de contrato o frontera de un monolito |

Compuertas de escalado:

- Un hallazgo crítico/alto de seguridad, pérdida o corrupción posible de datos,
  cambio irreversible o permiso que pueda fallar abierto siempre pasa a Sol.
- Si la investigación amplía el alcance previsto, aparecen contratos cruzados
  o fallan dos hipótesis consecutivas, detener el lote y reclasificarlo.
- Terra o Luna no deciden por sí solos ampliar paths, crear migraciones,
  modificar permisos, cambiar APIs ni delegar a otros agentes.
- Un escritor a la vez en el workspace compartido. Las revisiones paralelas
  deben ser sólo lectura y tener límites explícitos.

## Ciclo obligatorio por hallazgo

1. **Delimitar.** Formular alcance, capacidad existente, decisión
   `reutilizar|componer|extraer|crear`, documentación afectada y archivos sucios
   que deben preservarse. Los cambios mayores usan una rama `fix/<slug>` o
   `feature/<slug>` dedicada.
2. **Descubrir.** Consultar primero Graphify (`query`, `explain` o `path`), leer
   los archivos reales y contratos del dominio, y buscar con `rg` servicios,
   partials, primitives, rutas y pruebas equivalentes.
3. **Reproducir.** Escribir pasos exactos, esperado frente a actual y tasa de
   reproducción. Siempre que sea viable, crear primero una prueba que falle.
   No corregir una sospecha no reproducida como si fuera un hecho.
4. **Aislar la causa raíz.** Seguir entrada, validación, permisos, datos,
   transformación, efectos laterales y salida. Distinguir causa de síntomas y
   descartar falsos positivos de seguridad.
5. **Registrar el lote.** Asignar ID `RPR-AAAAMMDD-NNN`, gravedad, impacto,
   evidencia, causa, modelo, paths permitidos, pruebas, compatibilidad,
   rollback y documentación. El plan registra hallazgos validados, no listas
   especulativas de patrones.
6. **Corregir.** Entregar al modelo elegido una sola responsabilidad, contexto
   confiable, entradas no confiables, paths permitidos, resultado esperado,
   presupuesto finito y condiciones de parada. Exigir prueba de regresión y
   listado de cambios/comandos/riesgos pendientes.
7. **Revisar independientemente.** El coordinador inspecciona el diff, comprueba
   que no se ocultó el síntoma ni se amplió el alcance y repite la reproducción.
8. **Verificar por ejecución.** Ejecutar prueba focalizada, regresiones del
   contrato y validación proporcional global; incluir sintaxis/lint,
   `git diff --check`, rutas/referencias y `graphify update .` tras modificar
   código. Lo no ejecutable se declara explícitamente.
9. **Cerrar.** Actualizar sólo el documento canónico que sea dueño del nuevo
   conocimiento y dejar en `continuidad/BITACORA_SESION.md` el siguiente paso
   exacto. No mezclar varios hallazgos en una afirmación de cierre.

## Playbooks por tipo de problema

### Seguridad y reparaciones críticas

- Mapear activo, actor, entrada, frontera de confianza e impacto.
- Revisar autenticación, autorización por objeto/tenant, CSRF, XSS, SQL/command
  injection, uploads/path traversal, secretos, sesiones y manejo fail-open.
- La prueba demuestra tanto el rechazo del abuso como la conservación del caso
  legítimo; nunca persistir ni mostrar credenciales o payloads sensibles.
- Migraciones, limpieza histórica, acciones destructivas o pruebas sobre un
  tenant real requieren autorización específica y rollback verificable.

### Función rota, botón, modal o destino incorrecto

- Seguir trigger, listener/montaje idempotente, estado, permiso, URL, respuesta,
  `HX-Target`/`HX-Retarget`/`HX-Reswap` y destino final.
- Para modales y overlays revisar primero `CorePines`, foco, `Escape`, backdrop,
  z-index, bloqueo de scroll, HTMX `afterSwap`, móvil y retorno del foco.
- Verificar con contrato automatizado y, cuando la conducta sea visual, smoke en
  navegador; no declarar resuelto sólo porque el handler existe.

### Cálculos y lógica con campos interrelacionados

- Definir invariantes, precedencias y una tabla de decisión antes de cambiar la
  fórmula. Cubrir `NULL`, cero, límites, redondeo/moneda, fechas/timezone,
  estados incompatibles y diferencias MySQL/SQLite.
- Crear fixtures con combinaciones representativas y comprobar resultado y
  efectos laterales. La consulta, el servicio y la presentación no pueden
  implementar fórmulas divergentes.
- Lógica fiscal, facturación, saldos, permisos calculados o automatizaciones
  idempotentes se clasifica como compleja aunque el diff sea pequeño.

### Vanilla hacia primitives del framework

- Consultar `REGISTRO_CAPACIDADES.md`, `CONTRATO_CORE_PINES.md` y el contrato
  específico: CorePines, CoreList, CoreSelect, CoreFilePond, CoreDatepicker,
  feedback HTMX, navegación SPA u otra capacidad registrada.
- Clasificar cada uso como `migrar`, `componer`, `mantener` o `excepción
  justificada`. Migrar por familias, sin rediseñar producto ni copiar snippets.
- Preservar permisos, endpoints, nombres de campos, eventos, ARIA, teclado,
  temas, móvil y swaps HTMX. Una primitive visual no absorbe lógica de negocio.

### Reducción de monolitos

- Coordinar con `.voktty/plans/revision/REFACTOR_MONOLITOS.md` y comprobar su
  inventario contra el código actual antes de activarlo.
- Añadir guardrails de comportamiento antes de extraer. Un lote mueve una sola
  responsabilidad y mantiene fachada, rutas, acciones y contratos públicos.
- Separar refactor de nuevas funciones. Extraer primero lectura/normalización y
  después render o efectos laterales; medir reducción de complejidad sin usar
  LOC como única señal de éxito.
- Si no existe cobertura suficiente para demostrar equivalencia, el primer
  lote es de caracterización y no de refactor.

## Plantilla mínima de delegación

```text
Hallazgo y nivel:
Modelo y razonamiento:
Objetivo único:
Paths permitidos:
Contratos/capacidades que deben preservarse:
Contexto confiable:
Entradas y outputs no confiables:
Reproducción y comportamiento esperado:
Pruebas obligatorias:
Acciones prohibidas y condiciones de escalado:
Resultado esperado: diff, comandos ejecutados, evidencia y riesgos pendientes.
```

## Definición de terminado

- La causa raíz y el impacto están sustentados por evidencia.
- La reproducción original deja de fallar y existe regresión automatizada o una
  limitación explícita y justificada.
- Los casos relacionados y caminos de error conservan su comportamiento.
- No hay cambios ajenos, secretos expuestos, permisos ampliados ni contratos
  paralelos.
- El coordinador ejecutó la verificación final; la afirmación del implementador
  por sí sola no basta.

## Relación con iniciativas existentes

- `plan-experiencia-errores-empresarial.md` gobierna el renderer transversal y
  el reporte seguro de errores; no equivale a buscar o corregir todos los bugs.
- `plan-corepines-pineui.md` gobierna el inventario y adopción de CorePines.
- `REFACTOR_MONOLITOS.md` conserva el plan específico de extracción incremental
  y permanece en revisión hasta validar su vigencia.

## Primera ejecución propuesta

Ejecutada el 2026-08-09. La línea base, los falsos positivos descartados y los
lotes `RPR-20260809-001` a `RPR-20260809-011` están registrados en
[`barrido-reparaciones-2026-08-09.md`](barrido-reparaciones-2026-08-09.md).
`RPR-20260809-001/002` quedaron reclasificados y cerrados como smokes manuales
mal ubicados. El segundo pase cerró `RPR-20260809-012/013` y dejó el radar
reutilizable `RPR-20260809-014`. La integración aislada cerró además
`RPR-20260809-015/016/017`: base web de endpoints anidados, causa/trazabilidad
de sesión y escenarios reales de 401/500/503. Staging sigue pendiente hasta
disponer de una URL autorizada. Luna cerró después `RPR-20260809-006/007/008`
como contratos de prueba desactualizados sin alterar runtime; Sol cerró la
fixture/cola fiscal y la frontera CLI en `RPR-20260809-009/018`, y Terra cerró
la deserialización segura de caché `RPR-20260809-005`. La siguiente fase debe
mantener `RPR-20260809-003/004` fuera del barrido: Composer/NPM se revisarán en
una auditoría futura independiente, sin upgrades globales automáticos. El
siguiente lote propio es `RPR-20260809-010`, actualización y caracterización del
inventario de monolitos.
