<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';

$manager = new \App\Booking\BookingProfileManager($pdo);

try {
    $manager->saveSettings([
        'profile' => (string) ($_POST['profile'] ?? 'generic'),
    ]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo guardar el perfil de booking.'];
}
