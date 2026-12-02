<?php
require_once __DIR__ . '/_guard.php';
$guard = voip_bridge_action_bootstrap(__FILE__, ['voip_panel.usar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$raw = trim((string) ($_GET['number'] ?? ''));
$number = voip_normalize_number($raw);
if ($number === '') {
    return ['ok' => false, 'error' => 'Numero invalido.'];
}

$candidates = [];
if (str_starts_with($number, '+')) {
    $candidates[] = $number;
    $candidates[] = ltrim($number, '+');
} else {
    $candidates[] = $number;
    $candidates[] = '+' . $number;
}
$candidates = array_values(array_unique($candidates));

$match = null;
try {
    $parts = implode(',', array_fill(0, count($candidates), '?'));

    $sqlClients = "SELECT id, name, phone, email FROM clients WHERE REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') IN ($parts) LIMIT 1";
    $stmt = $pdo->prepare($sqlClients);
    $stmt->execute($candidates);
    $client = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($client) {
        $match = ['entity_type' => 'client', 'entity_id' => (int) $client['id'], 'title' => (string) ($client['name'] ?? ''), 'phone' => (string) ($client['phone'] ?? ''), 'email' => (string) ($client['email'] ?? '')];
    }

    if (!$match) {
        $sqlPros = "SELECT id, name, phone, email FROM prospects WHERE REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') IN ($parts) LIMIT 1";
        $stmt = $pdo->prepare($sqlPros);
        $stmt->execute($candidates);
        $prospect = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($prospect) {
            $match = ['entity_type' => 'prospect', 'entity_id' => (int) $prospect['id'], 'title' => (string) ($prospect['name'] ?? ''), 'phone' => (string) ($prospect['phone'] ?? ''), 'email' => (string) ($prospect['email'] ?? '')];
        }
    }

    return ['ok' => true, 'error' => null, 'number' => $number, 'match' => $match];
} catch (Throwable $e) {
    error_log('voip lookup_number error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo resolver el numero.'];
}
