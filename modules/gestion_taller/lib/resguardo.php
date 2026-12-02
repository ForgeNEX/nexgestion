<?php
/**
 * Resguardo de entrada (documento para el cliente al dejar el vehículo).
 *
 * Solo los datos obligatorios, sacados de la recepción y de la orden; la
 * pantalla de Recepción no cambia. Los datos del taller (Configuración del CRM,
 * settings.business_*) solo aparecen en el documento.
 *
 * - gtres_cuerpo(): HTML del documento (tablas: lo entiende también el
 *   generador de PDF del core, que no admite flexbox ni rejilla).
 * - gtres_pdf(): PDF con \App\Pdf\PdfRenderer (core); null si no existe.
 * - gtres_enviar(): correo al cliente con el PDF adjunto.
 *
 * Las firmas viajan como imágenes data: (el generador de PDF no resuelve URLs de la app).
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/cierre.php';
require_once __DIR__ . '/tipos_taller.php';
if (is_file(__DIR__ . '/orden_flujo.php')) {
    require_once __DIR__ . '/orden_flujo.php';
}
if (is_file(__DIR__ . '/facturacion.php')) {
    require_once __DIR__ . '/facturacion.php';
}

if (!function_exists('gtres_condiciones_defecto')) {
    function gtres_condiciones_defecto(): string
    {
        return 'El taller no se hace responsable de objetos de valor no declarados en el presente resguardo. Este documento acredita la entrega del vehículo descrito para su reparación/revisión y será necesario para su retirada. El plazo de entrega indicado es orientativo y puede variar según disponibilidad de piezas. Al firmar, el cliente autoriza al taller a realizar el diagnóstico inicial del vehículo.';
    }
}

if (!function_exists('gtres_color_nombre')) {
    /** Nombre aproximado de un color #rrggbb (el más cercano de una paleta corta). */
    function gtres_color_nombre(string $hex): string
    {
        if (!preg_match('/^#?([0-9a-f]{6})$/i', trim($hex), $m)) {
            return trim($hex);
        }
        $c = array_map('hexdec', str_split($m[1], 2));
        $paleta = [
            'Blanco' => [245, 245, 245], 'Negro' => [20, 20, 20], 'Gris' => [128, 128, 128], 'Plata' => [192, 192, 192],
            'Gris oscuro' => [70, 75, 80], 'Rojo' => [200, 30, 40], 'Granate' => [120, 20, 35], 'Azul' => [30, 80, 190],
            'Azul marino' => [20, 35, 80], 'Azul claro' => [120, 170, 220], 'Verde' => [40, 140, 70], 'Verde oscuro' => [20, 70, 40],
            'Amarillo' => [240, 210, 40], 'Naranja' => [240, 130, 30], 'Marrón' => [110, 70, 40], 'Beige' => [215, 195, 160],
            'Morado' => [110, 50, 140], 'Rosa' => [230, 130, 170], 'Gris azulado' => [88, 112, 131],
        ];
        $mejor = '';
        $dist = PHP_INT_MAX;
        foreach ($paleta as $nombre => $rgb) {
            $d = ($c[0] - $rgb[0]) ** 2 + ($c[1] - $rgb[1]) ** 2 + ($c[2] - $rgb[2]) ** 2;
            if ($d < $dist) {
                $dist = $d;
                $mejor = $nombre;
            }
        }
        return $mejor;
    }
}

if (!function_exists('gtres_datos')) {
    /** Datos del resguardo de una orden; null si no existe. */
    function gtres_datos(PDO $pdo, int $orderId): ?array
    {
        $o = gtdoc_orden($pdo, $orderId);
        if ($o === null) {
            return null;
        }
        $nombreUsuario = static function (int $id) use ($pdo): string {
            if ($id <= 0) {
                return '';
            }
            try {
                $st = $pdo->prepare('SELECT name FROM users WHERE id = ?');
                $st->execute([$id]);
                return trim((string) ($st->fetchColumn() ?: ''));
            } catch (Throwable $e) {
                return '';
            }
        };
        // Km de entrada: la lectura registrada con la orden; si no, la de la ficha.
        $km = null;
        foreach (['SELECT km FROM mod_gt_veh_km WHERE work_order_id = ? ORDER BY id ASC LIMIT 1', 'SELECT km_entrada FROM mod_gt_ot_ordenes WHERE work_order_id = ?'] as $sql) {
            try {
                $st = $pdo->prepare($sql);
                $st->execute([$orderId]);
                $v = $st->fetchColumn();
                if ($v !== false && $v !== null && (int) $v > 0) {
                    $km = (int) $v;
                    break;
                }
            } catch (Throwable $e) {
            }
        }
        if ($km === null && (int) ($o['mileage'] ?? 0) > 0) {
            $km = (int) $o['mileage'];
        }
        $cli = function_exists('gtf_cliente_fiscal') ? gtf_cliente_fiscal($pdo, (int) $o['client_id']) : [];
        $check = json_decode((string) ($o['intake_checklist_json'] ?? ''), true) ?: [];
        $tipoVeh = gt_vehicle_tipo_de_orden($pdo, $orderId);
        $perfil = gt_recepcion_perfil($tipoVeh);
        $esCoche = (string) ($perfil['familia'] ?? 'coche') === 'coche';
        $color = '';
        try {
            $st = $pdo->prepare('SELECT color FROM mod_gt_vehicles WHERE id = ?');
            $st->execute([(int) $o['vehicle_id']]);
            $color = (string) ($st->fetchColumn() ?: '');
        } catch (Throwable $e) {
        }
        $entrada = (string) (($o['opened_at'] ?? '') ?: ($o['created_at'] ?? ''));
        $autorizadas = [];
        foreach (array_keys(gt_recepcion_autorizaciones()) as $k) {
            if ((string) ($o[$k] ?? '') === 'si') {
                $autorizadas[] = gt_recepcion_autorizacion_texto($k, $o);
            }
        }
        return [
            'numero' => (string) $o['numero'],
            'entrada' => $entrada,
            'recibido_por' => $nombreUsuario((int) ($o['created_by_user_id'] ?? 0)) ?: (string) ($o['assigned_user_name'] ?? ''),
            'entrega_estimada' => (string) ($o['promised_delivery_at'] ?? ''),
            'cliente' => [
                'nombre' => (string) ($o['client_name'] ?? ''),
                'telefono' => (string) (($cli['telefono'] ?? '') !== '' ? $cli['telefono'] : ($o['client_phone'] ?? '')),
                'email' => (string) (($cli['email'] ?? '') !== '' ? $cli['email'] : ($o['client_email'] ?? '')),
                'nif' => (string) ($cli['nif'] ?? ''),
            ],
            'vehiculo' => [
                'matricula' => (string) ($o['plate'] ?? ''),
                'marca_modelo' => trim((string) ($o['brand'] ?? '') . ' ' . (string) ($o['model'] ?? '')),
                'color' => $color !== '' ? gtres_color_nombre($color) : '',
                'color_hex' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : '',
                'km' => $km,
                'energia_label' => $perfil['energia'] ? (string) ($perfil['energia_label'] ?? 'Nivel de combustible') : '',
                'energia' => $perfil['energia'] ? (gt_fuel_level_options()[(string) ($o['intake_fuel_level'] ?? '')] ?? '') : '',
            ],
            'motivo' => (string) ($o['breakdown_reason'] ?? ''),
            'estado' => [
                'golpes' => trim((string) ($o['intake_visible_damage'] ?? '')) !== '',
                // Casillas del checklist de coches y furgonetas; en motos, bicis… no aplican (no indicado).
                'objetos_valor' => $esCoche ? empty($check['sin_objetos_valor']) : null,
                'rueda_repuesto' => $esCoche ? !empty($check['rueda_repuesto']) : null,
                'observaciones' => trim(implode("\n", array_filter([
                    trim((string) ($o['intake_visible_damage'] ?? '')) !== '' ? 'Daños: ' . trim((string) $o['intake_visible_damage']) : '',
                    trim((string) ($o['intake_warning_lights'] ?? '')) !== '' ? 'Testigos: ' . trim((string) $o['intake_warning_lights']) : '',
                    trim((string) ($o['intake_accessories'] ?? '')) !== '' ? 'Accesorios / objetos declarados: ' . trim((string) $o['intake_accessories']) : '',
                ]))),
            ],
            'presupuesto' => gt_recepcion_presupuesto_opciones()[(string) ($o['presupuesto_opcion'] ?? '')] ?? gt_recepcion_presupuesto_opciones()['solicita'],
            'presupuesto_limite' => (string) ($o['presupuesto_opcion'] ?? '') === 'limite' && (float) ($o['presupuesto_limite'] ?? 0) > 0 ? (float) $o['presupuesto_limite'] : null,
            'piezas' => gt_recepcion_piezas_opciones()[(string) ($o['piezas_sustituidas'] ?? '')] ?? gt_recepcion_piezas_opciones()['entregar'],
            'autorizadas' => $autorizadas,
            'firma_cliente' => (string) ($o['intake_signature_data'] ?? ''),
            'firma_taller' => (string) ($o['intake_signature_taller'] ?? ''),
            'firma_papel' => (int) ($o['firma_papel'] ?? 0) === 1,
        ];
    }
}

if (!function_exists('gtres_css')) {
    function gtres_css(): string
    {
        return '.gtres{font-family:"DejaVu Sans",Arial,sans-serif;font-size:10.5px;color:#222;line-height:1.35}'
            . '.gtres table{border-collapse:collapse;width:100%}'
            . '.gtres .cab{background:#222;color:#fff}.gtres .cab td{padding:16px 18px;vertical-align:middle}'
            . '.gtres .franja{background:#b42332;width:10px;padding:0!important}'
            . '.gtres .taller{font-size:19px;font-weight:bold;letter-spacing:.3px}.gtres .tdat{color:#ddd;font-size:9.5px;margin-top:4px}'
            . '.gtres .tit{color:#e0414f;font-weight:bold;font-size:15px;text-align:right;white-space:nowrap}.gtres .ot{text-align:right;color:#ddd;font-size:10px;margin-top:4px}'
            . '.gtres .sec{margin:14px 0 4px;background:#f0f0f0;border-left:4px solid #b42332;padding:5px 9px;font-weight:bold;font-size:11px;text-transform:uppercase}'
            . '.gtres .campos td{padding:5px 9px 2px;vertical-align:bottom}.gtres .et{color:#666;font-size:9px}.gtres .val{border-bottom:1px solid #999;min-height:13px;padding:1px 0 2px;font-size:10.5px}'
            . '.gtres .chk td{padding:6px 9px;font-size:10px}.gtres .cajita{display:inline-block;width:10px;height:10px;border:1px solid #555;text-align:center;line-height:10px;font-size:9px;margin-right:4px}'
            . '.gtres .cond{padding:6px 9px;font-size:9.5px;color:#333}.gtres .cond p{margin:0 0 4px}'
            . '.gtres .firmas td{width:50%;padding:18px 24px 0;text-align:center;vertical-align:bottom}.gtres .firmas img{max-height:70px;max-width:220px}'
            . '.gtres .linea{border-top:1px solid #555;padding-top:4px;color:#444;font-size:10px}'
            . '.gtres .pie{text-align:center;color:#555;font-size:9px;margin-top:14px}.gtres .legal{color:#777;font-size:7.5px;margin-top:6px;text-align:justify}'
            . '.gtres .sw{display:inline-block;width:9px;height:9px;border:1px solid #888;margin-right:4px;vertical-align:middle}'
            . '@page{size:A4;margin:12mm}';
    }
}

if (!function_exists('gtres_cuerpo')) {
    /**
     * HTML del resguardo (sin <html>): se usa para imprimir, para el PDF y en el correo.
     * $paraFirmar: sin las firmas digitales, con los huecos para firmar en papel.
     */
    function gtres_cuerpo(PDO $pdo, int $orderId, bool $paraFirmar = false): string
    {
        $d = gtres_datos($pdo, $orderId);
        if ($d === null) {
            return '';
        }
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $e = gtdoc_empresa($pdo);
        $aj = gtdoc_ajustes($pdo);
        $campo = static fn (string $et, string $val, string $ancho = '') => '<td' . ($ancho !== '' ? ' style="width:' . $ancho . '"' : '') . '><div class="et">' . $h($et) . '</div><div class="val">' . ($val !== '' ? $h($val) : '&nbsp;') . '</div></td>';
        $caja = static fn (?bool $si, string $et) => '<td><span class="cajita">' . ($si === true ? 'X' : '&nbsp;') . '</span>' . $h($et) . ($si === null ? ' <span class="et">(no indicado)</span>' : '') . '</td>';
        $fecha = $d['entrada'] !== '' ? strtotime($d['entrada']) : false;
        $datosTaller = array_filter([
            $e['cif'] !== '' ? 'CIF: ' . $e['cif'] : '',
            $e['telefono'] !== '' ? 'Tel: ' . $e['telefono'] : '',
            $e['direccion'] !== '' ? 'Dirección: ' . $e['direccion'] : '',
        ]);
        $color = $d['vehiculo']['color'];
        $condExtra = '<p><b>Presupuesto previo:</b> ' . $h($d['presupuesto']) . ($d['presupuesto_limite'] !== null ? ': ' . $h(number_format($d['presupuesto_limite'], 2, ',', '.')) . ' € (IVA incluido)' : '') . '. <b>Piezas sustituidas:</b> ' . $h($d['piezas']) . '.</p>';
        if ($d['autorizadas'] !== []) {
            $condExtra .= '<p><b>El cliente autoriza:</b> ' . $h(implode(' ', $d['autorizadas'])) . '</p>';
        }
        if ($paraFirmar) {
            $d['firma_cliente'] = '';
            $d['firma_taller'] = '';
            $d['firma_papel'] = true;
        }
        $firmaCli = $d['firma_cliente'] !== '' ? '<img src="' . $h($d['firma_cliente']) . '" alt="Firma del cliente">' : '<div style="height:60px"></div>';
        $firmaTal = $d['firma_taller'] !== '' ? '<img src="' . $h($d['firma_taller']) . '" alt="Firma del taller">' : '<div style="height:60px"></div>';
        $legal = array_filter([
            $aj['registro'] !== '' ? 'Nº de registro industrial del taller: ' . $aj['registro'] . '.' : '',
            gtdoc_rgpd_texto($aj, $e),
        ]);
        return '<style>' . gtres_css() . '</style><div class="gtres">'
            . '<table class="cab"><tr><td class="franja"></td>'
            . '<td><div class="taller">' . $h(mb_strtoupper($e['nombre'], 'UTF-8')) . '</div><div class="tdat">' . $h(implode('  |  ', $datosTaller)) . '</div></td>'
            . '<td style="width:34%"><div class="tit">RESGUARDO DE ENTRADA</div><div class="ot">Nº OT: <b style="color:#fff">' . $h($d['numero']) . '</b></div></td></tr></table>'
            . '<div class="sec">Datos de entrada</div><table class="campos"><tr>'
            . $campo('Fecha de entrada', $fecha ? date('d/m/Y', $fecha) : '', '30%') . $campo('Hora', $fecha ? date('H:i', $fecha) : '', '18%') . $campo('Recibido por', $d['recibido_por'])
            . '</tr><tr>' . $campo('Fecha estimada de entrega', $d['entrega_estimada'] !== '' ? date('d/m/Y H:i', strtotime($d['entrega_estimada'])) : 'A confirmar') . '<td></td><td></td></tr></table>'
            . '<div class="sec">Datos del cliente</div><table class="campos"><tr>'
            . $campo('Nombre y apellidos', $d['cliente']['nombre'], '62%') . $campo('Teléfono', $d['cliente']['telefono'])
            . '</tr><tr>' . $campo('Email', $d['cliente']['email']) . $campo('DNI/CIF', $d['cliente']['nif']) . '</tr></table>'
            . '<div class="sec">Datos del vehículo</div><table class="campos"><tr>'
            . $campo('Matrícula', $d['vehiculo']['matricula'], '30%') . $campo('Marca y modelo', $d['vehiculo']['marca_modelo'], '40%') . $campo('Color', $color)
            . '</tr><tr>' . $campo('Kilometraje de entrada', $d['vehiculo']['km'] !== null ? number_format((int) $d['vehiculo']['km'], 0, ',', '.') . ' km' : '')
            . ($d['vehiculo']['energia_label'] !== '' ? $campo($d['vehiculo']['energia_label'], $d['vehiculo']['energia']) : '<td></td>') . '<td></td>'
            . '</tr><tr><td colspan="3"><div class="et">Motivo de la visita / avería reportada</div><div class="val">' . nl2br($h($d['motivo'])) . '</div></td></tr></table>'
            . '<div class="sec">Estado del vehículo al entrar</div><table class="chk"><tr>'
            . $caja($d['estado']['golpes'], 'Rayones/golpes visibles') . $caja($d['estado']['objetos_valor'], 'Objetos de valor dentro') . $caja($d['estado']['rueda_repuesto'], 'Rueda de repuesto')
            . '</tr></table><table class="campos"><tr><td><div class="et">Observaciones</div><div class="val">' . ($d['estado']['observaciones'] !== '' ? nl2br($h($d['estado']['observaciones'])) : '&nbsp;') . '</div></td></tr></table>'
            . '<div class="sec">Condiciones</div><div class="cond"><p>' . $h(gtres_condiciones_defecto()) . '</p>' . $condExtra . '</div>'
            . '<table class="firmas"><tr><td>' . $firmaCli . '<div class="linea">Firma del cliente' . ($d['firma_papel'] && $d['firma_cliente'] === '' ? ' (DNI y fecha)' : '') . '</div></td><td>' . $firmaTal . '<div class="linea">Firma y sello del taller</div></td></tr></table>'
            . '<div class="pie">Conserve este resguardo — será necesario para la retirada del vehículo.</div>'
            . ($legal !== [] ? '<div class="legal">' . $h(implode(' ', $legal)) . '</div>' : '')
            . '</div>';
    }
}

if (!function_exists('gtres_documento')) {
    /** Documento HTML completo (para el generador de PDF). */
    function gtres_documento(PDO $pdo, int $orderId, bool $paraFirmar = false): string
    {
        $cuerpo = gtres_cuerpo($pdo, $orderId, $paraFirmar);
        return $cuerpo === '' ? '' : '<!doctype html><html lang="es"><head><meta charset="utf-8"></head><body style="margin:0">' . $cuerpo . '</body></html>';
    }
}

if (!function_exists('gtres_pdf')) {
    /** PDF del resguardo con el generador del core; null si no está disponible o falla. */
    function gtres_pdf(PDO $pdo, int $orderId, bool $paraFirmar = false): ?string
    {
        $html = gtres_documento($pdo, $orderId, $paraFirmar);
        if ($html === '') {
            return null;
        }
        $f = dirname(__DIR__, 3) . '/src/Pdf/PdfRenderer.php';
        if (!class_exists('\App\Pdf\PdfRenderer') && is_file($f)) {
            require_once $f;
        }
        if (!class_exists('\App\Pdf\PdfRenderer')) {
            return null;
        }
        try {
            $pdf = (new \App\Pdf\PdfRenderer())->render($html, 'A4', 'portrait');
            return is_string($pdf) && $pdf !== '' ? $pdf : null;
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtres_pdf: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('gtres_nombre_fichero')) {
    function gtres_nombre_fichero(PDO $pdo, int $orderId, bool $paraFirmar = false): string
    {
        $d = gtres_datos($pdo, $orderId);
        $base = 'resguardo-entrada-' . ($paraFirmar ? 'para-firmar-' : '') . ($d !== null ? $d['numero'] . '-' . $d['vehiculo']['matricula'] : (string) $orderId);
        return (preg_replace('/[^A-Za-z0-9\-]+/', '-', $base) ?: 'resguardo-entrada') . '.pdf';
    }
}

if (!function_exists('gtres_enviar')) {
    /**
     * Envía el resguardo por correo al cliente, con el PDF adjunto (si el core
     * puede generarlo; si no, el resguardo va en el cuerpo del correo).
     * @return array{ok:bool,error?:string,message?:string,order_id?:int}
     */
    function gtres_enviar(PDO $pdo, int $orderId, string $email, ?int $userId): array
    {
        $d = gtres_datos($pdo, $orderId);
        if ($d === null) {
            return ['ok' => false, 'error' => 'La orden no existe.'];
        }
        $email = trim($email) !== '' ? trim($email) : $d['cliente']['email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Indica un correo válido para enviar el resguardo.', 'order_id' => $orderId];
        }
        $core = dirname(__DIR__, 3);
        foreach (['/src/Mail/smtp_mailer.php', '/src/Mail/system_mail_template.php'] as $dep) {
            if (is_file($core . $dep)) {
                require_once $core . $dep;
            }
        }
        $e = gtdoc_empresa($pdo);
        $asunto = 'Resguardo de entrada ' . $d['numero'] . ' · ' . $d['vehiculo']['matricula'];
        $texto = 'Hola ' . $d['cliente']['nombre'] . ",\n\nTe enviamos el resguardo de entrada de tu vehículo " . $d['vehiculo']['matricula']
            . ' (orden ' . $d['numero'] . "). Consérvalo: será necesario para retirarlo.\n\n" . $e['nombre'];
        $pdf = gtres_pdf($pdo, $orderId);
        $adjuntos = [];
        $tmp = '';
        if ($pdf !== null) {
            $tmp = (string) tempnam(sys_get_temp_dir(), 'gtres');
            file_put_contents($tmp, $pdf);
            $adjuntos[] = ['path' => $tmp, 'name' => gtres_nombre_fichero($pdo, $orderId), 'mime' => 'application/pdf'];
        }
        $html = $pdf !== null
            ? '<p>' . nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8')) . '</p><p>Adjunto: resguardo de entrada en PDF.</p>'
            : gtres_documento($pdo, $orderId);
        try {
            if (function_exists('smtp_mailer_send')) {
                $r = smtp_mailer_send($pdo, $email, $asunto, $texto, $html, $d['cliente']['nombre'] ?: null, ['attachments' => $adjuntos]);
            } elseif (function_exists('smtp_mailer_transactional_send')) {
                $r = smtp_mailer_transactional_send($pdo, $email, $asunto, $texto, $pdf !== null ? gtres_documento($pdo, $orderId) : $html, $d['cliente']['nombre'] ?: null);
            } else {
                $r = ['ok' => false, 'error' => 'El envío de correo del CRM no está disponible en esta instalación.'];
            }
        } catch (Throwable $ex) {
            $r = ['ok' => false, 'error' => $ex->getMessage()];
        }
        if ($tmp !== '' && is_file($tmp)) {
            @unlink($tmp);
        }
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => 'No se pudo enviar el resguardo: ' . (string) ($r['error'] ?? 'error del correo') . '.', 'order_id' => $orderId];
        }
        if (function_exists('gtot_evento_taller')) {
            gtot_evento_taller($pdo, $orderId, 'note', 'Resguardo de entrada enviado', 'Enviado por correo a ' . $email . ($pdf !== null ? ' (PDF adjunto)' : ''), false, $userId);
        }
        return ['ok' => true, 'message' => 'Resguardo enviado a ' . $email . ($pdf !== null ? ' con el PDF adjunto.' : '.'), 'order_id' => $orderId];
    }
}
