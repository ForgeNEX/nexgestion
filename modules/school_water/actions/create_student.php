<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_alumnos.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$firstName = trim((string) ($_POST['first_name'] ?? ''));
$lastName = trim((string) ($_POST['last_name'] ?? ''));
$ageYears = (int) ($_POST['age_years'] ?? 0);
$categoryRaw = strtolower(trim((string) ($_POST['category'] ?? 'nino')));
$payerClientId = (int) ($_POST['payer_client_id'] ?? 0);
$staffUserId = (int) ($_POST['staff_user_id'] ?? 0);
$paymentStatusRaw = strtolower(trim((string) ($_POST['payment_status'] ?? 'pendiente')));
$monthlyFeeEur = (float) ($_POST['monthly_fee_eur'] ?? 0);
$contactRoleRaw = strtolower(trim((string) ($_POST['contact_role'] ?? 'tutor')));
$contactName = trim((string) ($_POST['contact_name'] ?? ''));
$contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
$contactEmail = trim((string) ($_POST['contact_email'] ?? ''));
$createdBy = (int) ($_SESSION['user_id'] ?? 0);

if ($firstName === '' || $lastName === '') {
    return ['ok' => false, 'error' => 'Nombre y apellidos son obligatorios.'];
}

$allowedCategory = ['bebe', 'nino', 'adolescente', 'adulto'];
$category = in_array($categoryRaw, $allowedCategory, true) ? $categoryRaw : 'nino';
$allowedPayment = ['pagado', 'pendiente', 'fallido'];
$paymentStatus = in_array($paymentStatusRaw, $allowedPayment, true) ? $paymentStatusRaw : 'pendiente';
$allowedRoles = ['padre', 'madre', 'tutor', 'propio', 'otro'];
$contactRole = in_array($contactRoleRaw, $allowedRoles, true) ? $contactRoleRaw : 'tutor';
$monthlyFeeCents = (int) max(0, round($monthlyFeeEur * 100));

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("
        INSERT INTO mod_water_students (
            payer_client_id, staff_user_id, first_name, last_name, age_years, category, payment_status, monthly_fee_cents, created_by_user_id, created_at, updated_at
        ) VALUES (
            :payer_client_id, :staff_user_id, :first_name, :last_name, :age_years, :category, :payment_status, :monthly_fee_cents, :created_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ");
    $stmt->execute([
        ':payer_client_id' => $payerClientId > 0 ? $payerClientId : null,
        ':staff_user_id' => $staffUserId > 0 ? $staffUserId : null,
        ':first_name' => mb_substr($firstName, 0, 120),
        ':last_name' => mb_substr($lastName, 0, 160),
        ':age_years' => $ageYears > 0 ? $ageYears : null,
        ':category' => $category,
        ':payment_status' => $paymentStatus,
        ':monthly_fee_cents' => $monthlyFeeCents,
        ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
    ]);
    $studentId = (int) $pdo->lastInsertId();

    if ($studentId > 0 && ($contactName !== '' || $contactPhone !== '' || $contactEmail !== '')) {
        $contactStmt = $pdo->prepare("
            INSERT INTO mod_water_student_contacts (student_id, role, contact_name, phone, email, is_primary, created_at, updated_at)
            VALUES (:student_id, :role, :contact_name, :phone, :email, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $contactStmt->execute([
            ':student_id' => $studentId,
            ':role' => $contactRole,
            ':contact_name' => $contactName !== '' ? mb_substr($contactName, 0, 160) : 'Tutor',
            ':phone' => $contactPhone !== '' ? mb_substr($contactPhone, 0, 60) : null,
            ':email' => $contactEmail !== '' ? mb_substr($contactEmail, 0, 190) : null,
        ]);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Alumno creado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('school_water create_student error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el alumno.'];
}
