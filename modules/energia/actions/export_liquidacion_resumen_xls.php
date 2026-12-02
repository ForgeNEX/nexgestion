<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.exportar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$liquidacionId = (int) ($_POST['liquidacion_id'] ?? 0);
if ($liquidacionId <= 0) {
    return ['ok' => false, 'error' => 'Liquidacion invalida.'];
}
try {
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $hdrStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $hdrStmt->execute([$liquidacionId]);
    $liq = $hdrStmt->fetch(PDO::FETCH_ASSOC);
    if (!$liq) {
        return ['ok' => false, 'error' => 'Liquidacion no encontrada.'];
    }

    $itemsStmt = $pdo->prepare("
        SELECT i.*, c.contrato_ref, c.cliente_nombre, c.servicio, c.comision_pagada_comercializadora, c.fecha_pago_comercializadora,
               g.nombre AS gerencia_nombre, co.nombre AS comercializadora_nombre,
               co.cuenta_ingreso, co.cuenta_empresa, co.cuenta_gerencia, co.cuenta_comercial,
               ou.name AS owner_nombre, du.name AS director_nombre, mu.name AS gerente_nombre
        FROM mod_energia_liquidacion_items i
        INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
        LEFT JOIN mod_energia_gerencias g ON g.id = i.gerencia_id
        LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
        LEFT JOIN users ou ON ou.id = i.owner_user_id
        LEFT JOIN users du ON du.id = i.director_user_id
        LEFT JOIN users mu ON mu.id = i.manager_user_id
        WHERE i.liquidacion_id = ?
        ORDER BY CASE WHEN i.tipo_linea = 'recuperacion' THEN 1 ELSE 0 END ASC, i.id ASC
    ");
    $itemsStmt->execute([$liquidacionId]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($items === []) {
        return ['ok' => false, 'error' => 'Liquidacion sin lineas para exportar.'];
    }

    $preflight = energia_liquidacion_preflight($pdo, $liquidacionId);
    $schedule = energia_liquidacion_schedule((string) ($liq['periodo'] ?? ''));
    $asientosPreview = energia_liquidacion_asientos_preview_rows($items);
    $integrity = energia_liquidacion_integrity_snapshot($liq, $items, $asientosPreview);
    $detailSnapshot = energia_liquidacion_detail_snapshot($items);
    $summary = (array) ($detailSnapshot['summary'] ?? []);
    $byOwner = (array) ($detailSnapshot['by_owner'] ?? []);
    $byCarrier = (array) ($detailSnapshot['by_carrier'] ?? []);
    $serviceLabels = energia_service_labels();
    $historicalSummary = energia_liquidacion_historical_assist($pdo, $liq, $detailSnapshot, $asientosPreview);
    $issueResolutions = energia_liquidacion_issue_resolutions($pdo, $liquidacionId);
    $pendingRecoveryItems = array_values(array_filter($items, static function (array $item): bool {
        return (string) ($item['tipo_linea'] ?? 'comision') === 'recuperacion'
            && (trim((string) ($item['recovery_status'] ?? '')) === '' || trim((string) ($item['recovery_status'] ?? '')) === 'pendiente');
    }));
    $imbalancedAccounts = array_values(array_filter((array) ($asientosPreview['by_account'] ?? []), static function (array $row): bool {
        return abs((float) (($row['debe'] ?? 0) - ($row['haber'] ?? 0))) > 0.009;
    }));
    $issueContextBuilder = static function (array $params = []) use ($liquidacionId): string {
        $base = ['view' => 'energia_liquidacion_detalle', 'id' => $liquidacionId];
        $params = array_merge($base, $params);
        foreach ($params as $key => $value) {
            if ($value === null || $value === '' || ($key === 'line_page' && (int) $value <= 1)) {
                unset($params[$key]);
            }
        }
        return 'router.php?' . http_build_query($params);
    };
    $previousIssueContextBuilder = null;
    if (trim((string) ($historicalSummary['previous_period'] ?? '')) !== '' && (int) ($historicalSummary['previous_liquidacion_id'] ?? 0) > 0) {
        $previousIssueLiquidacionId = (int) ($historicalSummary['previous_liquidacion_id'] ?? 0);
        $previousIssueContextBuilder = static function (array $params = []) use ($previousIssueLiquidacionId): string {
            $base = ['view' => 'energia_liquidacion_detalle', 'id' => $previousIssueLiquidacionId];
            $params = array_merge($base, $params);
            foreach ($params as $key => $value) {
                if ($value === null || $value === '' || ($key === 'line_page' && (int) $value <= 1)) {
                    unset($params[$key]);
                }
            }
            return 'router.php?' . http_build_query($params);
        };
    }
    $issueResolutionSummary = energia_liquidacion_issue_resolution_summary($issueResolutions, [
        'by_carrier' => $byCarrier,
        'pending_recovery_items' => $pendingRecoveryItems,
        'can_manage_carriers' => false,
        'imbalanced_accounts' => $imbalancedAccounts,
        'top_owner_drift' => (array) ($historicalSummary['top_owner'] ?? []),
        'top_carrier_drift' => (array) ($historicalSummary['top_carrier'] ?? []),
        'top_account_drift' => (array) ($historicalSummary['top_account'] ?? []),
        'current_url_builder' => $issueContextBuilder,
        'previous_url_builder' => $previousIssueContextBuilder,
    ]);
    $executionSummary = energia_liquidacion_execution_summary($preflight, $detailSnapshot, $integrity, $asientosPreview, $historicalSummary, $issueResolutionSummary);
    $issueResolutionRows = [];
    foreach ($issueResolutions as $issueCode => $resolution) {
        $issueContext = energia_liquidacion_issue_history_context((string) $issueCode, [
            'by_carrier' => $byCarrier,
            'pending_recovery_items' => $pendingRecoveryItems,
            'can_manage_carriers' => false,
            'imbalanced_accounts' => $imbalancedAccounts,
            'top_owner_drift' => (array) ($historicalSummary['top_owner'] ?? []),
            'top_carrier_drift' => (array) ($historicalSummary['top_carrier'] ?? []),
            'top_account_drift' => (array) ($historicalSummary['top_account'] ?? []),
            'current_url_builder' => $issueContextBuilder,
            'previous_url_builder' => $previousIssueContextBuilder,
        ]);
        $resolved = (array) $resolution;
        $currentContext = [
            'label' => trim((string) ($resolved['context_label'] ?? '')),
            'url' => trim((string) ($resolved['context_url'] ?? '')),
        ];
        $previousContext = [
            'label' => trim((string) ($resolved['previous_context_label'] ?? '')),
            'url' => trim((string) ($resolved['previous_context_url'] ?? '')),
        ];
        if ($currentContext['url'] === '') {
            $currentContext['label'] = trim((string) ($resolved['context_focus_type'] ?? '')) !== ''
                ? (string) ((energia_liquidacion_issue_context_from_focus(
                    (string) ($resolved['context_focus_type'] ?? ''),
                    (string) ($resolved['context_focus_value'] ?? ''),
                    (string) ($resolved['context_focus_aux'] ?? ''),
                    false,
                    $issueContextBuilder,
                    $previousIssueContextBuilder
                )['label'] ?? $currentContext['label']))
                : $currentContext['label'];
            $currentContext['url'] = trim((string) ((energia_liquidacion_issue_context_from_focus(
                (string) ($resolved['context_focus_type'] ?? ''),
                (string) ($resolved['context_focus_value'] ?? ''),
                (string) ($resolved['context_focus_aux'] ?? ''),
                false,
                $issueContextBuilder,
                $previousIssueContextBuilder
            )['url'] ?? $currentContext['url'])));
        }
        if ($previousContext['url'] === '') {
            $previousContext['label'] = trim((string) ($resolved['previous_context_focus_type'] ?? '')) !== ''
                ? (string) ((energia_liquidacion_issue_context_from_focus(
                    (string) ($resolved['previous_context_focus_type'] ?? ''),
                    (string) ($resolved['previous_context_focus_value'] ?? ''),
                    (string) ($resolved['previous_context_focus_aux'] ?? ''),
                    true,
                    $issueContextBuilder,
                    $previousIssueContextBuilder
                )['label'] ?? $previousContext['label']))
                : $previousContext['label'];
            $previousContext['url'] = trim((string) ((energia_liquidacion_issue_context_from_focus(
                (string) ($resolved['previous_context_focus_type'] ?? ''),
                (string) ($resolved['previous_context_focus_value'] ?? ''),
                (string) ($resolved['previous_context_focus_aux'] ?? ''),
                true,
                $issueContextBuilder,
                $previousIssueContextBuilder
            )['url'] ?? $previousContext['url'])));
        }
        if ($currentContext['url'] === '' && $issueContext !== []) {
            $currentContext['label'] = trim((string) ($issueContext['label'] ?? ''));
            $currentContext['url'] = trim((string) ($issueContext['url'] ?? ''));
        }
        if ($previousContext['url'] === '' && $issueContext !== []) {
            $previousContext['label'] = trim((string) ($issueContext['previous_label'] ?? ''));
            $previousContext['url'] = trim((string) ($issueContext['previous_url'] ?? ''));
        }
        $issueResolutionRows[] = [
            'issue_code' => (string) $issueCode,
            'issue_label' => trim((string) ($resolved['issue_label'] ?? '')),
            'issue_scope' => trim((string) ($resolved['issue_scope'] ?? '')),
            'status' => trim((string) ($resolved['status'] ?? 'pendiente')),
            'resolved_by_name' => trim((string) ($resolved['resolved_by_name'] ?? '')),
            'resolved_at' => trim((string) ($resolved['resolved_at'] ?? '')),
            'notes' => trim((string) ($resolved['notes'] ?? '')),
            'current_context' => $currentContext,
            'previous_context' => $previousContext,
        ];
    }

    $esc = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $money = static fn($value): string => number_format((float) $value, 2, ',', '.') . ' EUR';
    $yesNo = static fn($value): string => $value ? 'Si' : 'No';
    $preflightStatus = !empty($preflight['ok']) ? 'OK' : 'Bloqueado';
    $blockingMessages = [];
    foreach (array_values((array) ($preflight['blocking']['comerciales_sin_cobertura'] ?? [])) as $issue) {
        $blockingMessages[] = trim((string) ($issue['contrato_ref'] ?? 'Contrato')) . ' / ' . (trim((string) ($issue['cliente_nombre'] ?? '')) ?: 'Sin cliente');
    }
    foreach (array_values((array) ($preflight['blocking']['integridad_economica'] ?? [])) as $issue) {
        $line = trim((string) ($issue['label'] ?? 'Bloqueo economico'));
        if (array_key_exists('delta', (array) $issue)) {
            $line .= ' (' . number_format((float) ($issue['delta'] ?? 0), 2, ',', '.') . ' EUR)';
        } elseif (array_key_exists('count', (array) $issue)) {
            $line .= ' (' . (int) ($issue['count'] ?? 0) . ')';
        }
        $blockingMessages[] = $line;
    }
    $warningMessages = [];
    foreach (array_values((array) ($preflight['warnings']['integridad_operativa'] ?? [])) as $issue) {
        $warningMessages[] = trim((string) ($issue['label'] ?? 'Aviso operativo')) . ' (' . (int) ($issue['count'] ?? 0) . ')';
    }

    ob_start();
    ?>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: Arial, sans-serif; font-size: 12px; color: #1f2937; }
    h1, h2 { margin: 0 0 8px; }
    h1 { font-size: 20px; }
    h2 { font-size: 15px; margin-top: 24px; }
    p { margin: 0 0 6px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    th, td { border: 1px solid #d1d5db; padding: 6px 8px; vertical-align: top; }
    th { background: #f3f4f6; text-align: left; }
    .ok { color: #047857; font-weight: bold; }
    .warn { color: #b45309; font-weight: bold; }
    .bad { color: #b91c1c; font-weight: bold; }
    .meta { margin-bottom: 14px; }
  </style>
</head>
<body>
  <h1>Energia - Resumen de liquidacion <?php echo $esc((string) ($liq['periodo'] ?? '')); ?></h1>
  <p class="meta">Estado <?php echo $esc((string) ($liq['estado'] ?? 'borrador')); ?> · Preflight <span class="<?php echo !empty($preflight['ok']) ? 'ok' : 'bad'; ?>"><?php echo $esc($preflightStatus); ?></span></p>

  <h2>1. Cabecera y metadata de calculo</h2>
  <table>
    <tr><th>Liquidacion</th><td><?php echo (int) ($liq['id'] ?? 0); ?></td><th>Periodo</th><td><?php echo $esc((string) ($liq['periodo'] ?? '')); ?></td></tr>
    <tr><th>Estado</th><td><?php echo $esc((string) ($liq['estado'] ?? 'borrador')); ?></td><th>Lineas</th><td><?php echo (int) ($preflight['counts']['lineas'] ?? 0); ?></td></tr>
    <tr><th>Corte</th><td><?php echo $esc((string) ($schedule['cutoff_label'] ?? '')); ?></td><th>Pago previsto</th><td><?php echo $esc((string) ($schedule['payout_label'] ?? '')); ?></td></tr>
    <tr><th>Version logica</th><td><?php echo $esc((string) ($preflight['metadata']['logic_version'] ?? '')); ?></td><th>Firma dataset</th><td><?php echo $esc((string) ($preflight['metadata']['dataset_signature'] ?? '')); ?></td></tr>
    <tr><th>Bloqueos cobertura</th><td><?php echo (int) ($preflight['counts']['comerciales_sin_cobertura'] ?? 0); ?></td><th>Bloqueos integridad</th><td><?php echo (int) ($preflight['counts']['integridad_bloqueos'] ?? 0); ?></td></tr>
    <tr><th>Avisos integridad</th><td><?php echo (int) ($preflight['counts']['integridad_avisos'] ?? 0); ?></td><th>Asignaciones contables faltantes</th><td><?php echo (int) ($preflight['counts']['missing_account_assignments'] ?? 0); ?></td></tr>
    <tr><th>Ultima revision integridad</th><td><?php echo $esc(trim((string) ($liq['integrity_reviewed_at'] ?? '')) !== '' ? (string) ($liq['integrity_reviewed_at'] ?? '') : '-'); ?></td><th>Nota revision</th><td><?php echo $esc(trim((string) ($liq['integrity_review_notes'] ?? '')) !== '' ? (string) ($liq['integrity_review_notes'] ?? '') : '-'); ?></td></tr>
  </table>

  <h2>2. Resumen global</h2>
  <table>
    <tr><th>KPI</th><th>Valor</th><th>KPI</th><th>Valor</th></tr>
    <tr><td>Comisiones</td><td><?php echo (int) ($summary['comision']['count'] ?? 0); ?> / <?php echo $esc($money($summary['comision']['bruto'] ?? 0)); ?></td><td>Recoveries</td><td><?php echo (int) ($summary['recuperacion']['count'] ?? 0); ?> / <?php echo $esc($money($summary['recuperacion']['bruto'] ?? 0)); ?></td></tr>
    <tr><td>Total bruto</td><td><?php echo $esc($money($liq['total_bruto'] ?? 0)); ?></td><td>Total empresa</td><td><?php echo $esc($money($liq['total_empresa'] ?? 0)); ?></td></tr>
    <tr><td>Total gerencias</td><td><?php echo $esc($money($liq['total_gerencias'] ?? 0)); ?></td><td>Total directores</td><td><?php echo $esc($money($liq['total_directores'] ?? 0)); ?></td></tr>
    <tr><td>Total gerentes</td><td><?php echo $esc($money($liq['total_gerentes'] ?? 0)); ?></td><td>Total comerciales</td><td><?php echo $esc($money($liq['total_comerciales'] ?? 0)); ?></td></tr>
    <tr><td>Recoveries pendientes</td><td><?php echo (int) ($integrity['computed']['recoveries_pending'] ?? 0); ?></td><td>Pagos carrier pendientes</td><td><?php echo (int) ($integrity['computed']['pending_carrier_payments'] ?? 0); ?></td></tr>
    <tr><td>Gerente venta propia</td><td><?php echo $esc($money($liq['total_venta_propia_gerente'] ?? 0)); ?></td><td>Gerente equipo</td><td><?php echo $esc($money($liq['total_equipo_gerente'] ?? 0)); ?></td></tr>
  </table>

  <h2>3. Liquidacion por comercial</h2>
  <table>
    <tr>
      <th>Comercial</th>
      <th>Lineas</th>
      <th>Comisiones</th>
      <th>Recoveries</th>
      <th>Neto</th>
      <th>Empresa</th>
      <th>Director</th>
      <th>Gerente</th>
      <th>Gerente VP</th>
      <th>Gerente equipo</th>
      <th>Comercial</th>
      <th>Recoveries estado</th>
    </tr>
    <?php foreach ($byOwner as $row): ?>
      <tr>
        <td><?php echo $esc((string) ($row['owner'] ?? '')); ?></td>
        <td><?php echo (int) ($row['lineas'] ?? 0); ?></td>
        <td><?php echo (int) ($row['comisiones'] ?? 0); ?> / <?php echo $esc($money($row['bruto_comisiones'] ?? 0)); ?></td>
        <td><?php echo (int) ($row['recoveries'] ?? 0); ?> / <?php echo $esc($money($row['bruto_recoveries'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['neto'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['empresa'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['director'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['gerente'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['gerente_venta_propia'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['gerente_equipo'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['comercial'] ?? 0)); ?></td>
        <td><?php echo (int) ($row['recovery_pendientes'] ?? 0); ?> pend. / <?php echo (int) ($row['recovery_aplicadas'] ?? 0); ?> apl. / <?php echo (int) ($row['recovery_condonadas'] ?? 0); ?> cond.</td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h2>4. Detalle de contratos</h2>
  <table>
    <tr>
      <th>Contrato</th>
      <th>Cliente</th>
      <th>Servicio</th>
      <th>Tipo</th>
      <th>Comercial</th>
      <th>Gerencia</th>
      <th>Carrier</th>
      <th>Bruto</th>
      <th>Empresa</th>
      <th>Director</th>
      <th>Gerente</th>
      <th>Comercial</th>
      <th>Recovery</th>
      <th>Pago carrier</th>
    </tr>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><?php echo $esc((string) ($item['contrato_ref'] ?? '')); ?></td>
        <td><?php echo $esc((string) ($item['cliente_nombre'] ?? '')); ?></td>
        <td><?php echo $esc((string) ($serviceLabels[(string) ($item['servicio'] ?? '')] ?? ucfirst((string) ($item['servicio'] ?? '')))); ?></td>
        <td><?php echo $esc((string) ($item['tipo_linea'] ?? 'comision')); ?></td>
        <td><?php echo $esc((string) ($item['owner_nombre'] ?? '')); ?></td>
        <td><?php echo $esc((string) ($item['gerencia_nombre'] ?? '')); ?></td>
        <td><?php echo $esc((string) ($item['comercializadora_nombre'] ?? '')); ?></td>
        <td><?php echo $esc($money($item['ingreso_bruto'] ?? 0)); ?></td>
        <td><?php echo $esc($money($item['importe_empresa'] ?? 0)); ?></td>
        <td><?php echo $esc($money($item['importe_director'] ?? 0)); ?></td>
        <td><?php echo $esc($money($item['importe_gerente'] ?? 0)); ?></td>
        <td><?php echo $esc($money($item['importe_comercial'] ?? 0)); ?></td>
        <td><?php echo $esc(trim((string) ($item['recovery_status'] ?? '')) ?: '-'); ?></td>
        <td><?php echo $esc($yesNo((int) ($item['comision_pagada_comercializadora'] ?? 0) === 1)); ?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h2>5. Resumen por comercializadora</h2>
  <table>
    <tr>
      <th>Comercializadora</th>
      <th>Contratos</th>
      <th>Lineas</th>
      <th>Recoveries</th>
      <th>Neto</th>
      <th>Empresa</th>
      <th>Gerencia</th>
      <th>Comercial</th>
      <th>Pagos carrier pendientes</th>
      <th>Cuentas faltantes</th>
    </tr>
    <?php foreach ($byCarrier as $row): ?>
      <tr>
        <td><?php echo $esc((string) ($row['nombre'] ?? '')); ?></td>
        <td><?php echo (int) ($row['contracts_count'] ?? 0); ?></td>
        <td><?php echo (int) ($row['lineas'] ?? 0); ?></td>
        <td><?php echo (int) ($row['recoveries'] ?? 0); ?></td>
        <td><?php echo $esc($money($row['neto'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['empresa'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['gerencia'] ?? 0)); ?></td>
        <td><?php echo $esc($money($row['comercial'] ?? 0)); ?></td>
        <td><?php echo (int) ($row['pending_payment_count'] ?? 0); ?></td>
        <td><?php echo $esc((string) (($row['missing_accounts_list'] ?? '') !== '' ? $row['missing_accounts_list'] : 'Completo')); ?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h2>6. Resumen historico asistido</h2>
  <table>
    <tr><th>Eje</th><th>Contexto</th><th>Periodo anterior</th><th>Delta principal</th><th>Detalle</th></tr>
    <?php if (trim((string) ($historicalSummary['previous_period'] ?? '')) === ''): ?>
      <tr><td colspan="5">Sin liquidacion materializada anterior para comparar.</td></tr>
    <?php else: ?>
      <?php if (!empty($historicalSummary['top_owner'])): ?>
        <?php $row = (array) ($historicalSummary['top_owner'] ?? []); ?>
        <tr>
          <td>Comercial</td>
          <td><?php echo $esc((string) ($row['owner'] ?? '')); ?></td>
          <td><?php echo $esc((string) ($historicalSummary['previous_period'] ?? '')); ?></td>
          <td><?php echo $esc($money($row['delta_comercial'] ?? 0)); ?></td>
          <td>Neto <?php echo $esc($money($row['delta_neto'] ?? 0)); ?> · Recoveries <?php echo (int) ($row['delta_recoveries'] ?? 0); ?></td>
        </tr>
      <?php endif; ?>
      <?php if (!empty($historicalSummary['top_carrier'])): ?>
        <?php $row = (array) ($historicalSummary['top_carrier'] ?? []); ?>
        <tr>
          <td>Carrier</td>
          <td><?php echo $esc((string) ($row['nombre'] ?? '')); ?></td>
          <td><?php echo $esc((string) ($historicalSummary['previous_period'] ?? '')); ?></td>
          <td><?php echo $esc($money($row['delta_neto'] ?? 0)); ?></td>
          <td>Contracts <?php echo ((int) ($row['delta_contracts'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_contracts'] ?? 0); ?> · Recoveries <?php echo ((int) ($row['delta_recoveries'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_recoveries'] ?? 0); ?> · Pending carrier <?php echo ((int) ($row['delta_pending_payments'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_pending_payments'] ?? 0); ?></td>
        </tr>
      <?php endif; ?>
      <?php if (!empty($historicalSummary['top_account'])): ?>
        <?php $row = (array) ($historicalSummary['top_account'] ?? []); ?>
        <tr>
          <td>Cuenta</td>
          <td><?php echo $esc((string) ($row['cuenta'] ?? '')); ?></td>
          <td><?php echo $esc((string) ($historicalSummary['previous_period'] ?? '')); ?></td>
          <td><?php echo $esc($money($row['delta_balance'] ?? 0)); ?></td>
          <td>Líneas <?php echo ((int) ($row['delta_lines'] ?? 0) > 0 ? '+' : '') . (int) ($row['delta_lines'] ?? 0); ?></td>
        </tr>
      <?php endif; ?>
    <?php endif; ?>
  </table>

  <h2>7. Resoluciones de incidencia persistidas</h2>
  <table>
    <tr><th>Incidencia</th><th>Scope</th><th>Estado</th><th>Responsable/fecha</th><th>Contexto actual</th><th>Contexto anterior</th><th>Notas</th></tr>
    <?php if ($issueResolutionRows === []): ?>
      <tr><td colspan="7">Sin resoluciones persistidas en esta liquidación.</td></tr>
    <?php else: ?>
      <?php foreach ($issueResolutionRows as $row): ?>
        <tr>
          <td><?php echo $esc($row['issue_label'] !== '' ? $row['issue_label'] : $row['issue_code']); ?><?php if ($row['issue_code'] !== ''): ?> (<?php echo $esc($row['issue_code']); ?>)<?php endif; ?></td>
          <td><?php echo $esc($row['issue_scope'] !== '' ? $row['issue_scope'] : '-'); ?></td>
          <td><?php echo $esc($row['status'] !== '' ? ucfirst($row['status']) : 'Pendiente'); ?></td>
          <td><?php echo $esc(trim(($row['resolved_by_name'] !== '' ? $row['resolved_by_name'] : '-') . ($row['resolved_at'] !== '' ? ' · ' . $row['resolved_at'] : ''))); ?></td>
          <td><?php echo $esc(trim(((string) ($row['current_context']['label'] ?? '')) . (trim((string) ($row['current_context']['url'] ?? '')) !== '' ? ' · ' . (string) ($row['current_context']['url'] ?? '') : '')) ?: '-'); ?></td>
          <td><?php echo $esc(trim(((string) ($row['previous_context']['label'] ?? '')) . (trim((string) ($row['previous_context']['url'] ?? '')) !== '' ? ' · ' . (string) ($row['previous_context']['url'] ?? '') : '')) ?: '-'); ?></td>
          <td><?php echo $esc($row['notes'] !== '' ? $row['notes'] : '-'); ?></td>
        </tr>
      <?php endforeach; ?>
    <?php endif; ?>
  </table>

  <h2>8. Integridad y preview contable</h2>
  <table>
    <tr><th>Estado dataset</th><td class="<?php echo !empty($integrity['is_consistent']) ? 'ok' : 'bad'; ?>"><?php echo !empty($integrity['is_consistent']) ? 'Consistente' : 'Revisar'; ?></td><th>Cuadre asiento</th><td><?php echo $esc($money($integrity['differences']['asiento_difference'] ?? 0)); ?></td></tr>
    <tr><th>Debe</th><td><?php echo $esc($money($asientosPreview['summary']['total_debe'] ?? 0)); ?></td><th>Haber</th><td><?php echo $esc($money($asientosPreview['summary']['total_haber'] ?? 0)); ?></td></tr>
    <tr><th>Bloqueos</th><td colspan="3"><?php echo $esc($blockingMessages !== [] ? implode(' | ', $blockingMessages) : 'Sin bloqueos'); ?></td></tr>
    <tr><th>Avisos</th><td colspan="3"><?php echo $esc($warningMessages !== [] ? implode(' | ', $warningMessages) : 'Sin avisos operativos'); ?></td></tr>
  </table>

  <table>
    <tr><th>Cuenta</th><th>Debe</th><th>Haber</th><th>Lineas</th></tr>
    <?php foreach ((array) ($asientosPreview['by_account'] ?? []) as $account): ?>
      <tr>
        <td><?php echo $esc((string) ($account['cuenta'] ?? '')); ?></td>
        <td><?php echo $esc($money($account['debe'] ?? 0)); ?></td>
        <td><?php echo $esc($money($account['haber'] ?? 0)); ?></td>
        <td><?php echo (int) ($account['lines'] ?? 0); ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</body>
</html>
    <?php
    $html = (string) ob_get_clean();

    $dir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'energia';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'No se pudo crear carpeta de exportacion.'];
    }
    $safePeriodo = preg_replace('/[^0-9\-]/', '', (string) ($liq['periodo'] ?? 'periodo'));
    $filename = 'liquidacion_resumen_' . $safePeriodo . '_' . $liquidacionId . '.xls';
    $absPath = $dir . DIRECTORY_SEPARATOR . $filename;
    if (file_put_contents($absPath, $html) === false) {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $liquidacionId,
            'action_code' => 'export_liquidacion_resumen_xls',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'No se pudo escribir el resumen estructurado.',
        ]);
        return ['ok' => false, 'error' => 'No se pudo escribir el resumen estructurado.'];
    }

    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'export_liquidacion_resumen_xls',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'Resumen exportado: uploads/exports/energia/' . $filename,
    ]);

    return ['ok' => true, 'message' => 'Resumen exportado: uploads/exports/energia/' . $filename];
} catch (Throwable $e) {
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'export_liquidacion_resumen_xls',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => isset($preflight['metadata']['logic_version']) ? (string) $preflight['metadata']['logic_version'] : energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo exportar el resumen de la liquidacion: ' . $e->getMessage(),
    ]);
    error_log('[energia] export_liquidacion_resumen_xls: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo exportar el resumen de la liquidacion.'];
}
