# Manifiesto de huerta_erp = base técnicos (gen_manifest_base.py) + fork crm_gestion_obras + vistas nuevas + fragmentos de agentes (manifest.parts/*.json)
import json, re, glob, os
exec(open('/workspace/huerta_erp/tools/gen_manifest_base.py').read())
base = m
fork = json.load(open('/workspace/huerta_erp/tools/manifest.obras.json'))
EXCL = {'hue_inicio','hue_hub_comercial','hue_hub_presupuestos','hue_hub_finanzas','hue_hub_rrhh','hue_hub_compras','hue_hub_postventa','hue_pipeline','hue_preventas',
        'hue_facturas','hue_factura_form','hue_fichajes','hue_postventa','hue_postventa_detalle','hue_garantias','hue_ia_paneles'}
out = {"slug":"huerta_erp","name":"Grupo Huerta ERP",
 "description":"ERP operativo de Grupo Huerta (instaladora colaboradora de operadoras): Fibra (Teleco/Obremo, técnicos, producción), Reformas (clientes, obras, averías Endesa/Teleco, materiales), Administración (RRHH, nóminas, PRL/EPI), almacén y vehículos conectados al fichador del core, contabilidad, cobros y rentabilidad. La facturación la aporta el core.",
 "version":"1.0.0","icon":"hard-hat","enabled_by_default":False,
 "install_sql_mysql":"db/install.mysql.sql","install_sql_sqlite":"db/install.sqlite.sql","uninstall_sql_mysql":"db/uninstall.mysql.sql","uninstall_sql_sqlite":"db/uninstall.sqlite.sql",
 "depends_on":["crm_core"],"suggests":[],"conflicts_with":[],"provides":[],"consumes":["core.geo.leaflet","crm_core.billing","crm_core.notifications"],
 "views":[],"actions":[],"public_endpoints":[],"mounts":[],"hooks":[]}
# Menú: orden por área del organigrama
ORDER = {'hue_flujo':480}
NEW_VIEWS = [
 ('hue_flujo','flujo.php','Grupo Huerta ERP',True,480,['ver'],'dashboard'),
 ('hue_rrhh','rrhh.php','RRHH · Panel',True,560,['ver','gestionar'],'users'),
 ('hue_nominas','nominas.php','Nóminas',True,561,['ver','gestionar'],'euro'),
 ('hue_contabilidad','contabilidad.php','Contabilidad',True,600,['ver','gestionar'],'chart'),
]
NEW_ACTIONS = {
 'hue_flujo':[('flujo_datos','ver',['GET'])],
 'hue_rrhh':[('documento_subir','gestionar',['POST']),('documento_eliminar','gestionar',['POST']),('documento_ver','ver',['GET']),
             ('evaluacion_guardar','gestionar',['POST']),('evaluacion_eliminar','gestionar',['POST']),('rrhh_export','ver',['GET'])],
 'hue_nominas':[('nomina_guardar','gestionar',['POST']),('nomina_eliminar','gestionar',['POST']),('nominas_importar','gestionar',['POST']),
                ('nomina_pdf','ver',['GET']),('nominas_export','ver',['GET']),('nominas_plantilla','ver',['GET'])],
 'hue_contabilidad':[('gasto_general_guardar','gestionar',['POST']),('gasto_general_eliminar','gestionar',['POST']),('contabilidad_export','ver',['GET'])],
}
for vid,f,t,menu,o,p,ic in NEW_VIEWS:
    out['views'].append({"id":vid,"title":t,"file":f,"menu":menu,"order":o,"icon":ic,"permissions":p})
    for aid,perm,meth in NEW_ACTIONS.get(vid,[]):
        out['actions'].append({"id":aid,"view":vid,"file":aid+".php","permission":f"{vid}.{perm}","methods":meth})
# Técnicos (fibra, almacén, vehículos, rentabilidad)
out['views'] += base['views']; out['actions'] += base['actions']
# Fork obras/reformas/administración
FORK_MENU = {'hue_clientes':520,'hue_presupuestos':521,'hue_proyectos':522,'hue_proveedores':530,'hue_tarifas':531,'hue_pedidos':532,
             'hue_trabajadores':550,'hue_partes':562,'hue_costes_mo':563,'hue_ausencias':564,'hue_prl':565,
             'hue_finanzas':601,'hue_certificaciones':602,'hue_facturas_proveedor':603,'hue_tesoreria':610,'hue_config':690}
# Títulos e iconos del fork alineados con el organigrama de Grupo Huerta (Reformas · Materiales-Compras · Administración · Cobros)
FORK_TITLES = {'hue_clientes':('Clientes','users'),'hue_cliente_detalle':('Cliente · Ficha','user-round'),
               'hue_presupuestos':('Presupuestos de reforma','calculator'),'hue_presupuesto_form':('Presupuesto de reforma · Asistente','file-plus'),
               'hue_presupuesto_detalle':('Presupuesto de reforma · Detalle','file-spreadsheet'),'hue_banco_precios':('Banco de precios','database'),
               'hue_catalogo':('Catálogo de partidas','book-open'),'hue_plantillas':('Plantillas de presupuesto','layout-template'),
               'hue_proyectos':('Obras','hard-hat'),'hue_proyecto_form':('Obra · Formulario','hard-hat'),'hue_proyecto_detalle':('Obra · Panel','hard-hat'),
               'hue_proveedores':('Proveedores','building-2'),'hue_proveedor_detalle':('Proveedor · Ficha','building-2'),
               'hue_tarifas':('Materiales · Tarifas','tags'),'hue_comparador':('Materiales · Comparador','scale'),
               'hue_pedidos':('Materiales · Compras','package'),'hue_pedido_detalle':('Compra · Detalle','package'),
               'hue_trabajadores':('Trabajadores','users-round'),'hue_trabajador_detalle':('Trabajador · Ficha','user-round'),
               'hue_partes':('Partes','clipboard-list'),'hue_costes_mo':('Coste/hora','coins'),'hue_ausencias':('Ausencias','calendar-off'),
               'hue_prl':('PRL / EPI','shield-check'),'hue_finanzas':('Control financiero','trending-up'),
               'hue_certificaciones':('Certificaciones','clipboard-check'),'hue_tesoreria':('Tesorería y cobros','wallet'),
               'hue_facturas_proveedor':('Facturas de proveedor','file-input'),'hue_config':('Configuración · Reformas','settings')}
for v in fork['views']:
    if v['id'] in EXCL: continue
    v = dict(v); v['menu'] = v['id'] in FORK_MENU; v['order'] = FORK_MENU.get(v['id'], 700 + len(out['views']))
    if v['id'] in FORK_TITLES: v['title'], v['icon'] = FORK_TITLES[v['id']]
    if v.get('parent_view') in EXCL: v.pop('parent_view')
    out['views'].append(v)
for a in fork['actions']:
    if a['view'] in EXCL: continue
    out['actions'].append(a)
EP_TITLES = {'portal':'Portal del cliente de reformas (obras, presupuestos y pagos)','status':'Estado del módulo'}
out['public_endpoints'] = [dict(e, suggested_alias=e['suggested_alias'], title=EP_TITLES.get(e['id'], e['title'])) for e in fork.get('public_endpoints', [])] + [
  {"id":"webhook","title":"Webhook de órdenes de operadora","file":"public/webhook.php","methods":["POST"],"suggested_alias":"huerta/webhook","iframe_enabled":False,"iframe_height":0},
  {"id":"cron","title":"Sincronización programada de órdenes","file":"public/cron.php","methods":["GET","POST"],"suggested_alias":"huerta/cron","iframe_enabled":False,"iframe_height":0}]
out['mounts'] = [
  {"id":"huerta_sidebar","point":"sidebar.main","title":"Grupo Huerta ERP","file":"sidebar_link.php","order":480,"permission":"hue_flujo.ver"},
  {"id":"huerta_calendar_provider","point":"calendar.providers","title":"Huerta · Vehículos y citas","file":"calendar_provider.php","order":480,"permission":"tec_vehiculos.ver"},
  {"id":"huerta_dashboard_widget","point":"dashboard.widgets","widget_id":"huerta_tecnicos_hoy","title":"Técnicos · Hoy","file":"tec_dashboard_widget.php","size":"small","order":480,"permission":"tec_control.ver"},
] + [mm for mm in fork.get('mounts', []) if mm['id'] not in ('hue_sidebar','hue_client_invoices_panel')]
MOUNT_TITLES = {'hue_dashboard_widget':'Grupo Huerta · Obras de reforma','hue_config_button':'Grupo Huerta ERP · Reformas',
                'hue_client_panel':'Obras y presupuestos de reforma','hue_client_budgets_panel':'Presupuestos de reforma'}
for mm in out['mounts']:
    if mm['id'] == 'hue_dashboard_widget': mm['permission'] = 'hue_proyectos.ver'
    if mm['id'] in MOUNT_TITLES: mm['title'] = MOUNT_TITLES[mm['id']]
out['hooks'] = fork.get('hooks', [])
# Fragmentos aportados por agentes (solo altas)
for fp in sorted(glob.glob('/workspace/huerta_erp/manifest.parts/*.json')):
    frag = json.load(open(fp))
    out['views'] += frag.get('views', []); out['actions'] += frag.get('actions', [])
    out['mounts'] += frag.get('mounts', []); out['public_endpoints'] += frag.get('public_endpoints', [])
# Sidebar: la navegación del módulo la aporta ÍNTEGRA el mount sidebar.main
# (sidebar_link.php → árbol agrupado según el organigrama). No dejamos ninguna
# vista en el menú plano para que el sidebar muestre SOLO ese árbol y no las
# secciones sueltas heredadas de la base técnicos y del fork de obras.
for v in out['views']:
    v['menu'] = False
# Validaciones del core
vids = {v['id'] for v in out['views']}
assert len(vids) == len(out['views']), 'vista duplicada'
for v in out['views']:
    assert re.fullmatch(r'[a-z_]+', v['id']), v['id']; assert v['permissions']
    for p in v['permissions']: assert re.fullmatch(r'[a-z_]+', p), (v['id'], p)
seen = set()
for a in out['actions']:
    assert re.fullmatch(r'[a-z_]+\.[a-z_]+', a['permission']), a
    assert a['view'] in vids, a
    vp = a['permission'].split('.')
    assert vp[0] in vids, a
    k = (a['id'], a['view']); assert k not in seen, ('par duplicado', k); seen.add(k)
for mm in out['mounts']:
    assert re.fullmatch(r'[a-z_]+\.[a-z_]+', mm['permission']), mm
json.dump(out, open('/workspace/huerta_erp/manifest.draft.json', 'w'), ensure_ascii=False, indent=4)
print(len(out['views']), 'vistas', len(out['actions']), 'pares', len({a['file'] for a in out['actions']}), 'ficheros acción', len(out['mounts']), 'mounts')
