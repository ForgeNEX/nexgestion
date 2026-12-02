<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>';
    return;
}

$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = trim((string) ($module_action_result['message'] ?? ''));
}

$modo = strtolower(trim((string) ($_GET['modo'] ?? 'lista')));
$modo = in_array($modo, ['lista', 'detalle'], true) ? $modo : 'lista';
$id = (int) ($_GET['id'] ?? 0);
$hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
$hasCommissionMode = energia_table_has_column($pdo, 'mod_energia_gerencias', 'modo_comision');
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $perm) use ($gestor_modulos, $groupId): bool {
    return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $perm, $groupId);
};
$canGestionarGerencias = $can('energia_gerencias.gestionar');
$actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$allUsers = $pdo->query('SELECT id, name, email FROM users ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$allGroups = $pdo->query('SELECT id, name, description FROM groups ORDER BY name ASC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$userNameById = [];
foreach ($allUsers as $userRow) {
    $userNameById[(int) ($userRow['id'] ?? 0)] = trim((string) ($userRow['name'] ?? ''));
}

if ($modo === 'detalle' && $id > 0) {
    $gerSql = 'SELECT g.*, ' . ($hasDirectorColumn ? 'du.name' : 'NULL') . ' AS director_nombre, ' . ($hasDirectorColumn ? 'du.email' : 'NULL') . ' AS director_email, mu.name AS gerente_nombre, mu.email AS gerente_email FROM mod_energia_gerencias g ' . ($hasDirectorColumn ? 'LEFT JOIN users du ON du.id = g.director_user_id ' : '') . 'LEFT JOIN users mu ON mu.id = g.manager_user_id WHERE g.id = ? LIMIT 1';
    $gerStmt = $pdo->prepare($gerSql);
    $gerStmt->execute([$id]);
    $gerencia = $gerStmt->fetch(PDO::FETCH_ASSOC);
    if (!$gerencia) {
        echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">Gerencia no encontrada.</p></div>';
        return;
    }
    $dist = json_decode((string) ($gerencia['distribucion_json'] ?? ''), true);
    if (!is_array($dist)) {
        $dist = ['gerencia_pct' => 50, 'comercial_pct' => 50, 'director_pct' => 30, 'gerente_pct' => 70];
    }

    $members = $pdo->prepare('SELECT gm.user_id, gm.rol, u.name, u.email FROM mod_energia_gerencia_miembros gm LEFT JOIN users u ON u.id = gm.user_id WHERE gm.gerencia_id = ? ORDER BY gm.rol ASC, u.name ASC');
    $members->execute([$id]);
    $memberRows = $members->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $memberIds = array_map(static fn($r): int => (int) ($r['user_id'] ?? 0), $memberRows);

    $usersToAdd = array_values(array_filter($allUsers, static fn($u): bool => !in_array((int) ($u['id'] ?? 0), $memberIds, true)));

    $statsStmt = $pdo->prepare("
      SELECT owner_user_id,
             COUNT(*) AS total,
             SUM(CASE WHEN estado = 'activo' THEN 1 ELSE 0 END) AS altas,
             SUM(CASE WHEN estado IN ('pendiente','validacion','borrador') THEN 1 ELSE 0 END) AS tramite,
             SUM(CASE WHEN estado IN ('rechazado','cancelado') THEN 1 ELSE 0 END) AS ko
      FROM mod_energia_contratos
      WHERE gerencia_id = ? AND " . energia_contract_active_where($pdo, '') . "
      GROUP BY owner_user_id
    ");
    $statsStmt->execute([$id]);
    $statsRows = $statsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $statsMap = [];
    foreach ($statsRows as $sr) {
      $uid = (int) ($sr['owner_user_id'] ?? 0);
      if ($uid <= 0) {
        continue;
      }
      $total = (int) ($sr['total'] ?? 0);
      $altas = (int) ($sr['altas'] ?? 0);
      $statsMap[$uid] = [
        'total' => $total,
        'altas' => $altas,
        'tramite' => (int) ($sr['tramite'] ?? 0),
        'ko' => (int) ($sr['ko'] ?? 0),
        'conversion' => $total > 0 ? round(($altas / $total) * 100, 1) : 0.0,
      ];
    }

    $kpiTotals = ['miembros' => count($memberRows), 'contratos' => 0, 'activos' => 0, 'tramite' => 0, 'conversion' => 0.0];
    foreach ($memberRows as $mr) {
      $uid = (int) ($mr['user_id'] ?? 0);
      $st = $statsMap[$uid] ?? ['total' => 0, 'altas' => 0, 'tramite' => 0, 'ko' => 0, 'conversion' => 0.0];
      $kpiTotals['contratos'] += (int) $st['total'];
      $kpiTotals['activos'] += (int) $st['altas'];
      $kpiTotals['tramite'] += (int) $st['tramite'];
    }
    $kpiTotals['conversion'] = $kpiTotals['contratos'] > 0 ? round(($kpiTotals['activos'] / $kpiTotals['contratos']) * 100, 1) : 0.0;

    $comRows = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $allowedStmt = $pdo->prepare('SELECT comercializadora_id FROM mod_energia_gerencia_comercializadoras WHERE gerencia_id = ?');
    $allowedStmt->execute([$id]);
    $allowedIds = array_map(static fn($v): int => (int) $v, $allowedStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $canCreateUsersHere = $canGestionarGerencias || energia_user_can_manage_gerencia($pdo, $id, $actorId);
    $defaultGroupId = energia_gerencia_default_group_id($pdo, $id);
    ?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Energia · Gerencias';
    $moduleHeroDescription = 'Gestión operativa de Energia · Gerencias.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
    <div class="space-y-4">
      <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operacion completada.'); ?></p></div><?php endif; ?>
      <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

      <div class="flex items-start justify-between">
        <button hx-get="router.php?view=energia_gerencias&modo=lista" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Volver</button>
      </div>

      <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Miembros</p><p class="text-2xl font-bold text-primary"><?php echo (int) $kpiTotals['miembros']; ?></p></div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Total contratos</p><p class="text-2xl font-bold text-primary"><?php echo (int) $kpiTotals['contratos']; ?></p></div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Activos (alta)</p><p class="text-2xl font-bold text-primary"><?php echo (int) $kpiTotals['activos']; ?></p></div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">En tramite</p><p class="text-2xl font-bold text-primary"><?php echo (int) $kpiTotals['tramite']; ?></p></div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Tasa conversión</p><p class="text-2xl font-bold text-primary"><?php echo number_format((float) $kpiTotals['conversion'], 1); ?>%</p></div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <section class="bg-surface rounded-lg border border-secondary/10 p-4">
          <p class="label-mono text-[10px] text-secondary mb-2">Dirección operativa</p>
          <p class="text-sm text-primary font-semibold"><?php echo s(trim((string) ($gerencia['director_nombre'] ?? '')) !== '' ? (string) $gerencia['director_nombre'] : 'Sin director asignado'); ?></p>
          <p class="text-xs text-secondary">Director<?php echo trim((string) ($gerencia['director_email'] ?? '')) !== '' ? ' · ' . s((string) $gerencia['director_email']) : ''; ?></p>
        </section>
        <section class="bg-surface rounded-lg border border-secondary/10 p-4">
          <p class="label-mono text-[10px] text-secondary mb-2">Gestión de equipo</p>
          <p class="text-sm text-primary font-semibold"><?php echo s(trim((string) ($gerencia['gerente_nombre'] ?? '')) !== '' ? (string) $gerencia['gerente_nombre'] : 'Sin gerente asignado'); ?></p>
          <p class="text-xs text-secondary">Gerente<?php echo trim((string) ($gerencia['gerente_email'] ?? '')) !== '' ? ' · ' . s((string) $gerencia['gerente_email']) : ''; ?></p>
        </section>
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="space-y-4">
          <?php if ($canCreateUsersHere): ?>
          <section class="bg-surface rounded-lg border border-secondary/10 p-4">
            <h3 class="font-display font-bold text-primary mb-3">Alta rápida de usuario</h3>
            <form hx-post="router.php?view=energia_gerencias&action=create_gerencia_user" hx-target="#main-content" class="space-y-3">
              <input type="hidden" name="gerencia_id" value="<?php echo (int) $id; ?>">
              <input name="name" required placeholder="Nombre completo" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
              <input name="email" type="email" required placeholder="email@empresa.com" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
              <input name="password" type="password" required placeholder="Contraseña inicial" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <select name="group_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar grupo…" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                  <option value="">Seleccionar grupo...</option>
                  <?php foreach ($allGroups as $groupRow): ?>
                    <option value="<?php echo (int) ($groupRow['id'] ?? 0); ?>" <?php echo $defaultGroupId !== null && (int) $defaultGroupId === (int) ($groupRow['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($groupRow['name'] ?? '')); ?></option>
                  <?php endforeach; ?>
                </select>
                <select name="member_role" data-core-select class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                  <option value="miembro">Miembro</option>
                  <option value="lider">Lider</option>
                  <option value="gerente">Gerente</option>
                </select>
              </div>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <input name="document_id" placeholder="Documento (opcional)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <select name="status" data-core-select class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                  <option value="active">Activo</option>
                  <option value="inactive">Inactivo</option>
                </select>
              </div>
              <input name="address" placeholder="Dirección (opcional)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
              <p class="label-mono text-[10px] text-secondary">Grupo preseleccionado por frecuencia dentro de la gerencia cuando existe histórico.</p>
              <button class="w-full px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Crear usuario y asignar</button>
            </form>
          </section>
          <?php endif; ?>

          <?php if ($canGestionarGerencias): ?><section class="bg-surface rounded-lg border border-secondary/10 p-4">
            <h3 class="font-display font-bold text-primary mb-3">Anadir miembro</h3>
            <form hx-post="router.php?view=energia_gerencias&action=add_gerencia_miembro" hx-target="#main-content" class="space-y-2">
              <input type="hidden" name="gerencia_id" value="<?php echo (int) $id; ?>">
              <select name="user_id" required data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar usuario…" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Seleccionar usuario...</option>
                <?php foreach ($usersToAdd as $u): ?>
                  <option value="<?php echo (int) $u['id']; ?>"><?php echo s((string) $u['name']); ?><?php if (!empty($u['email'])): ?> · <?php echo s((string) $u['email']); ?><?php endif; ?></option>
                <?php endforeach; ?>
              </select>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                <label class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-secondary/20"><input type="radio" name="rol" value="gerente"> Gerente</label>
                <label class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-secondary/20"><input type="radio" name="rol" value="lider"> Líder</label>
                <label class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-secondary/20"><input type="radio" name="rol" value="miembro" checked> Miembro</label>
              </div>
              <button class="w-full px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Anadir</button>
            </form>
          </section>

          <section class="bg-surface rounded-lg border border-secondary/10 p-4">
            <h3 class="font-display font-bold text-primary mb-3">Distribuciones</h3>
            <form hx-post="router.php?view=energia_gerencias&action=save_gerencia_config" hx-target="#main-content" class="space-y-2">
              <input type="hidden" name="gerencia_id" value="<?php echo (int) $id; ?>">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <label class="block"><span class="label-mono text-[10px] text-secondary">Director</span><select name="director_user_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar director…" <?php echo $hasDirectorColumn ? '' : 'disabled'; ?> class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Sin asignar</option><?php foreach ($allUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($gerencia['director_user_id'] ?? 0) === (int) ($u['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($u['name'] ?? '')); ?></option><?php endforeach; ?></select><?php if (!$hasDirectorColumn): ?><input type="hidden" name="director_user_id" value="0"><?php endif; ?></label>
                <label class="block"><span class="label-mono text-[10px] text-secondary">Gerente</span><select name="manager_user_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar gerente…" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Sin asignar</option><?php foreach ($allUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($gerencia['manager_user_id'] ?? 0) === (int) ($u['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($u['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
              </div>
              <select name="tipo_pago" data-core-select class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <?php foreach (['fijo','variable','mixto','por_objetivo'] as $tp): ?>
                  <option value="<?php echo s($tp); ?>" <?php echo (string) ($gerencia['tipo_pago'] ?? 'fijo') === $tp ? 'selected' : ''; ?>><?php echo s(ucfirst($tp)); ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($hasCommissionMode): ?><input name="modo_comision" value="<?php echo s((string) ($gerencia['modo_comision'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Modo comisión (p. ej. porcentaje)"><?php endif; ?>
              <input type="number" min="0" name="contratos_min" value="<?php echo (int) ($gerencia['contratos_min'] ?? 0); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Contratos min.">
              <div class="grid grid-cols-2 gap-2">
                <input type="number" step="0.01" min="0" max="100" name="dist_gerencia_pct" value="<?php echo s((string) ($dist['gerencia_pct'] ?? 50)); ?>" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="% Gerencia">
                <input type="number" step="0.01" min="0" max="100" name="dist_comercial_pct" value="<?php echo s((string) ($dist['comercial_pct'] ?? 50)); ?>" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="% Comercial">
              </div>
              <div class="grid grid-cols-2 gap-2">
                <input type="number" step="0.01" min="0" max="100" name="dist_director_pct" value="<?php echo s((string) ($dist['director_pct'] ?? 30)); ?>" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="% Split director">
                <input type="number" step="0.01" min="0" max="100" name="dist_manager_pct" value="<?php echo s((string) ($dist['gerente_pct'] ?? 70)); ?>" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="% Split gerente">
              </div>
              <label class="block"><span class="label-mono text-[10px] text-secondary">Comercializadoras autorizadas</span><select name="comercializadoras[]" multiple data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Busca y selecciona comercializadoras" class="mt-1 w-full min-h-[100px] bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php foreach ($comRows as $co): ?><option value="<?php echo (int) $co['id']; ?>" <?php echo in_array((int) $co['id'], $allowedIds, true) ? 'selected' : ''; ?>><?php echo s((string) $co['nombre']); ?></option><?php endforeach; ?></select><span class="mt-1 block text-[10px] text-secondary">Este catálogo limita los proveedores disponibles para la gerencia y sus comerciales.</span></label>
              <button class="w-full px-4 py-2 rounded-md border border-secondary/20 text-primary label-mono text-[10px] uppercase">Guardar configuración</button>
            </form>
          </section><?php endif; ?>
        </div>

        <section class="xl:col-span-2 bg-surface rounded-lg border border-secondary/10 overflow-hidden">
          <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
            <h3 class="font-display font-bold text-primary">Rendimiento por miembro</h3>
            <span class="label-mono text-[10px] text-secondary"><?php echo count($memberRows); ?> miembros</span>
          </div>
          <table data-ds-component="table" class="min-w-full">
            <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Miembro</th><th class="px-4 py-3 label-mono text-secondary text-left">Rol</th><th class="px-4 py-3 label-mono text-secondary text-left">Total</th><th class="px-4 py-3 label-mono text-secondary text-left">Alta</th><th class="px-4 py-3 label-mono text-secondary text-left">Trámite</th><th class="px-4 py-3 label-mono text-secondary text-left">KO</th><th class="px-4 py-3 label-mono text-secondary text-left">Conversión</th><th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($memberRows as $mr): ?>
              <?php $uid = (int) ($mr['user_id'] ?? 0); $st = $statsMap[$uid] ?? ['total'=>0,'altas'=>0,'tramite'=>0,'ko'=>0,'conversion'=>0]; ?>
              <tr class="border-b border-secondary/10">
                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($mr['name'] ?? 'Usuario #' . $uid)); ?></td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) ($mr['rol'] ?? 'miembro')); ?></td>
                <td class="px-4 py-3 text-sm text-primary"><?php echo (int) $st['total']; ?></td>
                <td class="px-4 py-3 text-sm text-primary"><?php echo (int) $st['altas']; ?></td>
                <td class="px-4 py-3 text-sm text-primary"><?php echo (int) $st['tramite']; ?></td>
                <td class="px-4 py-3 text-sm text-primary"><?php echo (int) $st['ko']; ?></td>
                <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) $st['conversion'], 1); ?>%</td>
                <td class="px-4 py-3 text-right">
                  <?php if ($canGestionarGerencias): ?>
                  <button hx-post="router.php?view=energia_gerencias&action=remove_gerencia_miembro" hx-target="#main-content" hx-vals='{"gerencia_id":"<?php echo (int) $id; ?>","user_id":"<?php echo (int) $uid; ?>"}' hx-confirm="¿Eliminar miembro?" class="px-3 py-1 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px]">Quitar</button>
                  <?php else: ?><span class="label-mono text-[9px] text-secondary">Solo lectura</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($memberRows)): ?>
              <tr><td colspan="8" class="px-4 py-10 text-center label-mono text-[10px] text-secondary">Sin miembros en esta gerencia.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </section>
      </div>
    </div>
    <?php
    return;
}

$rows = $pdo->query("
  SELECT g.*, " . ($hasDirectorColumn ? "du.name" : "NULL") . " AS director_nombre, mu.name AS gerente_nombre,
         COUNT(DISTINCT gm.user_id) AS miembros_count,
         COUNT(c.id) AS contratos_count,
         SUM(CASE WHEN c.estado = 'activo' THEN 1 ELSE 0 END) AS activos_count,
         SUM(CASE WHEN c.estado IN ('pendiente','validacion','borrador') THEN 1 ELSE 0 END) AS tramite_count
  FROM mod_energia_gerencias g
  " . ($hasDirectorColumn ? "LEFT JOIN users du ON du.id = g.director_user_id" : "") . "
  LEFT JOIN users mu ON mu.id = g.manager_user_id
  LEFT JOIN mod_energia_gerencia_miembros gm ON gm.gerencia_id = g.id
  LEFT JOIN mod_energia_contratos c ON c.gerencia_id = g.id AND " . energia_contract_active_where($pdo, 'c') . "
  GROUP BY g.id
  ORDER BY g.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<div id="energia-gerencias-root" class="space-y-4">
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Gerencias';
    $moduleHeroDescription = 'Centro de control de directores, gerentes, líderes y comerciales.';
    ob_start();
    ?><?php if ($canGestionarGerencias): ?><button type="button" data-energia-modal-open="energia-gerencia-create-modal" class="rounded-md bg-tertiary px-4 py-2 text-sm font-display font-bold text-white">Nueva gerencia</button><?php endif; ?><?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
  <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operacion completada.'); ?></p></div><?php endif; ?>
  <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

  <?php if ($canGestionarGerencias): ?>
    <div id="energia-gerencia-create-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
      <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
      <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-gerencia-create-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Estructura comercial</p><h3 id="energia-gerencia-create-title" class="text-xl font-display font-bold text-primary">Crear gerencia</h3><p class="mt-1 text-sm text-secondary">Define responsables, modelo económico y objetivo mínimo.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
        <form hx-post="router.php?view=energia_gerencias&action=save_gerencia" hx-target="#main-content" data-core-select-engine="native" class="core-pines-modal__form">
          <div class="core-pines-modal__body grid grid-cols-1 gap-4 md:grid-cols-2">
            <input type="hidden" name="id" value="0">
            <label><span class="label-mono text-[9px] text-secondary">Nombre de la gerencia *</span><input name="nombre" required placeholder="Ej. Equipo Centro" class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label>
            <label><span class="label-mono text-[9px] text-secondary">Descripción</span><input name="descripcion" placeholder="Ámbito o función principal" class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label>
            <label><span class="label-mono text-[9px] text-secondary">Director</span><select name="director_user_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar director…" <?php echo $hasDirectorColumn ? '' : 'disabled'; ?> class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Sin director</option><?php foreach ($allUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>"><?php echo s((string) ($u['name'] ?? '')); ?></option><?php endforeach; ?></select><?php if (!$hasDirectorColumn): ?><input type="hidden" name="director_user_id" value="0"><?php endif; ?></label>
            <label><span class="label-mono text-[9px] text-secondary">Gerente</span><select name="manager_user_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar gerente…" class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Sin gerente</option><?php foreach ($allUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>"><?php echo s((string) ($u['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
            <label><span class="label-mono text-[9px] text-secondary">Tipo de pago</span><select name="tipo_pago" data-core-select class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="fijo">Fijo</option><option value="variable">Variable</option><option value="mixto">Mixto</option><option value="por_objetivo">Por objetivo</option></select></label>
            <?php if ($hasCommissionMode): ?><label><span class="label-mono text-[9px] text-secondary">Modo de comisión</span><input name="modo_comision" placeholder="Política o referencia interna" class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label><?php endif; ?>
            <label><span class="label-mono text-[9px] text-secondary">Contratos mínimos</span><input type="number" min="0" name="contratos_min" value="0" class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label>
          </div>
          <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary">Cancelar</button><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-display font-bold text-white">Crear gerencia</button></footer>
        </form>
      </section></div>
    </div>
  <?php endif; ?>

  <div class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <table data-ds-component="table" class="min-w-full">
      <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Nombre</th><th class="px-4 py-3 label-mono text-secondary text-left">Jerarquía</th><th class="px-4 py-3 label-mono text-secondary text-left">Tipo pago / comisión</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos min.</th><th class="px-4 py-3 label-mono text-secondary text-left">Miembros</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Conversión</th><th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <?php
          $total = (int) ($r['contratos_count'] ?? 0);
          $active = (int) ($r['activos_count'] ?? 0);
          $conv = $total > 0 ? round(($active / $total) * 100, 1) : 0.0;
          $hierarchy = trim(implode(' / ', array_values(array_filter([
            trim((string) ($r['director_nombre'] ?? '')) !== '' ? 'Dir. ' . trim((string) ($r['director_nombre'] ?? '')) : '',
            trim((string) ($r['gerente_nombre'] ?? '')) !== '' ? 'Ger. ' . trim((string) ($r['gerente_nombre'] ?? '')) : '',
          ], static fn(string $v): bool => $v !== ''))));
        ?>
        <tr class="border-b border-secondary/10">
          <td class="px-4 py-3"><p class="font-semibold text-primary"><?php echo s((string) $r['nombre']); ?></p><p class="text-xs text-secondary"><?php echo s((string) ($r['descripcion'] ?? '')); ?></p></td>
          <td class="px-4 py-3 text-sm text-secondary"><?php echo s($hierarchy !== '' ? $hierarchy : '-'); ?></td>
          <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) ($r['tipo_pago'] ?? 'fijo')); ?><?php if (trim((string) ($r['modo_comision'] ?? '')) !== ''): ?><p class="label-mono text-[8px] text-secondary"><?php echo s((string) $r['modo_comision']); ?></p><?php endif; ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($r['contratos_min'] ?? 0); ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($r['miembros_count'] ?? 0); ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo $total; ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo number_format($conv, 1); ?>%</td>
          <td class="px-4 py-3 text-right space-x-2">
            <button hx-get="router.php?view=energia_gerencias&modo=detalle&id=<?php echo (int) $r['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px]">Ver</button>
            <?php if ($canGestionarGerencias): ?><button hx-post="router.php?view=energia_gerencias&action=delete_gerencia" hx-target="#main-content" hx-vals='{"id":"<?php echo (int) $r['id']; ?>"}' hx-confirm="¿Eliminar gerencia?" class="px-3 py-1 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px]">Eliminar</button><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="8" class="px-4 py-10 text-center label-mono text-[10px] text-secondary">Sin gerencias creadas.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <script data-fragment-script="energia-gerencias-modal-init">
  (() => {
    const root = document.getElementById('energia-gerencias-root');
    if (!root || root.dataset.modalBound === '1') return;
    root.dataset.modalBound = '1';
    root.addEventListener('click', (event) => {
      const trigger = event.target.closest('[data-energia-modal-open]');
      if (!trigger || !root.contains(trigger)) return;
      const modal = document.getElementById(trigger.dataset.energiaModalOpen || '');
      if (!modal || !window.CorePines) return;
      if (window.CoreSelect) window.CoreSelect.mount(modal);
      window.CorePines.openModal(modal, { initialFocus: '[name="nombre"]' });
    });
  })();
  </script>
</div>
