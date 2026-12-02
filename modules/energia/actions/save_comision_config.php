<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) { return $guard; }
require_once __DIR__ . '/_common.php';
if (!energia_table_exists($pdo, 'mod_energia_comisiones_config')) return ['ok' => false, 'error' => 'Actualiza el módulo para configurar comisiones.'];
$id = (int) ($_POST['id'] ?? 0);
$carrierId = (int) ($_POST['comercializadora_id'] ?? 0);
$tariffId = (int) ($_POST['tarifa_id'] ?? 0) ?: null;
$amount = round((float) ($_POST['importe_bruto_iberlux'] ?? 0), 2);
$notes = trim((string) ($_POST['notas'] ?? ''));
if ($carrierId <= 0 || $amount < 0) return ['ok' => false, 'error' => 'Selecciona comercializadora e introduce un importe válido.'];
try {
  $carrier = $pdo->prepare('SELECT id FROM mod_energia_comercializadoras WHERE id = ?'); $carrier->execute([$carrierId]);
  if (!$carrier->fetchColumn()) return ['ok' => false, 'error' => 'La comercializadora ya no está disponible.'];
  if ($tariffId) { $tariff = $pdo->prepare('SELECT id FROM mod_energia_tarifas WHERE id = ? AND comercializadora_id = ?'); $tariff->execute([$tariffId, $carrierId]); if (!$tariff->fetchColumn()) return ['ok' => false, 'error' => 'La tarifa no pertenece a la comercializadora seleccionada.']; }
  if ($id > 0) { $stmt = $pdo->prepare('UPDATE mod_energia_comisiones_config SET comercializadora_id=?, tarifa_id=?, importe_bruto_iberlux=?, notas=?, activa=? WHERE id=?'); $stmt->execute([$carrierId, $tariffId, $amount, $notes ?: null, isset($_POST['activa']) ? 1 : 0, $id]); }
  else { $stmt = $pdo->prepare('INSERT INTO mod_energia_comisiones_config (comercializadora_id, tarifa_id, importe_bruto_iberlux, notas, activa) VALUES (?, ?, ?, ?, ?)'); $stmt->execute([$carrierId, $tariffId, $amount, $notes ?: null, isset($_POST['activa']) ? 1 : 0]); }
  return ['ok' => true, 'message' => 'Configuración de comisión guardada.'];
} catch (Throwable $e) { error_log('[energia] save_comision_config: ' . $e->getMessage()); return ['ok' => false, 'error' => 'No se pudo guardar la configuración de comisión.']; }
