# Changelog

## 1.8.0 · Informe del probador: arreglos - 2026-10-04

Sin cambio de versión.

- **Firmas al cerrar la orden (Entrega):** fallaba `pad.addEventListener is not a function` porque la versión de signature_pad del core no trae eventos. Ahora se escucha el propio recuadro (al soltar el dedo o el ratón) y la firma se envía también por htmx. La firma del taller ya se puede dibujar, y los dos recuadros miden lo mismo.
- **Horas:** el módulo usaba UTC, 2 h menos que Madrid. Ahora, si el servidor está en UTC, se pone `Europe/Madrid` (`gt_tz_init` en `lib/settings.php`, cargado también desde las guardas de las acciones). Afecta a documentos, versiones del presupuesto, cobros, pedidos, cesiones, «fase desde» y valores por defecto de los formularios. Lo que ya estaba guardado sigue con la hora antigua.
- **Totales:** al añadir una pieza después de aprobar el presupuesto, Facturación seguía mostrando el importe aprobado. Ahora:
  - Facturación muestra el importe real de la orden, y debajo «aprobado X €» cuando no coincide.
  - Aviso en Entrega › «Antes de entregar» y en la ficha de Facturación (`gtf_presupuesto_vs_orden`).
- **Mapa visual del vehículo (Diagnosis) en blanco:** la acción GET `vehicle_3d_bundle` no cortaba tras servir el JS (faltaba `exit`), y el router añadía el HTML de la vista detrás.
- **Incidencia:** «Zona técnica» salía repetida. El hueco del desplegable queda vacío.
- **Menú:** se quita la segunda entrada de «Lista de espera», la apagada al final (montaje `gtlev_sidebar`).
- **Config Taller:** el bloque de estados se llama «Estados que ve el cliente» y muestra las fases de cada estado, con enlace a las fases (Pendiente, Facturación…).
- **App móvil:** con la orden en Facturación (`listo_entrega`) o entregada ya no se ofrece «Empezar trabajo», ni en la cabecera, ni en Tiempo, ni en Tareas. El servidor también lo rechaza.
- **Sustitución coche:**
  - Al añadir coches a la flota solo salen los vehículos sin órdenes de trabajo, porque los de clientes no se ofrecen. El servidor rechaza marcar un coche con órdenes, y la ficha del vehículo del cliente ya no muestra «Usar como coche de sustitución».
  - La tabla de cesiones se desplaza en horizontal en pantallas estrechas en vez de cortarse.
- **Compras › pedido:** nueva tarjeta «Factura y albaranes del proveedor» para adjuntar el PDF o una foto, ver los adjuntos y quitarlos.
  - Acciones `cmp_documento_subir` y `cmp_documento_eliminar`, tabla `mod_gt_cmp_documentos` y subidas en `compras_documentos`.
  - La factura solo la ve quien tiene permiso de costes. Se comprueba el tipo real del fichero.
- **Documentos:** un CP guardado como número recupera el cero inicial (4010 → 04010).
- **Resguardo:** «Descargar PDF» pasa a «Ver / descargar PDF» y abre el PDF en el navegador. Sin generador de PDF, muestra el documento con un mensaje y un botón de imprimir, en vez de quedarse en blanco.
- Guías actualizadas: Recepción (resguardo), App móvil (tiempo), Sustitución (añadir coche y ficha del vehículo) y Compras (documentos).

## 1.8.0 · Resguardo de entrada visible - 2026-10-04

Sin cambio de versión.

- **Causa de que «no se veía el PDF ni nada»:** tras «Registrar ingreso», la Recepción saltaba sola a la impresión de la etiqueta QR al segundo (ajuste `auto_recepcion`, activado de serie). La pantalla cambiaba antes de poder ver el bloque del resguardo.
- **Ahora:**
  - Ya no salta sola. El bloque «Resguardo de entrada» es lo primero tras registrar, resaltado y con título, y la etiqueta va debajo con su botón.
  - La opción de Config Taller se sustituye por un texto que lo explica.
- **Orden › Resumen:** bloque «Resguardo de entrada» con Imprimir, Descargar PDF, Imprimir para firmar en papel, PDF para firmar y Enviar por correo, además de en Entrega › «Antes de entregar».

## 1.8.0 · Resguardo: imprimir para firmar en papel - 2026-10-04

Sin cambio de versión.

- **«Imprimir para firmar en papel»** en el bloque «Resguardo de entrada» de Recepción (tras registrar) y en Orden › Entrega › «Antes de entregar». Saca el resguardo sin las firmas de la pantalla y con los huecos vacíos: «Firma del cliente (DNI y fecha)» y «Firma y sello del taller».
- También como PDF: enlace «PDF para firmar» (`resguardo_pdf&firmar=1`, fichero `resguardo-entrada-para-firmar-…pdf`).
- Los pasos de «firma en papel» de Recepción apuntan a este botón. El JS de impresión de la orden pasa a la guarda v3.

## 1.8.0 · Resguardo de entrada: imprimir, PDF y correo - 2026-10-04

Sin cambio de versión. La ficha de Recepción no cambia: ya recogía todos los datos obligatorios.

- **Documento «Resguardo de entrada»** (`lib/resguardo.php`), con el diseño del modelo del usuario y solo los datos obligatorios:
  - **Cabecera:** datos del taller (nombre, CIF, teléfono y dirección de Configuración del CRM) y Nº OT. Solo aparecen en el documento, nunca en la pantalla de Recepción.
  - **Datos de entrada:** fecha, hora, recibido por y entrega estimada.
  - **Cliente:** nombre, teléfono, email y DNI/CIF.
  - **Vehículo:** matrícula, marca y modelo, color (con nombre), km de entrada, combustible o batería, y motivo.
  - **Estado al entrar:** rayones/golpes, objetos de valor y rueda de repuesto (del checklist), más observaciones.
  - **Condiciones:** cláusula de responsabilidad, más el presupuesto previo, las piezas sustituidas y lo autorizado (obligatorio por el RD 1457/1986).
  - **Cierre:** firmas del cliente y del taller, «Conserve este resguardo…», nº de registro industrial y RGPD.
  - Hecho con tablas para que lo entienda el generador de PDF del core. Cabe en una página A4.
- **Recepción, tras registrar el ingreso ya firmado:** bloque «Resguardo de entrada» con **Imprimir**, **Descargar PDF** y **Enviar por correo**. El correo se rellena con el del cliente y lleva el PDF adjunto. Si el envío falla, el bloque sigue en pantalla con el error.
- **Orden › Entrega › «Antes de entregar»:** las mismas tres opciones. El botón «Resguardo de depósito» de la barra imprime este documento.
- **Técnico:**
  - Acciones `resguardo_pdf` (GET) y `resguardo_enviar` (POST), declaradas para `gt_recepcion` y `gtot_orden`.
  - El PDF se genera con `\App\Pdf\PdfRenderer` del core. Si no está disponible, se abre el documento para «Guardar como PDF».
  - El correo usa `smtp_mailer_send` con `attachments`. El envío queda en el historial de la orden.
- Guía de Recepción actualizada. El JS de impresión de la orden lleva guarda con versión.

## 1.8.0 · Arreglo: no se podía firmar en pantalla - 2026-10-04

Sin cambio de versión.

- **Causa:** la librería del recuadro de firma (`signature_pad`) llega por `<script src>`. Al entrar en la pantalla navegando por el CRM (htmx, sin recargar), el script que activa el recuadro se ejecutaba antes de que la librería hubiera cargado, veía que no estaba y no lo activaba: el recuadro no recogía nada. Con carga completa (F5) sí funcionaba.
- **Arreglo:** cada recuadro espera a que la librería esté disponible (hasta 15 s) antes de activarse, con una marca para no activarlo dos veces.
- **Dónde:** firma del cliente y firma del taller en Recepción, firmas del Cierre de la orden y firmas de la cesión del coche de sustitución (`gtsus_js` v2).
- **Comprobado en Chromium:** simulando un trazo con el ratón en los dos casos, carga completa y la inserción que hace el CRM.

## 1.8.0 · Recepción: fotos encima de «Avería y conformidad» - 2026-10-04

Sin cambio de versión.

- **Recepción:** «Fotos del vehículo» pasa a ser un bloque propio, justo después del checklist de entrada y encima de «Avería y conformidad». Antes estaba en dos columnas junto a la firma. La firma del cliente ocupa ahora todo el ancho.
- Las fotos funcionan igual: «Hacer foto», «Elegir fotos», miniaturas, «Quitar» y envío con el formulario. La numeración de pasos de la validación no cambia.
- Guía de Recepción actualizada: las fotos se explican en el paso del checklist.

## 1.8.0 · Firma en papel en la recepción - 2026-10-03

Sin cambio de versión.

- **Recepción:** casilla «El cliente firma en papel», para cuando no hay tableta ni pad de firma. Con ella marcada, ya no se exige la firma en pantalla.
- **Al registrar el ingreso:** se indican los pasos (imprimir el resguardo → firma con bolígrafo → foto) y hay un formulario para subir la foto del papel firmado. Se guarda en Archivos de la orden › «Resguardo firmado» (área nueva `resguardo`).
- **Orden:** aviso «Firma en papel pendiente de adjuntar», con subida directa, en Resumen y en «Antes de entregar», hasta que se adjunta la foto.
- **Si el cliente firma en pantalla,** no queda nada pendiente aunque se marcara la casilla.
- **Técnico:**
  - Columna `mod_gt_work_orders.firma_papel`, creada sola por `gtcie_ensure_schema`.
  - El resguardo impreso lleva el hueco «Firma, DNI y fecha».
  - Actualizado el paso de la firma en la guía de Recepción.

## 1.8.0 · Guía de cada sección y fotos desde la galería - 2026-10-03

Sin cambio de versión.

### Guía de esta sección
- **Botón «Guía de esta sección»** en todas las pantallas del taller, como la guía de Configuración del CRM. Hace un recorrido paso a paso: oscurece la pantalla, resalta cada bloque y explica qué hace, con «Anterior / Siguiente», ✕ y teclas Esc y flechas.
- **Cobertura:** unas 45 guías de 5 a 12 pasos.
  - Panel, Lista de espera (lista, ficha, ajustes), Recepción, Órdenes activas, Agenda, Historial y Analítica.
  - Flujo operativo y sus ajustes, Config Taller y la ficha de la orden, con una guía por pestaña (7).
  - Vehículos (lista, ficha, formulario, trabajos habituales), Sustitución coche (3) y Facturación (2).
  - Piezas y almacén (12 pantallas), App móvil y Etiqueta QR.
- **Técnico:**
  - Motor en `lib/guia.php`: colores del tema, textos como texto plano, guarda con versión y clics delegados.
  - Pasos en `guia/entrada.php`, `guia/orden.php`, `guia/vehiculos.php`, `guia/piezas.php` y `guia/movil.php`.
  - Las zonas que se resaltan llevan el atributo `data-guia`.
- **Mantenimiento:** al tocar un botón o una sección, actualizar sus pasos en `guia/`.

### Fotos
- **Recepción · «Elegir fotos»** fallaba con fotos de la galería sin extensión o sin tipo (Android / Google Photos): se rechazaban con «no es una imagen». Ahora:
  - Se aceptan y el servidor comprueba el contenido real.
  - Las HEIC y las que no son JPEG se convierten a JPEG en el móvil si el navegador sabe leerlas.
  - Si no hay vista previa posible, se ve «Foto lista» en vez de una imagen rota.
- **Lista de espera · adjuntos:**
  - Las fotos se ven en miniatura (clic para verlas en grande).
  - Al elegir el archivo sale una vista previa antes de subirlo.
  - La subida decide el formato por el contenido real cuando el nombre no trae extensión (y acepta HEIF).

## 1.8.0 · Recepción: aviso de coincidencias en el centro - 2026-10-03

Sin cambio de versión.

- **Recepción:** cuando los datos coinciden con un cliente o un vehículo ya registrados, sale una ventana en el centro de la pantalla. Se queda abierta hasta que se pulsa ✕ o «Entendido»; no se cierra sola ni al pulsar fuera. Antes era el aviso pequeño de abajo a la derecha.
  - **Al abrir la recepción desde la lista de espera:** si la persona ya es cliente del CRM (mismo DNI, teléfono o email) o si el vehículo está a nombre de otro.
  - **Mientras se escribe:** si la matrícula o el bastidor ya están registrados en el taller (vehículo y cliente).
  - **Tras «Registrar ingreso»:** si se reutilizó un cliente o un vehículo existente. `save_order` devuelve `coincidencias`.
- Parcial `views/partials/gt_aviso_coincidencia.php`. La guía de Recepción tiene un paso que lo explica.

## 1.8.0 · Ficha de la orden reorganizada - 2026-10-03

Sin cambio de versión. Propuestas 1, 3, 4, 5, 6 y 7 de la revisión del flujo. La 2 (quitar «Órdenes activas» del menú) queda pendiente de decisión del usuario.

- **7 pestañas en el orden del trabajo**, en lugar de 14:
  - Resumen (cabecera, solicitud)
  - Diagnosis
  - Presupuesto (mano de obra, presupuesto, autorización)
  - Trabajo (tareas, piezas)
  - Control final
  - Entrega (cobro, cierre)
  - Historial (historial, comunicaciones, archivos)

  Las 14 de antes siguen como secciones: un enlace antiguo (`tab=autorizacion`, `tab=materiales`…) abre la pestaña que la contiene y baja hasta esa sección. `gtot_tabs()` lleva `secciones`; `gtot_tab_de_seccion()` hace la traducción.
- **Un solo vocabulario: la fase del flujo.**
  - Activos, Panel, Agenda, Facturación, Vehículos y la cabecera de la orden muestran la fase. En Activos y el Panel se filtra por fase.
  - `?status=` antiguo se convierte a su fase. El estado del taller queda como dato interno.
  - Helpers `gtpi_*` en `lib/panel_indicadores.php`.
  - El seguimiento público del cliente no cambia.
- **Un solo estado por pieza:**
  - Se usa el de aprovisionamiento: En stock · Pendiente de pedir · Pedida · Recibida · Montada · No se usa. Es el mismo en la orden, Pedidos de piezas, Compras y la app.
  - El estado de material se deduce de él (`estado_pieza` en `material_guardar`) y respeta las reglas de Compras.
- **Archivos:** Documentos y Medios juntos en un bloque «Archivos de la orden», con «Añadir desde Medios». El botón de la barra pasa a «Archivos (N)».
- **Historial único:**
  - Una sola cronología filtrable (Todo · Fases y pausas · Notas y cliente · Trabajo).
  - Resumen por persona.
  - Campo «Añadir nota», solo para el taller o también visible al cliente. Acción `ot_nota_guardar`.
  - Ya no se repiten los cambios de fase que el flujo copiaba en la línea de tiempo antigua.
- **Permisos:** las acciones de piezas, mano de obra, diagnosis y 3D desde la ficha piden `gtot_orden.editar` / `gtot_orden.ver`. Las acciones aceptan también el permiso antiguo `gt_orden.*` para la vista heredada. Revisar la matriz de los grupos no administradores.

## 1.8.0 · Revisión del flujo completo (lista de espera → app móvil) - 2026-10-03

Sin cambio de versión. Revisión botón por botón en 5 zonas y arreglo de lo roto y lo confuso. Las reorganizaciones grandes quedan propuestas, no aplicadas.

### Lista de espera y recepción
- **Estados del flujo:** «En recepción» y «En taller» ya no se eligen a mano. Una entrada en recepción o en el taller no se puede eliminar (antes el ingreso fallaba con un error confuso).
- **Datos que pasan a la recepción:** notas y responsable precargados. Se ven la cita, el plazo, el presupuesto estimado y los adjuntos. Los adjuntos pasan a Documentos de la orden.
- **Al registrar el ingreso:** «Imprimir resguardo» y «Nueva recepción». El formulario vacío ya no se queda debajo.
- **Ficha de la entrada:** «Ver orden OT-…» (antes el código de seguimiento) y «Ver vehículo».
- El plazo sugerido de Ajustes ya rellena el alta.
- «Eliminar» explica la diferencia con «Descartar».
- Los botones de salida de la recepción actualizan la URL.

### Orden de trabajo, cierre y flujo
- **Factura:** un único sitio. En Cierre es de solo lectura, con enlace a Facturación; antes se podía escribir en los dos sitios y acababan distintos.
- **«Guardar y entregar»:** un solo botón que guarda firmas y datos y entrega. Antes «Cerrar y pasar a Entregado» perdía las firmas.
- La fecha de entrega y «Entregado a» se rellenan solas.
- Avisos de cobro pendiente y de coche de sustitución sin devolver.
- La próxima revisión y las recomendaciones del cierre pasan a la ficha del vehículo, sin duplicarse.
- **Cabecera:** notas internas de la recepción visibles y editables. Botones «Cliente» y «App móvil».
- **Nombres:** el documento se llama siempre «Resguardo de depósito». El nº OT-… sale también en WhatsApp, el correo y Medios.
- «Configurar fases» solo se muestra a quien tiene permiso. La etiqueta QR tiene en cuenta su permiso.
- **Flujo:** quitado el aviso falso sobre la app. El tablero no deja volver atrás sin motivo ni entregar arrastrando.
- **Historial:** nº de orden y columna Factura; se puede buscar por nº de orden o de factura.
- No se elimina una orden con factura o cobros.
- La URL se actualiza en Panel, Agenda y Órdenes activas.

### Piezas y compras
- «Crear pedido de compra» ya no vuelve a pedir piezas ya pedidas y crea un **borrador** en Compras, en lugar de un pedido enviado.
- **Borrar una pieza que está en un pedido:** si el pedido es borrador, se quita la línea; si está enviado, se bloquea con explicación.
- **Seguimiento manual:** con pedido de compra, el estado lo lleva Compras. Se aplica igual en «Pedidos de piezas», en editar pieza y en la app nativa.
- El código PROV sale enlazado en Pedidos de piezas, en el historial de pedidos y en Materiales de la orden.
- **Enlaces y nombres:**
  - Los enlaces a la orden abren la pestaña Materiales.
  - «Gestionar proveedores» lleva a Compras › Proveedores.
  - Nombres unificados («Pedidos de piezas») y estados en español.
- La barra de pestañas está en todas las pantallas de compras.
- **KPI y filtros:** «Recibidos este mes» filtra por el mes. Arreglado el filtro por proveedor, que salía vacío en SQLite.

### App móvil
- **App nativa:** comprueba los permisos por función y pasa por las mismas reglas de fases que la web.
- **Entrega:** la app no entrega (se hace en la ficha › Cierre). Cada bloqueo dice dónde se resuelve, por ejemplo la autorización.
- **Fase sugerida:** salta «Pendiente». «Tomar la orden» abre Tiempo.
- **Sin precio:** el campo de precio no aparece en la app.
- **Secciones:** se abre la de la fase; Cliente, Actividad y Etiqueta van al final.
- **Tareas y control:** cada tarea tiene «Empezar». «Mal» en el control final pide nota.
- **Fotos:** se guardan en el apartado de la fase.

## 1.8.0 · Marcar coches de sustitución - 2026-10-03

Sin cambio de versión.

- **Vehículo › editar:** la casilla «Es coche de sustitución del taller» pasa a «Identificación», arriba. Antes estaba escondida en «Otros datos», que sale plegado.
- **Ficha del vehículo:** el bloque «Coche de sustitución» se muestra siempre, con «Usar como coche de sustitución» o «Dejar de usarlo como coche de sustitución». Acción `veh_sustitucion`. El cambio queda en el historial del vehículo.
- **Sustitución coche:**
  - Selector «Añadir un coche de sustitución» con los vehículos ya dados de alta, y enlace para dar de alta uno nuevo.
  - «Quitar» en los coches libres. Acción `sus_flota`, permiso nuevo `gtsus_lista.editar`.
- No se puede quitar un coche que está cedido. Lógica en `gtsus_marcar_flota()`.

## 1.8.0 · «Necesita coche de sustitución» - 2026-09-30

Sin cambio de versión.

- **Lista de espera:** casilla «Necesita coche de sustitución» en el alta y la edición (`gtlev_entradas.necesita_sustitucion`). La ficha la muestra.
- **Recepción:**
  - La misma casilla, que viene marcada si la entrada de la lista de espera lo pedía. Se guarda en `mod_gt_work_orders.necesita_sustitucion`.
  - Al registrar la entrada sale «Dar coche de sustitución», que abre la cesión con la orden y el cliente ya puestos. En ese caso la etiqueta QR no salta sola.
- **Orden › Cabecera:** aviso «el cliente lo necesita y aún no se le ha dado», con el botón para darlo, o qué coche tiene.
- **Vehículos:**
  - En el listado, una insignia: «Necesita coche de sustitución», «Con coche de sustitución», o en los coches del taller «Sustitución · libre / fuera».
  - En la ficha, el bloque «Coche de sustitución», con «Dar coche de sustitución», «Ceder este coche» o «Ver cesión».
- **Técnico:**
  - `gtsus_de_orden()` y `gtsus_de_vehiculos()` en `lib/sustitucion.php`.
  - `gtsus_ficha` acepta `?vehicle_id=`.

## 1.8.0 · Sustitución coche y resguardo de depósito completo - 2026-09-30

Sin cambio de versión.

### Sustitución coche (sección nueva, menú 165)
- **Vistas:**
  - `gtsus_lista`: coches libres y fuera, cesiones con filtro y búsqueda.
  - `gtsus_ficha`: alta y edición, firma del cliente en pantalla, devolución e «Imprimir / PDF».
  - `gtsus_ajustes`: condiciones de serie, firma del taller y firmante.
- **Documento:** cesión numerada `SUST-AAAA-NNNN` con cliente, coche, orden de trabajo opcional, entrega (fecha, hora, km), depósito, neumáticos, daños previos, observaciones, condiciones y firmas. El impreso deja huecos para firmar en papel, para el permiso de conducir y para la devolución.
- **Reglas:**
  - Solo se ofrecen los coches marcados «Vehículo de sustitución (del taller)» en su ficha.
  - Un coche no se cede dos veces a la vez.
  - La devolución no puede ser anterior a la entrega ni tener menos km.
  - Los km pasan al historial del coche.
- **Técnico:** `lib/sustitucion.php` (`gtsus_*`), acciones `sus_*`, tablas `mod_gt_sust_cesiones` y `mod_gt_sust_ajustes` (bloque `gtsus` en los instaladores; se crean solas).
- **Permisos:** `gtsus_lista.ver|eliminar`, `gtsus_ficha.ver|editar` y `gtsus_ajustes.ver|gestionar`. Hay que darlos a los grupos no administradores.

### Resguardo de depósito (Recepción)
- Campos nuevos:
  - «Tiempo previsto (h)».
  - Autorizaciones SÍ/NO, que empiezan en NO: trabajos y desmontaje; defectos ocultos hasta un %; conducción fuera del taller; piezas usadas o reacondicionadas (con detalle).
  - Firma del taller, opcional.
- **Impreso:**
  - Aviso «ES IMPRESCINDIBLE PRESENTAR ESTE RESGUARDO PARA LA RETIRADA DEL VEHÍCULO».
  - Atendido por y tiempo previsto.
  - Tabla de autorizaciones.
  - Firma del taller, o hueco para firmar en papel.
- **Orden › Cabecera:** muestra las autorizaciones al mecánico.
- **Orden › Cierre:** bloque nuevo «Antes de entregar», con «Ver / imprimir resguardo» y el aviso si hay un coche de sustitución de la orden sin devolver.
- **Técnico:** columnas nuevas en `mod_gt_work_orders` mediante `gtcie_ensure_schema`.

## 1.8.0 · ficha del vehículo: campos que faltaban - 2026-09-30

Sin cambio de versión. Los campos y secciones que ya había siguen igual y en el mismo orden.

- **Datos generales:** Municipio, SERMI (Tipo, Versión, Variante), Equipo auxiliar, En venta, Ubicación y Vendido (casillas nuevas con el control `bool`).
- **Motor y fluidos:** Nº de motor. **Ruedas y mantenimiento:** Marca de neumáticos.
- **Secciones nuevas:**
  - «Próximas revisiones por fecha»: aceite, filtros, correa, líquido de frenos, A/A, tacógrafo, T.T.E.E., gas y refrigerante. ITV, mantenimiento y seguro ya tenían su campo.
  - «Próximas revisiones por km»: último cambio (fecha y km) y próximo (km) de mantenimiento, aceite, neumáticos, discos, líquido de frenos, filtros, correa, pastillas y A/A. Se reutilizan «Próximo mantenimiento (km)» y «Distribución cambiada a los (km)».
  - «Carrocería»: carrocero y nº de fabricación.
  - «Otros datos»: ref. pintura, filtros (aceite, aire, polen, combustible), radio, llave, inmovilizador y vehículo de sustitución.
- Revisiones y carrocería se ocultan en los vehículos sin motor (bicis), como Motor.
- **Base de datos:** 55 columnas nuevas en `mod_gt_veh_ficha`, en los instaladores. En instalaciones existentes, `gtv_ensure_columnas_ficha()` las añade solas al abrir la sección, sin pulsar Actualizar.

## 1.8.0 · fotos en la recepción de la app nativa - 2026-09-30

Sin cambio de versión.

- **App nativa del core (`staff_mobile`):**
  - `create_reception` acepta fotos del vehículo, como la recepción web: multipart (`recepcion_fotos[]` o `photos[]`) o JSON `photos` (base64, data URI u objetos `{name, data}`).
  - Hasta 12 fotos. Se validan todas antes de crear la orden: si una no vale, no se registra nada. Se guardan en Documentos de la orden. La respuesta trae `photos_saved`.
  - Operación nueva `reception_photos` (POST, `gt_recepcion.crear`) para añadir fotos a una orden ya creada, que no esté entregada.
  - Capacidad `reception_photos` en el manifest.
  - El botón de cámara de la pantalla `workshop_v1` lo tiene que pintar la app del core; el módulo ya recibe y guarda las fotos.
- `lib/recepcion_fotos.php`: `gt_recepcion_fotos_app()` y `gt_recepcion_fotos_limpiar()`. La validación admite temporales creados por el servidor (marca `servidor`).

## 1.8.0 · correcciones - 2026-09-29

Informe de pruebas de la demo (incidencias 3-20) y fotos en Recepción. Sin cambio de versión.

### Nuevo
- **Menú:** Panel Taller arriba del todo (order 90) y App móvil justo encima de Config Taller (230). Nueva entrada única **«Piezas y almacén»** (`gtpa_piezas`, permiso `gtpa_piezas.ver`) que agrupa Catálogo de piezas, Almacén, Compras y Pedidos de piezas: las cuatro salen del menú (`menu:false`, `parent_view: gtpa_piezas`) y llevan pestañas comunes (`views/partials/gtpa_section_nav.php`). El CRM no agrupa entradas de módulos externos; por eso el grupo es una vista propia.
- **Fotos del vehículo en Recepción:** «Hacer foto» (cámara) y «Elegir fotos» (varias), miniaturas con «Quitar», hasta 12. Las grandes se reducen en el navegador. Se validan por tipo real y se guardan con `gtot_subir_fichero` en `mod_gt_ot_documentos` (área general, `lib/recepcion_fotos.php`). Se ven en Documentos de la orden (ahora con miniaturas) y en la app.

### Retirado
- **Sección «Permisos del taller» (`gt_permisos`)**, a petición del usuario: los permisos se gestionan en la matriz del propio CRM. Fuera del menú y del manifest la vista, la acción `perm_guardar` y sus ficheros. Las capacidades finas (`gt_orden.*`, `gtot_orden.validar`, `gtm_movil.*`) siguen declaradas y se asignan en esa matriz; `lib/permisos.php` y el ajuste `restricciones` quedan como estaban.

### Cambiado
- **Lista de espera → Taller (segunda vuelta, según la especificación del usuario):**
  - **La lista solo guarda la persona y el vehículo; no crea clientes.** «Convertir a cliente» (antes «Pasar a cliente», mismo id `gtlev-accion-pasar-cliente`) está disponible siempre, sin contraseña de portal, y no envía a taller ni saca la entrada de la lista (conserva estado y vehículo). Sin duplicados (`gtlev_asegurar_cliente`): DNI/NIF normalizado > teléfono (9 últimos dígitos) > email, ignorando borrados; si existe, enlaza la entrada con ese cliente. Después, el hueco muestra **«Ver cliente en el CRM»** (`gtlev-accion-ver-cliente`), que abre su ficha (`hx-get` a `router.php`, URL `admin.php?view=clientes&modo=detalle&id=…`).
  - **«Enviar a Taller»** ya no crea cliente ni vehículo ni bloquea por datos incompletos: la entrada pasa a **«En recepción»** (`en_recepcion`, guarda `estado_previo`), deja de salir en el listado (sin borrar nada; se ve con el filtro «En recepción») y se abre la Recepción con **`HX-Redirect: admin.php?view=gt_recepcion&lev_id=ID`**: la barra muestra la dirección normal y **F5 recarga la misma recepción** (antes `router.php?…` y F5 llevaba al Dashboard). Mientras está en recepción, el hueco ofrece «Continuar en Recepción» (misma URL) y no se puede descartar.
  - **Retirado «Abrir Recepción del Taller»** (`gtlev-accion-recepcion`) de la ficha: hacía lo mismo que «Enviar a Taller».
  - **Recepción con todo cargado:** persona (nombre, apellidos, teléfono, email, DNI, dirección) en un bloque «Cliente nuevo» (opción `nuevo` del desplegable) o, si la entrada ya está convertida o el contacto ya existe (DNI > teléfono > email), ese cliente preseleccionado; vehículo (tipo, matrícula, marca, modelo, año, km, bastidor y color, que se traduce del texto a color) y, si ya existe con esa matrícula/bastidor, preseleccionado; motivo, prioridad y apellido de seguridad.
  - **Al guardar la orden (`save_order` con `lev_id`):** primero todas las comprobaciones (firma, fotos, matrícula/bastidor, responsable) y solo después las altas: cliente sin duplicar y sin contraseña (`gtlev_asegurar_cliente`), vehículo sin duplicar (matrícula normalizada o, sin ella, bastidor) y, si es nuevo, con su ficha en Vehículos (`gtlev_asegurar_vehiculo` → `gtv_guardar()` sin redirección); la orden queda enlazada a ambos y la entrada pasa a «En taller» con su `cliente_id` y su `orden_id`. Un reintento tras un fallo no duplica gracias a la deduplicación.
  - **Salir de la recepción sin guardar devuelve la entrada a la lista** con su estado anterior: botón «Cancelar recepción» (acción `lev_devolver`); navegar a otra vista del CRM (se devuelve antes de pedir la vista, `htmx:confirm`); «Atrás» del historial htmx; salir de la página o cerrar la pestaña (`sendBeacon` al ocultarse, y la lista/ficha de esa pestaña se refrescan); y, si ni eso llega, latido cada minuto (`lev_latido`, `recepcion_ping_at`) que caduca a los 5 min. F5 no la pierde: la recarga la vuelve a marcar al pintarse.
  - Columnas nuevas en `gtlev_entradas` (instaladores y en caliente): `estado_previo`, `recepcion_ping_at`, `orden_id`. El vínculo deducido con órdenes ya no reutiliza una orden que pertenece a otra entrada (el mismo coche puede volver el mismo día). El widget del Dashboard no cuenta «En recepción» como en espera.

- **Permisos propios del taller** (`gt_orden.ver_todas`, `ver_costes`, `cambiar_precios`, `eliminar`, `reabrir` y `gtot_orden.validar`), a petición del usuario: fuera del manifest y sin efecto (`gt_perm_tiene` los da por concedidos). Quedan los permisos de cada sección (ver/editar) que da el CRM en Configuración › Módulos. «Reabrir» pasa a exigir el permiso de edición de la orden.

### Corregido
- **App móvil · lector QR (a petición del usuario, tomando de referencia el escáner de Inventario y los de Grupo Huerta):** el toque en «Escanear» abre al instante la cámara trasera a pantalla completa (el lector sale a `<body>` para que ningún contenedor del CRM lo recorte; `getUserMedia` es lo primero que se llama, así el toque vale como gesto en iOS) y, al leer, navega sola a la orden y apaga la cámara. Motores: BarcodeDetector nativo si reconoce `qr_code` → jsQR del módulo (el que ya leía en iPhone) → ZXing (vendor del core `assets/vendor/zxing`, con respaldo en jsdelivr/unpkg); el motor se precarga al pintar la vista y, si BarcodeDetector falla en marcha, pasa al siguiente. Fotograma completo alternado con recorte central ampliado (lee QR pequeños o lejanos, antes no), enfoque continuo, linterna y cambio de cámara si el móvil los tiene (la elegida se recuerda), bucle con pausa adaptativa, antirrebote, pitido y vibración, aviso si el QR no es de una etiqueta. La cámara se libera al leer, al cerrar (botón o Escape), al navegar por htmx o «Atrás» y al bloquear la pantalla (se retoma al volver). Sin `alert()`: mensajes en el propio lector (sin https, permiso denegado con los pasos para iPhone/Android y «Reintentar», sin cámara, cámara ocupada) y casilla para teclear el código. `&escanear=1` abre el escáner al entrar en la app. El enlace del QR es siempre absoluto aunque en Config Taller se escriba la dirección sin `https://` o con `admin.php`.
- **Lista de espera · «En taller» al guardar la orden:** comprobado de extremo a extremo en Chromium (htmx multipart real): `lev_id` (fuera del formulario, con `form="gt-reception-form"`, y también en la URL del POST) y las fotos viajan en el POST, la entrada queda `en_taller` y la ficha muestra «Ver orden …». «Ver orden …», «Ver cliente en el CRM» y «Continuar en Recepción» truncan el texto para no mover la barra; «Descartar» se deshabilita con orden, en «En taller» o en «En recepción».
- **Lista de espera:** «Guardando…» inmediato y sin doble envío; la entrada pasa a «En taller» al existir su orden (`gtlev_vincular_orden`, también desde `save_order` con `lev_id`); barra de acciones de la ficha con posiciones fijas e ids estables.
- **Recepción:** validación por paso igual que el servidor (nº de cuadro sin matrícula); firma del cliente obligatoria; año y demás datos al elegir vehículo; prioridad heredada de la lista de espera; vehículos solo del cliente elegido.
- **Orden de trabajo:** sin `<title>` en el HTML (htmx lo ponía en la pestaña; también en ficha de vehículo y pedido de compra); estado del taller al día sin recargar; tiempo real de tareas (`iniciada_at`, «—» sin datos); barra de acciones estable con `data-testid`.
- **Compras/Almacén/Catálogo:** selector de pieza duplicado al restaurar el historial; servicios (MO-…) fuera de «sin stock», columna `servicio` en la importación y reparación única de datos; títulos «Compras del taller» / «Proveedores del taller» (miga «Gtcmp Pedidos», sin confirmar en el core); valoración del almacén válida con `ONLY_FULL_GROUP_BY`.
- **Tablas de Órdenes activas y Pedidos (20, segunda vuelta):** la caja de la lista usa `contain: inline-size` (mide lo que le da el CRM aunque un contenedor del core sea flex sin `min-width:0`) y la columna Acciones queda fija a la derecha; comprobado a 1366 y 1024 px con el contenedor más desfavorable.
- **Flujo operativo (21):** al arrastrar, los contadores del resumen y de las columnas cambian al momento y vuelven atrás si el servidor rechaza el cambio; la recarga pide la URL del tablero con sus filtros (antes, la de la barra del navegador) y el tablero no se guarda en el historial de htmx (`hx-history="false"`), así que al volver atrás desde una orden los números salen del servidor.
- **Panel/Agenda/listas:** gráficas con el marcado declarativo del core (el tipo `area` no existe en ECharts 6); «Esperando piezas» cuenta piezas pedidas o por pedir; fechas tolerantes; agenda Semana/Mes con altura fija y `updateSize`; tablas de Órdenes activas y Pedidos sin ancho mínimo fijo; agrupación por proveedor válida en MySQL; widget semanal sin SQL solo-SQLite.

## 1.8.0 - 2026-09-29

App móvil del taller con etiqueta QR del vehículo.

### Etiqueta QR
- **Código por orden:** al registrar la entrada, cada orden recibe un código de etiqueta corto (`GT-K7M4QX`, sin caracteres que se confundan).
  - Se ofrece imprimir la etiqueta al momento, con impresión automática configurable.
  - También se imprime desde la ficha de la orden («Etiqueta QR») o desde la app.
- **Generador propio:** QR sin dependencias (`lib/qr.php`, ISO 18004, nivel M, SVG nítido a cualquier tamaño).
- **Qué abre el QR:** un enlace a la app, que se lee con la cámara normal del móvil o con el escáner de la propia app. Pide usuario, así que fuera del taller no da acceso.
- **Formatos de impresión:**
  - Impresoras de etiquetas: Brother QL 62 mm y 29×90, Dymo 57×32, 50×30, 100×50 y 100×150.
  - Tickets de 58 y 80 mm.
  - Hojas A4 de 24, 14 y 8 etiquetas, empezando en la posición que se elija para aprovechar hojas empezadas.
  - A4 completa y medida personalizada.
- **Datos de la etiqueta:** configurables. El nombre del cliente va desactivado de serie (RGPD: la etiqueta queda a la vista).
- **Registro:** cada impresión queda registrada, con quién y cuántas copias.

### App móvil (`gtm_movil`, en el menú)
- **Inicio:**
  - Escanear, con BarcodeDetector o jsQR incluido para iPhone.
  - Buscar por código, nº de orden, matrícula o bastidor.
  - Trabajo en marcha y «Mis órdenes».
- **Orden, todo el flujo desde el móvil y con las MISMAS reglas que el escritorio:**
  - Pasar de fase y volver atrás con motivo; pausar y reanudar; tomar la orden.
  - Fichar tiempo de trabajo: empezar y terminar, con cronómetro. Pasa a mano de obra con la tarifa del taller y el mecánico, y suma minutos a la tarea. Empezar en otra orden cierra el trabajo anterior.
  - Tareas: crear y marcar en curso, hecha o pendiente.
  - Lo que dice el cliente (comunicación entrante, con marca de acuerdo).
  - Diagnosis: códigos, pruebas, mediciones, hipótesis y causa. Solo cambia lo enviado.
  - Fotos y vídeos con la cámara.
  - Piezas:
    - Añadir del almacén (ya montada descuenta stock).
    - Pedir una pieza que no hay (queda pendiente en Pedidos, sin precio para que la valore administración).
    - Marcar montada o devuelta.
  - Notas internas o visibles para el cliente; control final punto a punto.
- **Quién ha hecho qué:** línea de tiempo de la orden (escritorio, app, portal) más escaneos, tiempos, tareas, fotos, diagnosis y control. Incluye un resumen por persona con sus acciones y tiempo trabajado. También aparece en la ficha de la orden › Historial.
- **Permisos:** uno por función (`gtm_movil.<función>`: escanear, avance, fase, pausar, asignarse, tiempo, tareas, notas, cliente, diagnosis, fotos, piezas_anadir, piezas_pedir, piezas_montar, checklist, etiqueta).
  - Aparecen en la matriz del core y en Permisos del taller.
  - Se aplican con «Aplicar restricciones por rol»: la app oculta lo que el grupo no puede hacer y la acción lo rechaza.
  - Se respeta «solo mis órdenes».
- **App nativa del core:** operación `scan` y, en la orden, `label_code` y `mobile_url`.
- **Config Taller › Etiquetas y app móvil:**
  - Formato, copias, datos de la etiqueta e impresión automática en recepción.
  - Pasar el tiempo a mano de obra.
  - Dirección del CRM para el QR.

### Normativa (RD 1457/1986 de talleres, consumidores y RGPD)
- **Presupuesto:**
  - Validez mínima de 12 días HÁBILES, que se aplica siempre (configuración y envío).
  - Muestra la fecha prevista de entrega, el precio de la hora de mano de obra y el domicilio del cliente si el CRM lo guarda.
  - Lleva firma del taller además de la del cliente, garantía, aviso de hojas de reclamaciones e información de protección de datos.
- **Recepción:**
  - Presupuesto previo: el cliente lo solicita, autoriza reparar hasta un importe o renuncia por escrito.
  - Piezas sustituidas: se le entregan o renuncia a ellas.
  - Lo recoge la firma de recepción, queda en la línea de tiempo y se ve en la ficha y en la app, donde avisa al mecánico de guardar las piezas.
- **Reglas del flujo:**
  - La renuncia escrita preautoriza los trabajos.
  - El importe autorizado vale mientras el presupuesto no lo supere; si lo supera, hace falta la aceptación del cliente.
- **La hoja de la orden es el resguardo de depósito:** taller con nº de registro industrial, cliente, vehículo, km, entrada, entrega prevista, elección sobre presupuesto y piezas, garantía, reclamaciones y RGPD.
- **Config Taller › Documentos:**
  - Nº de registro industrial y garantía (3 meses o 2.000 km de serie, propuesta en el cierre).
  - Aviso de reclamaciones y texto de protección de datos.
- **Seguimiento público:** el estado y el presupuesto se muestran con su nombre, no con el código interno, y las fechas en formato legible.

### Tablas nuevas (bloque `gtm` de los instaladores)
`mod_gt_etiquetas`, `mod_gt_movimientos` y `mod_gt_tiempos`, más estas columnas:
- `user_id` en `mod_gt_labor_entries`;
- `presupuesto_opcion`, `presupuesto_limite` y `piezas_sustituidas` en `mod_gt_work_orders`.

## 1.7.0 - 2026-09-29

Evolución por fases del análisis funcional (fases 0-4). Sin reescribir el módulo: se conservan las acciones, las tablas y los permisos existentes.

### Fase 0 · Menú por flujo de trabajo
- `order` de 10 en 10 siguiendo el recorrido del vehículo:
  - operativa (lista de espera → recepción → panel → flujo → activas → agenda);
  - vehículos;
  - almacén y compras;
  - cierre y administración.
- Iconos en todas las entradas de menú. Config Taller entra en el menú.
- `parent_view` en todas las vistas de detalle.

### Fase 1 · Diagnóstico multivehículo
- `gt_vehicle_component_catalog($tipo)`: zonas propias por familia (coche, moto, bici, bici eléctrica, patinete, tractor, remolque y otro). Sin tipo devuelve el juego histórico del turismo.
- Plano 2D con silueta por familia (`vehicle_3d.js` y su bundle).
- La incidencia se valida contra las zonas del tipo del vehículo. Las zonas guardadas que no existen para ese tipo se muestran como «zona heredada».

### Fase 2 · Una sola ficha y un solo tablero
- **Ficha única `gtot_orden`:** incrusta los paneles de la ficha clásica.
  - Diagnosis: plano e incidencias.
  - Materiales: alta y edición de piezas.
  - Pestaña nueva «Mano de obra».
  - Solicitud: ficha de entrada completa.
  - Historial: timeline.
  - Cabecera: medios, pedidos, facturar, eliminar y reabrir.
- `gt_orden` redirige a la pestaña equivalente; los enlaces antiguos siguen funcionando.
- **Tablero único `gtot_flujo`:**
  - Filtros por responsable y prioridad, más los accesos del panel (sin avance, entrega hoy, sin responsable, prioridad alta).
  - Marca las órdenes estancadas.
  - Se arrastra entre fases con las mismas reglas que «Cambiar fase».
  - `gt_kanban` redirige aquí y sale del menú.
- Todas las pantallas enlazan a la ficha única.

### Fase 3 · Cierre económico y documental
- **Cobros (pestaña Cobro, `mod_gt_cobros`):**
  - Anticipos, pagos parciales, devoluciones y «sin cobro» con motivo.
  - `payment_*` de la orden pasa a ser un resumen calculado; los cobros anteriores se migran solos.
  - `save_payment` se conserva: registra la diferencia como cobro.
- **Descuento por línea** en piezas y mano de obra, aplicado en el presupuesto, en el CRM, en el portal y en la factura.
- **Presupuesto del cliente:**
  - Enviar con validez, condiciones y aviso por correo.
  - Estados visto, aclaración, aprobado en parte y caducado.
  - Portal con desglose, firma, «aprobar en parte» y «tengo una duda».
  - Si el CRM no puede crear su presupuesto, se crea una copia local.
- **Hojas imprimibles / PDF** del presupuesto y de la orden, con los datos de empresa del CRM. Config › Documentos.
- **Analítica del taller** (`gt_analitica`):
  - Facturación, ticket medio y margen real.
  - Aprobación de presupuestos y entrega en plazo.
  - Ranking de averías y desgloses por tipo de vehículo y por marca/modelo.
  - Exportación CSV.
- **Widget de cobros:** lo cobrado este mes y lo pendiente de cobro.

### Fase 4 · Pulido multivehículo
- **Recepción según el tipo de vehículo:**
  - Selector de tipo y opción «sin matrícula» (se identifica por bastidor / cuadro / serie, único).
  - Combustible o carga de batería, y llaves solo cuando aplican.
  - Nº de serie de la batería y precinto.
  - Checklist por familia, editable en Config Taller.
  - Crea la ficha técnica con el tipo.
- **Lista de espera:** «Enviar a Taller» abre la recepción ya rellenada; nuevo «Descartar» con motivo.
- **Mano de obra:**
  - Tarifa por hora general, por tipo de orden y coste por hora (margen real), en Config Taller.
  - El formulario de la orden propone la tarifa y admite descuento.
- **Catálogo:** tipos de vehículo compatibles; el selector de piezas de la orden filtra por el tipo.
- **Avisos** de ITV, seguro y mantenimiento (por fecha o por km) en el panel, con WhatsApp, llamada y nueva recepción. Filtro «Seguro» en Vehículos.
- **Almacén:** exportación CSV de la valoración.

## 1.6.0 - 2026-09-28

### Nuevo · Catálogo de piezas (`gtcat_*`)
- **Ficha de pieza:**
  - Referencia (automática si se deja vacía), nombre, marca, familia, código de barras y referencia del proveedor.
  - Unidad con sus decimales, y servicio o producto con stock.
  - Coste, margen, PVP e IVA (el PVP se calcula desde el margen y al revés).
  - Ubicación, mínimo y máximo, compatibilidad con vehículos y notas.
- **Pestañas:** stock y movimientos, tarifas por proveedor (comparativa con el más barato) y uso en órdenes.
- **Importación desde CSV o Excel:**
  - Separador y codificación detectados; crea las nuevas y actualiza por referencia.
  - Puede guardar las filas como tarifa de un proveedor.
  - Incluye plantilla descargable.
- **En la orden:** el formulario de pieza tiene el selector «Pieza del catálogo», y los trabajos habituales enlazan sus piezas con el catálogo.

### Nuevo · Almacén (`gtalm_*`)
- **Existencias:**
  - Muestra lo apartado en órdenes, lo disponible y lo pendiente de recibir.
  - Coste medio ponderado y valor del almacén.
- **Movimientos:** manuales (entrada, salida o regularización) e historial filtrable, con enlace a la orden, el pedido o el recuento.
- **Descuento automático** al montar una pieza «de almacén» en una orden (ficha, orden de trabajo y app del personal), y devolución al desmontarla o borrarla. Las piezas pedidas para la orden no tocan el stock.
- **Alertas bajo mínimo:** sugieren cuánto reponer y crean el pedido de reposición por proveedor.
- **Recuentos de inventario:** por familia o de todo el almacén; se pueden guardar a medias y se cierran regularizando la diferencia.
- **Valoración por familia.**
- **Ajustes:** descontar al montar y permitir stock negativo.

### Nuevo · Compras (`gtcmp_*`)
- **Ciclo completo del pedido:** borrador, enviado, recibido parcial, recibido y cancelado.
  - Sirve tanto para las piezas de órdenes como para la reposición de almacén.
  - Las líneas se editan en borrador.
- **Envío:** por email al proveedor o como hoja imprimible/PDF.
- **Recepción** total o parcial con albarán:
  - la reposición entra al almacén;
  - la pieza de la orden queda «Recibida» y se avisa al cliente;
  - se actualizan la tarifa del proveedor y el último coste.
- **Factura del proveedor** con la diferencia frente al pedido.
- **Ficha del proveedor:** CIF, dirección, condiciones de pago, plazo de entrega, pedidos y tarifas.
- **Devoluciones y garantías:** garantía, error, sobrante o casco; estados enviada, abonada y rechazada, con el stock gestionado.

### Cambiado
- Quitada la conexión con el stock de `erp_logistica_almacenes` añadida en la misma sesión (ajuste «Almacén del taller» y columnas `erp_stock_*`): el taller lleva su propio almacén.
- Los campos «Producto ERP» y «Proveedor ERP» del formulario de pieza solo aparecen si esos módulos están habilitados en el CRM.

### Corregido
- Los puentes ERP que ya había se activaban solo con que los ficheros de `erp_logistica_*` estuvieran en el servidor, y el taller creaba sus tablas. Ahora exigen que el módulo esté habilitado en el CRM.

## 1.5.1 - 2026-09-28

Revisión completa del módulo: barrido automático de las 84 acciones, 23 vistas (y todas sus pestañas), mounts, páginas públicas y app del personal, en SQLite y MariaDB con prepares nativos. Además, el JavaScript de las 79 páginas generadas se ha ejecutado en Chromium.

### Corregido
- **MySQL (marcadores repetidos, fallaban con prepares nativos):**
  - Lista de espera: «Pasar a cliente» no enlazaba el cliente con la entrada; «Enviar a taller» fallaba; la búsqueda del listado reventaba.
  - Ficha de la orden: la consulta de medios fallaba dentro del bloque que carga la orden.
  - Pedidos de piezas: la búsqueda fallaba.
- **SQLite:** «Generar pedido a proveedor» no encontraba las líneas (`COALESCE(supplier_id, 0) = ?` comparaba el entero con el texto «1»), y el historial del pedido a proveedor tenía el mismo fallo.
- **Orden de trabajo:** el botón «Actualizar presupuesto del cliente» llamaba a `ot_presupuesto_sincronizar`, que no estaba en el manifest; en el CRM no hacía nada.
- **Portal de presupuesto** (`public/estimate.php`): ahora carga `db.php` como el resto de páginas públicas, en vez de depender de que `config.php` cree la conexión.

## 1.5.0 - 2026-09-27

### Nuevo · Permisos por rol (§2)
- **Pantalla «Permisos del taller»** (`gt_permisos`):
  - Guía de cómo crear un grupo por rol en el CRM.
  - Tabla de permisos especiales con su explicación y los roles recomendados.
  - Matriz recomendada por pantalla y rol: gerencia, recepción, jefe de taller, mecánico, almacén y consulta.
  - «Tus permisos ahora» e interruptor **«Aplicar restricciones por rol»** (apagado por defecto: el taller funciona como antes).
  - Grupos con «acceso total» como red de seguridad.
- **Permisos nuevos en la matriz del core:**
  - `gt_orden`: `ver_todas`, `ver_costes`, `cambiar_precios`, `eliminar` y `reabrir`.
  - `gtot_orden`: `validar`.
- **Con las restricciones activas:**
  - Sin «ver órdenes de otros», el usuario solo ve y toca las órdenes asignadas o en las que tiene tareas. Aplica a Órdenes activas, Kanban, Panel, Agenda, Historial, Flujo, las fichas de orden, orden de trabajo y factura, la app del personal y todas las acciones.
  - Sin «ver costes», los costes no se muestran ni viajan en el HTML.
  - Sin «cambiar precios», los precios quedan en solo lectura. Las piezas que añade quedan a 0 para que las valore administración, y al editar se conservan precio y coste. No puede enviar presupuestos ni tocar externos, descuentos, IVA o tarifas de trabajos habituales.
  - Sin «eliminar» no se borran órdenes, hallazgos, comunicaciones, documentos ni vehículos.
  - Las fases que exigen trabajo terminado necesitan «validar» (validación técnica del jefe de taller), también desde Kanban y la app si las reglas globales del flujo están activas. Queda registrada.
- **Reabrir una orden entregada** (acción `reopen_order`, permiso `gt_orden.reabrir`):
  - Motivo obligatorio y estado al que vuelve.
  - Queda en el historial de la orden y del flujo.
  - Si ya había factura, avisa de emitir la rectificativa.

### Corregido
- Búsquedas de Órdenes activas, Historial y la app del personal: el mismo marcador (`:q` / `:query`) se repetía en la consulta y fallaba en MySQL con prepares nativos.

## 1.4.0 - 2026-09-27

### Nuevo
- **Nº de orden correlativo** (`OT-2026-0001`, serie por año):
  - Recepción lo asigna al crear la orden y las órdenes antiguas se numeran solas en orden de entrada.
  - Prefijo y dígitos configurables; el formato nuevo solo afecta a las órdenes que se numeren después.
  - Se ve en la ficha de la orden, el kanban, la orden de trabajo, el tablero del flujo, el historial del vehículo, la facturación y el documento de Finanzas.
- **Facturación del taller** (`gtf_facturacion`, `gtf_orden`):
  - Lista de órdenes terminadas sin facturar (alerta §12.1), enviadas a Finanzas y facturadas.
  - La pantalla «Preparar factura» reúne:
    - datos fiscales del cliente, con aviso si falta el NIF/CIF;
    - las líneas reales: mano de obra con horas, tarifa y técnico; piezas con referencia; servicios externos; descuentos e impuestos;
    - autorización y cobro;
    - trabajos recomendados no ejecutados, fuera de la factura.
  - «Enviar a Finanzas» crea o actualiza el documento del CRM con esas líneas y la descripción facturable, y lo deja aceptado para emitir la factura desde Finanzas (contrato del core: los módulos no emiten facturas).
  - El nº de factura emitida, o el cierre sin factura, se registra aquí y se comparte con la orden de trabajo.
- **Descripción facturable (§7)**: texto separado de las notas técnicas, con borrador generado desde tareas, mano de obra y diagnosis. Guarda quién lo editó y cuándo.
- **Recomendaciones estructuradas** (pestaña de la ficha del vehículo):
  - Cada recomendación lleva urgencia, plazo en fecha o km, aviso de plazo cumplido y estado.
  - «Crear orden» abre Recepción con el vehículo y el motivo cargados y marca la recomendación.
- **Trabajos habituales** (`gtv_trabajos`): plantillas de mano de obra y piezas que se aplican a la orden abierta desde la ficha del vehículo. En el historial, «Repetir en la orden abierta» y «Guardar como trabajo habitual».
- **Búsqueda amplia** en Vehículos: DNI/CIF, nº de orden correlativo, nº de factura, y texto dentro del historial (notas, trabajos, piezas y referencias, códigos de avería, diagnosis, tareas y recomendaciones).

### Cambiado
- El presupuesto CRM usa el nº de orden en el título y la descripción facturable como descripción.

## 1.3.0 - 2026-09-27

### Nuevo · Vehículos: ficha única e historial (sección `gtv_*`)
Referencia de diseño: módulo `flota` (panel con KPIs, búsqueda y vista tabla/tarjetas; formulario por secciones; historial de cambios), adaptado al taller y a cualquier vehículo: turismo, furgoneta, camión, autocaravana, moto, ciclomotor, quad, agrícola, remolque, bicicleta, bici eléctrica, patinete y otros.
- **Panel `gtv_vehiculos`** (menú «Vehículos»):
  - Búsqueda rápida por matrícula (sin importar espacios ni guiones), bastidor o nº de cuadro, marca y modelo, cliente, teléfono, nº de orden y nº de factura. Con una matrícula exacta ofrece abrir la ficha directamente.
  - KPIs que filtran al pulsarlos: en taller, ITV próxima, mantenimiento próximo y sin visitas en 12 meses.
  - Filtro por tipo de vehículo y vista en tabla o en tarjetas.
- **Ficha `gtv_ficha`**, con estas pestañas:
  - Resumen: ficha técnica por secciones, y garantía y recomendaciones pendientes.
  - Historial: una entrada por visita con fecha, km, motivo, diagnosis, trabajos, piezas, importe, cobro, factura, garantía, recomendaciones y quién intervino. Incluye búsqueda de texto.
  - Propietarios y conductores: cambio de propietario conservando el historial; cada orden mantiene su cliente.
  - Documentos: del vehículo, con caducidad, más los archivos de sus órdenes.
  - Kilometraje: lecturas, con aviso de km incoherente.
  - Cambios en la ficha: dato anterior y dato nuevo, usuario y fecha.
  - Además: expediente imprimible o en PDF, y botón «Nueva recepción» con el vehículo ya elegido.
- **Formulario `gtv_form`**: las secciones se adaptan al tipo (una bici no pide ITV ni motor; bicis y patinetes eléctricos piden batería). Los vehículos sin matrícula se identifican por nº de bastidor, cuadro o serie.
- **Datos**: tablas `mod_gt_veh_*` (ficha técnica, propietarios, conductores, documentos, km y cambios). La tabla `mod_gt_vehicles` del taller no cambia.
- **Enlaces opcionales con el resto del taller** (si falta la sección, todo funciona igual):
  - Recepción guarda los km de cada entrada y acepta `?vehicle_id=` para llegar con cliente y vehículo preseleccionados.
  - La ficha de la orden y la orden de trabajo enlazan a la ficha del vehículo.
  - Los km de la cabecera de la orden de trabajo pasan al historial de km.

## 1.2.0 - 2026-09-27

### Nuevo · Orden de trabajo y flujo operativo (sección `gtot_*`)
- **Flujo de órdenes** (`gtot_flujo`): tablero por fase con contadores, búsqueda y filtro de órdenes en pausa. Todas las órdenes del taller entran solas.
- **Orden de trabajo** (`gtot_orden`): barra de fases con requisitos y 12 pestañas (cabecera, solicitud, tareas, diagnosis, presupuesto con versiones, autorización con evidencia, materiales, comunicaciones, control final, cierre con firmas, documentos e historial).
- **Fases configurables por empresa** (`gtot_ajustes`): renombrar, añadir, borrar (moviendo las órdenes a otra fase), reordenar y restablecer. Cada fase se liga a un estado del taller y activa sus reglas (exige autorización / trabajo terminado / factura). Parte de las 8 fases de la especificación.
- **Reglas 6.2 en servidor**: sin autorización no se entra en Reparación (salvo trabajos preautorizados o presupuesto aprobado en el portal). Sin tareas abiertas, piezas pendientes ni checklist incompleto para darla por terminada. Sin factura o motivo no se cierra. Cada cambio guarda fecha, hora y usuario, y las pausas guardan la causa.
- **Integración con el resto del taller** (sin tocar sus ficheros): el estado del kanban, el seguimiento público y los avisos al cliente siguen a la fase, y los cambios hechos desde otras secciones se reflejan en la fase. Además, la sección comparte datos con el resto del taller:
  - Mano de obra, piezas y cobro son los mismos de la ficha de la orden.
  - Al aprobar o rechazar se actualiza el presupuesto del portal.
  - Una tarea hecha puede imputarse a la mano de obra, y el material consumido marca la pieza como montada.
  - Los eventos se ven en el historial de `gt_orden`.
- Tablas nuevas `mod_gt_ot_*` (12), widget de dashboard «Taller · Flujo».

### Integración con el resto del taller (sin romper talleres que no usan el flujo)
- **Opción «Aplicar las reglas del flujo en todo el taller»** (Ajustes del flujo, apagada por defecto). Con ella encendida, Kanban, Órdenes activas y la app del personal aplican las mismas reglas que el flujo; con ella apagada, esas secciones funcionan igual que antes. Los cambios de estado hechos fuera del flujo quedan en su historial a nombre del usuario.
- **Un único presupuesto**: la ficha (`save_estimate`), el presupuesto CRM, el portal del cliente y el flujo usan el mismo cálculo (`lib/presupuesto_comun.php`).
  - Cuenta piezas y mano de obra públicas; las piezas canceladas ya no se cobran.
  - Suma los servicios externos y descuentos del flujo; en el presupuesto CRM el descuento se reparte como % por línea.
  - Usa el mismo impuesto en todas partes.
  - Los cambios del flujo actualizan el presupuesto del cliente salvo si ya está aprobado; en ese caso avisa de que hace falta una nueva autorización.
- **Autorización**: manda la decisión más reciente del cliente, ya sea la registrada en el flujo o la dada en el portal. Un «aprobado» puesto a mano en la ficha sin respuesta del cliente no cuenta.
- **Material**: el estado del flujo y el aprovisionamiento de la pieza se mantienen coherentes en los dos sentidos, así que una pieza recibida deja de bloquear.
- Tareas imputadas cuya línea de mano de obra se borra en la ficha vuelven a poder imputarse.
- Borrar una orden entregada elimina también sus datos y ficheros del flujo.
- Ficha de la orden: botón «Orden de trabajo · fase» y resumen de la diagnosis técnica (solo si el taller usa el flujo). Kanban: la tarjeta muestra la fase del flujo cuando no coincide con la columna o la orden está en pausa.
- Corregido `save_estimate` en MySQL con prepares nativos (preparaba la sintaxis de SQLite antes de elegir driver).
- La vista `gtot_flujo` se llama ahora «Flujo operativo» en el menú.

## 1.1.0 - 2026-09-27

### Nuevo
- Integrada la **Lista de espera de vehículos** (copia de `lista_espera_vehiculos` 1.0.0, sin cambios funcionales) con prefijo propio `gtlev_`: vistas `gtlev_lista`/`gtlev_ficha`/`gtlev_ajustes`, 8 acciones `actions/gtlev_*.php` (guard `_guard_lista_espera.php`), `lib/lista_espera.php`, tablas `gtlev_entradas`/`gtlev_adjuntos`/`gtlev_ajustes`, montajes sidebar/dashboard/ficha de cliente y trinquete `tools/gtlev_render_test.php`. «Enviar a Taller» lleva a `gt_recepcion` de este mismo módulo. Independiente del módulo `lista_espera_vehiculos`, que puede seguir instalado aparte.

## 1.0.0 - 2026-09-27

### Nuevo
- Módulo independiente `gestion_taller`, copia de `taller_reparaciones` 0.3.7 con todos los identificadores renombrados: vistas/permisos `gt_*`, tablas `mod_gt_*`, endpoints públicos `gt_*` (alias `gestion-taller-seguimiento` / `gestion-taller-presupuesto`), capacidad `gestion_taller.orders.core`, ids DOM `gt-*` y global JS `GestionTallerVehiculo3D`.

## 0.3.7 - 2026-08-21

### Corregido

- La planificación de la orden adopta CoreForm/CoreSelect/CoreDatepicker; se
  mantienen los campos, valores, permisos y envío HTMX. CorePines omite la
  piel heredada en las etiquetas/campos que declaran la primitive.
- El alta y la edición de incidencias, piezas y mano de obra usan las variantes
  CoreForm correctas y mantienen CoreSelect/CoreDatepicker, etiquetas
  asociadas, payloads, permisos y swaps HTMX originales.
- La acción de guardar incidencias ejecuta también el bootstrap operativo del
  esquema; así una instalación existente sin la tabla de hallazgos no muestra
  todas las zonas como correctas ni rechaza el primer diagnóstico registrado.
- El bootstrap operativo del módulo repara instalaciones existentes que aún no
  tenían la tabla de incidencias técnicas; así las consultas de **Órdenes
  Activas** no quedan vacías cuando el Panel Taller sí contabiliza las órdenes.
- La ficha de orden elimina la pestaña **Cobro** y deja presupuesto, tarifas y
  pagos fuera de la superficie del taller hasta su integración posterior con el
  módulo comercial del CRM. Mano de obra solo captura concepto, minutos y
  visibilidad; las acciones de piezas y mano de obra ya no sincronizan
  automáticamente presupuestos CRM.
- **Piezas y mano de obra** dejan de ocupar formularios permanentes: sus altas
  se solicitan desde botones CTA que abren modales CorePines y cada línea se
  conserva como tarjeta compacta con edición modal y acciones mínimas de editar
  y borrar. **Órdenes Activas**
  añade badges con los conteos de diagnóstico, piezas y mano de obra por orden.
- **Órdenes Activas** separa **Ver ficha** de **Editar orden**: editar abre un
  modal CorePines contextual y persiste los datos operativos por POST/HTMX.
- La ficha de orden encapsula todos sus runtimes JavaScript para poder abrirse
  repetidamente mediante HTMX sin redeclarar `orderRoot` en el ámbito global.
- El Kanban de estados adopta la composición operativa del CRM: columnas con
  color por etapa, tarjetas enriquecidas con cliente/vehículo, tooltips, hover
  card del cliente, acciones SPA y detalle CorePines.
- El historial de la ficha presenta el timeline como tarjetas semánticas con
  icono, visibilidad, fecha y tono por etapa; los eventos conservan sus datos
  y orden originales.
- Las acciones CoreList estándar recuperan un estado hover/focus visible para
  sus botones.

### Compatibilidad

- Las órdenes activas siguen sin poder eliminarse; el borrado autorizado se
  mantiene únicamente en **Historial** para órdenes entregadas.

## 0.3.6 - 2026-08-20

### Cambiado

- La ficha de orden elimina las pestañas independientes de **Presupuesto** y
  **Medios**; conserva **Cobro** y abre los medios desde la cabecera.
- Piezas y mano de obra públicas crean o sincronizan un único presupuesto
  borrador del CRM mediante `CommercialDocumentService` y `crm_budget_id`.
- El presupuesto deja de sobrescribirse automáticamente cuando pasa de
  borrador a enviado, aprobado, rechazado o anulado.

### Compatibilidad

- `mod_gt_estimates` continúa proyectando totales y decisiones para el portal
  público mientras las instalaciones migran al documento `core_budgets`.

## 0.3.5 - 2026-08-20

### Cambiado

- El blueprint ocupa el ancho real del panel y mantiene la proporción del
  vehículo sin estiramiento horizontal.
- La leyenda queda como única fuente de selección y resalta la zona asociada
  en el dibujo; se retiran los tooltips de zonas y el clic no cambia selección.

## 0.3.4 - 2026-08-20

### Cambiado

- Diagnóstico sustituye el visor WebGL por un blueprint 2D superior del turismo;
  las zonas sanas se muestran en verde y las zonas con incidencias abiertas en
  rojo, tanto en el canvas como en la leyenda lateral.
- La leyenda y el blueprint comparten la selección de `component_key` y filtran
  las incidencias asociadas sin cambiar las acciones del módulo.
- El registro de incidencias se mueve a un Modal CorePines bajo demanda y
  conserva `save_finding`, HTMX, permisos y validaciones server-side.

## 0.3.3 - 2026-08-20

### Corregido

- El Kanban conserva columnas visibles desde tablet y no cae a una única columna
  en el viewport habitual del CRM.
- La ficha de orden vuelve a montar sus pestañas CorePines después de swaps HTMX;
  se mantiene el scope directo de la primitive para evitar botones inertes.
- La planificación de la orden deja de ocupar el panel Operativa y se presenta
  como resumen con edición bajo demanda en un modal CorePines.
- Los popovers de filtros/columnas CoreList se anclan al viewport y no salen de
  pantalla en toolbars estrechas.
- Se endurece la inicialización Alpine del explorador de Medios y sus recursos
  elFinder usan rutas same-origin para evitar el error `isFullscreen` y el CSP
  de hojas de estilo HTTP detrás de proxy.

## 0.3.2 - 2026-08-20

### Cambiado

- La ficha de orden se reorganiza con pestañas CorePines por tipo de
  información: resumen, operativa, diagnóstico, piezas, mano de obra,
  presupuesto/cobro, medios e historial.
- El visor 3D queda compacto y alineado a la derecha dentro de Diagnóstico; el
  runtime Three.js se carga al abrir esa sección y conserva selección, color,
  incidencias y fallback accesible.

### Compatibilidad

- Se mantienen rutas, permisos, campos, payloads, acciones, modal de medios y
  respuestas HTMX existentes.

## 0.3.1 - 2026-08-20

### Cambiado

- Los seis listados tabulares del módulo adoptan `CoreList` v2 con columnas
  declarativas y compositor completo del framework.
- Órdenes, proveedores y aprovisionamiento incorporan búsqueda, filtros, orden,
  paginación y estado URL cuando aplica; los estados usan badges semánticos.
- Las acciones de fila usan `ListAction`, conservan sus endpoints y payloads,
  ofrecen fallback HTML/HTMX y muestran confirmación para el borrado autorizado
  de órdenes entregadas.

### Compatibilidad

- Se mantienen rutas, permisos, nombres de campos, targets HTMX y acciones del
  módulo; no se añade borrado a superficies sin autorización existente.
- La regresión `tools/uix_v2_contract_test.php` protege la adopción del contrato.

## 0.3.0 - 2026-08-20

### Añadido

- Mapa técnico 3D local en la ficha `gt_orden`, con turismo low-poly rotatable,
  controles orbitales sin auto-rotación, selección de zonas y fallback accesible.
- Catálogo estable de zonas técnicas: motor, transmisión, ruedas, frenos,
  carrocería, lunas, luces, interior y bajos.
- Incidencias por orden con severidad, estado, descripción, autor y resolución;
  alta, edición, resolución y borrado staff bajo `gt_orden.editar`.
- Migraciones MySQL/SQLite y contrato de instalación/desinstalación para
  `mod_gt_work_order_findings`.
- Renderer de taller servido únicamente mediante acción staff declarada; consume
  el runtime Three.js `0.185.1` local y compartido del framework a través de
  `CRMAssetLoader`/`CoreThree`, sin CDN ni copia bajo `/modules/`.
- Selector de color de carrocería en Recepción, persistido en el vehículo y
  aplicado al material físico del turismo procedural o al nodo GLTF `body`.

### Compatibilidad

- Las órdenes `entregado` permanecen bloqueadas para modificar incidencias.
- El seguimiento público, el portal de presupuesto, la app móvil y el texto
  histórico de recepción no reciben incidencias técnicas en esta fase.

## Próximo release - 2026-08-03

### Añadido

- Contrato `staff_mobile` con renderer nativo `workshop_v1`.
- Tablero móvil de trabajo diario, recepción básica, ficha de orden, estados,
  planificación con responsable, notas y seguimiento de suministro de piezas.
- Filtros móviles de atención para órdenes sin responsable y compromisos
  vencidos, con contadores propios en el tablero.
- Control de concurrencia y bloqueo server-side para órdenes entregadas.

## 0.2.0 - 2026-08-02

### Añadido

- Prioridad baja, media, alta o urgente en la recepción y la orden.
- Edición de responsable, prioridad y entrega prometida desde la ficha de orden.
- Notificación core al cambiar la asignación de una orden.
- Señal configurable de etapa sin avance, calculada desde el timeline existente.
- Bloque **Hoy en taller** en el panel con foco operativo priorizado.
- Filtros de kanban por responsable, prioridad y tipo de atención.
- Prioridad y tiempo en etapa en tarjetas y detalle rápido del kanban.
- Cambio de etapa alternativo al arrastre para teclado y dispositivos táctiles.

### Cambiado

- El kanban ordena primero el trabajo urgente y de prioridad alta.
- El movimiento de tarjetas conserva mejor la posición y reinicia la señal visual de etapa tras persistir el cambio.
- El cambio de estado y su evento de timeline se confirman de forma atómica; una orden entregada no puede reabrirse desde el kanban.
- La configuración del módulo incorpora límites por etapa sin introducir tablas ni servicios paralelos al core.

### Compatibilidad

- Esquemas MySQL y SQLite actualizados con el campo `priority`.
- Migración defensiva en tiempo de ejecución para instalaciones existentes.
