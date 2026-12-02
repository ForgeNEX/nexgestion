<?php
$rows = [];
$search = trim((string) ($_GET['q'] ?? ''));

try {
    $sql = "
        SELECT
            p.id,
            p.nombre,
            p.tamano,
            p.tipo_pelo,
            p.estado,
            p.created_at,
            p.updated_at,
            p.en_peluqueria,
            c.name AS client_name,
            c.phone AS client_phone,
            c.email AS client_email,
            COUNT(pp.id) AS aplicaciones_total,
            MAX(pp.aplicado_at) AS ultima_aplicacion
        FROM peluqueria_canina_perros p
        LEFT JOIN clients c ON c.id = p.cliente_id
        LEFT JOIN peluqueria_canina_perro_productos pp ON pp.perro_id = p.id
    ";
    $params = [];
    if ($search !== '') {
        $sql .= "
            WHERE p.nombre LIKE :q
               OR c.name LIKE :q
               OR c.phone LIKE :q
        ";
        $params[':q'] = '%' . $search . '%';
    }
    $sql .= "
        GROUP BY p.id, p.nombre, p.tamano, p.tipo_pelo, p.estado, p.created_at, p.updated_at, p.en_peluqueria, c.name, c.phone, c.email
        ORDER BY p.updated_at DESC, p.id DESC
        LIMIT 500
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('peluqueria_canina historial error: ' . $e->getMessage());
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-300 space-y-6">
    <div>
        <p class="label-mono text-secondary mb-1">Peluquería Canina</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Historial de Mascotas</h2>
        <p class="text-sm text-secondary mt-2">Registro de mascotas atendidas, dueño asociado y trazabilidad de productos aplicados.</p>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-4">
        <form hx-get="router.php?view=peluqueria_historial" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[1fr_auto] gap-2">
            <input type="text" name="q" value="<?php echo s($search); ?>" placeholder="Buscar por mascota, dueño o teléfono..." class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>">
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('secondary'), ENT_QUOTES) ?>">Buscar</button>
        </form>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20 flex items-center justify-between">
            <p class="label-mono text-[10px] text-secondary">Entradas de historial</p>
            <span class="label-mono text-[10px] text-secondary">Total: <?php echo (int) count($rows); ?></span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1200px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 label-mono text-secondary">Mascota</th>
                        <th class="px-4 py-3 label-mono text-secondary">Dueño</th>
                        <th class="px-4 py-3 label-mono text-secondary">Teléfono</th>
                        <th class="px-4 py-3 label-mono text-secondary">Tamaño</th>
                        <th class="px-4 py-3 label-mono text-secondary">Pelo</th>
                        <th class="px-4 py-3 label-mono text-secondary">Estado actual</th>
                        <th class="px-4 py-3 label-mono text-secondary">Aplicaciones</th>
                        <th class="px-4 py-3 label-mono text-secondary">Última aplicación</th>
                        <th class="px-4 py-3 label-mono text-secondary">Alta</th>
                        <th class="px-4 py-3 label-mono text-secondary">Último cambio</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos de historial todavía.</td></tr>
                <?php else: foreach ($rows as $row): ?>
                    <tr>
                        <td class="px-4 py-3 text-sm text-primary font-semibold"><?php echo s((string) ($row['nombre'] ?? '')); ?></td>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['client_name'] ?? '')); ?></td>
                        <td class="px-4 py-3">
                            <?php $phone = trim((string) ($row['client_phone'] ?? '')); ?>
                            <?php if ($phone !== ''): ?>
                                <a href="tel:<?php echo s($phone); ?>" class="text-tertiary underline label-mono text-[10px]"><?php echo s($phone); ?></a>
                            <?php else: ?>
                                <span class="label-mono text-[10px] text-secondary">Sin teléfono</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['tamano'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['tipo_pelo'] ?? '')); ?></td>
                        <td class="px-4 py-3">
                            <span class="<?= htmlspecialchars(ui_badge_classes(((int) ($row['en_peluqueria'] ?? 0) === 1) ? 'success' : 'neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                                <?php echo s((string) (((int) ($row['en_peluqueria'] ?? 0) === 1) ? ($row['estado'] ?? 'en proceso') : 'fuera')); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 label-mono text-[10px] text-primary"><?php echo (int) ($row['aplicaciones_total'] ?? 0); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) (($row['ultima_aplicacion'] ?? '') !== '' ? $row['ultima_aplicacion'] : 'Sin aplicaciones')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['created_at'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['updated_at'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
