# Genera db/install.{sqlite,mysql}.sql y uninstall del módulo tecnicos desde una única definición.
import os
OUT = "/workspace/huerta_erp/db"

# tipo: pk, int, str(n), text, dec, date, dt, time
T = {}
def t(name, cols, idx=(), uniq=()):
    T[name] = (cols, idx, uniq)

t('tec_ajustes', [('clave', 'str64pk'), ('valor', 'text'), ('updated_at', 'dt')])
t('tec_zonas', [('id', 'pk'), ('nombre', 'str120!'), ('color', 'str16'), ('codigos_postales', 'text'),
    ('centro_lat', 'dec'), ('centro_lng', 'dec'), ('activo', 'int1'), ('notas', 'text'), ('created_at', 'dt'), ('updated_at', 'dt')])
t('tec_operadoras', [('id', 'pk'), ('codigo', 'str40!'), ('nombre', 'str120!'), ('linea', 'str20:fibra'), ('color', 'str16'), ('portal_url', 'str255'),
    ('conector', 'str20:manual'), ('api_base_url', 'str255'), ('api_auth', 'str20:none'), ('api_usuario', 'str160'),
    ('api_secreto_enc', 'text'), ('api_endpoint_ordenes', 'str255'), ('api_endpoint_cerradas', 'str255'),
    ('api_mapeo_json', 'text'), ('api_por_tecnico', 'int0'), ('webhook_secret', 'str128'), ('sync_cada_min', 'int:15'),
    ('ultima_sync_at', 'dt'), ('ultima_sync_estado', 'str20'), ('ultima_sync_msg', 'text'), ('activo', 'int1'),
    ('notas', 'text'), ('created_at', 'dt'), ('updated_at', 'dt')], uniq=[('uq_tec_operadoras_codigo', ['codigo'])])
t('tec_comercializadoras', [('id', 'pk'), ('codigo', 'str40!'), ('nombre', 'str120!'), ('grupo', 'str80'), ('color', 'str16'),
    ('color_texto', 'str16'), ('prefijos', 'str255'), ('activo', 'int1'), ('orden', 'int0'), ('created_at', 'dt'), ('updated_at', 'dt')],
    uniq=[('uq_tec_comercializadoras_codigo', ['codigo'])])
t('tec_tecnicos', [('id', 'pk'), ('codigo', 'str40'), ('nombre', 'str120!'), ('apellidos', 'str160'), ('dni', 'str20'),
    ('telefono', 'str40'), ('email', 'str160'), ('user_id', 'int'), ('trabajador_id', 'int'), ('zona_id', 'int'), ('vehiculo_id', 'int'),
    ('centro', 'str120'), ('linea', 'str20:fibra'), ('gremios', 'str255'), ('tipo_contrato', 'str20:plantilla'), ('modalidad_pago', 'str20:fijo'),
    ('coste_mensual_cents', 'int0'), ('coste_hora_cents', 'int0'), ('objetivo_puntos_dia', 'dec'),
    ('color', 'str16'), ('fecha_alta', 'date'), ('fecha_baja', 'date'), ('estado', 'str20:activo'),
    ('last_lat', 'dec'), ('last_lng', 'dec'), ('last_pos_at', 'dt'), ('last_pos_fuente', 'str20'),
    ('notas', 'text'), ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_tecnicos_user', ['user_id']), ('ix_tec_tecnicos_estado', ['estado'])])
t('tec_credenciales', [('id', 'pk'), ('tecnico_id', 'int!'), ('operadora_id', 'int!'), ('usuario', 'str160'),
    ('password_enc', 'text'), ('id_externo', 'str80'), ('notas', 'text'), ('updated_by', 'int'), ('updated_at', 'dt')],
    uniq=[('uq_tec_credenciales', ['tecnico_id', 'operadora_id'])])
t('tec_actividades', [('id', 'pk'), ('operadora_id', 'int'), ('linea', 'str20:fibra'), ('codigo', 'str40!'), ('descripcion', 'str255!'),
    ('grupo', 'str40:otros'), ('columna_hoja', 'str40'), ('puntos', 'dec'), ('precio_cents', 'int0'),
    ('precio_festivo_cents', 'int0'), ('pago_tecnico_cents', 'int0'), ('unidad', 'str20:ud'), ('activo', 'int1'),
    ('orden', 'int0'), ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_actividades_codigo', ['codigo']), ('ix_tec_actividades_operadora', ['operadora_id'])])
t('tec_mapeo_tipos', [('id', 'pk'), ('operadora_id', 'int'), ('texto_origen', 'str160!'), ('actividad_id', 'int!'),
    ('created_at', 'dt')], idx=[('ix_tec_mapeo_texto', ['texto_origen'])])
t('tec_ordenes', [('id', 'pk'), ('operadora_id', 'int!'), ('linea', 'str20:fibra'), ('tecnico_id', 'int'), ('codigo_externo', 'str80!'),
    ('comercializadora_id', 'int'), ('marca', 'str80'), ('tipo_trabajo', 'str120'), ('actividad_id', 'int'), ('fecha', 'date!'),
    ('franja_inicio', 'time'), ('franja_fin', 'time'), ('cliente_nombre', 'str160'), ('direccion', 'str255'),
    ('codigo_postal', 'str10'), ('poblacion', 'str120'), ('provincia', 'str120'), ('telefono', 'str40'), ('email', 'str160'),
    ('lat', 'dec'), ('lng', 'dec'), ('zona_id', 'int'), ('estado', 'str20:pendiente'), ('estado_origen', 'str80'),
    ('cerrada_at', 'dt'), ('gremio', 'str40'), ('prioridad', 'str20:normal'), ('sla_contacto_at', 'dt'), ('sla_resolucion_at', 'dt'),
    ('contactado_at', 'dt'), ('cita_at', 'dt'), ('cobertura', 'str20'), ('presupuesto_estado', 'str20:no_requiere'),
    ('presupuesto_importe_cents', 'int0'), ('conforme_nombre', 'str160'), ('conforme_dni', 'str20'), ('firma_path', 'str255'),
    ('horas_total', 'dec0'), ('importe_total_cents', 'int0'), ('coste_total_cents', 'int0'), ('certificada_periodo', 'str7'),
    ('observaciones', 'text'), ('origen', 'str20:manual'), ('importacion_id', 'int'),
    ('payload_json', 'text'), ('produccion_generada', 'int0'), ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_ordenes_fecha', ['fecha']), ('ix_tec_ordenes_tecnico', ['tecnico_id', 'fecha']), ('ix_tec_ordenes_estado', ['estado']), ('ix_tec_ordenes_com', ['comercializadora_id'])],
    uniq=[('uq_tec_ordenes_ext', ['operadora_id', 'codigo_externo'])])
t('tec_orden_visitas', [('id', 'pk'), ('orden_id', 'int!'), ('tecnico_id', 'int'), ('fecha', 'date!'), ('hora_inicio', 'time'),
    ('hora_fin', 'time'), ('horas', 'dec0'), ('resultado', 'str30'), ('lat', 'dec'), ('lng', 'dec'), ('notas', 'text'), ('created_by', 'int'), ('created_at', 'dt')],
    idx=[('ix_tec_ovis_orden', ['orden_id'])])
t('tec_orden_partidas', [('id', 'pk'), ('orden_id', 'int!'), ('tipo', 'str20:material'), ('actividad_id', 'int'), ('articulo_id', 'int'),
    ('descripcion', 'str255!'), ('cantidad', 'dec1'), ('precio_cents', 'int0'), ('coste_cents', 'int0'), ('facturable', 'int1'),
    ('created_by', 'int'), ('created_at', 'dt')], idx=[('ix_tec_opart_orden', ['orden_id'])])
t('tec_orden_adjuntos', [('id', 'pk'), ('orden_id', 'int!'), ('tipo', 'str20:foto'), ('ruta', 'str255!'), ('nombre', 'str190'),
    ('mime', 'str80'), ('created_by', 'int'), ('created_at', 'dt')], idx=[('ix_tec_oadj_orden', ['orden_id'])])
t('tec_produccion', [('id', 'pk'), ('tecnico_id', 'int!'), ('fecha', 'date!'), ('operadora_id', 'int'), ('orden_id', 'int'),
    ('codigo_orden', 'str80'), ('actividad_id', 'int!'), ('cantidad', 'dec1'), ('festivo', 'int0'), ('puntos', 'dec'),
    ('importe_cents', 'int0'), ('pago_tecnico_cents', 'int0'), ('origen', 'str20:manual'), ('estado', 'str20:pendiente'),
    ('validado_por', 'int'), ('validado_at', 'dt'), ('motivo_rechazo', 'str255'), ('notas', 'text'), ('created_by', 'int'),
    ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_produccion_tf', ['tecnico_id', 'fecha']), ('ix_tec_produccion_fecha', ['fecha']), ('ix_tec_produccion_orden', ['codigo_orden'])])
t('tec_importaciones', [('id', 'pk'), ('tipo', 'str20!'), ('operadora_id', 'int'), ('periodo', 'str7'), ('fichero', 'str255'),
    ('filas', 'int0'), ('filas_ok', 'int0'), ('filas_error', 'int0'), ('resumen_json', 'text'), ('usuario_id', 'int'), ('created_at', 'dt')],
    idx=[('ix_tec_importaciones_periodo', ['periodo'])])
t('tec_liquidacion_lineas', [('id', 'pk'), ('importacion_id', 'int!'), ('operadora_id', 'int'), ('periodo', 'str7!'),
    ('operadora_texto', 'str80'), ('tipo_mov', 'str40'), ('contrata', 'str160'), ('centro', 'str120'), ('codigo_servicio', 'str40'),
    ('descripcion', 'str255'), ('cantidad', 'dec'), ('extra_festivo', 'dec'), ('cantidad_total', 'dec'), ('importe_cents', 'int'),
    ('actividad_id', 'int')], idx=[('ix_tec_liq_periodo', ['periodo', 'codigo_servicio']), ('ix_tec_liq_import', ['importacion_id'])])
t('tec_turnos', [('id', 'pk'), ('tecnico_id', 'int!'), ('fecha', 'date!'), ('tipo', 'str20:manana'), ('hora_inicio', 'time'),
    ('hora_fin', 'time'), ('zona_id', 'int'), ('notas', 'str255'), ('created_at', 'dt'), ('updated_at', 'dt')],
    uniq=[('uq_tec_turnos', ['tecnico_id', 'fecha'])])
t('tec_posiciones', [('id', 'pk'), ('tecnico_id', 'int!'), ('ts', 'dt!'), ('lat', 'dec!'), ('lng', 'dec!'),
    ('precision_m', 'int'), ('fuente', 'str20:app')], idx=[('ix_tec_posiciones_tt', ['tecnico_id', 'ts'])])
t('tec_almacenes', [('id', 'pk'), ('nombre', 'str120!'), ('tipo', 'str20:principal'), ('vehiculo_id', 'int'), ('tecnico_id', 'int'),
    ('direccion', 'str255'), ('activo', 'int1'), ('notas', 'text'), ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_almacenes_tec', ['tecnico_id'])])
t('tec_articulos', [('id', 'pk'), ('codigo', 'str60!'), ('nombre', 'str160!'), ('categoria', 'str20:material'),
    ('serializado', 'int0'), ('unidad', 'str20:ud'), ('stock_minimo', 'dec'), ('coste_cents', 'int0'),
    ('propiedad', 'str20:empresa'), ('operadora_id', 'int'), ('caducidad_meses', 'int'), ('activo', 'int1'), ('notas', 'text'),
    ('created_at', 'dt'), ('updated_at', 'dt')], uniq=[('uq_tec_articulos_codigo', ['codigo'])])
t('tec_stock', [('id', 'pk'), ('almacen_id', 'int!'), ('articulo_id', 'int!'), ('cantidad', 'dec0'), ('updated_at', 'dt')],
    uniq=[('uq_tec_stock', ['almacen_id', 'articulo_id'])])
t('tec_equipos', [('id', 'pk'), ('articulo_id', 'int!'), ('numero_serie', 'str120!'), ('mac', 'str40'),
    ('estado', 'str20:en_almacen'), ('almacen_id', 'int'), ('tecnico_id', 'int'), ('orden_id', 'int'), ('codigo_orden', 'str80'),
    ('cliente_ref', 'str255'), ('instalado_at', 'dt'), ('notas', 'text'), ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_equipos_estado', ['estado']), ('ix_tec_equipos_almacen', ['almacen_id']), ('ix_tec_equipos_tecnico', ['tecnico_id'])],
    uniq=[('uq_tec_equipos_serie', ['numero_serie'])])
t('tec_movimientos', [('id', 'pk'), ('tipo', 'str30!'), ('articulo_id', 'int!'), ('equipo_id', 'int'), ('cantidad', 'dec1'),
    ('almacen_origen_id', 'int'), ('almacen_destino_id', 'int'), ('tecnico_origen_id', 'int'), ('tecnico_destino_id', 'int'),
    ('orden_id', 'int'), ('codigo_orden', 'str80'), ('estado', 'str20:confirmado'), ('usuario_id', 'int'), ('notas', 'str255'),
    ('created_at', 'dt'), ('confirmado_at', 'dt')],
    idx=[('ix_tec_mov_equipo', ['equipo_id']), ('ix_tec_mov_fecha', ['created_at']), ('ix_tec_mov_estado', ['estado', 'tecnico_destino_id'])])
t('tec_asignaciones', [('id', 'pk'), ('articulo_id', 'int!'), ('tecnico_id', 'int!'), ('cantidad', 'dec1'), ('talla', 'str20'),
    ('numero_serie', 'str120'), ('fecha_entrega', 'date'), ('fecha_caducidad', 'date'), ('fecha_devolucion', 'date'),
    ('estado', 'str20:entregado'), ('notas', 'str255'), ('created_at', 'dt'), ('updated_at', 'dt')],
    idx=[('ix_tec_asig_tecnico', ['tecnico_id', 'estado'])])
t('tec_vehiculos', [('id', 'pk'), ('matricula', 'str20!'), ('nombre', 'str80'), ('marca', 'str80'), ('modelo', 'str80'), ('anio', 'int'),
    ('tecnico_id', 'int'), ('almacen_id', 'int'), ('combustible', 'str20:diesel'), ('km_actual', 'int0'),
    ('itv_fecha', 'date'), ('seguro_fecha', 'date'), ('revision_fecha', 'date'), ('revision_km', 'int'),
    ('renting_mensual_cents', 'int0'), ('estado', 'str20:activo'), ('notas', 'text'), ('created_at', 'dt'), ('updated_at', 'dt')],
    uniq=[('uq_tec_vehiculos_matricula', ['matricula'])])
t('tec_vehiculo_bloqueos', [('id', 'pk'), ('vehiculo_id', 'int'), ('start_at', 'dt!'), ('end_at', 'dt!'), ('motivo', 'str20:taller'),
    ('descripcion', 'str190'), ('estado', 'str20:activo'), ('created_by', 'int'), ('created_at', 'dt')],
    idx=[('ix_tec_vbloq_rango', ['start_at', 'end_at']), ('ix_tec_vbloq_veh', ['vehiculo_id', 'start_at', 'end_at'])])
t('tec_vehiculo_asignaciones', [('id', 'pk'), ('vehiculo_id', 'int!'), ('tecnico_id', 'int!'), ('start_at', 'dt!'), ('end_at', 'dt!'),
    ('km_salida', 'int'), ('km_llegada', 'int'), ('motivo', 'str190'), ('estado', 'str20:activa'), ('created_by', 'int'), ('created_at', 'dt')],
    idx=[('ix_tec_vasig_veh', ['vehiculo_id', 'start_at', 'end_at']), ('ix_tec_vasig_tec', ['tecnico_id', 'start_at'])])
t('tec_vehiculo_jornadas', [('id', 'pk'), ('vehiculo_id', 'int!'), ('tecnico_id', 'int!'), ('fecha', 'date!'), ('km_inicio', 'int'),
    ('km_fin', 'int'), ('entrada_at', 'dt'), ('salida_at', 'dt'), ('origen', 'str20:app'), ('incidencias', 'text'), ('created_by', 'int'),
    ('created_at', 'dt'), ('updated_at', 'dt')], uniq=[('uq_tec_vjor', ['vehiculo_id', 'tecnico_id', 'fecha'])])
t('tec_combustible', [('id', 'pk'), ('vehiculo_id', 'int!'), ('tecnico_id', 'int'), ('fecha', 'date!'), ('litros', 'dec'),
    ('importe_cents', 'int0'), ('km', 'int'), ('estacion', 'str120'), ('tarjeta', 'str40'), ('ticket_path', 'str255'),
    ('notas', 'str255'), ('created_by', 'int'), ('created_at', 'dt')], idx=[('ix_tec_comb_vf', ['vehiculo_id', 'fecha'])])
t('tec_gastos', [('id', 'pk'), ('tecnico_id', 'int'), ('vehiculo_id', 'int'), ('fecha', 'date!'), ('concepto', 'str20:otro'),
    ('importe_cents', 'int0'), ('notas', 'str255'), ('created_by', 'int'), ('created_at', 'dt')],
    idx=[('ix_tec_gastos_fecha', ['fecha'])])
t('tec_sync_log', [('id', 'pk'), ('operadora_id', 'int'), ('inicio', 'dt'), ('fin', 'dt'), ('estado', 'str20'),
    ('nuevas', 'int0'), ('actualizadas', 'int0'), ('cerradas', 'int0'), ('mensaje', 'text'), ('origen', 'str20')],
    idx=[('ix_tec_sync_op', ['operadora_id', 'inicio'])])
t('tec_geocache', [('id', 'pk'), ('clave', 'str64!'), ('direccion', 'str255'), ('lat', 'dec'), ('lng', 'dec'), ('created_at', 'dt')],
    uniq=[('uq_tec_geocache', ['clave'])])
t('tec_log', [('id', 'pk'), ('ts', 'dt'), ('usuario_id', 'int'), ('tecnico_id', 'int'), ('entidad', 'str40'), ('entidad_id', 'int'),
    ('accion', 'str60'), ('detalle', 'text')], idx=[('ix_tec_log_ts', ['ts'])])


def coltype(spec, drv):
    notnull = spec.endswith('!')
    s = spec.rstrip('!')
    default = None
    if ':' in s:
        s, default = s.split(':', 1)
    if s == 'pk':
        return 'INTEGER PRIMARY KEY AUTOINCREMENT' if drv == 'sqlite' else 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY'
    if s == 'str64pk':
        return 'TEXT PRIMARY KEY' if drv == 'sqlite' else 'VARCHAR(64) NOT NULL PRIMARY KEY'
    if s in ('int0', 'int1'):
        default = s[-1]; s = 'int'
    if s in ('dec0', 'dec1'):
        default = s[-1]; s = 'dec'
    if s == 'int':
        base = 'INTEGER' if drv == 'sqlite' else 'INT'
    elif s.startswith('str'):
        n = s[3:]
        base = 'TEXT' if drv == 'sqlite' else f'VARCHAR({n})'
        if default is not None:
            default = f"'{default}'"
    elif s == 'text':
        base = 'TEXT' if drv == 'sqlite' else 'TEXT'
    elif s == 'dec':
        base = 'REAL' if drv == 'sqlite' else 'DECIMAL(12,6)'
    elif s == 'date':
        base = 'TEXT' if drv == 'sqlite' else 'DATE'
    elif s == 'dt':
        base = 'TEXT' if drv == 'sqlite' else 'DATETIME'
    elif s == 'time':
        base = 'TEXT' if drv == 'sqlite' else 'VARCHAR(5)'
    else:
        raise ValueError(spec)
    out = base
    if notnull:
        out += ' NOT NULL'
    if default is not None:
        out += (' NOT NULL' if not notnull else '') + f' DEFAULT {default}'
    return out


def emit(drv):
    lines = ['-- Módulo tecnicos: instalación (' + drv + '). Generado desde una única definición: mantener paridad con el otro driver.',
             '-- Troceo del core: una sentencia por cada ";" a final de línea. No usar ";" dentro de literales.', '']
    for name, (cols, idx, uniq) in T.items():
        body = [f'    {c} {coltype(sp, drv)}' for c, sp in cols]
        if drv == 'mysql':
            for un, ucols in uniq:
                body.append(f'    UNIQUE KEY {un} ({", ".join(ucols)})')
            for ix, icols in idx:
                body.append(f'    KEY {ix} ({", ".join(icols)})')
            lines.append(f'CREATE TABLE IF NOT EXISTS {name} (\n' + ',\n'.join(body) + '\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;')
        else:
            for un, ucols in uniq:
                body.append(f'    UNIQUE ({", ".join(ucols)})')
            lines.append(f'CREATE TABLE IF NOT EXISTS {name} (\n' + ',\n'.join(body) + '\n);')
            for ix, icols in idx:
                lines.append(f'CREATE INDEX IF NOT EXISTS {ix} ON {name} ({", ".join(icols)});')
        lines.append('')
    lines += seeds(drv)
    lines += ['', '-- ===================== Reformas/Obras + Administración (fork adaptado de crm_gestion_obras) =====================', '']
    import glob as _g
    partes = sorted(_g.glob(f'{OUT}/parts/*.install.{drv}.sql'), key=lambda x: (not x.endswith(f'obras.install.{drv}.sql'), x))
    for fp in partes:
        lines.append(f'-- ---- {os.path.basename(fp)} ----')
        lines.append(open(fp, encoding='utf-8').read())
    return '\n'.join(lines) + '\n'


# Baremo de partida: códigos MOI de la liquidación MasOrange del cliente (Excel 2026_08) + columnas de la hoja física
# "PRODUCCION ORANGE". Precios y puntos a 0: los fija la empresa en Ajustes > Baremo.
BAREMO = [
    ('MOI01', 'Inst. Exterior hasta 60m', 'alta', 'ALTA'),
    ('MOI02', 'Inst. Exterior desde 61m', 'alta', 'ALTA 80'),
    ('MOI03', 'Inst. Interior hasta 60m', 'alta', ''),
    ('MOI04', 'Inst. Interior desde 61m', 'alta', ''),
    ('MOI05', 'Inst. Reutilizada F.O.', 'alta', 'MONT'),
    ('MOI08', 'Inst. Postes hasta 60m', 'poste', 'POSTE 20-60'),
    ('MOI09', 'Inst. Postes desde 61m', 'poste', 'POSTE 80-220'),
    ('MOI10', 'Inst. Postes desde 221m', 'poste', 'POSTE 400'),
    ('MOI11', 'Inst. Postes Reutilizada F.O.', 'poste', 'POSTE MONT'),
    ('MOI15', 'Instalación STB', 'deco', 'DECO EQUIPO'),
    ('MOI16', 'Venta repetidor wifi/mesh', 'venta', 'REP WIFI'),
    ('MOI25', 'Avería Laborable (FTTH + ADSL)', 'averia', 'AVERIA'),
    ('MOI26', 'Reparación de acometida solicitada', 'averia', 'AVERIA POSTE'),
    ('MOI28', 'Postventa a petición de cliente', 'postventa', 'POST VENTA'),
    ('MOI29', 'Extra Fin de Semana', 'extra', 'AVERIA GUARDIA SAB'),
    ('MOI31', 'Complemento subida Poste Laborable', 'poste', ''),
    ('MOI32', 'Complemento subida Poste Festivo', 'poste', ''),
    ('B2B.4.1', 'AVERIA EMPRESA', 'averia', ''),
    ('SERVV', 'Extras manuales', 'extra', ''),
    ('GUARDIA-DOM', 'Avería guardia domingo (hoja física)', 'extra', 'AVERIA GUARDIA DOM'),
]
# Comercializadoras finales cuyas órdenes llegan por Teleco/Obremo (portal "Planificación"): código, nombre, grupo, color, texto, prefijos del ID de orden
COMERCIALIZADORAS = [
    ('PEPEPHONE', 'Pepephone', 'MasOrange', '#e30613', '#ffffff', 'PP'),
    ('YOIGO', 'Yoigo', 'MasOrange', '#1fa9c9', '#ffffff', 'ATC-'),
    ('MARBLANCA', 'Marblanca (Tu Operador)', 'Tu Operador', '#0e7490', '#ffffff', 'WD_'),
    ('ORANGE', 'Orange', 'MasOrange', '#ff7900', '#000000', ''),
    ('JAZZTEL', 'Jazztel', 'MasOrange', '#ffcc00', '#000000', ''),
    ('MASMOVIL', 'MásMóvil', 'MasOrange', '#ffd200', '#000000', ''),
    ('SIMYO', 'Simyo', 'MasOrange', '#ff6600', '#ffffff', ''),
    ('LEBARA', 'Lebara', 'MasOrange', '#00a0df', '#ffffff', ''),
    ('EUSKALTEL', 'Euskaltel', 'MasOrange', '#e2001a', '#ffffff', ''),
    ('VIRGIN', 'Virgin telco', 'MasOrange', '#cc0000', '#ffffff', ''),
    ('LOWI', 'Lowi', 'Vodafone', '#ff4f9a', '#ffffff', ''),
    ('VODAFONE', 'Vodafone', 'Vodafone', '#e60000', '#ffffff', ''),
    ('MOVISTAR', 'Movistar', 'Telefónica', '#019df4', '#ffffff', ''),
    ('DIGI', 'Digi', 'Digi', '#1d4f91', '#ffffff', ''),
    ('ENDESA', 'Endesa', 'Endesa', '#0ea5e9', '#ffffff', ''),
]
BAREMO_REF = [
    ('REF-DESP', 'Desplazamiento', 'desplazamiento'),
    ('REF-DIAG', 'Diagnóstico sin reparación', 'diagnostico'),
    ('REF-HORA', 'Hora de mano de obra', 'mano_obra'),
    ('REF-URG', 'Recargo urgencia / fuera de horario', 'recargo'),
    ('REF-ELEC', 'Reparación eléctrica básica', 'electricidad'),
    ('REF-FONT', 'Reparación fontanería básica', 'fontaneria'),
    ('REF-ALB', 'Remate de albañilería', 'albanileria'),
]


def q(v):
    return "'" + v.replace("'", "''") + "'"


def seeds(drv):
    now = "datetime('now')" if drv == 'sqlite' else 'NOW()'
    out = ['-- Semillas idempotentes (solo si la tabla está vacía o falta la fila).']
    ops = [('TELECO', 'Teleco', '#2563eb', 'excel', 'ambas'), ('OBREMO', 'Obremo', '#f59e0b', 'excel', 'fibra'), ('ENDESA', 'Endesa', '#0ea5e9', 'manual', 'reformas')]
    for cod, nom, col, con, lin in ops:
        out.append(f"INSERT INTO tec_operadoras (codigo, nombre, linea, color, conector, api_auth, sync_cada_min, activo, created_at, updated_at) "
                   f"SELECT {q(cod)}, {q(nom)}, {q(lin)}, {q(col)}, {q(con)}, 'none', 15, 1, {now}, {now} "
                   f"FROM tec_ajustes WHERE NOT EXISTS (SELECT 1 FROM tec_operadoras WHERE codigo = {q(cod)}) LIMIT 1;")
    # tec_ajustes necesita al menos una fila para que los SELECT ... FROM tec_ajustes siembren: se inserta primero.
    first = [f"INSERT INTO tec_ajustes (clave, valor, updated_at) SELECT 'esquema_version', '1', {now} "
             f"WHERE NOT EXISTS (SELECT 1 FROM tec_ajustes WHERE clave = 'esquema_version');"]
    if drv == 'mysql':
        first = [f"INSERT IGNORE INTO tec_ajustes (clave, valor, updated_at) VALUES ('esquema_version', '1', {now});"]
    for i, (cod, desc, grupo, col) in enumerate(BAREMO):
        out.append(f"INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) "
                   f"SELECT NULL, 'fibra', {q(cod)}, {q(desc)}, {q(grupo)}, {q(col)}, 0, 0, 0, 0, 'ud', 1, {(i + 1) * 10}, {now}, {now} "
                   f"FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = {q(cod)});")
    for i, (cod, desc, grupo) in enumerate(BAREMO_REF):
        out.append(f"INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at) "
                   f"SELECT NULL, 'reformas', {q(cod)}, {q(desc)}, {q(grupo)}, '', 0, 0, 0, 0, {q('h' if grupo == 'mano_obra' else 'ud')}, 1, {(i + 1) * 10 + 500}, {now}, {now} "
                   f"FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_actividades WHERE codigo = {q(cod)});")
    for i, (cod, nom, grp, col, txt, pref) in enumerate(COMERCIALIZADORAS):
        out.append(f"INSERT INTO tec_comercializadoras (codigo, nombre, grupo, color, color_texto, prefijos, activo, orden, created_at, updated_at) "
                   f"SELECT {q(cod)}, {q(nom)}, {q(grp)}, {q(col)}, {q(txt)}, {q(pref)}, 1, {(i + 1) * 10}, {now}, {now} "
                   f"FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_comercializadoras WHERE codigo = {q(cod)});")
    out.append(f"INSERT INTO tec_almacenes (nombre, tipo, activo, created_at, updated_at) SELECT 'Almacén principal', 'principal', 1, {now}, {now} "
               f"FROM tec_ajustes WHERE clave = 'esquema_version' AND NOT EXISTS (SELECT 1 FROM tec_almacenes WHERE tipo = 'principal');")
    return first + out


def uninstall(drv):
    import glob as _g
    extra = ''.join(open(fp, encoding='utf-8').read() + '\n' for fp in sorted(_g.glob(f'{OUT}/parts/*.uninstall.{drv}.sql')))
    return '\n'.join(f'DROP TABLE IF EXISTS {n};' for n in reversed(list(T))) + '\n' + extra


os.makedirs(OUT, exist_ok=True)
for drv in ('sqlite', 'mysql'):
    open(f'{OUT}/install.{drv}.sql', 'w').write(emit(drv))
    open(f'{OUT}/uninstall.{drv}.sql', 'w').write(uninstall(drv))
print(len(T), 'tablas')
