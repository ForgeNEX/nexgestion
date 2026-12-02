<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · generar plantilla imprimible del documento normativo
 * (cs_pdf_shell). GET/POST: type + client_id (opcional) + policy_id (opcional).
 * Plantillas serias es-ES por tipo: cuestionario de necesidades, documento de
 * adecuación (IDD), consentimiento RGPD con texto legal estándar, esqueleto
 * IPID/DIP, declaración de salud, contrato de mediación… con los datos reales
 * del cliente/póliza cuando se facilitan. Emite el body y termina (no-array).
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

cs_require('ver');

$src  = $_POST + $_GET;
$type = (string)($src['type'] ?? '');
if (!isset(cs_compliance_types()[$type])) $type = 'otros';

$client = ($cid = (int)($src['client_id'] ?? 0)) > 0 ? cs_fetch('cs_clients', $cid, true) : null;
$policy = ($pid = (int)($src['policy_id'] ?? 0)) > 0 ? cs_fetch('cs_polizas', $pid, true) : null;
$agent  = $client && $client['agent_id'] ? cs_fetch('cs_agents', (int)$client['agent_id'], true) : null;

$brand = cs_setting_get('brand_name', 'NEXGestión Correduría');
$addr  = cs_setting_get('brand_address', '');
$dgsfp = cs_setting_get('dgsfp_registration', '');
$label = cs_compliance_types()[$type];
$hoy   = cs_date_es(date('Y-m-d'));

// ── Piezas reutilizables ─────────────────────────────────────────────────────
$blank = fn(int $w = 220) => '<span style="display:inline-block;border-bottom:1px dotted #94a3b8;min-width:' . $w . 'px">&nbsp;</span>';
$check = '<span style="display:inline-block;width:9px;height:9px;border:1.2px solid #475569;border-radius:2px;margin-right:6px;vertical-align:middle"></span>';
$v     = fn($x, int $w = 220) => ($x !== null && $x !== '') ? '<strong>' . s((string)$x) . '</strong>' : $blank($w);

$clientName = $client ? cs_client_name($client) : null;
$clientAddr = $client ? trim(implode(', ', array_filter([(string)$client['address'], (string)$client['postal_code'] . ' ' . (string)$client['city'], (string)$client['province']]))) : null;

$kv = '<div class="kv">'
    . '<p><b>Mediador</b> ' . s($brand) . '</p>'
    . '<p><b>Nº registro DGSFP</b> ' . ($dgsfp !== '' ? s($dgsfp) : $blank(140)) . '</p>'
    . '<p><b>Cliente</b> ' . $v($clientName) . '</p>'
    . '<p><b>NIF/NIE/CIF</b> ' . $v($client['nif'] ?? null, 140) . '</p>'
    . '<p><b>Domicilio</b> ' . $v($clientAddr ?: null, 280) . '</p>'
    . '<p><b>Agente</b> ' . $v($agent ? cs_agent_name($agent) : null, 160) . '</p>';
if ($policy) {
    $kv .= '<p><b>Póliza</b> <strong>' . s($policy['policy_number']) . '</strong> · ' . s(cs_type_label($policy['insurance_type'])) . '</p>'
         . '<p><b>Aseguradora</b> ' . $v($policy['company_name_cache'], 160) . '</p>';
}
$kv .= '<p><b>Fecha</b> ' . s($hoy) . '</p><p><b>Documento</b> ' . s($label) . '</p></div>';

$firma = '<div class="section-title">Firma y conformidad</div>
  <table><thead><tr><th style="width:50%">El cliente / tomador</th><th>Por la correduría</th></tr></thead>
  <tbody><tr>
    <td style="height:70px;vertical-align:bottom">Fdo.: ' . $v($clientName, 180) . '<br>Fecha: ' . $blank(100) . '</td>
    <td style="height:70px;vertical-align:bottom">Fdo.: ' . $v($agent ? cs_agent_name($agent) : null, 180) . '<br>' . s($brand) . '</td>
  </tr></tbody></table>';

$sec  = fn(string $t) => '<div class="section-title">' . s($t) . '</div>';
$p    = fn(string $t) => '<p style="font-size:10.2px;color:#334155;line-height:1.55;margin:4px 0;text-align:justify">' . $t . '</p>';
$qrow = function (array $qs) use ($check): string {
    $h = '<table><tbody>';
    foreach ($qs as $q) {
        $h .= '<tr><td style="width:70%">' . s($q) . '</td><td style="white-space:nowrap">' . $check . 'Sí &nbsp;&nbsp;' . $check . 'No</td></tr>';
    }
    return $h . '</tbody></table>';
};

// ── Cuerpo por tipo de documento ─────────────────────────────────────────────
switch ($type) {

    case 'cuestionario_necesidades':
        $body = $kv
            . $p('De conformidad con el artículo 175 del Real Decreto-ley 3/2020 (distribución de seguros, IDD), antes de la celebración del contrato el distribuidor debe determinar, con base en la información obtenida del cliente, sus <strong>exigencias y necesidades</strong>. Este cuestionario documenta dicho análisis.')
            . $sec('1 · Situación personal y familiar')
            . '<table><tbody>'
            . '<tr><td style="width:35%;font-weight:600;color:#475569">Situación laboral / actividad</td><td>' . $v($client['occupation'] ?? null, 300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Fecha de nacimiento</td><td>' . $v(isset($client['birth_date']) && $client['birth_date'] ? cs_date_es($client['birth_date']) : null, 160) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Unidad familiar / personas a cargo</td><td>' . $blank(300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Nivel de ingresos aproximado</td><td>' . $blank(300) . '</td></tr>'
            . '</tbody></table>'
            . $sec('2 · Situación aseguradora actual')
            . $qrow([
                '¿Dispone actualmente de pólizas en vigor para el riesgo objeto de este análisis?',
                '¿Ha tenido siniestros en los últimos 3 años relacionados con este riesgo?',
                '¿Alguna aseguradora le ha denegado o anulado una póliza?',
              ])
            . '<p style="font-size:10.2px;color:#475569;margin:4px 0">Pólizas en vigor (compañía, ramo, capital, vencimiento): ' . $blank(340) . '</p>'
            . $sec('3 · Necesidades y objetivos de cobertura')
            . '<table><tbody>'
            . '<tr><td style="width:35%;font-weight:600;color:#475569">Riesgo a cubrir</td><td>' . $v($policy ? cs_type_label($policy['insurance_type']) : null, 300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Bien / interés asegurable</td><td>' . $v($policy['insured_object'] ?? null, 300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Capital orientativo deseado</td><td>' . $v(isset($policy['insured_capital']) && $policy['insured_capital'] !== null ? cs_money($policy['insured_capital']) : null, 160) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Coberturas imprescindibles</td><td>' . $blank(300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Presupuesto anual orientativo</td><td>' . $blank(160) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Preferencia de franquicia</td><td>' . $check . 'Sin franquicia &nbsp;&nbsp;' . $check . 'Franquicia a cambio de menor prima</td></tr>'
            . '</tbody></table>'
            . $sec('4 · Evaluación del mediador')
            . $p('Analizadas las respuestas anteriores, el mediador identifica las siguientes exigencias y necesidades del cliente:')
            . '<p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p>'
            . $sec('5 · Declaración del cliente')
            . $p('El cliente declara que la información facilitada es veraz y completa, y que ha sido informado de que este análisis se realiza con carácter previo a cualquier recomendación o propuesta de seguro.')
            . $firma;
        break;

    case 'documento_adecuacion':
        $body = $kv
            . $p('Documento de adecuación emitido en cumplimiento del artículo 175 del Real Decreto-ley 3/2020, por el que el distribuidor de seguros especifica, a partir de las exigencias y necesidades manifestadas por el cliente, los motivos por los que el producto recomendado resulta adecuado.')
            . $sec('1 · Exigencias y necesidades identificadas')
            . $p('Según el cuestionario de necesidades cumplimentado' . ($clientName ? ' por <strong>' . s($clientName) . '</strong>' : '') . ', el cliente precisa cobertura para: ' . ($policy ? '<strong>' . s(cs_type_label($policy['insurance_type'])) . ($policy['insured_object'] ? ' — ' . s((string)$policy['insured_object']) : '') . '</strong>' : $blank(320)) . '.')
            . $sec('2 · Producto recomendado')
            . '<table><tbody>'
            . '<tr><td style="width:35%;font-weight:600;color:#475569">Producto / póliza</td><td>' . $v($policy['policy_number'] ?? null, 220) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Aseguradora</td><td>' . $v($policy['company_name_cache'] ?? null, 220) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Prima anual</td><td>' . $v(isset($policy['premium_annual']) && $policy['premium_annual'] !== null ? cs_money($policy['premium_annual']) : null, 140) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Capital asegurado</td><td>' . $v(isset($policy['insured_capital']) && $policy['insured_capital'] !== null ? cs_money($policy['insured_capital']) : null, 140) . '</td></tr>'
            . '</tbody></table>'
            . $sec('3 · Motivación de la adecuación')
            . $p('El producto indicado se considera adecuado a las exigencias y necesidades del cliente por los siguientes motivos:')
            . '<p style="margin:2px 0">1. ' . $blank(650) . '</p><p style="margin:2px 0">2. ' . $blank(650) . '</p><p style="margin:2px 0">3. ' . $blank(650) . '</p>'
            . $sec('4 · Advertencias')
            . $p('La recomendación se basa exclusivamente en la información facilitada por el cliente. Cualquier omisión o inexactitud puede afectar a la adecuación del producto. El cliente ha recibido, con carácter previo, el documento de información del producto (IPID/DIP) y las condiciones generales.')
            . $firma;
        break;

    case 'consentimiento_rgpd':
        $body = $kv
            . $sec('Información sobre protección de datos')
            . $p('En cumplimiento del Reglamento (UE) 2016/679 del Parlamento Europeo y del Consejo, de 27 de abril de 2016 (RGPD), y de la Ley Orgánica 3/2018, de 5 de diciembre, de Protección de Datos Personales y garantía de los derechos digitales (LOPDGDD), le informamos del tratamiento de sus datos personales:')
            . '<table><tbody>'
            . '<tr><td style="width:28%;font-weight:600;color:#475569">Responsable</td><td>' . s($brand) . ($addr !== '' ? ' · ' . s($addr) : '') . ($dgsfp !== '' ? ' · Nº registro DGSFP ' . s($dgsfp) : '') . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Finalidades</td><td>Mediación de seguros: análisis de necesidades, presentación de propuestas, gestión y ejecución de los contratos de seguro, tramitación de siniestros y cumplimiento de obligaciones legales del mediador.</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Legitimación</td><td>Ejecución del contrato de mediación y consentimiento del interesado (art. 6.1.a y 6.1.b RGPD); obligaciones legales (art. 6.1.c RGPD).</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Destinatarios</td><td>Entidades aseguradoras con las que se soliciten proyectos o se formalicen pólizas, y organismos públicos cuando exista obligación legal (DGSFP, SEPBLAC, AEAT).</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Conservación</td><td>Durante la vigencia de la relación y los plazos legales de prescripción aplicables.</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Derechos</td><td>Acceso, rectificación, supresión, oposición, limitación del tratamiento y portabilidad, dirigiéndose por escrito al responsable. Puede reclamar ante la Agencia Española de Protección de Datos (www.aepd.es).</td></tr>'
            . '</tbody></table>'
            . $sec('Consentimientos')
            . '<p style="font-size:10.2px;color:#334155;margin:5px 0">' . $check . ' <strong>Consiento</strong> el tratamiento de mis datos personales para las finalidades de mediación de seguros descritas.</p>'
            . '<p style="font-size:10.2px;color:#334155;margin:5px 0">' . $check . ' <strong>Consiento</strong> el tratamiento de datos de salud cuando resulte imprescindible para la contratación de seguros de vida, salud o decesos (art. 9.2.a RGPD).</p>'
            . '<p style="font-size:10.2px;color:#334155;margin:5px 0">' . $check . ' <strong>Consiento</strong> la recepción de comunicaciones comerciales sobre productos y servicios de la correduría (opcional; puede retirarse en cualquier momento).</p>'
            . $p('El consentimiento puede retirarse en cualquier momento sin que ello afecte a la licitud del tratamiento previo a su retirada.')
            . $firma;
        break;

    case 'ipid':
    case 'dip':
        $tit = $type === 'ipid'
            ? 'Documento de información sobre el producto de seguro (IPID)'
            : 'Documento de información previa (DIP)';
        $body = $kv
            . $p('<strong>' . s($tit) . '</strong> — Reglamento de Ejecución (UE) 2017/1469. Este documento ofrece un resumen de las principales coberturas y exclusiones; la información precontractual y contractual completa figura en las condiciones generales y particulares de la póliza.')
            . '<table><tbody>'
            . '<tr><td style="width:30%;font-weight:600;color:#475569">Producto</td><td>' . $v($policy ? cs_type_label($policy['insurance_type']) . ($policy['insurance_ramo'] ? ' · ' . $policy['insurance_ramo'] : '') : null, 280) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Entidad aseguradora</td><td>' . $v($policy['company_name_cache'] ?? null, 280) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Nº de póliza (si emitida)</td><td>' . $v($policy['policy_number'] ?? null, 200) . '</td></tr>'
            . '</tbody></table>'
            . $sec('¿En qué consiste este tipo de seguro?')
            . '<p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p>'
            . $sec('✓ ¿Qué se asegura?')
            . '<p style="margin:2px 0;color:#059669">✔ ' . $blank(640) . '</p><p style="margin:2px 0;color:#059669">✔ ' . $blank(640) . '</p><p style="margin:2px 0;color:#059669">✔ ' . $blank(640) . '</p>'
            . $sec('✗ ¿Qué no está asegurado?')
            . '<p style="margin:2px 0;color:#dc2626">✘ ' . $blank(640) . '</p><p style="margin:2px 0;color:#dc2626">✘ ' . $blank(640) . '</p>'
            . $sec('⚠ ¿Existen restricciones en lo que respecta a la cobertura?')
            . '<p style="margin:2px 0;color:#d97706">! ' . $blank(640) . '</p><p style="margin:2px 0;color:#d97706">! ' . $blank(640) . '</p>'
            . $sec('¿Dónde estoy cubierto?')
            . '<p style="margin:2px 0">' . $check . 'España &nbsp;&nbsp;' . $check . 'Unión Europea &nbsp;&nbsp;' . $check . 'Todo el mundo &nbsp;&nbsp; Otras: ' . $blank(200) . '</p>'
            . $sec('¿Cuáles son mis obligaciones?')
            . $p('Declarar el riesgo con veracidad, comunicar agravaciones y variaciones, pagar la prima en las condiciones pactadas y comunicar los siniestros en el plazo previsto.')
            . $sec('¿Cuándo y cómo tengo que efectuar los pagos?')
            . '<p style="margin:2px 0">Forma de pago: ' . $v($policy['payment_method'] ?? null, 160) . ' · Periodicidad: ' . $v($policy['payment_frequency'] ?? null, 120) . ' · Prima: ' . $v(isset($policy['premium_annual']) && $policy['premium_annual'] !== null ? cs_money($policy['premium_annual']) : null, 120) . '</p>'
            . $sec('¿Cuándo comienza y finaliza la cobertura?')
            . '<p style="margin:2px 0">Efecto: ' . $v(isset($policy['start_date']) && $policy['start_date'] ? cs_date_es($policy['start_date']) : null, 120) . ' · Vencimiento: ' . $v(isset($policy['end_date']) && $policy['end_date'] ? cs_date_es($policy['end_date']) : null, 120) . ' · Renovación tácita salvo denuncia en los plazos legales.</p>'
            . $sec('¿Cómo puedo rescindir el contrato?')
            . $p('Mediante comunicación escrita a la aseguradora con al menos un mes de antelación al vencimiento (tomador) conforme al art. 22 de la Ley 50/1980, de Contrato de Seguro.');
        break;

    case 'declaracion_salud':
        $body = $kv
            . $p('Declaración de salud del asegurado con carácter previo a la contratación. Conforme al art. 10 de la Ley 50/1980, de Contrato de Seguro, el tomador tiene el deber de declarar todas las circunstancias por él conocidas que puedan influir en la valoración del riesgo.')
            . $sec('Cuestionario de salud')
            . $qrow([
                '¿Se encuentra actualmente en tratamiento médico o farmacológico?',
                '¿Ha sido hospitalizado o intervenido quirúrgicamente en los últimos 5 años?',
                '¿Padece o ha padecido enfermedad cardiovascular, oncológica, metabólica o crónica?',
                '¿Tiene pendiente alguna prueba diagnóstica o intervención?',
                '¿Es fumador/a?',
                '¿Practica deportes de riesgo?',
              ])
            . '<p style="font-size:10.2px;color:#475569;margin-top:6px">Detalle de respuestas afirmativas: ' . $blank(400) . '</p>'
            . '<p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p>'
            . $sec('Datos biométricos')
            . '<p style="margin:2px 0">Estatura: ' . $blank(80) . ' cm &nbsp;&nbsp; Peso: ' . $blank(80) . ' kg &nbsp;&nbsp; Profesión: ' . $v($client['occupation'] ?? null, 220) . '</p>'
            . $p('El asegurado declara que las respuestas son veraces y completas, y autoriza el tratamiento de sus datos de salud con la única finalidad de valorar el riesgo (art. 9.2.a RGPD).')
            . $firma;
        break;

    case 'cuestionario_previo':
        $body = $kv
            . $p('Cuestionario previo a la contratación (art. 10 de la Ley 50/1980, de Contrato de Seguro): declaración del riesgo por el tomador según el cuestionario sometido por la entidad.')
            . $sec('Declaración del riesgo')
            . '<table><tbody>'
            . '<tr><td style="width:35%;font-weight:600;color:#475569">Riesgo / bien a asegurar</td><td>' . $v($policy['insured_object'] ?? null, 300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Ubicación / ámbito</td><td>' . $v($clientAddr ?: null, 300) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Valor estimado</td><td>' . $blank(180) . '</td></tr>'
            . '<tr><td style="font-weight:600;color:#475569">Medidas de protección existentes</td><td>' . $blank(300) . '</td></tr>'
            . '</tbody></table>'
            . $sec('Antecedentes')
            . $qrow([
                '¿Ha sufrido siniestros relacionados con este riesgo en los últimos 3 años?',
                '¿Tiene o ha tenido asegurado este riesgo con otra entidad?',
                '¿Le ha sido rehusada o anulada alguna póliza sobre este riesgo?',
              ])
            . '<p style="font-size:10.2px;color:#475569;margin-top:6px">Observaciones: ' . $blank(420) . '</p>'
            . $p('El tomador declara que los datos consignados son exactos y completos, quedando informado de que la reserva o inexactitud puede liberar a la aseguradora conforme al art. 10 LCS.')
            . $firma;
        break;

    case 'contrato_mediacion':
        $body = $kv
            . $p('Carta de condiciones / contrato de mediación conforme a los artículos 156 y siguientes del Real Decreto-ley 3/2020. ' . s($brand) . ($dgsfp !== '' ? ', inscrita en el registro administrativo de la DGSFP con la clave <strong>' . s($dgsfp) . '</strong>,' : ',') . ' actúa como <strong>correduría de seguros</strong>, ofreciendo asesoramiento independiente basado en un análisis objetivo y personalizado.')
            . $sec('1 · Objeto')
            . $p('El cliente encarga a la correduría la mediación de sus riesgos y pólizas de seguro, incluyendo el análisis de necesidades, la solicitud de proyectos a distintas aseguradoras, la asistencia durante la vigencia de los contratos y el apoyo en la tramitación de siniestros.')
            . $sec('2 · Independencia y remuneración')
            . $p('La correduría no mantiene vínculos contractuales de exclusividad con entidades aseguradoras. Su remuneración consiste en las comisiones incluidas en la prima, sin coste adicional para el cliente, salvo pacto expreso de honorarios que se documentaría por escrito.')
            . $sec('3 · Duración y terminación')
            . $p('El presente encargo tiene duración indefinida y puede ser revocado por el cliente en cualquier momento mediante comunicación escrita, sin perjuicio de las gestiones en curso.')
            . $sec('4 · Protección de datos y confidencialidad')
            . $p('Los datos personales serán tratados conforme al RGPD (UE) 2016/679 y la LOPDGDD 3/2018 con la finalidad exclusiva de la mediación encargada. La correduría guarda secreto profesional sobre la información conocida en el ejercicio de su actividad.')
            . $sec('5 · Servicio de atención al cliente')
            . $p('El cliente dispone de un servicio de atención al cliente para quejas y reclamaciones, y de la vía de la DGSFP (servicio de reclamaciones) una vez agotada la instancia interna.')
            . $firma;
        break;

    default: // otros
        $body = $kv
            . $sec('Objeto del documento')
            . '<p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p>'
            . $sec('Contenido')
            . '<p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p><p style="margin:2px 0">' . $blank(680) . '</p>'
            . $firma;
}

$foot = '<p style="margin-top:14px;font-size:9px;color:#94a3b8">Plantilla generada por el módulo de Cumplimiento DGSFP/RGPD (MOD-16). '
      . 'Documento de trabajo: revise y complete los apartados en blanco antes de su entrega al cliente.</p>';

echo cs_pdf_shell($label . ($clientName ? ' · ' . $clientName : ''), $body . $foot, [
    'orientation' => 'portrait',
]);
return;
