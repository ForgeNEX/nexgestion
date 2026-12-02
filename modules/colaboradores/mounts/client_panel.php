<?php
/** @var PDO $pdo */
$clienteId = isset($module_mount_client_id) ? (int)$module_mount_client_id : 0;
$rels = [];
if ($clienteId > 0) {
    try {
        $st = $pdo->prepare('
            SELECT r.tipo_relacion, r.estado, c.nombre, c.apellidos, c.cargo, c.telefono, c.email_personal, c.id AS col_id
            FROM col_clientes_rel r
            JOIN col_colaboradores c ON c.id = r.colaborador_id
            WHERE r.cliente_id = ? AND r.estado = "activo"
            ORDER BY c.nombre
        ');
        $st->execute([$clienteId]);
        $rels = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}
}

$tipoRelLabels = ['gestor' => 'Gestor', 'proveedor_servicio' => 'Proveedor', 'comercial_asignado' => 'Comercial', 'consultor' => 'Consultor'];
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-2">
    <h3 class="font-display font-bold text-primary">Colaboradores</h3>
    <?php if (empty($rels)): ?>
        <p class="label-mono text-[10px] text-secondary">Sin colaboradores asignados a este cliente.</p>
    <?php else: ?>
        <ul class="space-y-2">
            <?php foreach ($rels as $r): ?>
                <li class="flex items-center justify-between gap-3 rounded-md bg-neutral/30 border border-secondary/10 px-3 py-2">
                    <div>
                        <p class="font-semibold text-sm text-primary"><?php echo s(trim($r['nombre'] . ' ' . $r['apellidos'])); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string)$r['cargo']); ?> · <?php echo $tipoRelLabels[$r['tipo_relacion']] ?? s($r['tipo_relacion']); ?></p>
                    </div>
                    <a hx-get="router.php?view=colaboradores_perfil&id=<?php echo (int)$r['col_id']; ?>" hx-target="#main-content"
                       class="label-mono text-[9px] text-tertiary underline cursor-pointer whitespace-nowrap">Ver perfil</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
