import json
V=[ # id, file, title, menu, order, perms, icon
('tec_control','control.php','Centro de control',True,500,['ver','gestionar'],'map'),
('tec_ordenes','ordenes.php','Órdenes de fibra',True,501,['ver','gestionar'],'list'),
('tec_reformas','reformas.php','Reformas y averías',True,502,['ver','gestionar','certificar'],'wrench'),
('tec_produccion','produccion.php','Producción y puntos',True,503,['ver','registrar','validar'],'chart'),
('tec_conciliacion','conciliacion.php','Conciliación operadoras',True,504,['ver','gestionar'],'check'),
('tec_tecnicos','tecnicos.php','Técnicos',True,505,['ver','gestionar','credenciales'],'users'),
('tec_horarios','horarios.php','Horarios y guardias',True,506,['ver','gestionar'],'calendar'),
('tec_almacen','almacen.php','Almacén y material',True,507,['ver','gestionar'],'box'),
('tec_equipos','equipos.php','Trazabilidad de equipos',True,508,['ver','gestionar'],'barcode'),
('tec_vehiculos','vehiculos.php','Vehículos',True,509,['ver','gestionar'],'truck'),
('tec_dashboard','dashboard.php','Dashboard gerencial',True,510,['ver'],'dashboard'),
('tec_ajustes','ajustes.php','Ajustes técnicos',True,511,['ver','gestionar'],'settings'),
('tec_mi_jornada','mi_jornada.php','Mi jornada',True,512,['ver'],'smartphone'),
]
A={ # view: [(id, perm, methods)]
'tec_control':[('control_datos','ver',['GET']),('control_sync','gestionar',['POST'])],
'tec_ordenes':[('orden_guardar','gestionar',['POST']),('orden_estado','gestionar',['POST']),('orden_asignar','gestionar',['POST']),
  ('orden_eliminar','gestionar',['POST']),('ordenes_importar','gestionar',['POST']),('ordenes_sync','gestionar',['POST']),
  ('ordenes_export','ver',['GET']),('orden_geocodificar','gestionar',['POST'])],
'tec_reformas':[('orden_guardar','gestionar',['POST']),('orden_estado','gestionar',['POST']),('orden_asignar','gestionar',['POST']),
  ('orden_eliminar','gestionar',['POST']),('ordenes_importar','gestionar',['POST']),('ordenes_export','ver',['GET']),
  ('orden_geocodificar','gestionar',['POST']),
  ('ref_cita','gestionar',['POST']),('ref_visita_guardar','gestionar',['POST']),('ref_visita_eliminar','gestionar',['POST']),
  ('ref_partida_guardar','gestionar',['POST']),('ref_partida_eliminar','gestionar',['POST']),('ref_adjunto_subir','gestionar',['POST']),
  ('ref_adjunto_eliminar','gestionar',['POST']),('ref_adjunto_ver','ver',['GET']),('ref_presupuesto','gestionar',['POST']),
  ('ref_cierre','gestionar',['POST']),('ref_certificar','certificar',['POST']),('ref_certificacion_export','ver',['GET'])],
'tec_produccion':[('produccion_guardar','registrar',['POST']),('produccion_validar','validar',['POST']),
  ('produccion_eliminar','registrar',['POST']),('produccion_export','ver',['GET'])],
'tec_conciliacion':[('liquidacion_importar','gestionar',['POST']),('liquidacion_eliminar','gestionar',['POST']),
  ('liquidacion_mapear','gestionar',['POST']),('conciliacion_export','ver',['GET'])],
'tec_tecnicos':[('tecnico_guardar','gestionar',['POST']),('tecnico_baja','gestionar',['POST']),('credencial_guardar','credenciales',['POST']),
  ('credencial_ver','credenciales',['POST']),('credencial_eliminar','credenciales',['POST']),('tecnicos_export','ver',['GET'])],
'tec_horarios':[('turno_guardar','gestionar',['POST']),('turno_eliminar','gestionar',['POST']),('cuadrante_copiar','gestionar',['POST']),
  ('horarios_export','ver',['GET'])],
'tec_almacen':[('almacen_guardar','gestionar',['POST']),('articulo_guardar','gestionar',['POST']),('stock_entrada','gestionar',['POST']),
  ('stock_traspaso','gestionar',['POST']),('stock_ajuste','gestionar',['POST']),('asignacion_guardar','gestionar',['POST']),
  ('asignacion_estado','gestionar',['POST']),('traspaso_resolver','gestionar',['POST']),('almacen_export','ver',['GET'])],
'tec_equipos':[('equipo_guardar','gestionar',['POST']),('equipo_mover','gestionar',['POST']),('equipos_export','ver',['GET'])],
'tec_vehiculos':[('vehiculo_guardar','gestionar',['POST']),('vehiculo_bloqueo','gestionar',['POST']),('vehiculo_bloqueo_anular','gestionar',['POST']),
  ('vehiculo_asignar','gestionar',['POST']),('vehiculo_asignacion_cerrar','gestionar',['POST']),('vehiculo_jornada_guardar','gestionar',['POST']),
  ('vehiculos_feed','ver',['GET']),('combustible_guardar','gestionar',['POST']),('combustible_eliminar','gestionar',['POST']),
  ('combustible_ticket','ver',['GET']),('gasto_guardar','gestionar',['POST']),('gasto_eliminar','gestionar',['POST']),('vehiculos_export','ver',['GET'])],
'tec_dashboard':[('dashboard_export','ver',['GET'])],
'tec_ajustes':[('operadora_guardar','gestionar',['POST']),('operadora_probar','gestionar',['POST']),('actividad_guardar','gestionar',['POST']),
  ('actividad_eliminar','gestionar',['POST']),('mapeo_guardar','gestionar',['POST']),('mapeo_eliminar','gestionar',['POST']),
  ('zona_guardar','gestionar',['POST']),('zona_eliminar','gestionar',['POST']),('ajustes_guardar','gestionar',['POST'])],
'tec_mi_jornada':[('mj_datos','ver',['GET']),('mj_posicion','ver',['POST']),('mj_produccion','ver',['POST']),('mj_produccion_borrar','ver',['POST']),
  ('mj_traspaso','ver',['POST']),('mj_traspaso_responder','ver',['POST']),('mj_equipo','ver',['POST']),('mj_orden_estado','ver',['POST']),
  ('mj_visita','ver',['POST']),('mj_adjunto','ver',['POST']),('mj_firma','ver',['POST']),('mj_partida','ver',['POST']),
  ('mj_vehiculo_jornada','ver',['POST']),('mj_combustible','ver',['POST'])],
}
m={"slug":"tecnicos","name":"Técnicos de campo","description":"Operativa de técnicos de campo para instaladoras colaboradoras de operadoras: centro de control con mapa, órdenes de fibra (Teleco/Obremo) y de reformas-averías (Teleco/Endesa), producción y puntos, conciliación con la liquidación de la operadora, almacén con furgonetas como subalmacén, trazabilidad de equipos, vehículos conectados al fichador y dashboard de rentabilidad.",
 "version":"1.0.0","icon":"hard-hat","enabled_by_default":False,
 "install_sql_mysql":"db/install.mysql.sql","install_sql_sqlite":"db/install.sqlite.sql",
 "uninstall_sql_mysql":"db/uninstall.mysql.sql","uninstall_sql_sqlite":"db/uninstall.sqlite.sql",
 "views":[],"actions":[],
 "public_endpoints":[
  {"id":"webhook","title":"Webhook de órdenes de operadora","file":"public/webhook.php","methods":["POST"],"suggested_alias":"tecnicos/webhook","iframe_enabled":False,"iframe_height":0},
  {"id":"cron","title":"Sincronización programada de órdenes","file":"public/cron.php","methods":["GET","POST"],"suggested_alias":"tecnicos/cron","iframe_enabled":False,"iframe_height":0}],
 "mounts":[
  {"id":"tecnicos_calendar_provider","point":"calendar.providers","title":"Técnicos · Vehículos y citas","file":"calendar_provider.php","order":500,"permission":"tec_vehiculos.ver"},
  {"id":"tecnicos_dashboard_widget","point":"dashboard.widgets","widget_id":"tecnicos_hoy","title":"Técnicos · Hoy","file":"dashboard_widget.php","size":"small","order":500,"permission":"tec_control.ver"}],
 "hooks":[],
 "capabilities":["core.geo.leaflet"],
 "depends_on":["crm_core"],"suggests":["recursos_humanos"],"conflicts_with":[],"provides":[],"consumes":[]}
for vid,f,t,menu,o,p,ic in V:
    v={"id":vid,"title":t,"file":f,"menu":menu,"order":o,"icon":ic,"permissions":p}
    m["views"].append(v)
    for aid,perm,meth in A.get(vid,[]):
        m["actions"].append({"id":aid,"view":vid,"file":aid+".php","permission":f"{vid}.{perm}","methods":meth})
import re
for_check=True
for v in m['views']: assert re.fullmatch(r'[a-z_]+',v['id'])
for a in m['actions']: assert re.fullmatch(r'[a-z_]+\.[a-z_]+',a['permission']) and re.fullmatch(r'[a-z_]+',a['id'])

print(len(m['views']),'vistas',len(m['actions']),'pares',len({a['id'] for a in m['actions']}),'ficheros')
