# BITÁCORA · gestor_rrss


## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gestor_rrss`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Estado actual (25 de julio de 2026)

Módulo **completo y verificado en el entorno de preview**: 12 vistas, 63 acciones, 4 endpoints
públicos, 4 mounts, 1 hook de IA y 18 tablas. Todo el manifest tiene su fichero en disco.

Comprobado en esta sesión:

- Sin errores de sintaxis en todo el módulo.
- Las 12 vistas renderizan sin avisos ni errores, y todas las configuraciones de gráfico son
  JSON válido.
- Flujo completo de punta a punta: alta de marca → conexión de cuentas → composición con
  validación por red → programación → movimiento en el calendario → publicación → bandeja →
  radar → analítica, con reversión posterior de los datos de prueba.
- Aislamiento entre marcas rechazado correctamente en acciones de edición y borrado.
- Endpoints públicos probados: invitación (válida, inválida y caducada), aprobación, webhook
  de entrada (crea interacción real, idempotente, valida el cuerpo) y estado.
- Integración real por `router.php` en sus tres contratos: JSON para peticiones `fetch`,
  aviso más recomposición de la vista para HTMX, y navegación normal.
- Portabilidad: cero construcciones exclusivas de SQLite fuera de los helpers, cero
  concatenaciones `||` en SQL y todos los enlaces a documentos con `hx-boost="false"`.

## Pendiente

- **Verificar contra MySQL real.** El preview solo ejecuta SQLite. Antes de dar por bueno el
  despliegue conviene levantar el harness local de MariaDB y cargar `db/install.mysql.sql`,
  que es lo único que puede revelar problemas de esquema o de portabilidad no detectables aquí.
- **Verificar con forma de producción** (copia del módulo bajo `modules/<slug>/` con los stubs
  del core): cubre los caminos de código que dependen de la ruta y de las firmas reales del
  core, invisibles desde `/workspace`.
- Conectar el adaptador al conector real de SocialAPI.AI cuando esté disponible en el entorno:
  hoy `gr_api_available()` devuelve falso y todo funciona en modo simulación determinista.
  Los puntos de conexión ya están aislados en `includes/socialapi.php`, así que no debería
  requerir tocar vistas ni acciones.

## Notas para quien retome el módulo

- `BUILD_SPEC.md` es la especificación de referencia: convenciones, modelo de datos, contrato
  de cada vista y acción, y lista de comprobaciones de cierre.
- El seed de preview (`db/seed.preview.php`) crea 3 marcas de 2 clientes con estados variados
  a propósito: una cuenta expirada, otra desconectada, publicaciones en todos los estados
  (incluida una parcial y una fallida) y reseñas negativas. Sirve para ver el comportamiento
  real de alertas, reintentos y reglas sin tener que fabricar datos.
- La simulación de publicación falla de forma determinista en aproximadamente uno de cada diez
  destinos, y siempre en las cuentas con el token caducado. Es intencionado: permite probar los
  estados «parcial» y «fallido» y el reintento.
- Al probar acciones desde un script de línea de comandos, el `include` debe hacerse en ámbito
  global o declarar `global $pdo;`: dentro de una función el fichero no ve la conexión y el
  módulo responde «servicio no disponible», que parece un fallo del código y no lo es.
