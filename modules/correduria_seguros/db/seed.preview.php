<?php
/**
 * CORREDURÍA · Seed de datos demo (solo preview; en producción el core
 * decide si sembrar). Incluido desde db.php tras ejecutar install.sqlite.sql.
 * Guard: solo corre si cs_companies está vacío. Todos los datos están
 * interconectados: clientes→pólizas→renovaciones/siniestros/comisiones/
 * facturas/documentos/tareas/tickets/comunicaciones/cumplimiento/portal.
 */

if ((int)$pdo->query('SELECT COUNT(*) FROM cs_companies')->fetchColumn() > 0) return;

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/jobs.php';

$Y   = date('Y');
$rel = fn(string $mod) => date('Y-m-d', strtotime('now ' . $mod));
$relT = fn(string $mod) => date('Y-m-d H:i:s', strtotime('now ' . $mod));

// ── PDF mínimo válido para el almacén documental ────────────────────────────
function cs_seed_pdf(string $title, string $line2 = ''): string {
    $text = "BT /F1 16 Tf 60 780 Td (" . addcslashes($title, "()\\") . ") Tj ET\n"
          . "BT /F1 10 Tf 60 760 Td (" . addcslashes($line2, "()\\") . ") Tj ET\n"
          . "BT /F1 9 Tf 60 740 Td (Documento demo generado por NEXGestion CRM) Tj ET";
    $objs = [
        "<< /Type /Catalog /Pages 2 0 R >>",
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
        "<< /Length " . strlen($text) . " >>\nstream\n" . $text . "\nendstream",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    ];
    $pdf = "%PDF-1.4\n"; $offsets = [];
    foreach ($objs as $i => $o) { $offsets[$i] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}
function cs_seed_file(PDO $pdo, string $module, ?int $recordId, string $type, string $origName, string $title, string $line2, string $createdAgo, bool $clientVisible = false): int {
    $stored = 'seed_' . date('Ymd') . '_' . bin2hex(random_bytes(5)) . '.pdf';
    $bytes  = cs_seed_pdf($title, $line2);
    @file_put_contents(cs_storage_dir() . '/' . $stored, $bytes);
    $pdo->prepare("INSERT INTO cs_files (module, record_id, file_type, original_name, stored_name, mime_type, size_kb, is_client_visible, uploaded_by, created_at)
                   VALUES (?,?,?,?,?,?,?,?,1, datetime('now', ?))")
        ->execute([$module, $recordId, $type, $origName, $stored, 'application/pdf', (int)ceil(strlen($bytes) / 1024), $clientVisible ? 1 : 0, $createdAgo]);
    return (int)$pdo->lastInsertId();
}

// ═══ Ajustes ═════════════════════════════════════════════════════════════
$settings = [
    ['brand_name',        'Correduría Nexo Seguros', 'marca', 'Nombre de la correduría', 'text'],
    ['brand_address',     'Av. de la Constitución 24, 41001 Sevilla · 954 000 111 · hola@nexoseguros.es', 'marca', 'Dirección y contacto', 'text'],
    ['brand_logo_url',    '', 'marca', 'URL del logotipo (PDF y portal)', 'text'],
    ['default_tax_rate',  '0', 'facturacion', 'Impuesto por defecto (%)', 'number'],
    ['iban',              'ES91 2100 0418 4502 0005 1332', 'facturacion', 'IBAN para transferencias', 'text'],
    ['sla_first_response_hours', '4', 'tickets', 'SLA primera respuesta (horas)', 'number'],
    ['renewal_default_days', '30', 'renovaciones', 'Días de alerta de renovación por defecto', 'number'],
    ['portal_enabled',    '1', 'portal', 'Portal del cliente activo', 'boolean'],
];
$stS = $pdo->prepare('INSERT OR IGNORE INTO cs_settings (setting_key, setting_value, setting_group, label, type) VALUES (?,?,?,?,?)');
foreach ($settings as $s) $stS->execute($s);

// ═══ Registro de los 20 submódulos ═══════════════════════════════════════
$stM = $pdo->prepare('INSERT OR IGNORE INTO cs_modules (slug, name, version, is_active) VALUES (?,?,?,1)');
foreach (cs_crm_modules() as $slug => $m) $stM->execute([$slug, $m['name'], '1.0.0']);

// ═══ MOD-13 · Compañías ══════════════════════════════════════════════════
$companies = [
    // name, short, cif, phone, email, city, delegate, del_phone, del_email, products
    ['Mapfre',             'Mapfre',   'A28141935', '918 111 222', 'corredores@mapfre.es',   'Madrid',    'Javier Ortega',   '660 100 200', 'jortega@mapfre.es',   ['auto','hogar','vida','salud','decesos','accidentes']],
    ['AXA Seguros',        'AXA',      'A60917978', '917 333 444', 'brokers@axa.es',         'Madrid',    'Nuria Campos',    '661 200 300', 'ncampos@axa.es',      ['auto','hogar','rc_general','rc_profesional','ciberseguridad']],
    ['Allianz',            'Allianz',  'A28007748', '934 555 666', 'mediadores@allianz.es',  'Barcelona', 'Pol Serra',       '662 300 400', 'pserra@allianz.es',   ['auto','hogar','vida','multirriesgo_comercio','transporte']],
    ['Generali',           'Generali', 'A28004485', '915 777 888', 'red@generali.es',        'Madrid',    'Marta Iglesias',  '663 400 500', 'miglesias@generali.es',['vida','salud','accidentes','multirriesgo_industrial']],
    ['Zurich',             'Zurich',   'A61667613', '933 999 000', 'partners@zurich.es',     'Barcelona', 'Iván Robles',     '664 500 600', 'irobles@zurich.es',   ['auto','hogar','rc_profesional','ciberseguridad','viaje']],
    ['Mutua Madrileña',    'Mutua',    'V28027118', '910 123 456', 'corredores@mutua.es',    'Madrid',    'Carmen Vidal',    '665 600 700', 'cvidal@mutua.es',     ['auto','hogar','salud','decesos']],
    ['Reale Seguros',      'Reale',    'A78520293', '954 222 333', 'mediacion@reale.es',     'Sevilla',   'Álvaro Peña',     '666 700 800', 'apena@reale.es',      ['hogar','multirriesgo_comercio','agricultura','accidentes']],
    ['Catalana Occidente', 'CatOc',    'A28119220', '935 820 300', 'agentes@catalana.es',    'Sant Cugat','Georgina Valls',  '667 800 900', 'gvalls@catalana.es',  ['auto','hogar','vida','transporte','multirriesgo_industrial']],
];
$stC = $pdo->prepare("INSERT INTO cs_companies (name, short_name, cif, phone, email, website, address, city, delegate_name, delegate_phone, delegate_email, products, payment_terms, is_active, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1, datetime('now','-400 days'))");
$ciaIds = [];
foreach ($companies as $c) {
    $stC->execute([$c[0], $c[1], $c[2], $c[3], $c[4], 'https://www.' . strtolower(str_replace(' ', '', $c[1])) . '.es',
                   'Oficina central', $c[5], $c[6], $c[7], $c[8], json_encode($c[9], JSON_UNESCAPED_UNICODE),
                   'Liquidación mensual de comisiones. Pago a 30 días.']);
    $ciaIds[$c[1]] = (int)$pdo->lastInsertId();
}

// Estructuras de comisión (MOD-07): % · fijo · escalonado
$structures = [
    [$ciaIds['Mapfre'],   'auto',   'escalonado', null, [['min_premium'=>0,'max_premium'=>400,'rate'=>10],['min_premium'=>400.01,'max_premium'=>900,'rate'=>13],['min_premium'=>900.01,'max_premium'=>null,'rate'=>16]]],
    [$ciaIds['Mapfre'],   'hogar',  'porcentaje', 15, null],
    [$ciaIds['Mapfre'],   'vida',   'porcentaje', 22, null],
    [$ciaIds['Mapfre'],   'decesos','porcentaje', 25, null],
    [$ciaIds['AXA'],      'auto',   'porcentaje', 12, null],
    [$ciaIds['AXA'],      'rc_profesional', 'porcentaje', 18, null],
    [$ciaIds['AXA'],      'ciberseguridad', 'porcentaje', 16, null],
    [$ciaIds['Allianz'],  'hogar',  'porcentaje', 14, null],
    [$ciaIds['Allianz'],  'multirriesgo_comercio', 'porcentaje', 15, null],
    [$ciaIds['Allianz'],  'transporte', 'porcentaje', 12, null],
    [$ciaIds['Generali'], 'vida',   'porcentaje', 20, null],
    [$ciaIds['Generali'], 'salud',  'fijo', 90, null],
    [$ciaIds['Zurich'],   'viaje',  'porcentaje', 22, null],
    [$ciaIds['Zurich'],   'ciberseguridad', 'porcentaje', 17, null],
    [$ciaIds['Mutua'],    'auto',   'porcentaje', 11, null],
    [$ciaIds['Mutua'],    'salud',  'porcentaje', 8, null],
    [$ciaIds['Reale'],    'agricultura', 'porcentaje', 9, null],
    [$ciaIds['Reale'],    'multirriesgo_comercio', 'porcentaje', 14, null],
    [$ciaIds['CatOc'],    'auto',   'porcentaje', 12, null],
    [$ciaIds['CatOc'],    'multirriesgo_industrial', 'porcentaje', 13, null],
];
$stStr = $pdo->prepare('INSERT INTO cs_commission_structures (company_id, insurance_type, structure_type, rate, tiers, payment_timing, is_active) VALUES (?,?,?,?,?,?,1)');
foreach ($structures as $s) {
    $stStr->execute([$s[0], $s[1], $s[2], $s[3], $s[4] ? json_encode($s[4]) : null, 'al_emitir']);
}

// ═══ MOD-14 · Agentes ════════════════════════════════════════════════════
$agents = [
    // first, last, email, phone, nif, hire, contract, license, license_expiry, status, profile, target
    ['Laura', 'Gómez Prieto',  'laura@nexoseguros.es',  '600 111 222', '44556677K', '-6 years',  'empleado',    'DGS-M-4521', '+14 months', 'activo', 'senior',       5000],
    ['José',  'Ruiz Cano',     'jose@nexoseguros.es',   '600 333 444', '33445566T', '-2 years',  'empleado',    'DGS-M-7810', '+22 days',   'activo', 'junior',       3000],
    ['Marina','Salas Vega',    'marina@nexoseguros.es', '600 555 666', '22334455R', '-4 years',  'autonomo',    'DGS-M-6203', '+3 years',   'activo', 'especialista', 4000],
    ['David', 'Ortega Lima',   'david@nexoseguros.es',  '600 777 888', '11223344B', '-9 years',  'empleado',    'DGS-M-1102', '+2 years',   'activo', 'director',     6000],
];
$stA = $pdo->prepare("INSERT INTO cs_agents (user_id, first_name, last_name, email, phone, nif, hire_date, contract_type, license_number, license_expiry, status, commission_profile, monthly_target, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now','-400 days'))");
$agIds = [];
foreach ($agents as $i => $a) {
    $stA->execute([$i === 0 ? 1 : null, $a[0], $a[1], $a[2], $a[3], $a[4], $rel($a[5]), $a[6], $a[7], $rel($a[8]), $a[9], $a[10], $a[11]]);
    $agIds[] = (int)$pdo->lastInsertId();
}
[$agLaura, $agJose, $agMarina, $agDavid] = $agIds;

// ═══ MOD-02 · Clientes ═══════════════════════════════════════════════════
$clients = [
    // type, first, last, company, nif, email, movil, city, prov, cp, birth, occupation, status, origin, agent, gdpr, gdpr_date, portal
    ['particular', 'María',   'García Núñez',   null, '12345678Z', 'maria.garcia@example.com',   '612 345 678', 'Sevilla',   'Sevilla',   '41001', '1985-04-12', 'Farmacéutica',     'activo', 'manual',     $agLaura,  1, '-14 months', 1],
    ['particular', 'Carlos',  'López Marín',    null, '87654321X', 'carlos.lopez@example.com',   '698 765 432', 'Barcelona', 'Barcelona', '08013', '1978-11-03', 'Ingeniero',        'activo', 'referido',   $agJose,   1, '-10 months', 0],
    ['particular', 'Ana',     'Martínez Gil',   null, '11223344B', 'ana.martinez@example.com',   '634 123 456', 'Valencia',  'Valencia',  '46002', '1990-07-21', 'Médica',           'activo', 'prospecto',  $agLaura,  1, '-7 months',  0],
    ['particular', 'Pedro',   'Sánchez Vidal',  null, '55667788M', 'pedro.sanchez@example.com',  '677 890 123', 'Madrid',    'Madrid',    '28001', '1969-01-30', 'Autónomo',         'activo', 'manual',     $agMarina, 1, '-2 years',   1],
    ['particular', 'Laura',   'Fernández Rey',  null, '99887766T', 'laura.fernandez@example.com','655 432 109', 'Barcelona', 'Barcelona', '08028', '1995-09-14', 'Diseñadora',       'activo', 'portal',     $agJose,   0, null,         0],
    ['particular', 'Sergio',  'Domínguez Paz',  null, '44332211J', 'sergio.dominguez@example.com','611 224 466','Dos Hermanas','Sevilla', '41701', '1982-02-17', 'Transportista',    'activo', 'manual',     $agLaura,  1, '-5 months',  0],
    ['particular', 'Elena',   'Navarro Sanz',   null, '66778899Q', 'elena.navarro@example.com',  '622 335 577', 'Zaragoza',  'Zaragoza',  '50004', '1988-12-05', 'Abogada',          'activo', 'referido',   $agMarina, 0, null,         0],
    ['particular', 'Javier',  'Moreno Iglesias',null, '77665544S', 'javier.moreno@example.com',  '633 446 688', 'Málaga',    'Málaga',    '29005', '1975-06-28', 'Hostelero',        'activo', 'manual',     $agJose,   1, '-3 months',  0],
    ['particular', 'Lucía',   'Ramos Ortiz',    null, '88990011V', 'lucia.ramos@example.com',    '644 557 799', 'Sevilla',   'Sevilla',   '41010', '1998-03-09', 'Estudiante máster','potencial','prospecto', $agLaura,  0, null,         0],
    ['particular', 'Antonio', 'Serrano Gómez',  null, '10293847L', 'antonio.serrano@example.com','655 668 800', 'Córdoba',   'Córdoba',   '14003', '1958-10-16', 'Jubilado',         'inactivo','manual',    $agMarina, 1, '-3 years',   0],
    ['empresa', null, null, 'Talleres Robledo SL',      'B41222333', 'admin@talleresrobledo.es',  '954 111 222', 'Sevilla',  'Sevilla',   '41007', null, null, 'activo', 'manual',   $agDavid,  1, '-16 months', 1],
    ['empresa', null, null, 'Clínica Dental Sonrisa SLP','B28444555','info@clinicasonrisa.es',    '915 333 444', 'Madrid',   'Madrid',    '28015', null, null, 'activo', 'referido', $agMarina, 1, '-11 months', 0],
    ['empresa', null, null, 'Distribuciones Levante SA', 'A46777888', 'compras@dislevante.es',    '963 555 666', 'Valencia', 'Valencia',  '46021', null, null, 'activo', 'manual',   $agDavid,  1, '-2 years',   0],
    ['empresa', null, null, 'Ecommerce López SL',        'B08999000', 'ciber@lopezsl.es',         '931 777 888', 'Barcelona','Barcelona', '08018', null, null, 'activo', 'prospecto',$agJose,   0, null,         0],
];
$stCli = $pdo->prepare("INSERT INTO cs_clients (client_type, first_name, last_name, company_name, nif, email, phone_mobile, phone_landline, address, city, province, postal_code, birth_date, occupation, status, origin, agent_id, gdpr_consent, gdpr_consent_date, portal_access, created_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))");
$cliIds = [];
foreach ($clients as $i => $c) {
    $stCli->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], null,
                     'Calle Ejemplo ' . ($i + 1), $c[7], $c[8], $c[9], $c[10], $c[11], $c[12], $c[13], $c[14],
                     $c[15], $c[16] ? $rel($c[16]) : null, $c[17], '-' . (30 + $i * 22) . ' days']);
    $cliIds[] = (int)$pdo->lastInsertId();
}

// ═══ MOD-03 · Pólizas ════════════════════════════════════════════════════
// [num, tipo, ramo, ciaShort, cliIdx, agId, inicio, fin, prima, freq, metodo, estado, coberturas, capital, franq, benef, objeto, alerta, com%]
$polizas = [
    ['AUT-'.$Y.'-00821', 'auto',  'Auto Todo Riesgo',      'Mapfre',  0, $agLaura, '-11 months', '+18 days',  642.50, 'semestral',  'domiciliacion', 'activa',
     ['Responsabilidad Civil Obligatoria','Daños propios','Robo','Lunas','Asistencia en carretera'], null, 300, null, '1234-KLM · Seat León', 30, null],
    ['AUT-'.$Y.'-00822', 'auto',  'Auto Terceros Ampliado','Mutua',   1, $agJose,  '-10 months', '+55 days',  318.90, 'anual',      'domiciliacion', 'activa',
     ['Responsabilidad Civil Obligatoria','Robo','Lunas'], null, null, null, '5678-JBC · VW Golf', 30, null],
    ['HOG-'.$Y.'-00311', 'hogar', 'Hogar Completo',        'Allianz', 2, $agLaura, '-8 months',  '+4 months', 285.00, 'anual',      'domiciliacion', 'activa',
     ['Continente','Contenido','Daños por agua','Robo','Asistencia hogar'], 150000, 150, null, 'Pl. España 3, Valencia', 30, null],
    ['VID-'.$Y.'-00104', 'vida',  'Vida Riesgo',           'Generali',3, $agMarina,'-14 months', '+9 months', 420.00, 'trimestral', 'transferencia', 'activa',
     ['Fallecimiento','Invalidez absoluta','Doble capital por accidente'], 120000, null, 'Herederos legales', null, 45, null],
    ['SAL-'.$Y.'-00276', 'salud', 'Cuadro Médico Familiar','Generali',0, $agLaura, '-5 months',  '+7 months', 1140.00,'mensual',    'tarjeta',       'activa',
     ['Asistencia primaria','Especialistas','Hospitalización','Dental'], null, null, null, 'Unidad familiar 3 miembros', 30, null],
    ['COM-'.$Y.'-00089', 'multirriesgo_comercio', 'Comercio Taller', 'Allianz', 10, $agDavid, '-2 months', '+10 months', 890.00, 'anual', 'domiciliacion', 'activa',
     ['Continente','Contenido','Pérdida de beneficios','RC Explotación','Rotura de cristales'], 95000, 450, null, 'Nave taller · Pol. Store, Sevilla', 60, null],
    ['RCP-'.$Y.'-00042', 'rc_profesional', 'RC Sanitaria', 'AXA',     11, $agMarina, '-1 months', '+11 months', 760.00, 'anual', 'transferencia', 'activa',
     ['RC Profesional','Defensa jurídica','Inhabilitación profesional'], null, 600, null, 'Clínica dental · 4 gabinetes', 30, null],
    ['DEC-'.$Y.'-00510', 'decesos', 'Decesos Prima Nivelada', 'Mapfre', 3, $agMarina, '-3 years', '+25 days', 196.40, 'anual', 'domiciliacion', 'activa',
     ['Servicio funerario completo','Traslado nacional','Asistencia familiar'], 6000, null, 'Familia Sánchez', null, 30, null],
    ['VIA-'.$Y.'-00133', 'viaje', 'Viaje Corporativo Anual', 'Zurich', 12, $agDavid, '-20 days', '+11 months', 495.00, 'anual', 'tarjeta', 'activa',
     ['Asistencia médica','Cancelación','Equipajes'], null, null, null, 'Plantilla comercial · 6 pax', 15, null],
    ['CIB-'.$Y.'-00007', 'ciberseguridad', 'Ciber PYME', 'AXA', 13, $agJose, '-6 months', '+6 months', 1250.00, 'anual', 'transferencia', 'activa',
     ['Respuesta a incidentes','RC frente a terceros','Extorsión cibernética'], 250000, 1000, null, 'ecommerce lopezsl.es', 30, null],
    ['HOG-'.$Y.'-00340', 'hogar', 'Hogar Básico', 'Mapfre', 5, $agLaura, '-7 months', '+5 days', 178.00, 'anual', 'domiciliacion', 'activa',
     ['Continente','Responsabilidad Civil','Daños por agua'], 90000, 200, null, 'C/ Real 8, Dos Hermanas', 30, null],
    ['AUT-'.$Y.'-00860', 'auto', 'Furgoneta Reparto', 'CatOc', 5, $agLaura, '-4 months', '+8 months', 720.00, 'semestral', 'domiciliacion', 'activa',
     ['Responsabilidad Civil Obligatoria','Daños propios','Asistencia en carretera'], null, 400, null, '7788-MNP · Citroën Jumpy', 30, null],
    ['MIN-'.$Y.'-00021', 'multirriesgo_industrial', 'Nave Logística', 'CatOc', 12, $agDavid, '-9 months', '+3 months', 2340.00, 'anual', 'transferencia', 'activa',
     ['Incendio','Avería de maquinaria','Pérdida de beneficios','RC Explotación'], 780000, 1500, null, 'Nave central · Ribarroja', 60, null],
    ['ACC-'.$Y.'-00019', 'accidentes', 'Accidentes Colectivo', 'Reale', 10, $agDavid, '-4 months', '+8 months', 540.00, 'semestral', 'domiciliacion', 'suspendida',
     ['Fallecimiento por accidente','Invalidez permanente','Asistencia sanitaria'], 60000, null, 'Plantilla Talleres Robledo', null, 30, null],
    ['AGR-'.$Y.'-00003', 'agricultura', 'Agroseguro Olivar', 'Reale', 9, $agMarina, '+10 days', '+1 year', 1875.00, 'anual', 'transferencia', 'borrador',
     ['Pedrisco','Helada','Incendio de cosecha'], null, 900, null, 'Finca Los Olivos, parcela 47, Córdoba', 60, 9],
    ['VID-'.$Y.'-00120', 'vida', 'Vida Hipoteca', 'Mapfre', 7, $agJose, '-2 months', '+10 months', 310.00, 'anual', 'domiciliacion', 'pendiente',
     ['Fallecimiento','Invalidez absoluta'], 95000, null, 'Entidad bancaria', null, 30, null],
    ['SAL-'.$Y.'-00290', 'salud', 'Salud Autónomos', 'Mutua', 6, $agMarina, '-15 days', '+11 months', 828.00, 'mensual', 'domiciliacion', 'pendiente',
     ['Asistencia primaria','Especialistas','Hospitalización'], null, null, null, null, 30, null],
    ['AUT-'.($Y-1).'-00755', 'auto', 'Auto Terceros', 'Mutua', 3, $agJose, '-15 months', '-3 months', 289.00, 'anual', 'domiciliacion', 'vencida',
     ['Responsabilidad Civil Obligatoria'], null, null, null, '9012-FGH · Renault Clio', 30, null],
    ['HOG-'.($Y-1).'-00298', 'hogar', 'Hogar Básico', 'Zurich', 4, $agJose, '-13 months', '-1 months', 198.00, 'anual', 'efectivo', 'cancelada',
     ['Continente','Responsabilidad Civil'], 80000, 300, null, 'Pg. Gracia 100, Barcelona', 30, null],
    ['VIA-'.($Y-1).'-00110', 'viaje', 'Viaje Familiar', 'Zurich', 2, $agLaura, '-14 months', '-2 months', 95.00, 'anual', 'tarjeta', 'cancelada',
     ['Asistencia médica','Equipajes'], null, null, null, 'Vacaciones familiares', 15, null],
    ['AUT-'.$Y.'-00871', 'auto', 'Auto Clásico', 'Mapfre', 7, $agJose, '-1 months', '+27 days', 405.00, 'anual', 'domiciliacion', 'activa',
     ['Responsabilidad Civil Obligatoria','Robo','Asistencia en carretera'], null, null, null, '0011-CLS · MG B 1972', 30, null],
    ['RCG-'.$Y.'-00055', 'rc_general', 'RC Hostelería', 'AXA', 7, $agJose, '-3 months', '+9 months', 610.00, 'anual', 'domiciliacion', 'activa',
     ['RC Explotación','RC Patronal','Defensa jurídica'], null, 300, null, 'Restaurante La Alacena, Málaga', 30, 14],
];
$stP = $pdo->prepare("INSERT INTO cs_polizas (policy_number, insurance_type, insurance_ramo, company_id, company_name_cache, client_id, client_name_cache, agent_id, agent_name_cache, start_date, end_date, premium_annual, premium_amount, payment_frequency, payment_method, status, coverages, insured_capital, deductible, beneficiary, insured_object, renewal_alert_days, commission_rate, origin, created_by, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'manual',1, datetime('now', ?))");
$ciaNames = array_flip($ciaIds); // id => short
$agNames  = [];
foreach ($pdo->query('SELECT id, first_name, last_name FROM cs_agents') as $r) $agNames[(int)$r['id']] = trim($r['first_name'] . ' ' . $r['last_name']);
$cliRows = [];
foreach ($pdo->query('SELECT * FROM cs_clients') as $r) $cliRows[(int)$r['id']] = $r;
$fullCia = [];
foreach ($pdo->query('SELECT id, name FROM cs_companies') as $r) $fullCia[(int)$r['id']] = $r['name'];

$polIds = [];
foreach ($polizas as $i => $p) {
    [$num,$tipo,$ramo,$ciaShort,$cliIdx,$agId,$ini,$fin,$prima,$freq,$met,$est,$cob,$cap,$fra,$ben,$obj,$alerta,$com] = $p;
    $ciaId = $ciaIds[$ciaShort];
    $cliId = $cliIds[$cliIdx];
    $div = cs_frequencies()[$freq]['div'];
    $stP->execute([$num, $tipo, $ramo, $ciaId, $fullCia[$ciaId], $cliId, cs_client_name($cliRows[$cliId]),
                   $agId, $agNames[$agId], $rel($ini), $rel($fin), $prima, round($prima / $div, 2),
                   $freq, $met, $est, json_encode($cob, JSON_UNESCAPED_UNICODE), $cap, $fra, $ben, $obj, $alerta, $com,
                   '-' . max(1, 340 - $i * 15) . ' days']);
    $polIds[] = (int)$pdo->lastInsertId();
    cs_audit('polizas', end($polIds), 'crear', null, null, $num);
}

// Comisiones del periodo actual (hook PolicyCreated) + histórico 3 meses
foreach ($polIds as $pid) cs_commission_calculate($pid);
$histStmt = $pdo->prepare("INSERT INTO cs_comisiones (policy_id, agent_id, agent_name_cache, company_id, company_name_cache, client_name_cache, policy_number_cache, insurance_type, period_month, period_year, premium_amount, commission_rate, commission_amount, status, paid_at)
                           SELECT policy_id, agent_id, agent_name_cache, company_id, company_name_cache, client_name_cache, policy_number_cache, insurance_type, ?, ?, premium_amount, commission_rate, commission_amount, 'pagada', ?
                           FROM cs_comisiones WHERE period_month = ? AND period_year = ? AND policy_id IN (" . implode(',', array_slice($polIds, 0, 10)) . ")");
for ($back = 1; $back <= 3; $back++) {
    $m = (int)date('n', strtotime("-{$back} months"));
    $y = (int)date('Y', strtotime("-{$back} months"));
    $histStmt->execute([$m, $y, date('Y-m-d', strtotime("-" . ($back - 1) . " months -5 days")), (int)date('n'), (int)date('Y')]);
}

// ═══ MOD-04 · Renovaciones históricas (las vivas las crea el job) ═════════
$renHist = [
    // policy_idx, status, prev, new, notes, closed_ago
    [17, 'no_renovado', 289.00, null,   'Cliente no respondió a 3 intentos de contacto.', '-70 days'],
    [18, 'cancelado',   198.00, null,   'Cambio a otra correduría por precio.',            '-40 days'],
    [3,  'renovado',    398.00, 420.00, 'Renovada con ampliación de capital.',             '-60 days'],
    [7,  'en_negociacion', 196.40, 210.00, 'Oferta de renovación enviada, pendiente respuesta.', null],
];
$stR = $pdo->prepare("INSERT INTO cs_renovaciones (policy_id, client_id, client_name_cache, policy_number_cache, insurance_type_cache, company_name_cache, agent_id, expiry_date, days_to_expiry, status, risk_level, previous_premium, new_premium, renewal_notes, renewed_at, cancelled_at, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now','-80 days'))");
foreach ($renHist as $r) {
    $pol = cs_fetch('cs_polizas', $polIds[$r[0]], true);
    $stR->execute([$pol['id'], $pol['client_id'], $pol['client_name_cache'], $pol['policy_number'],
                   $pol['insurance_type'], $pol['company_name_cache'], $pol['agent_id'], $pol['end_date'],
                   cs_days_until($pol['end_date']), $r[1], $r[1] === 'en_negociacion' ? 'alto' : 'medio',
                   $r[2], $r[3], $r[4],
                   $r[1] === 'renovado' ? $rel($r[5]) : null,
                   in_array($r[1], ['cancelado', 'no_renovado'], true) ? $rel($r[5]) : null]);
}

// ═══ MOD-08 · Prospectos ═════════════════════════════════════════════════
$prospects = [
    // first, last, company, email, phone, origin, tipo, prima, stage, agent, close, lost, notes, created_ago, first_contact
    ['Roberto', 'Peña Luque',   null, 'roberto.pena@example.com', '677 111 333', 'web',      'auto',  480,  'lead',               $agJose,   '+20 days', null, 'Pidió cotización desde la web.', '-2 days', null],
    ['Silvia',  'Camacho Rey',  null, 'silvia.camacho@example.com', null,         'redes_sociales', 'hogar', 260, 'lead',          $agLaura,  '+30 days', null, 'Lead de campaña Instagram.', '-1 days', null],
    ['Óscar',   'Blanco Mora',  null, 'oscar.blanco@example.com', '688 222 444', 'referido', 'vida',  650,  'contactado',         $agMarina, '+25 days', null, 'Referido de María García.', '-6 days', '-6 days'],
    ['Patricia','Núñez Bello',  null, null,                       '699 333 555', 'llamada',  'salud', 1080, 'contactado',         $agLaura,  '+15 days', null, 'Llamó preguntando por salud familiar.', '-9 days', '-8 days'],
    ['Hnos. Aguilar CB', null,  'Hnos. Aguilar CB', 'aguilar@example.com', '954 666 777', 'evento', 'multirriesgo_comercio', 1450, 'reunion_programada', $agDavid, '+12 days', null, 'Feria comercio Sevilla. Reunión el próximo martes.', '-12 days', '-11 days'],
    ['Marcos',  'Iglesias Toro',null, 'marcos.iglesias@example.com','655 444 666','web',     'auto',  520,  'cotizacion_enviada', $agJose,   '+10 days', null, 'Comparativa 3 compañías enviada.', '-15 days', '-14 days'],
    ['Beatriz', 'Lara Cid',     null, 'beatriz.lara@example.com', '644 555 777', 'referido', 'rc_profesional', 890, 'cotizacion_enviada', $agMarina, '+8 days', null, 'Arquitecta colegiada. Espera propuesta AXA.', '-18 days', '-18 days'],
    ['Gestoría Pardo SL', null, 'Gestoría Pardo SL', 'info@gestoriapardo.es', '915 888 999', 'referido', 'ciberseguridad', 1600, 'negociacion', $agDavid, '+6 days', null, 'Negociando franquicia y límites.', '-25 days', '-24 days'],
    ['Lucía',   'Ramos Ortiz',  null, 'lucia.ramos@example.com',  '644 557 799', 'web',      'hogar', 240,  'ganado',             $agLaura,  null, null, 'Convertida en cliente. Pendiente primera póliza.', '-40 days', '-39 days'],
    ['Franquicias Deluz SL', null, 'Franquicias Deluz SL', 'deluz@example.com', null, 'evento', 'multirriesgo_comercio', 2100, 'perdido', $agDavid, null, 'precio', 'Eligió oferta directa de la aseguradora.', '-55 days', '-50 days'],
];
$stPro = $pdo->prepare("INSERT INTO cs_prospectos (lead_number, first_name, last_name, company_name, email, phone, origin, insurance_type, estimated_premium, stage, stage_changed_at, probability, score, agent_id, expected_close_date, lost_reason, won_client_id, first_contact_at, notes, created_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))");
$proIds = [];
foreach ($prospects as $i => $p) {
    $stage = $p[8];
    $prob  = cs_prospect_stages()[$stage]['prob'];
    $lead  = sprintf('LEAD-%s-%04d', $Y, $i + 1);
    $won   = $stage === 'ganado' ? $cliIds[8] : null; // Lucía Ramos ya es cliente potencial
    $row = ['first_name' => $p[0], 'last_name' => $p[1], 'email' => $p[3], 'phone' => $p[4],
            'estimated_premium' => $p[7], 'origin' => $p[5], 'created_at' => $rel($p[13]),
            'first_contact_at' => $p[14] ? $rel($p[14]) : null];
    $score = cs_lead_score($row);
    $stPro->execute([$lead, $p[1] !== null ? $p[0] : null, $p[1], $p[2], $p[3], $p[4], $p[5], $p[6], $p[7],
                     $stage, $relT('-' . (2 + $i) . ' days'), $prob, $score, $p[9],
                     $p[10] ? $rel($p[10]) : null, $p[11], $won, $p[14] ? $relT($p[14]) : null, $p[12], $p[13]]);
    $proIds[] = (int)$pdo->lastInsertId();
    cs_audit('prospectos', end($proIds), 'crear', null, null, $lead);
}

// ═══ MOD-05 · Cotizaciones ═══════════════════════════════════════════════
$quotes = [
    // cliIdx|null, proIdx|null, renewalPolIdx|null, tipo, riesgo, objeto, capital, status, valid, agent, opciones
    [0, null, 0, 'auto', 'Renovación auto todo riesgo. Bonus 60%.', '1234-KLM · Seat León', null, 'enviada', '+12 days', $agLaura, [
        ['Mapfre',  'Auto TR Plus',   612.00, ['RC Obligatoria','Daños propios','Robo','Lunas','Asistencia'], ['Conductor novel'], 250, 1, 0],
        ['AXA',     'Flexicar Total', 655.40, ['RC Obligatoria','Daños propios','Robo','Lunas','Vehículo sustitución'], [], 300, 0, 0],
        ['Mutua',   'Auto TR Eco',    588.90, ['RC Obligatoria','Daños propios','Robo'], ['Lunas','Asistencia viaje'], 350, 0, 0],
    ]],
    [null, 5, null, 'auto', 'Primer seguro para conductor 32 años, garaje.', '4455-PKW · Toyota Corolla', null, 'enviada', '+8 days', $agJose, [
        ['Mapfre', 'Auto Terceros+', 505.00, ['RC Obligatoria','Robo','Lunas'], [], null, 0, 0],
        ['Mutua',  'Terceros Full',  489.00, ['RC Obligatoria','Robo','Lunas','Asistencia'], [], null, 1, 0],
    ]],
    [null, 6, null, 'rc_profesional', 'RC arquitecta colegiada, obra menor.', 'Estudio propio · Colegiada 8812', null, 'enviada', '+6 days', $agMarina, [
        ['AXA',    'RC Pro Técnica', 845.00, ['RC Profesional','Defensa jurídica','Inhabilitación'], [], 500, 1, 0],
        ['Zurich', 'Pro Liability',  902.00, ['RC Profesional','Defensa jurídica','Protección datos'], [], 400, 0, 0],
    ]],
    [8, null, null, 'hogar', 'Piso alquiler primera vivienda.', 'C/ Betis 22, Sevilla', 80000, 'aceptada', '-5 days', $agLaura, [
        ['Mapfre',  'Hogar Start',  195.00, ['Continente','Contenido','RC'], [], 150, 1, 1],
        ['Allianz', 'Hogar Vital',  218.00, ['Continente','Contenido','RC','Daños agua'], [], 100, 0, 0],
    ]],
    [3, null, null, 'salud', 'Ampliación a cuadro médico premium.', 'Titular + cónyuge', null, 'rechazada', '-15 days', $agMarina, [
        ['Generali', 'Salud Premium', 1560.00, ['Primaria','Especialistas','Hospitalización','Dental','Reembolso 80%'], [], null, 1, 0],
    ]],
    [12, null, null, 'transporte', 'Flota 3 furgonetas reparto regional.', 'Flota reparto Levante', null, 'borrador', '+20 days', $agDavid, [
        ['Allianz', 'Transporte Flota', 2280.00, ['Daños mercancía','Robo','RC transportista'], [], 600, 0, 0],
        ['CatOc',   'Cargo Fleet',      2150.00, ['Daños mercancía','RC transportista'], ['Robo sin pernocta vigilada'], 900, 0, 0],
    ]],
];
$stQ  = $pdo->prepare("INSERT INTO cs_cotizaciones (quote_number, client_id, client_name_cache, agent_id, prospect_id, renewal_policy_id, insurance_type, risk_description, insured_object, insured_capital, status, valid_until, sent_at, notes, created_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))");
$stQO = $pdo->prepare('INSERT INTO cs_cotizacion_opciones (cotizacion_id, company_id, company_name_cache, product_name, premium_annual, premium_monthly, coverages, exclusions, deductible, is_recommended, is_selected, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
$cotIds = [];
foreach ($quotes as $i => $q) {
    [$cliIdx, $proIdx, $renIdx, $tipo, $riesgo, $obj, $cap, $status, $valid, $agId, $opts] = $q;
    $cliId = $cliIdx !== null ? $cliIds[$cliIdx] : null;
    $num = sprintf('COT-%s-%04d', $Y, $i + 1);
    $stQ->execute([$num, $cliId, $cliId ? cs_client_name($cliRows[$cliId]) : null, $agId,
                   $proIdx !== null ? $proIds[$proIdx] : null, $renIdx !== null ? $polIds[$renIdx] : null,
                   $tipo, $riesgo, $obj, $cap, $status, $rel($valid),
                   in_array($status, ['enviada', 'aceptada', 'rechazada'], true) ? $relT('-' . (4 + $i) . ' days') : null,
                   null, '-' . (6 + $i * 3) . ' days']);
    $cotIds[] = (int)$pdo->lastInsertId();
    foreach ($opts as $j => $o) {
        $ciaId = $ciaIds[$o[0]];
        $stQO->execute([end($cotIds), $ciaId, $fullCia[$ciaId], $o[1], $o[2], round($o[2] / 12, 2),
                        json_encode($o[3], JSON_UNESCAPED_UNICODE), json_encode($o[4], JSON_UNESCAPED_UNICODE),
                        $o[5], $o[6], $o[7], $j]);
    }
}
// vincular cotización enviada al prospecto (etapa cotizacion_enviada)
$pdo->prepare('UPDATE cs_prospectos SET notes = notes || \' Cotización \' || ? || \' vinculada.\' WHERE id = ?')
    ->execute(['COT-' . $Y . '-0002', $proIds[5]]);

// ═══ MOD-06 · Siniestros ═════════════════════════════════════════════════
$claims = [
    // polIdx, tipo, incident, report, desc, location, status, priority, origin, perito?, estimated, settled, settledAgo, refCia
    [0, 'auto', '-6 days', '-5 days', 'Colisión por alcance en semáforo. Daños en portón trasero y parachoques.', 'Av. Kansas City, Sevilla', 'abierto', 'alta', 'manual', null, 1850.00, null, null, 'MAP-77-88221'],
    [2, 'hogar', '-12 days', '-11 days', 'Fuga de agua en baño principal con filtración al piso inferior.', 'Pl. España 3, Valencia', 'pendiente_peritacion', 'media', 'manual',
        ['Ricardo Peris', '677 555 111', 'Peritaciones Levante', '-8 days'], 2400.00, null, null, 'ALZ-45-00912'],
    [5, 'multirriesgo_comercio', '-30 days', '-29 days', 'Rotura de luna del escaparate por acto vandálico nocturno.', 'Nave taller, Sevilla', 'en_tramitacion', 'media', 'manual',
        ['Sonia Gálvez', '688 444 222', 'Gabinete Pericial Sur', '-25 days'], 980.00, null, null, 'ALZ-45-01033'],
    [9, 'ciberseguridad', '-3 days', '-2 days', 'Ransomware en servidor de pedidos. Tienda online parada 36 horas.', 'lopezsl.es', 'pendiente_documentacion', 'urgente', 'portal', null, 12500.00, null, null, null],
    [4, 'salud', '-45 days', '-44 days', 'Reembolso intervención dental no cubierta por cuadro.', null, 'resuelto', 'baja', 'manual', null, 640.00, 480.00, '-20 days', 'GEN-11-40782'],
    [1, 'auto', '-90 days', '-89 days', 'Robo de catalizador en parking público.', 'Parking Illa, Barcelona', 'resuelto', 'media', 'manual',
        ['Jorge Milà', '699 888 777', 'Perital BCN', '-85 days'], 750.00, 690.00, '-60 days', 'MUT-09-33450'],
    [8, 'viaje', '-25 days', '-24 days', 'Pérdida de equipaje en conexión Múnich-Sevilla.', 'Aeropuerto MUC', 'denegado', 'baja', 'manual', null, 420.00, null, null, 'ZUR-30-11209'],
    [12, 'multirriesgo_industrial', '-10 days', '-9 days', 'Avería de puente grúa por sobrecarga. Producción parcialmente parada.', 'Nave Ribarroja', 'abierto', 'urgente', 'manual', null, 8600.00, null, null, 'CAT-52-00761'],
];
$stSin = $pdo->prepare("INSERT INTO cs_siniestros (claim_number, company_claim_number, policy_id, client_id, client_name_cache, policy_number_cache, company_name_cache, agent_id, type, incident_date, report_date, description, location, status, priority, origin, adjuster_name, adjuster_phone, adjuster_company, adjuster_assigned_at, estimated_amount, settled_amount, settled_at, resolution_notes, created_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))");
$stGes = $pdo->prepare("INSERT INTO cs_siniestro_gestiones (siniestro_id, user_id, action_type, description, date, created_at) VALUES (?,1,?,?,?, datetime('now', ?))");
$sinIds = [];
foreach ($claims as $i => $c) {
    $pol = cs_fetch('cs_polizas', $polIds[$c[0]], true);
    $num = sprintf('SIN-%s-%04d', $Y, $i + 1);
    $per = $c[9];
    $stSin->execute([$num, $c[13], $pol['id'], $pol['client_id'], $pol['client_name_cache'], $pol['policy_number'],
                     $pol['company_name_cache'], $pol['agent_id'], $c[1], $rel($c[2]), $rel($c[3]), $c[4], $c[5],
                     $c[6], $c[7], $c[8], $per[0] ?? null, $per[1] ?? null, $per[2] ?? null,
                     $per ? $rel($per[3]) : null, $c[10], $c[11], $c[12] ? $rel($c[12]) : null,
                     $c[11] !== null ? 'Liquidado conforme a peritación.' : null, $c[3]]);
    $sinIds[] = (int)$pdo->lastInsertId();
    $sid = end($sinIds);
    $stGes->execute([$sid, 'nota', 'Apertura del expediente y comunicación a la compañía.', $rel($c[3]), $c[3]]);
    if ($per) $stGes->execute([$sid, 'perito', 'Perito asignado: ' . $per[0] . ' (' . $per[2] . ').', $rel($per[3]), $per[3]]);
    if ($c[6] === 'resuelto') $stGes->execute([$sid, 'resolucion', 'Siniestro liquidado por ' . number_format((float)$c[11], 2, ',', '.') . ' €.', $rel($c[12]), $c[12]]);
    if ($c[6] === 'denegado') $stGes->execute([$sid, 'estado_cambio', 'Denegado por la compañía: la garantía de equipajes exige denuncia en 24 h.', $rel('-20 days'), '-20 days']);
    if ($c[6] === 'en_tramitacion') $stGes->execute([$sid, 'llamada', 'Llamada de seguimiento con tramitador de compañía. Esperan informe pericial.', $rel('-6 days'), '-6 days']);
}

// ═══ MOD-10 · Plantillas + automatizaciones ══════════════════════════════
$tpls = [
    ['Recordatorio de renovación', 'renewal_reminder', 'email', 'Tu póliza {{policy_number}} vence el {{expiry_date}}',
     "Hola {{client_name}},\n\nTu póliza {{policy_number}} vence el {{expiry_date}}. En {{brand_name}} ya estamos preparando las mejores opciones de renovación para ti.\n\nTu agente se pondrá en contacto contigo estos días. Si lo prefieres, responde a este correo o llámanos.\n\nUn saludo,\n{{brand_name}}", 30],
    ['Bienvenida nuevo cliente', 'welcome', 'email', '¡Bienvenido/a a {{brand_name}}!',
     "Hola {{client_name}},\n\nGracias por confiar en {{brand_name}}. Desde hoy gestionamos tus seguros para que tú no tengas que preocuparte de nada.\n\nRecuerda que tienes a tu disposición el portal del cliente para consultar tus pólizas y abrir partes de siniestro.\n\nUn saludo.", null],
    ['Siniestro abierto', 'claim_opened', 'email', 'Hemos abierto tu siniestro {{claim_number}}',
     "Hola {{client_name}},\n\nConfirmamos la apertura del siniestro {{claim_number}}. Nuestro equipo ya está en contacto con la compañía y te informaremos de cada avance.\n\nUn saludo,\n{{brand_name}}", null],
    ['Siniestro resuelto', 'claim_resolved', 'email', 'Tu siniestro {{claim_number}} se ha resuelto',
     "Hola {{client_name}},\n\nTu siniestro {{claim_number}} ha quedado resuelto. Puedes consultar el detalle de la liquidación en tu área de cliente.\n\nGracias por tu paciencia,\n{{brand_name}}", null],
    ['Recordatorio de pago', 'payment_reminder', 'email', 'Recibo pendiente: {{invoice_number}}',
     "Hola {{client_name}},\n\nTe recordamos que el recibo {{invoice_number}} por importe de {{total}} está pendiente de pago. Si ya lo has abonado, ignora este mensaje.\n\nGracias,\n{{brand_name}}", null],
    ['Felicitación de cumpleaños', 'birthday', 'whatsapp', null,
     "🎂 ¡Feliz cumpleaños, {{client_name}}! De parte de todo el equipo de {{brand_name}}. Un abrazo.", null],
    ['Comunicado general', 'manual', 'email', 'Información de {{brand_name}}',
     "Hola {{client_name}},\n\n[Escribe aquí tu mensaje]\n\nUn saludo,\n{{brand_name}}", null],
];
$stT = $pdo->prepare('INSERT INTO cs_communication_templates (name, trigger_event, channel, subject, body, is_active, days_before) VALUES (?,?,?,?,?,1,?)');
foreach ($tpls as $t) $stT->execute($t);
$tplIds = $pdo->query('SELECT trigger_event, id FROM cs_communication_templates')->fetchAll(PDO::FETCH_KEY_PAIR);

$rules = [
    ['Recordatorio renovación', 'policy_expiring', [['field' => 'days_to_expiry', 'operator' => '<=', 'value' => '30']], $tplIds['renewal_reminder']],
    ['Bienvenida nuevo cliente', 'client_created', [], $tplIds['welcome']],
    ['Siniestro tramitado', 'claim_resolved', [['field' => 'status', 'operator' => '=', 'value' => 'resuelto']], $tplIds['claim_resolved']],
];
$stRu = $pdo->prepare('INSERT INTO cs_automation_rules (name, trigger_event, conditions, template_id, is_active) VALUES (?,?,?,?,1)');
foreach ($rules as $r) $stRu->execute([$r[0], $r[1], json_encode($r[2], JSON_UNESCAPED_UNICODE), $r[3]]);

// ═══ MOD-10 · Comunicaciones ═════════════════════════════════════════════
$comms = [
    // cliIdx, polIdx, sinIdx, proIdx, agent, channel, dir, subject, body, outcome, dur, scheduledRel, completedRel, status
    [0, 0, null, null, $agLaura, 'llamada', 'saliente', null, null, 'Avisada del vencimiento en 18 días. Interesada en comparar precio.', 8, null, '-2 days', 'completada'],
    [0, 0, 0, null, $agLaura, 'email', 'saliente', 'Documentación siniestro AUT-' . $Y . '-00821', 'Te adjunto el parte amistoso para firmar.', null, null, null, '-4 days', 'completada'],
    [1, 1, null, null, $agJose, 'whatsapp', 'entrante', null, 'Cliente pregunta si el seguro cubre conductor ocasional.', 'Resuelto: sí, mayores de 25.', null, null, '-1 days', 'completada'],
    [2, 2, 1, null, $agLaura, 'llamada', 'entrante', null, null, 'Informa avance de secado del piso. Perito visita el jueves.', 6, null, '-3 days', 'completada'],
    [3, 3, null, null, $agMarina, 'reunion', 'saliente', 'Revisión anual de coberturas', 'Revisión de capital de vida y beneficiarios.', 'Aumentará capital en renovación.', 45, null, '-10 days', 'completada'],
    [13, 9, 3, null, $agJose, 'email', 'saliente', 'Ciberincidente: checklist de evidencias', 'Enviada lista de logs y evidencias que pide la compañía.', null, null, null, '-1 days', 'completada'],
    [4, null, null, null, $agJose, 'email', 'saliente', 'Bienvenida a Nexo Seguros', 'Email de bienvenida con acceso al portal.', null, null, null, '-30 days', 'completada'],
    [null, null, null, 4, $agDavid, 'reunion', 'saliente', 'Reunión multirriesgo Hnos. Aguilar', null, null, 60, '+4 days 10:00', null, 'planificada'],
    [null, null, null, 7, $agDavid, 'llamada', 'saliente', null, null, null, null, '+1 days 12:30', null, 'planificada'],
    [5, 10, null, null, $agLaura, 'llamada', 'saliente', null, null, 'Sin respuesta. Segundo intento mañana.', 2, null, '-1 days', 'completada'],
    [7, 20, null, null, $agJose, 'email', 'saliente', 'Propuesta RC hostelería', 'Propuesta anual RC explotación + patronal.', null, null, null, '-12 days', 'completada'],
    [10, 5, 2, null, $agDavid, 'email', 'entrante', 'Factura reposición luna', 'Cliente envía factura del cristalero para reembolso.', null, null, null, '-5 days', 'completada'],
    [8, null, null, null, $agLaura, 'whatsapp', 'saliente', null, 'Enviada propuesta de hogar para su nuevo piso.', 'Leída. Pendiente decisión.', null, null, '-6 days', 'completada'],
    [11, 6, null, null, $agMarina, 'carta', 'saliente', 'Condiciones renovación RC sanitaria', 'Carta certificada con condiciones renovadas.', null, null, null, '-15 days', 'completada'],
    [9, null, null, null, $agMarina, 'llamada', 'saliente', null, null, 'Cliente jubilado, revisar decesos familiar en otoño.', 12, null, '-22 days', 'completada'],
];
foreach ($comms as $cm) {
    $pdo->prepare("INSERT INTO cs_communications (client_id, policy_id, siniestro_id, prospect_id, agent_id, channel, direction, subject, body, outcome, duration_minutes, scheduled_at, completed_at, status, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))")
        ->execute([
            $cm[0] !== null ? $cliIds[$cm[0]] : null,
            $cm[1] !== null ? $polIds[$cm[1]] : null,
            $cm[2] !== null ? $sinIds[$cm[2]] : null,
            $cm[3] !== null ? $proIds[$cm[3]] : null,
            $cm[4], $cm[5], $cm[6], $cm[7], $cm[8], $cm[9], $cm[10],
            $cm[11] ? $relT($cm[11]) : null,
            $cm[12] ? $relT($cm[12]) : null,
            $cm[13], $cm[12] ?: '-1 days',
        ]);
}

// ═══ MOD-11 · Tareas ═════════════════════════════════════════════════════
$tasks = [
    // title, type, priority, status, assigned, cliIdx, polIdx, sinIdx, proIdx, dueRel, dueTime
    ['Llamar a María García por renovación auto', 'llamada', 'alta', 'pendiente', $agLaura, 0, 0, null, null, '+0 days', '10:30'],
    ['Enviar parte amistoso firmado a Mapfre', 'gestion', 'urgente', 'pendiente', $agLaura, 0, 0, 0, null, '+0 days', '13:00'],
    ['Preparar comparativa hogar para Silvia Camacho', 'gestion', 'media', 'pendiente', $agLaura, null, null, null, 1, '+1 days', null],
    ['Reunión multirriesgo Hnos. Aguilar', 'reunion', 'alta', 'pendiente', $agDavid, null, null, null, 4, '+4 days', '10:00'],
    ['Reclamar informe pericial a Peritaciones Levante', 'llamada', 'alta', 'pendiente', $agLaura, 2, 2, 1, null, '-2 days', null],
    ['Revisar exclusiones ciber antes de firmar', 'gestion', 'urgente', 'en_progreso', $agDavid, null, null, null, 7, '+2 days', null],
    ['Visita anual Talleres Robledo', 'visita', 'media', 'pendiente', $agDavid, 10, 5, null, null, '+9 days', '09:00'],
    ['Emitir recibo semestral furgoneta', 'gestion', 'media', 'pendiente', $agLaura, 5, 11, null, null, '+3 days', null],
    ['Actualizar beneficiarios póliza vida P. Sánchez', 'gestion', 'baja', 'completada', $agMarina, 3, 3, null, null, '-6 days', null],
    ['Pedir nóminas a Beatriz Lara para RC', 'email', 'media', 'pendiente', $agMarina, null, null, null, 6, '+1 days', null],
    ['Recordatorio: licencia DGS de José caduca pronto', 'recordatorio', 'alta', 'pendiente', $agDavid, null, null, null, null, '+15 days', null],
    ['Llamada seguimiento salud autónomos E. Navarro', 'llamada', 'media', 'pendiente', $agMarina, 6, 16, null, null, '+0 days', '17:00'],
];
foreach ($tasks as $t) {
    $pdo->prepare("INSERT INTO cs_tasks (title, task_type, priority, status, assigned_to, created_by, client_id, policy_id, siniestro_id, prospect_id, due_date, due_time, completed_at, created_at)
                   VALUES (?,?,?,?,?,1,?,?,?,?,?,?,?, datetime('now','-3 days'))")
        ->execute([$t[0], $t[1], $t[2], $t[3], $t[4],
                   $t[5] !== null ? $cliIds[$t[5]] : null,
                   $t[6] !== null ? $polIds[$t[6]] : null,
                   $t[7] !== null ? $sinIds[$t[7]] : null,
                   $t[8] !== null ? $proIds[$t[8]] : null,
                   $rel($t[9]), $t[10], $t[3] === 'completada' ? $relT('-5 days') : null]);
}

// ═══ MOD-12 · Facturas ═══════════════════════════════════════════════════
$invoices = [
    // type, cliIdx, polIdx, agent, issueRel, dueRel, concept, subtotal, tax, method, status, paidRel
    ['recibo_prima', 0, 0, $agLaura, '-20 days', '+10 days', 'Recibo semestral prima Auto Todo Riesgo', 321.25, 0, 'domiciliacion', 'pendiente', null],
    ['recibo_prima', 0, 4, $agLaura, '-8 days', '+7 days', 'Recibo mensual salud familiar', 95.00, 0, 'tarjeta', 'pendiente', null],
    ['recibo_prima', 2, 2, $agLaura, '-40 days', '-10 days', 'Recibo anual hogar', 285.00, 0, 'domiciliacion', 'pendiente', null], // job → vencida
    ['recibo_prima', 10, 5, $agDavid, '-70 days', '-40 days', 'Recibo anual multirriesgo comercio', 890.00, 0, 'domiciliacion', 'pagada', '-42 days'],
    ['factura_honorarios', 12, 12, $agDavid, '-30 days', '+0 days', 'Honorarios estudio riesgo industrial', 350.00, 21, 'transferencia', 'pendiente', null],
    ['recibo_prima', 3, 3, $agMarina, '-95 days', '-65 days', 'Recibo trimestral vida', 105.00, 0, 'transferencia', 'pagada', '-70 days'],
    ['recibo_prima', 13, 9, $agJose, '-15 days', '+15 days', 'Recibo anual ciberseguridad', 1250.00, 0, 'transferencia', 'fraccionada', null],
    ['nota_cargo', 7, 20, $agJose, '-50 days', '-20 days', 'Suplemento ampliación RC patronal', 84.00, 0, 'domiciliacion', 'pagada', '-22 days'],
    ['recibo_prima', 4, 18, $agJose, '-100 days', '-70 days', 'Recibo anual hogar (anulado por cancelación)', 198.00, 0, 'efectivo', 'anulada', null],
    ['recibo_prima', 6, 16, $agMarina, '-10 days', '+20 days', 'Primer recibo salud autónomos', 69.00, 0, 'domiciliacion', 'pendiente', null],
];
$facIds = [];
foreach ($invoices as $i => $f) {
    $num = sprintf('FAC-%s-%04d', $Y, $i + 1);
    $cliId = $cliIds[$f[1]];
    $pol = cs_fetch('cs_polizas', $polIds[$f[2]], true);
    $tax = round($f[7] * $f[8] / 100, 2);
    $pdo->prepare("INSERT INTO cs_facturas (invoice_number, invoice_type, client_id, client_name_cache, policy_id, policy_number_cache, agent_id, issue_date, due_date, concept, subtotal, tax_rate, tax_amount, total, payment_method, status, paid_at, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))")
        ->execute([$num, $f[0], $cliId, cs_client_name($cliRows[$cliId]), $pol['id'], $pol['policy_number'],
                   $f[3], $rel($f[4]), $rel($f[5]), $f[6], $f[7], $f[8], $tax, $f[7] + $tax, $f[9], $f[10],
                   $f[11] ? $rel($f[11]) : null, $f[4]]);
    $facIds[] = (int)$pdo->lastInsertId();
}
// fraccionamiento de la factura ciber (3 plazos)
$cyberFac = $facIds[6];
foreach ([[1, 416.67, '-15 days', '-14 days', 'pagado'], [2, 416.67, '+45 days', null, 'pendiente'], [3, 416.66, '+105 days', null, 'pendiente']] as $pg) {
    $pdo->prepare('INSERT INTO cs_factura_pagos (factura_id, installment_number, amount, due_date, paid_at, status) VALUES (?,?,?,?,?,?)')
        ->execute([$cyberFac, $pg[0], $pg[1], $rel($pg[2]), $pg[3] ? $rel($pg[3]) : null, $pg[4]]);
}

// ═══ MOD-09 · Documentos (ficheros reales en storage) ════════════════════
$docs = [
    // module, cliIdx, polIdx, sinIdx, doc_type, name, expiryRel, clientVisible
    ['polizas', 0, 0, null, 'poliza_firmada', 'condiciones_particulares_AUT-' . $Y . '-00821.pdf', null, true],
    ['polizas', 0, 0, null, 'justificante_pago', 'recibo_prima_1er_semestre.pdf', null, true],
    ['clientes', 0, null, null, 'dni_nie', 'dni_maria_garcia.pdf', '+21 days', false],
    ['clientes', 3, null, null, 'dni_nie', 'dni_pedro_sanchez.pdf', '+3 years', false],
    ['siniestros', 0, 0, 0, 'parte_siniestro', 'parte_amistoso_colision.pdf', null, false],
    ['siniestros', 2, 2, 1, 'informe_perito', 'informe_pericial_fuga_agua.pdf', null, false],
    ['clientes', 10, 5, null, 'contrato', 'contrato_mediacion_talleres_robledo.pdf', '+10 months', false],
    ['polizas', 13, 9, null, 'nota_cobertura', 'nota_cobertura_ciber_lopez.pdf', '+6 months', true],
    ['clientes', 1, null, null, 'consentimiento_rgpd', 'rgpd_carlos_lopez_firmado.pdf', null, false],
];
$docIds = [];
foreach ($docs as $d) {
    $cliId = $d[1] !== null ? $cliIds[$d[1]] : null;
    $fileId = cs_seed_file($pdo, $d[0], $cliId, $d[4], $d[5],
        strtoupper(str_replace('_', ' ', $d[4])), 'Cliente: ' . ($cliId ? cs_client_name($cliRows[$cliId]) : '—'),
        '-' . rand(3, 60) . ' days', $d[7]);
    $pdo->prepare("INSERT INTO cs_documents (file_id, document_type, client_id, policy_id, siniestro_id, version, expiry_date, created_at)
                   VALUES (?,?,?,?,?,1,?, datetime('now','-' || ? || ' days'))")
        ->execute([$fileId, $d[4], $cliId,
                   $d[2] !== null ? $polIds[$d[2]] : null,
                   $d[3] !== null ? $sinIds[$d[3]] : null,
                   $d[6] ? $rel($d[6]) : null, rand(3, 60)]);
    $docIds[] = (int)$pdo->lastInsertId();
}
// versión 2 del parte de siniestro (versionado)
$parentDoc = $docIds[4];
$fileV2 = cs_seed_file($pdo, 'siniestros', $cliIds[0], 'parte_siniestro', 'parte_amistoso_colision_v2.pdf', 'PARTE SINIESTRO v2', 'Con firma de ambos conductores', '-2 days');
$pdo->prepare("INSERT INTO cs_documents (file_id, document_type, client_id, policy_id, siniestro_id, version, parent_document_id, created_at)
               VALUES (?,?,?,?,?,2,?, datetime('now','-2 days'))")
    ->execute([$fileV2, 'parte_siniestro', $cliIds[0], $polIds[0], $sinIds[0], $parentDoc]);

// ═══ MOD-16 · Cumplimiento ═══════════════════════════════════════════════
$compliance = [
    // cliIdx, polIdx, type, status, issuedRel, signedRel, expiryRel
    [0, 0,  'consentimiento_rgpd', 'firmado', '-14 months', '-14 months', null],
    [0, 0,  'ipid', 'entregado', '-11 months', null, null],
    [0, 4,  'cuestionario_salud_prev', 'firmado', '-5 months', '-5 months', null],
    [1, 1,  'consentimiento_rgpd', 'firmado', '-10 months', '-10 months', null],
    [3, 3,  'cuestionario_necesidades', 'firmado', '-14 months', '-14 months', '+22 days'],
    [4, null, 'consentimiento_rgpd', 'pendiente', '-30 days', null, null],
    [6, 16, 'consentimiento_rgpd', 'pendiente', '-10 days', null, null],
    [10, 5, 'contrato_mediacion', 'firmado', '-16 months', '-16 months', '+10 months'],
    [11, 6, 'documento_adecuacion', 'entregado', '-1 months', null, null],
    [13, 9, 'consentimiento_rgpd', 'pendiente', '-6 months', null, null],
    [12, 12, 'ipid', 'firmado', '-9 months', '-9 months', '-5 days'],  // job → caducado
    [8, null, 'cuestionario_previo', 'pendiente', '-8 days', null, null],
];
foreach ($compliance as $c) {
    $type = $c[2] === 'cuestionario_salud_prev' ? 'declaracion_salud' : $c[2];
    $cliId = $cliIds[$c[0]];
    $pdo->prepare("INSERT INTO cs_compliance_docs (client_id, client_name_cache, policy_id, doc_type, status, issued_date, signed_date, expiry_date, created_at)
                   VALUES (?,?,?,?,?,?,?,?, datetime('now', ?))")
        ->execute([$cliId, cs_client_name($cliRows[$cliId]),
                   $c[1] !== null ? $polIds[$c[1]] : null, $type, $c[3],
                   $c[4] ? $rel($c[4]) : null, $c[5] ? $rel($c[5]) : null, $c[6] ? $rel($c[6]) : null, $c[4] ?: '-30 days']);
}

// ═══ MOD-17 · Tickets ════════════════════════════════════════════════════
$tickets = [
    // title, cat, priority, status, cliIdx, polIdx, sinIdx, agent, origin, desc, openedRel, firstRespRel, resolvedRel, responses[[author,visible,msg,rel]]
    ['Duplicado de recibo pagado', 'facturacion', 'baja', 'resuelto', 3, 3, null, $agMarina, 'email',
     'El cliente solicita justificante del último recibo trimestral.', '-9 days', '-9 days', '-8 days',
     [['Marina Salas', 1, 'Te adjunto el justificante del recibo de abril. ¡Gracias!', '-8 days']]],
    ['¿Mi póliza cubre conductor ocasional?', 'consulta_poliza', 'media', 'cerrado', 1, 1, null, $agJose, 'telefono',
     'Consulta sobre conductores ocasionales mayores de 25 años.', '-15 days', '-15 days', '-14 days',
     [['José Ruiz', 1, 'Sí: tu modalidad cubre conductores ocasionales mayores de 25 años con carné +2 años.', '-14 days']]],
    ['Estado de mi siniestro de agua', 'gestion_siniestro', 'alta', 'en_proceso', 2, 2, 1, $agLaura, 'portal_cliente',
     'Quisiera saber cuándo vendrá el perito y si puedo reparar ya.', '-4 days', '-3 days', null,
     [['Laura Gómez', 1, 'El perito visitará el jueves. No repares hasta que documente los daños, por favor.', '-3 days'],
      ['Laura Gómez', 0, 'Nota interna: reclamado informe a Peritaciones Levante por segunda vez.', '-2 days']]],
    ['Cambio de cuenta bancaria', 'modificacion_datos', 'media', 'pendiente_cliente', 0, 0, null, $agLaura, 'agente',
     'La clienta quiere domiciliar los recibos en otra cuenta.', '-6 days', '-6 days', null,
     [['Laura Gómez', 1, 'Necesitamos justificante de titularidad de la nueva cuenta para el cambio.', '-6 days']]],
    ['Web caída tras ciberataque: ¿qué cubre mi póliza?', 'gestion_siniestro', 'urgente', 'abierto', 13, 9, 3, $agJose, 'portal_cliente',
     'Necesitamos confirmación urgente de coberturas de pérdida de beneficio.', '-1 days', null, null, []],
    ['Queja: demora en respuesta de la compañía', 'queja', 'alta', 'pendiente_compania', 10, 5, 2, $agDavid, 'email',
     'El cliente se queja de que la compañía tarda en autorizar la reposición de la luna.', '-11 days', '-10 days', null,
     [['David Ortega', 1, 'Hemos escalado tu caso al responsable de zona de la compañía.', '-10 days']]],
];
$sinMap = $sinIds;
foreach ($tickets as $i => $t) {
    $num = sprintf('TKT-%s-%04d', $Y, $i + 1);
    $cliId = $cliIds[$t[4]];
    $pdo->prepare("INSERT INTO cs_tickets (ticket_number, title, category, priority, status, client_id, client_name_cache, policy_id, siniestro_id, agent_id, origin, description, opened_at, first_response_at, resolved_at, closed_at, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, datetime('now', ?))")
        ->execute([$num, $t[0], $t[1], $t[2], $t[3], $cliId, cs_client_name($cliRows[$cliId]),
                   $t[5] !== null ? $polIds[$t[5]] : null,
                   $t[6] !== null ? $sinMap[$t[6]] : null,
                   $t[7], $t[8], $t[9], $relT($t[10]), $t[11] ? $relT($t[11]) : null,
                   $t[12] ? $relT($t[12]) : null, $t[3] === 'cerrado' ? $relT($t[12]) : null, $t[10]]);
    $tid = (int)$pdo->lastInsertId();
    foreach ($t[13] as $resp) {
        $pdo->prepare("INSERT INTO cs_ticket_responses (ticket_id, user_id, author_name, is_client_visible, message, created_at)
                       VALUES (?,1,?,?,?, datetime('now', ?))")
            ->execute([$tid, $resp[0], $resp[1], $resp[2], $resp[3]]);
    }
}

// ═══ MOD-18 · Campañas ═══════════════════════════════════════════════════
$pdo->prepare("INSERT INTO cs_campaigns (name, type, status, subject, body, segment_type, segment_filters, sent_at, recipient_count, opened_count, clicked_count, bounced_count, created_by, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1, datetime('now','-20 days'))")
    ->execute(['Campaña renovación autos primavera', 'email', 'enviada',
               'Renueva tu seguro de auto con hasta un 12% de descuento',
               "Hola {{client_name}},\n\nSe acerca la renovación de tu seguro de auto y este año tenemos condiciones especiales negociadas con nuestras compañías.\n\nResponde a este correo y tu agente te preparará una comparativa sin compromiso.",
               'por_tipo_poliza', json_encode(['types' => ['auto']]), $relT('-18 days'), 5, 3, 1, 0]);
$cam1 = (int)$pdo->lastInsertId();
$autoClients = [0, 1, 3, 5, 7];
foreach ($autoClients as $j => $idx) {
    $cliId = $cliIds[$idx];
    $status = $j < 1 ? 'click' : ($j < 3 ? 'abierto' : 'enviado');
    $pdo->prepare("INSERT INTO cs_campaign_recipients (campaign_id, client_id, email, status, sent_at, opened_at, clicked_at) VALUES (?,?,?,?,?,?,?)")
        ->execute([$cam1, $cliId, $cliRows[$cliId]['email'], $status, $relT('-18 days'),
                   in_array($status, ['abierto', 'click'], true) ? $relT('-17 days') : null,
                   $status === 'click' ? $relT('-17 days') : null]);
}
$pdo->prepare("INSERT INTO cs_campaigns (name, type, status, subject, body, segment_type, segment_filters, scheduled_at, recipient_count, created_by, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,1, datetime('now','-2 days'))")
    ->execute(['Aviso vencimientos verano', 'email', 'programada',
               'Tus seguros, listos antes de vacaciones',
               "Hola {{client_name}},\n\nAntes del verano revisamos contigo los vencimientos de tus pólizas para que viajes tranquilo.",
               'por_vencimiento', json_encode(['from' => date('Y-m-d'), 'to' => $rel('+60 days')]), $relT('+1 days 09:00'), 4]);
$cam2 = (int)$pdo->lastInsertId();
foreach ([0, 3, 5, 7] as $idx) {
    $cliId = $cliIds[$idx];
    $pdo->prepare("INSERT INTO cs_campaign_recipients (campaign_id, client_id, email, status) VALUES (?,?,?,'pendiente')")
        ->execute([$cam2, $cliId, $cliRows[$cliId]['email']]);
}
$pdo->prepare("INSERT INTO cs_campaigns (name, type, status, subject, body, segment_type, created_by, created_at)
               VALUES (?,?,?,?,?,?,1, datetime('now','-1 days'))")
    ->execute(['Borrador: novedades ciberseguros PYME', 'email', 'borrador',
               'Protege tu negocio digital', "Hola {{client_name}},\n\n[Contenido pendiente de redactar]", 'por_estado_cliente']);

// ═══ MOD-19 · Portal ═════════════════════════════════════════════════════
$pdo->prepare("INSERT INTO cs_portal_users (client_id, email, password, status, last_login, created_at) VALUES (?,?,?,?,?, datetime('now','-200 days'))")
    ->execute([$cliIds[0], 'maria.garcia@example.com', password_hash('demo1234', PASSWORD_DEFAULT), 'activo', $relT('-2 days')]);
$pdo->prepare("INSERT INTO cs_portal_users (client_id, email, password, status, activation_token) VALUES (?,?,?,?,?)")
    ->execute([$cliIds[3], 'pedro.sanchez@example.com', '', 'pendiente_activacion', bin2hex(random_bytes(16))]);
$pdo->prepare("INSERT INTO cs_portal_users (client_id, email, password, status, last_login, created_at) VALUES (?,?,?,?,?, datetime('now','-100 days'))")
    ->execute([$cliIds[10], 'admin@talleresrobledo.es', password_hash('demo1234', PASSWORD_DEFAULT), 'activo', $relT('-8 days')]);

// ═══ MOD-20 · Historial de importaciones ═════════════════════════════════
$pdo->prepare("INSERT INTO cs_import_logs (import_type, user_id, file_name, total_rows, imported_rows, error_rows, duplicate_rows, status, report, created_at)
               VALUES ('clientes',1,'cartera_clientes_migracion.xlsx',120,112,5,3,'con_errores',?, datetime('now','-90 days'))")
    ->execute([json_encode(['errors' => [['row' => 14, 'error' => 'NIF con formato inválido'], ['row' => 27, 'error' => 'Email no válido']]], JSON_UNESCAPED_UNICODE)]);
$pdo->prepare("INSERT INTO cs_import_logs (import_type, user_id, file_name, total_rows, imported_rows, error_rows, duplicate_rows, status, created_at)
               VALUES ('polizas',1,'polizas_ramo_auto.csv',45,45,0,0,'completado', datetime('now','-60 days'))")->execute();

// ═══ Notificaciones iniciales + auditoría de ejemplo ═════════════════════
cs_notify(1, 'info', 'CRM de correduría instalado', 'Los 20 módulos están activos. Explora el panel para empezar.', 'router.php?view=correduria_dashboard');
cs_audit('clientes', $cliIds[0], 'editar', 'phone_mobile', '612 000 000', '612 345 678');
cs_audit('polizas', $polIds[0], 'editar', 'premium_annual', '598.00', '642.50');
cs_audit('polizas', $polIds[0], 'cambiar_estado', 'status', 'pendiente', 'activa');

// ═══ Ejecutar jobs diarios: crea renovaciones vivas, marca vencidas, etc. ═
cs_run_daily_jobs($pdo, true);
