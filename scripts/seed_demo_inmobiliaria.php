<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

const DEMO_DOMAIN = 'demo-inmobiliaria.test';
const DEMO_SOURCE = 'Demo inmobiliaria';

function demo_datetime(int $offsetDays, string $time = '10:00:00'): string
{
    return (new DateTimeImmutable('today ' . $time))->modify(sprintf('%+d days', $offsetDays))->format('Y-m-d H:i:s');
}

function demo_reset(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        $pdo->exec("DELETE FROM mod_form_submissions WHERE source_label = '" . DEMO_SOURCE . "'");
        $pdo->exec("DELETE FROM mod_ticket_messages WHERE ticket_id IN (SELECT id FROM mod_tickets WHERE source = '" . DEMO_SOURCE . "')");
        $pdo->exec("DELETE FROM mod_tickets WHERE source = '" . DEMO_SOURCE . "'");
        $pdo->exec("DELETE FROM core_calendar_events WHERE context = 'demo_inmobiliaria'");
        $pdo->exec("DELETE FROM core_note_assignments WHERE note_id IN (SELECT id FROM core_notes WHERE source_type = 'demo_inmobiliaria')");
        $pdo->exec("DELETE FROM core_notes WHERE source_type = 'demo_inmobiliaria'");
        $pdo->exec("DELETE FROM task_assignments WHERE task_id IN (SELECT id FROM tasks WHERE source_type = 'demo_inmobiliaria')");
        $pdo->exec("DELETE FROM task_label_assignments WHERE task_id IN (SELECT id FROM tasks WHERE source_type = 'demo_inmobiliaria')");
        $pdo->exec("DELETE FROM tasks WHERE source_type = 'demo_inmobiliaria'");
        $pdo->exec("DELETE FROM prospect_label_assignments WHERE prospect_id IN (SELECT id FROM prospects WHERE source = '" . DEMO_SOURCE . "')");
        $pdo->exec("DELETE FROM prospects WHERE source = '" . DEMO_SOURCE . "'");
        $pdo->exec("DELETE FROM clients WHERE email LIKE '%@" . DEMO_DOMAIN . "'");
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

if (in_array('--reset', $argv, true)) {
    demo_reset($pdo);
    echo "Datos demo inmobiliaria eliminados.\n";
    exit(0);
}

demo_reset($pdo);

$actorId = (int) $pdo->query("SELECT id FROM users WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn();
if ($actorId <= 0) {
    throw new RuntimeException('No hay un usuario activo para asignar la actividad demo.');
}

$clients = [
    ['Lucía', 'Martín', 'Serrano', 'Calle Asunción 38, 2ºA', '41011', 'Sevilla', 'Sevilla', '600 101 201', 'lucia.martin', 'Compradora', 'Centro'],
    ['Javier', 'Ortega', 'Luna', 'Avenida de la Buhaira 12', '41018', 'Sevilla', 'Sevilla', '600 101 202', 'javier.ortega', 'Vendedor', 'Nervión'],
    ['Carmen', 'Ruiz', 'Molina', 'Calle San Jacinto 54', '41010', 'Sevilla', 'Sevilla', '600 101 203', 'carmen.ruiz', 'Compradora', 'Triana'],
    ['Álvaro', 'Campos', 'Vega', 'Calle Arroyo 18', '41008', 'Sevilla', 'Sevilla', '600 101 204', 'alvaro.campos', 'Inversor', 'Santa Justa'],
    ['Elena', 'Navarro', 'Gil', 'Calle Feria 91', '41003', 'Sevilla', 'Sevilla', '600 101 205', 'elena.navarro', 'Vendedora', 'Casco antiguo'],
    ['Daniel', 'Romero', 'Pardo', 'Calle Pagés del Corro 112', '41010', 'Sevilla', 'Sevilla', '600 101 206', 'daniel.romero', 'Comprador', 'Los Remedios'],
    ['Marta', 'Santos', 'León', 'Avenida República Argentina 24', '41011', 'Sevilla', 'Sevilla', '600 101 207', 'marta.santos', 'Compradora', 'Los Remedios'],
    ['Pablo', 'Vega', 'Jiménez', 'Calle Luis Montoto 77', '41018', 'Sevilla', 'Sevilla', '600 101 208', 'pablo.vega', 'Propietario', 'Nervión'],
    ['Ana', 'Morales', 'Ríos', 'Calle Pureza 16', '41010', 'Sevilla', 'Sevilla', '600 101 209', 'ana.morales', 'Compradora', 'Triana'],
    ['Hugo', 'Mendoza', 'Cano', 'Calle Torneo 43', '41002', 'Sevilla', 'Sevilla', '600 101 210', 'hugo.mendoza', 'Inversor', 'Centro'],
    ['Irene', 'Castro', 'Soler', 'Calle José Laguillo 8', '41003', 'Sevilla', 'Sevilla', '600 101 211', 'irene.castro', 'Vendedora', 'Santa Justa'],
    ['Sergio', 'Peña', 'Núñez', 'Avenida Kansas City 33', '41007', 'Sevilla', 'Sevilla', '600 101 212', 'sergio.pena', 'Comprador', 'Nervión'],
    ['Beatriz', 'Herrera', 'Díaz', 'Calle Betis 68', '41010', 'Sevilla', 'Sevilla', '600 101 213', 'beatriz.herrera', 'Compradora', 'Triana'],
    ['Raúl', 'Cabrera', 'Prieto', 'Calle San Luis 103', '41003', 'Sevilla', 'Sevilla', '600 101 214', 'raul.cabrera', 'Propietario', 'Macarena'],
    ['Patricia', 'Fuentes', 'Lara', 'Calle Virgen de Luján 29', '41011', 'Sevilla', 'Sevilla', '600 101 215', 'patricia.fuentes', 'Compradora', 'Los Remedios'],
    ['Marcos', 'Iglesias', 'Rey', 'Calle Recaredo 19', '41003', 'Sevilla', 'Sevilla', '600 101 216', 'marcos.iglesias', 'Vendedor', 'Centro'],
    ['Noelia', 'Blanco', 'Paz', 'Calle Alfarería 41', '41010', 'Sevilla', 'Sevilla', '600 101 217', 'noelia.blanco', 'Compradora', 'Triana'],
    ['Carlos', 'Vidal', 'Sáez', 'Calle San Vicente 56', '41002', 'Sevilla', 'Sevilla', '600 101 218', 'carlos.vidal', 'Inversor', 'Centro'],
    ['Rocío', 'Márquez', 'Bravo', 'Avenida Eduardo Dato 66', '41005', 'Sevilla', 'Sevilla', '600 101 219', 'rocio.marquez', 'Vendedora', 'Nervión'],
    ['Diego', 'Ramos', 'Soto', 'Calle Castilla 7', '41010', 'Sevilla', 'Sevilla', '600 101 220', 'diego.ramos', 'Comprador', 'Triana'],
];

$clientInsert = $pdo->prepare('INSERT INTO clients (name, first_name, last_name1, last_name2, client_type, lifecycle_stage, address, zip_code, city, province, country, phone, email, marketing_consent_status, marketing_consent_source, lead_status, lead_source, lead_notes, zona, created_at) VALUES (:name, :first_name, :last_name1, :last_name2, :client_type, :lifecycle_stage, :address, :zip_code, :city, :province, :country, :phone, :email, :consent, :consent_source, :lead_status, :lead_source, :lead_notes, :zona, :created_at)');
$clientIds = [];
foreach ($clients as $index => [$firstName, $lastName1, $lastName2, $address, $zipCode, $city, $province, $phone, $emailPrefix, $role, $zone]) {
    $name = "$firstName $lastName1 $lastName2";
    $clientInsert->execute([
        ':name' => $name, ':first_name' => $firstName, ':last_name1' => $lastName1, ':last_name2' => $lastName2,
        ':client_type' => 'persona', ':lifecycle_stage' => 'cliente', ':address' => $address, ':zip_code' => $zipCode,
        ':city' => $city, ':province' => $province, ':country' => 'España', ':phone' => $phone,
        ':email' => $emailPrefix . '@' . DEMO_DOMAIN, ':consent' => 'granted', ':consent_source' => DEMO_SOURCE,
        ':lead_status' => 'activo', ':lead_source' => DEMO_SOURCE, ':lead_notes' => "$role interesado en operaciones residenciales.",
        ':zona' => $zone, ':created_at' => demo_datetime(-40 + $index, '09:30:00'),
    ]);
    $clientIds[] = (int) $pdo->lastInsertId();
}

$prospects = [
    ['Claudia Roldán', 'claudia.roldan', '600 202 301', 'Web inmobiliaria', 'nuevo', 'Busca vivienda de 3 dormitorios en Triana.'],
    ['Tomás Aguilar', 'tomas.aguilar', '600 202 302', 'Idealista', 'contactado', 'Quiere valorar la venta de su piso en Nervión.'],
    ['Silvia Carmona', 'silvia.carmona', '600 202 303', 'Instagram', 'cualificado', 'Inversora para dos apartamentos de alquiler.'],
    ['Víctor Ferrer', 'victor.ferrer', '600 202 304', 'Referido', 'nuevo', 'Primera vivienda, necesita orientación hipotecaria.'],
    ['Natalia Lozano', 'natalia.lozano', '600 202 305', 'Formulario web', 'contactado', 'Solicita visita para chalet en Mairena del Aljarafe.'],
    ['Adrián Prieto', 'adrian.prieto', '600 202 306', 'Idealista', 'cualificado', 'Busca local comercial en el centro.'],
    ['Laura Valdés', 'laura.valdes', '600 202 307', 'Google Ads', 'nuevo', 'Interesada en ático con terraza.'],
    ['Miguel Rivas', 'miguel.rivas', '600 202 308', 'Referido', 'contactado', 'Tasación de vivienda heredada.'],
    ['Sonia Beltrán', 'sonia.beltran', '600 202 309', 'Web inmobiliaria', 'cualificado', 'Traslado por trabajo; compra rápida.'],
    ['Óscar Valero', 'oscar.valero', '600 202 310', 'Facebook', 'nuevo', 'Busca alquiler con opción a compra.'],
    ['Inés Pardo', 'ines.pardo', '600 202 311', 'Formulario web', 'contactado', 'Desea vender antes de septiembre.'],
    ['Gonzalo Montes', 'gonzalo.montes', '600 202 312', 'Idealista', 'cualificado', 'Interés en cartera de inversión.'],
];

$prospectInsert = $pdo->prepare('INSERT INTO prospects (name, first_name, last_name1, prospect_type, email, phone, city, province, source, status, notes, created_at) VALUES (:name, :first_name, :last_name1, :prospect_type, :email, :phone, :city, :province, :source, :status, :notes, :created_at)');
$prospectIds = [];
foreach ($prospects as $index => [$name, $emailPrefix, $phone, $source, $status, $notes]) {
    [$firstName, $lastName] = explode(' ', $name, 2);
    $prospectInsert->execute([
        ':name' => $name, ':first_name' => $firstName, ':last_name1' => $lastName, ':prospect_type' => 'persona',
        ':email' => $emailPrefix . '@' . DEMO_DOMAIN, ':phone' => $phone, ':city' => 'Sevilla', ':province' => 'Sevilla',
        ':source' => DEMO_SOURCE, ':status' => $status, ':notes' => $notes, ':created_at' => demo_datetime(-12 + $index, '11:15:00'),
    ]);
    $prospectIds[] = (int) $pdo->lastInsertId();
}

$prospectLabels = ['Visita pendiente' => '#2563EB', 'Alta prioridad' => '#DC2626', 'Inversión' => '#7C3AED', 'Vendedor' => '#059669'];
$prospectLabelIds = [];
foreach ($prospectLabels as $name => $color) {
    $stmt = $pdo->prepare('INSERT INTO prospect_labels (name, color) VALUES (:name, :color) ON DUPLICATE KEY UPDATE color = VALUES(color)');
    $stmt->execute([':name' => $name, ':color' => $color]);
    $prospectLabelIds[$name] = (int) $pdo->query('SELECT id FROM prospect_labels WHERE name = ' . $pdo->quote($name))->fetchColumn();
}
$labelAssign = $pdo->prepare('INSERT IGNORE INTO prospect_label_assignments (prospect_id, label_id) VALUES (:prospect_id, :label_id)');
foreach ($prospectIds as $index => $prospectId) {
    $labelAssign->execute([':prospect_id' => $prospectId, ':label_id' => $prospectLabelIds[$index % 3 === 0 ? 'Alta prioridad' : ($index % 3 === 1 ? 'Visita pendiente' : 'Inversión')]]);
}

$taskLabels = ['Visita' => '#2563EB', 'Captación' => '#059669', 'Documentación' => '#D97706', 'Seguimiento' => '#7C3AED'];
$taskLabelIds = [];
foreach ($taskLabels as $name => $color) {
    $stmt = $pdo->prepare('INSERT INTO task_labels (name, color) VALUES (:name, :color) ON DUPLICATE KEY UPDATE color = VALUES(color)');
    $stmt->execute([':name' => $name, ':color' => $color]);
    $taskLabelIds[$name] = (int) $pdo->query('SELECT id FROM task_labels WHERE name = ' . $pdo->quote($name))->fetchColumn();
}

$taskTitles = [
    'Confirmar visita al piso de Triana', 'Preparar dossier de valoración', 'Llamar tras la visita de Nervión', 'Revisar documentación de arras',
    'Enviar selección de viviendas con terraza', 'Solicitar nota simple del inmueble', 'Coordinar sesión de fotos profesional', 'Actualizar valoración de mercado',
    'Seguimiento de financiación hipotecaria', 'Preparar propuesta de compra', 'Confirmar llaves para visita del sábado', 'Revisar oferta recibida',
    'Enviar plano y memoria de calidades', 'Agendar firma de reserva', 'Contactar con propietario por contraoferta', 'Verificar certificado energético',
    'Preparar comparativa de zona', 'Llamar al interesado de Idealista', 'Actualizar ficha de inmueble', 'Enviar recordatorio de visita',
    'Cerrar documentación de compraventa', 'Revisar informe de tasación', 'Coordinar visita virtual', 'Seguimiento postventa',
];
$taskInsert = $pdo->prepare('INSERT INTO tasks (title, task_kind, description, status, priority, start_at, due_at, prospect_id, client_id, related_prospect_name, related_client_name, source_type, created_by_user_id, created_at, updated_at) VALUES (:title, :task_kind, :description, :status, :priority, :start_at, :due_at, :prospect_id, :client_id, :related_prospect_name, :related_client_name, :source_type, :created_by_user_id, :created_at, :updated_at)');
$taskAssign = $pdo->prepare('INSERT INTO task_assignments (task_id, user_id, assignment_source) VALUES (:task_id, :user_id, :assignment_source)');
$taskLabelAssign = $pdo->prepare('INSERT INTO task_label_assignments (task_id, label_id) VALUES (:task_id, :label_id)');
$taskIds = [];
foreach ($taskTitles as $index => $title) {
    $status = $index < 4 ? 'completada' : ($index < 17 ? 'pendiente' : 'en_progreso');
    $clientId = $index % 2 === 0 ? $clientIds[$index % count($clientIds)] : null;
    $prospectId = $clientId === null ? $prospectIds[$index % count($prospectIds)] : null;
    $start = demo_datetime(-2 + intdiv($index, 4), sprintf('%02d:00:00', 9 + ($index % 5)));
    $due = demo_datetime(-1 + intdiv($index, 4), sprintf('%02d:00:00', 11 + ($index % 5)));
    $taskInsert->execute([
        ':title' => $title, ':task_kind' => 'standard', ':description' => 'Actividad comercial de seguimiento para operación inmobiliaria.',
        ':status' => $status, ':priority' => $index % 5 === 0 ? 'alta' : ($index % 4 === 0 ? 'baja' : 'media'),
        ':start_at' => $start, ':due_at' => $due, ':prospect_id' => $prospectId, ':client_id' => $clientId,
        ':related_prospect_name' => null, ':related_client_name' => null, ':source_type' => 'demo_inmobiliaria',
        ':created_by_user_id' => $actorId, ':created_at' => demo_datetime(-8 + $index % 8, '08:30:00'), ':updated_at' => demo_datetime(-1 + $index % 3, '16:00:00'),
    ]);
    $taskId = (int) $pdo->lastInsertId();
    $taskIds[] = $taskId;
    $taskAssign->execute([':task_id' => $taskId, ':user_id' => $actorId, ':assignment_source' => 'manual']);
    $taskLabelAssign->execute([':task_id' => $taskId, ':label_id' => $taskLabelIds[array_keys($taskLabels)[$index % count($taskLabels)]]]);
}

$noteInsert = $pdo->prepare('INSERT INTO core_notes (title, content, category, source_type, source_module, source_ref, is_editable, client_id, prospect_id, task_id, created_by_user_id, created_at, updated_at) VALUES (:title, :content, :category, :source_type, NULL, :source_ref, 1, :client_id, :prospect_id, :task_id, :created_by_user_id, :created_at, :updated_at)');
for ($index = 0; $index < 16; $index++) {
    $isClient = $index % 2 === 0;
    $noteInsert->execute([
        ':title' => ['Seguimiento de operación', 'Resumen de visita', 'Acuerdo comercial', 'Valoración de inmueble'][$index % 4],
        ':content' => ['Cliente muy interesado; priorizar opciones con luz natural y terraza.', 'La visita ha transcurrido correctamente. Pendiente de confirmar segunda visita con la familia.', 'Se ha revisado el rango de precio y la documentación disponible.', 'Comparativa de viviendas preparada con datos actualizados de la zona.'][$index % 4],
        ':category' => $index % 3 === 0 ? 'Comercial' : 'Seguimiento', ':source_type' => 'demo_inmobiliaria', ':source_ref' => 'seed-20260719',
        ':client_id' => $isClient ? $clientIds[$index % count($clientIds)] : null,
        ':prospect_id' => $isClient ? null : $prospectIds[$index % count($prospectIds)],
        ':task_id' => $taskIds[$index], ':created_by_user_id' => $actorId,
        ':created_at' => demo_datetime(-6 + $index % 6, '15:10:00'), ':updated_at' => demo_datetime(-2 + $index % 2, '15:30:00'),
    ]);
}

$ticketSubjects = [
    'Consulta sobre disponibilidad en Triana', 'Solicitud de visita para piso en Nervión', 'Documentación pendiente de la vivienda',
    'Duda sobre gastos de comunidad', 'Quiero ajustar la hora de visita', 'Consulta sobre reserva del inmueble',
    'Información sobre financiación', 'Solicito valoración de mi vivienda', 'Plano actualizado del ático', 'Estado de mi oferta',
    'Consulta sobre plaza de garaje', 'Necesito una segunda visita', 'Pregunta sobre certificado energético', 'Seguimiento de firma de arras',
];
$ticketInsert = $pdo->prepare('INSERT INTO mod_tickets (client_id, created_by_user_id, guest_name, guest_email, guest_phone, subject, department, priority, status, source, created_at, updated_at) VALUES (:client_id, :created_by_user_id, :guest_name, :guest_email, :guest_phone, :subject, :department, :priority, :status, :source, :created_at, :updated_at)');
$ticketMessage = $pdo->prepare('INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at) VALUES (:ticket_id, :user_id, :message, :is_staff_reply, :created_at)');
foreach ($ticketSubjects as $index => $subject) {
    $clientIndex = $index % count($clients);
    $status = $index % 4 === 0 ? 'open' : ($index % 4 === 1 ? 'answered_customer' : ($index % 4 === 2 ? 'answered_staff' : 'closed'));
    $ticketInsert->execute([
        ':client_id' => $clientIds[$clientIndex], ':created_by_user_id' => $actorId, ':guest_name' => $clients[$clientIndex][0] . ' ' . $clients[$clientIndex][1],
        ':guest_email' => $clients[$clientIndex][8] . '@' . DEMO_DOMAIN, ':guest_phone' => $clients[$clientIndex][7], ':subject' => $subject,
        ':department' => $index % 3 === 0 ? 'Comercial' : 'Atención al cliente', ':priority' => $index % 5 === 0 ? 'high' : 'normal',
        ':status' => $status, ':source' => DEMO_SOURCE, ':created_at' => demo_datetime(-5 + $index % 5, '10:20:00'), ':updated_at' => demo_datetime(-1 + $index % 3, '12:15:00'),
    ]);
    $ticketId = (int) $pdo->lastInsertId();
    $ticketMessage->execute([':ticket_id' => $ticketId, ':user_id' => null, ':message' => 'Hola, me gustaría recibir más información y confirmar los siguientes pasos para esta operación.', ':is_staff_reply' => 0, ':created_at' => demo_datetime(-5 + $index % 5, '10:20:00')]);
    if ($status !== 'open') {
        $ticketMessage->execute([':ticket_id' => $ticketId, ':user_id' => $actorId, ':message' => 'Gracias por contactar. Hemos revisado tu solicitud y te responderemos con la información completa hoy mismo.', ':is_staff_reply' => 1, ':created_at' => demo_datetime(-4 + $index % 5, '11:05:00')]);
    }
}

$eventTitles = ['Visita piso Triana', 'Firma de reserva', 'Tasación vivienda Nervión', 'Llamada de seguimiento', 'Visita virtual con cliente', 'Reunión de captación', 'Entrega de llaves', 'Revisión de oferta', 'Visita ático Los Remedios', 'Firma de arras', 'Sesión de fotos inmueble', 'Presentación de cartera', 'Visita con familia', 'Cierre de operación'];
$eventInsert = $pdo->prepare('INSERT INTO core_calendar_events (event_type, title, description, location, start_at, end_at, all_day, color, icon, visibility_scope, status, notify_policy, meeting_channel, meeting_duration_minutes, client_id, prospect_id, owner_user_id, context, context_id, created_at, updated_at) VALUES (:event_type, :title, :description, :location, :start_at, :end_at, 0, :color, :icon, :visibility_scope, :status, :notify_policy, :meeting_channel, :duration, :client_id, :prospect_id, :owner_user_id, :context, :context_id, :created_at, :updated_at)');
foreach ($eventTitles as $index => $title) {
    $start = demo_datetime(-2 + intdiv($index, 3), sprintf('%02d:00:00', 9 + ($index % 4) * 2));
    $eventInsert->execute([
        ':event_type' => $index % 3 === 0 ? 'meeting' : 'event', ':title' => $title,
        ':description' => 'Actividad comercial de demo para seguimiento de operación inmobiliaria.', ':location' => $index % 2 === 0 ? 'Sevilla' : 'Videollamada',
        ':start_at' => $start, ':end_at' => (new DateTimeImmutable($start))->modify('+60 minutes')->format('Y-m-d H:i:s'),
        ':color' => ['indigo', 'emerald', 'amber', 'rose'][$index % 4], ':icon' => $index % 2 === 0 ? 'house' : 'phone',
        ':visibility_scope' => 'shared', ':status' => 'active', ':notify_policy' => 'staff_and_clients', ':meeting_channel' => $index % 2 === 0 ? null : 'video', ':duration' => 60,
        ':client_id' => $index % 2 === 0 ? $clientIds[$index % count($clientIds)] : null,
        ':prospect_id' => $index % 2 === 0 ? null : $prospectIds[$index % count($prospectIds)], ':owner_user_id' => $actorId,
        ':context' => 'demo_inmobiliaria', ':context_id' => $index + 1, ':created_at' => demo_datetime(-4 + $index % 4, '08:00:00'), ':updated_at' => demo_datetime(-1, '18:00:00'),
    ]);
}

$form = $pdo->query("SELECT id FROM mod_forms WHERE status = 'published' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if ($form !== false) {
    $version = $pdo->prepare('SELECT * FROM mod_form_versions WHERE form_id = :form_id AND is_published = 1 ORDER BY id DESC LIMIT 1');
    $version->execute([':form_id' => $form['id']]);
    $version = $version->fetch(PDO::FETCH_ASSOC);
    $link = $pdo->prepare("SELECT * FROM mod_form_public_links WHERE form_id = :form_id AND status = 'active' ORDER BY id DESC LIMIT 1");
    $link->execute([':form_id' => $form['id']]);
    $link = $link->fetch(PDO::FETCH_ASSOC);
    if (is_array($version) && is_array($link)) {
        $schema = (string) $version['schema_json'];
        $submissionInsert = $pdo->prepare('INSERT INTO mod_form_submissions (form_id, form_version_id, public_link_id, schema_snapshot_json, answers_json, summary_json, submitter_name, submitter_email, submitter_phone, client_id, prospect_id, assigned_user_id, relation_status, source_label, referrer_url, landing_url, user_agent, ip_hash, status, submitted_at, updated_at) VALUES (:form_id, :form_version_id, :public_link_id, :schema_snapshot_json, :answers_json, :summary_json, :submitter_name, :submitter_email, :submitter_phone, :client_id, :prospect_id, :assigned_user_id, :relation_status, :source_label, :referrer_url, :landing_url, :user_agent, :ip_hash, :status, :submitted_at, :updated_at)');
        for ($index = 0; $index < 10; $index++) {
            $prospect = $prospects[$index];
            $answers = ['f_name' => $prospect[0], 'f_email' => $prospect[1] . '@' . DEMO_DOMAIN, 'f_phone' => $prospect[2], 'f_message' => $prospect[5]];
            $summary = ['name' => $prospect[0], 'email' => $answers['f_email'], 'phone' => $prospect[2]];
            $submissionInsert->execute([
                ':form_id' => $form['id'], ':form_version_id' => $version['id'], ':public_link_id' => $link['id'], ':schema_snapshot_json' => $schema,
                ':answers_json' => json_encode($answers, JSON_UNESCAPED_UNICODE), ':summary_json' => json_encode($summary, JSON_UNESCAPED_UNICODE),
                ':submitter_name' => $prospect[0], ':submitter_email' => $answers['f_email'], ':submitter_phone' => $prospect[2],
                ':client_id' => null, ':prospect_id' => $prospectIds[$index], ':assigned_user_id' => $actorId, ':relation_status' => 'matched_prospect',
                ':source_label' => DEMO_SOURCE, ':referrer_url' => 'https://inmobiliaria.demo/contacto', ':landing_url' => 'https://inmobiliaria.demo/contacto',
                ':user_agent' => 'Demo mobile capture', ':ip_hash' => hash('sha256', 'demo-inmobiliaria-' . $index),
                ':status' => $index < 4 ? 'received' : ($index < 7 ? 'in_progress' : 'resolved'),
                ':submitted_at' => demo_datetime(-4 + $index % 4, sprintf('%02d:20:00', 9 + $index % 5)), ':updated_at' => demo_datetime(-1 + $index % 3, '17:00:00'),
            ]);
        }
    }
}

echo sprintf("Datos demo inmobiliaria creados: %d clientes, %d prospectos, %d tareas, 14 tickets, 16 notas, 14 eventos y 10 formularios.\n", count($clientIds), count($prospectIds), count($taskIds));
