<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$__mailerPath = __DIR__ . '/../../../src/Mail/smtp_mailer.php';
if (is_file($__mailerPath)) {
    require_once $__mailerPath;
}
require_once __DIR__ . '/../../../src/Mail/system_mail_template.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$id      = (int)($_POST['id'] ?? $_POST['proveedor_id'] ?? 0);
$asunto  = trim($_POST['asunto'] ?? '');
$cuerpo  = trim($_POST['cuerpo'] ?? '');

if ($id <= 0)      return ['ok' => false, 'error' => 'ID no válido.'];
if ($asunto === '') return ['ok' => false, 'error' => 'El asunto es obligatorio.'];
if ($cuerpo === '') return ['ok' => false, 'error' => 'El cuerpo del mensaje es obligatorio.'];

try {
    $st = $pdo->prepare('SELECT email, nombre FROM prov_proveedores WHERE id = ?');
    $st->execute([$id]);
    $prov = $st->fetch(PDO::FETCH_ASSOC);
    if (!$prov || empty($prov['email'])) return ['ok' => false, 'error' => 'El proveedor no tiene email registrado.'];

    if (!function_exists('smtp_mailer_transactional_send')) {
        // Runtime de correo del core no disponible: no fingimos el envío.
        // Dejamos constancia del intento como nota interna del proveedor.
        try {
            $pdo->prepare('INSERT INTO prov_notas (proveedor_id, nota, usuario_id) VALUES (?,?,?)')
                ->execute([
                    $id,
                    '[EMAIL NO ENVIADO — runtime de correo no disponible] Para: ' . $prov['email'] . ' · Asunto: ' . mb_substr($asunto, 0, 150),
                    ((int)($GLOBALS['current_user_id'] ?? 0) ?: null),
                ]);
        } catch (Throwable $__e) {}
        return ['ok' => false, 'error' => 'El sistema de correo del CRM no está disponible: el email NO se ha enviado. Se ha registrado el intento como nota interna.'];
    }

    $html = system_mail_render($pdo, [
        'eyebrow' => 'Proveedores',
        'title' => $asunto,
        'lead' => 'Has recibido un mensaje de ' . APP_NAME . '.',
        'accent' => '#0f766e',
        'accent_soft' => '#f0fdfa',
        'summary_rows' => [['label' => 'Proveedor', 'value' => (string) ($prov['nombre'] ?? 'Proveedor')]],
        'sections' => [[
            'title' => 'Mensaje',
            'content_html' => '<div style="white-space:pre-wrap;">' . system_mail_escape($cuerpo) . '</div>',
        ]],
        'footer_text' => 'Este mensaje ha sido enviado desde el CRM.',
    ]);
    $sent = smtp_mailer_transactional_send(
        $pdo,
        (string) $prov['email'],
        $asunto,
        $cuerpo,
        $html,
        trim((string) ($prov['nombre'] ?? '')) ?: null
    );
    if (!($sent['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($sent['error'] ?? 'No se pudo enviar el email.')];
    }

    // Registrar el envío como nota interna para trazabilidad
    try {
        $pdo->prepare('INSERT INTO prov_notas (proveedor_id, nota, usuario_id) VALUES (?,?,?)')
            ->execute([
                $id,
                '[EMAIL ACEPTADO POR SMTP] Para: ' . $prov['email'] . ' · Asunto: ' . mb_substr($asunto, 0, 150),
                ((int)($GLOBALS['current_user_id'] ?? 0) ?: null),
            ]);
    } catch (Throwable $__e) {}

    return ['ok' => true, 'message' => 'Email aceptado por SMTP para ' . $prov['email']];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al enviar el email.'];
}
