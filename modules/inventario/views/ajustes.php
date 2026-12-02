<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// Cargar configuración
$cfg = ['vista_por_defecto'=>'tabla','registros_por_pagina'=>'25','email_alertas'=>'','notificacion_interna'=>'1','email_activo'=>'0','crear_borrador_pedido'=>'0'];
try {
    $st = $pdo->query('SELECT clave, valor FROM inv_module_settings');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $cfg[$r['clave']] = $r['valor']; }
} catch (Throwable $e) {}

// Ubicaciones
$ubicaciones = [];
try {
    $st = $pdo->query('SELECT u.*, (SELECT COUNT(*) FROM inv_stock WHERE ubicacion_id=u.id) AS n_prods FROM inv_ubicaciones u ORDER BY u.id ASC');
    $ubicaciones = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<div data-module-root="inventario" class="space-y-6 p-4">

<?php if ($flash): ?>
<div class="rounded-md px-4 py-2.5 text-sm <?php echo ($flash['ok']??false)?'text-emerald-700 bg-emerald-500/10 border border-emerald-500/20':'text-red-700 bg-red-500/10 border border-red-500/20'; ?>">
    <?php echo htmlspecialchars($flash['ok']?($flash['message']??'OK'):($flash['error']??'Error'), ENT_QUOTES); ?>
</div>
<?php endif; ?>

<!-- Header -->
<div class="flex items-center justify-between">
    <h2 class="text-lg font-display font-semibold text-primary">Ajustes de Inventario</h2>
    <a hx-get="router.php?view=inventario_panel" hx-target="#main-content" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs cursor-pointer">← Panel</a>
</div>

<!-- Sección 1: General -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">General</p>
    </div>
    <form hx-post="router.php?view=inventario_ajustes&action=ajustes_save" hx-target="#main-content" class="p-4 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Vista por defecto</label>
                <select name="vista_por_defecto" class="w-full rounded-md border border-secondary/20 bg-surface px-2 py-1.5 text-xs mt-1">
                    <option value="tabla" <?php echo $cfg['vista_por_defecto']==='tabla'?'selected':''; ?>>Tabla</option>
                    <option value="tarjetas" <?php echo $cfg['vista_por_defecto']==='tarjetas'?'selected':''; ?>>Tarjetas</option>
                </select>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Registros por página</label>
                <select name="registros_por_pagina" class="w-full rounded-md border border-secondary/20 bg-surface px-2 py-1.5 text-xs mt-1">
                    <?php foreach ([10,25,50,100] as $n): ?>
                    <option value="<?php echo $n; ?>" <?php echo (string)$n===(string)$cfg['registros_por_pagina']?'selected':''; ?>><?php echo $n; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-1.5 rounded-md bg-tertiary text-white text-xs">Guardar ajustes generales</button>
        </div>
    </form>
</div>

<!-- Sección 2: Ubicaciones -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Ubicaciones de almacén</p>
        <button id="inv-btn-nueva-ubic" class="px-3 py-1 rounded-md border border-tertiary/30 text-tertiary text-xs">+ Nueva ubicación</button>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Nombre</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Descripción</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Productos</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Estado</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Acciones</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($ubicaciones as $ub): ?>
        <tr>
            <td class="px-3 py-2 font-medium text-primary"><?php echo htmlspecialchars($ub['nombre'], ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-secondary"><?php echo htmlspecialchars($ub['descripcion'] ?? '—', ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-center text-secondary"><?php echo (int)$ub['n_prods']; ?></td>
            <td class="px-3 py-2 text-center"><span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-medium <?php echo (int)$ub['activo']?'text-emerald-700 bg-emerald-500/10':'text-secondary bg-neutral'; ?>"><?php echo (int)$ub['activo']?'Activo':'Inactivo'; ?></span></td>
            <td class="px-3 py-2 text-center">
                <div class="flex gap-1 justify-center">
                    <button class="inv-btn-edit-ubic px-2 py-1 rounded border border-secondary/20 text-secondary text-[9px]"
                            data-id="<?php echo (int)$ub['id']; ?>"
                            data-nombre="<?php echo htmlspecialchars($ub['nombre'], ENT_QUOTES); ?>"
                            data-desc="<?php echo htmlspecialchars($ub['descripcion'] ?? '', ENT_QUOTES); ?>"
                            data-activo="<?php echo (int)$ub['activo']; ?>">Editar</button>
                    <?php if ((int)$ub['id'] !== 1 && (int)$ub['n_prods'] === 0): ?>
                    <form hx-post="router.php?view=inventario_ajustes&action=ubicacion_delete" hx-target="#main-content" hx-confirm="¿Eliminar esta ubicación?" class="inline">
                        <input type="hidden" name="id" value="<?php echo (int)$ub['id']; ?>">
                        <button type="submit" class="px-2 py-1 rounded border border-red-500/20 text-red-700 text-[9px]">✕</button>
                    </form>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- Sección 3: Alertas -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Configuración de alertas</p>
    </div>
    <form hx-post="router.php?view=inventario_ajustes&action=ajustes_save" hx-target="#main-content" class="p-4 space-y-4">
        <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Email de alertas</label>
            <input type="email" name="email_alertas" value="<?php echo htmlspecialchars($cfg['email_alertas'] ?? '', ENT_QUOTES); ?>"
                   placeholder="admin@empresa.com" maxlength="120"
                   class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> mt-1 w-full max-w-xs">
        </div>
        <div class="space-y-2">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="notificacion_interna" <?php echo (int)($cfg['notificacion_interna']??1)?'checked':''; ?> class="rounded border-secondary/30">
                <span class="text-xs text-primary">Notificación interna (en el CRM)</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="email_activo" <?php echo (int)($cfg['email_activo']??0)?'checked':''; ?> class="rounded border-secondary/30">
                <span class="text-xs text-primary">Enviar alerta por email</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="crear_borrador_pedido" <?php echo (int)($cfg['crear_borrador_pedido']??0)?'checked':''; ?> class="rounded border-secondary/30">
                <span class="text-xs text-primary">Crear automáticamente pedido borrador al generar alerta</span>
            </label>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-1.5 rounded-md bg-tertiary text-white text-xs">Guardar configuración de alertas</button>
        </div>
    </form>
</div>

<!-- Sección 4: Integración de facturas (informativo) -->
<div class="rounded-md border border-blue-500/20 bg-blue-500/5 overflow-hidden">
    <div class="px-4 py-3 border-b border-blue-500/15">
        <p class="label-mono text-[10px] text-blue-700 uppercase tracking-[0.16em]">Integración con facturas</p>
    </div>
    <div class="p-4 space-y-3 text-xs text-blue-900">
        <p>Este módulo añade tres campos al modelo de pedidos de proveedores (<code class="bg-blue-500/10 px-1 rounded">prov_pedidos</code>):</p>
        <ul class="list-disc list-inside space-y-1 ml-2">
            <li><strong>factura_ref</strong> — Referencia libre de la factura (ej: FAC-2025-001)</li>
            <li><strong>factura_id</strong> — ID futuro de la factura en el módulo <em>facturacion</em></li>
            <li><strong>factura_estado</strong> — Estado del ciclo: sin_factura → factura_pendiente → factura_recibida → conciliada</li>
        </ul>
        <p>Puedes gestionar estos campos manualmente desde la vista <strong>Resumen</strong> (Sección C) y desde la columna <strong>Factura</strong> en Proveedores → Pedidos.</p>
        <p class="mt-2 p-2 rounded bg-blue-500/10 border border-blue-500/20">
            <strong>Cuando se instale el módulo Facturación:</strong> creará la tabla <code>fact_facturas_proveedor</code> y vinculará automáticamente los registros existentes via <code>factura_id</code>. Este módulo no requiere ningún cambio.
        </p>
        <p class="text-[10px] text-blue-700">Pedidos con factura pendiente: <a hx-get="router.php?view=inventario_resumen" hx-target="#main-content" class="underline cursor-pointer">Ver en Resumen →</a></p>
    </div>
</div>

<!-- Modal ubicación -->
<div id="inv-modal-ubic" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-surface rounded-lg border border-secondary/15 w-full max-w-sm p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-primary text-sm" id="inv-ubic-modal-title">Nueva ubicación</h3>
            <button onclick="document.getElementById('inv-modal-ubic').classList.add('hidden')" class="text-secondary hover:text-primary">&times;</button>
        </div>
        <form id="inv-form-ubic" class="space-y-3" hx-post="router.php?view=inventario_ajustes&action=ubicacion_save" hx-target="#main-content">
            <input type="hidden" name="id" id="inv-ubic-id" value="0">
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                <input type="text" name="nombre" id="inv-ubic-nombre" required maxlength="150" class="mt-1 w-full rounded-md border border-secondary/20 bg-surface px-3 py-1.5 text-sm focus:outline-hidden focus:border-tertiary/50">
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Descripción</label>
                <textarea name="descripcion" id="inv-ubic-desc" rows="2" class="mt-1 w-full rounded-md border border-secondary/20 bg-surface px-3 py-1.5 text-sm focus:outline-hidden focus:border-tertiary/50 resize-none"></textarea>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="activo" id="inv-ubic-activo" checked class="rounded border-secondary/30">
                <span class="text-xs">Activo</span>
            </label>
            <div class="flex gap-2 justify-end pt-1">
                <button type="button" onclick="document.getElementById('inv-modal-ubic').classList.add('hidden')" class="px-4 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs">Cancelar</button>
                <button type="submit" class="px-4 py-1.5 rounded-md bg-tertiary text-white text-xs">Guardar</button>
            </div>
        </form>
    </div>
</div>

</div>

<script data-fragment-script="inv-ajustes">
(function () {
    if (window.__invAjustesInit) return;
    window.__invAjustesInit = true;

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.inv-btn-edit-ubic');
        if (btn) {
            document.getElementById('inv-ubic-id').value    = btn.dataset.id;
            document.getElementById('inv-ubic-nombre').value = btn.dataset.nombre;
            document.getElementById('inv-ubic-desc').value   = btn.dataset.desc;
            document.getElementById('inv-ubic-activo').checked = btn.dataset.activo === '1';
            document.getElementById('inv-ubic-modal-title').textContent = 'Editar ubicación';
            document.getElementById('inv-modal-ubic').classList.remove('hidden');
            return;
        }
        if (e.target.closest('#inv-btn-nueva-ubic')) {
            document.getElementById('inv-ubic-id').value = '0';
            document.getElementById('inv-ubic-nombre').value = '';
            document.getElementById('inv-ubic-desc').value = '';
            document.getElementById('inv-ubic-activo').checked = true;
            document.getElementById('inv-ubic-modal-title').textContent = 'Nueva ubicación';
            document.getElementById('inv-modal-ubic').classList.remove('hidden');
        }
    });

    document.addEventListener('keydown', e => { if (e.key === 'Escape') document.getElementById('inv-modal-ubic')?.classList.add('hidden'); });
})();
</script>
