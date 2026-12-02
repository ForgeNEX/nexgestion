# Inmutabilidad de facturación fiscal

## Política acordada

- `local`: una factura emitida nunca se edita. Puede borrarse únicamente si es la última emitida de su serie y ejercicio; al retirarla se recalcula el extremo de la cadena y se vuelve a habilitar la edición de la serie e identidad fiscal mientras no quede ninguna emitida.
- `development`: no hay envío a AEAT, pero las facturas emitidas, el contador, la serie y los datos fiscales quedan bloqueados. No existe borrado ni reversión.
- `production`: aplica las mismas garantías de `development` y activa la entrega a AEAT mediante la cola fiscal.
- Series iniciales: `FRA` (facturas), `BO-*` (borradores por tipo), `PRE` (presupuestos), `REC` (rectificativas), `PRO` (proformas) y `ALB` (albaranes). En esta primera versión fiscal, solo `FRA` genera registro VERI*FACTU.

## Objetivo

Permitir pruebas aisladas en desarrollo, pero hacer que toda factura emitida y la configuración fiscal que la gobierna sean inmutables desde el primer uso real de una serie dentro de un ejercicio.

## Tareas

- [x] Crear una política fiscal del tenant: `local`, `development` y `production`; solo `production` con entorno fiscal de producción puede encolar AEAT y un tenant desplegado nunca puede volver a `local`. → Verificar: la cola solo se crea con ambos controles de producción.
- [x] Crear ejercicios fiscales y series bloqueables, con año, serie, primer número, siguiente número y snapshot de identidad/SIF. → Verificar: la emisión crea un ejercicio y una serie reservada.
- [x] Cambiar la emisión para reservar el número desde un contador bloqueado con `FOR UPDATE`, no buscando el máximo de facturas. → Verificar: la prueba integrada emite y bloquea el ejercicio sin duplicar la reserva.
- [x] Congelar la serie y su snapshot en la primera factura emitida; rechazar cambios posteriores de inicio, nombre, NIF, SIF o entorno durante el ejercicio. → Verificar: intentar cambiar el SIF tras emitir devuelve un error claro.
- [x] Añadida protección en base de datos: una factura emitida no puede editarse ni eliminarse; solo se permiten actualizaciones operativas de estado AEAT y cola. → Verificado: `UPDATE` o `DELETE` directo sobre importe, cliente, serie o número falla.
- [x] Separar borradores de documentos emitidos en la interfaz: solo los borradores se editan/eliminan; los emitidos ofrecen vista, PDF, estado AEAT y futura rectificación. En local se muestra una reversión controlada del último extremo. → Verificar: no existe acción de edición para una emitida.
- [ ] Añadir activación fiscal explícita con preflight, confirmación y auditoría; los documentos de desarrollo no se envían pero no pueden contaminar una serie de producción. → Verificar: activar exige datos completos y deja fecha, usuario y snapshot auditables.
- [x] Limitar la reversión de sandbox a `APP_ENV=local`: solo se podrá borrar la última factura emitida de cada serie y ejercicio, con confirmación; el resto de entornos no expone esa operación. → Verificar: la prueba integrada revierte el extremo local y libera el ejercicio cuando no queda ninguna emitida.

## Hecho cuando

- Una factura emitida no cambia nunca; únicamente `local` permite borrar el último extremo de su cadena de prueba.
- Una serie oficial no puede retroceder ni cambiar de identidad a mitad de ejercicio.
- Las correcciones se resuelven con un documento nuevo enlazado a la factura original.
- Desarrollo puede probar sin AEAT, pero no puede revertir series ni convertirse silenciosamente en facturación oficial.
