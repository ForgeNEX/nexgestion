<?php
/**
 * NEX Obras · gob_seguimientos — Redacción de EMAIL con plantilla IA para un lead.
 * Genera asunto y cuerpo desde una plantilla parametrizada con los datos reales
 * del lead (tipo de proyecto, zona, presupuesto, clasificación, empresa de
 * gob_settings). Devuelve array {ok, asunto, cuerpo} → el router lo emite como
 * JSON (la vista lo pide por fetch con Accept: application/json).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id   = (int)($_POST['id'] ?? $_POST['lead_id'] ?? 0);
$lead = $id > 0 ? gob_fetch('gob_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];

$empresa  = (string)gob_setting_get('gob_empresa_nombre', 'nuestra empresa');
$telefono = (string)gob_setting_get('gob_empresa_telefono', '');
$emailEmp = (string)gob_setting_get('gob_empresa_email', '');
$agente   = gob_users_options()[(int)$lead['agente_id']] ?? gob_current_user_name();

// El sandbox no tiene ext-mbstring completa: solo minúsculas ASCII de la 1ª letra
$tipoLbl = gob_type_label($lead['tipo_proyecto']);
$tipoLbl = strtolower(substr($tipoLbl, 0, 1)) . substr($tipoLbl, 1);
$zona    = trim((string)($lead['zona'] ?? ''));
$presu   = (float)($lead['presupuesto_estimado'] ?? 0);
$nombrePila = trim(explode(' ', trim((string)$lead['nombre']))[0] ?? (string)$lead['nombre']);

// Plantilla según temperatura del lead (clasificación IA real)
$clas = (string)($lead['clasificacion'] ?? 'frio');
if ($clas === 'caliente') {
    $asunto = 'Tu proyecto de ' . $tipoLbl . ($zona !== '' ? ' en ' . $zona : '') . ' — propuesta de visita técnica';
    $gancho = 'Hemos revisado tu solicitud y nos encaja perfectamente: podemos hacerte una visita técnica esta misma semana para tomar medidas y cerrar un presupuesto detallado sin compromiso.';
} elseif ($clas === 'templado') {
    $asunto = 'Información sobre tu ' . $tipoLbl . ($zona !== '' ? ' en ' . $zona : '') . ' — ' . $empresa;
    $gancho = 'Nos gustaría contarte cómo trabajamos y resolver cualquier duda sobre plazos, calidades y presupuesto. Si te viene bien, te llamamos cuando prefieras.';
} else {
    $asunto = '¿Sigues pensando en tu ' . $tipoLbl . '? Estamos a tu disposición';
    $gancho = 'Sabemos que un proyecto así requiere madurarlo con calma. Cuando quieras retomarlo, estaremos encantados de asesorarte sin ningún compromiso.';
}

$lineas = [];
$lineas[] = 'Hola ' . $nombrePila . ',';
$lineas[] = '';
$lineas[] = 'Gracias por tu interés en ' . $empresa . ' para tu proyecto de ' . $tipoLbl . ($zona !== '' ? ' en la zona de ' . $zona : '') . '.';
$lineas[] = '';
$lineas[] = $gancho;
if ($presu > 0) {
    $lineas[] = '';
    $lineas[] = 'Sobre la referencia de ' . gob_money($presu) . ' que nos indicaste, prepararemos un presupuesto por partidas con precios consolidados de nuestros proveedores, para que veas exactamente en qué se invierte cada euro.';
}
$lineas[] = '';
$lineas[] = 'Puedes responder a este correo' . ($telefono !== '' ? ' o llamarnos al ' . $telefono : '') . ' y concretamos el siguiente paso.';
$lineas[] = '';
$lineas[] = 'Un saludo,';
$lineas[] = $agente;
$lineas[] = $empresa . ($emailEmp !== '' ? ' · ' . $emailEmp : '') . ($telefono !== '' ? ' · ' . $telefono : '');

gob_audit('crm', 'gob_leads', $id, 'email_ia', 'clasificacion', null, $clas);

return [
    'ok'     => true,
    'asunto' => $asunto,
    'cuerpo' => implode("\n", $lineas),
    'para'   => (string)($lead['email'] ?? ''),
];
