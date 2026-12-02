# Configuración: Papelera (Soft Delete)

## Propósito
NEXGestión emplea borrado lógico (Soft Delete) en sus entidades críticas (clientes, pedidos, facturas). Los registros "borrados" siguen en la base de datos pero marcados como `deleted_at = YYYY-MM-DD`.

## Operativa de la Papelera
- **Visualización:** Lista todos los registros eliminados, indicando quién los eliminó y cuándo.
- **Restauración:** Permite devolver el registro a su estado activo con un clic.
- **Purga Definitiva (Hard Delete):** Elimina el registro físicamente de la base de datos. ¡Atención! Esta acción rompe dependencias (si se purga un cliente, se purgarán en cascada o quedarán huérfanas sus notas/pedidos dependiendo de la clave foránea).

## Políticas Automáticas
Se puede configurar la "Purga Automática" para que el sistema elimine físicamente los registros que lleven más de X días (ej. 30 días) en la papelera, aliviando el espacio de almacenamiento.
