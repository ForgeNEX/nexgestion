# Trazabilidad agentica en perfiles

## Goal
Garantizar que cada acción agentica con contexto de cliente o prospecto deje una actividad legible en su perfil, usando interacción para contacto real y nota para actividad operativa o de lectura.

## Tasks
- [x] Definir una matriz de acciones y contexto enlazable en el protocolo agentico → verificado que no se dupliquen interacciones nativas.
- [x] Crear el escritor común de actividad de perfil para notas e interacciones con origen navegable → cliente y prospecto usan el mismo contrato.
- [x] Completar la resolución de contexto para clientes, prospectos, tickets, correos y documentos → un ticket de prospecto conserva su contexto.
- [x] Ampliar los post-protocolos para lecturas y mutaciones operativas → cubiertos correo, adjuntos, hilos, tickets, etiquetas y seguimiento.
- [x] Mantener las acciones que ya generan interacción nativa y enlazar su origen → envíos/respuestas no se duplican.
- [x] Añadir contratos y pruebas de regresión para la matriz → lint, actividad de perfil, regresiones core y diff verificados.

## Done When
- [x] Toda acción agentica cubierta por protocolo con cliente/prospecto identificable deja una nota o interacción visible en el perfil.
- [x] Las acciones sin entidad enlazable devuelven advertencia explícita, sin inventar asociaciones.
- [x] Las interacciones de comunicación no se duplican.
