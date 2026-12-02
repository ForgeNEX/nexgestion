<?php
/**
 * CORREDURÍA · Scheduler portable.
 * En producción estos jobs corren vía cron del core; en preview (y como
 * fallback) se ejecutan de forma perezosa una vez al día en el bootstrap:
 * cs_run_daily_jobs() se llama desde db.php y usa cs_settings.jobs_last_run
 * como guard. Equivale a los jobs del Kernel: RenovacionAlerts, FacturaVencida,
 * ComplianceAlerts, DocumentoExpiry, LeadScoreUpdate, CampaignSender,
 * PortalActivationCleanup y caducidad de cotizaciones.
 */

require_once __DIR__ . '/helpers.php';

function cs_run_daily_jobs(PDO $pdo, bool $force = false): array {
    $today = date('Y-m-d');
    if (!$force && cs_setting_get('jobs_last_run') === $today) return [];
    cs_setting_set('jobs_last_run', $today, 'system', 'Última ejecución de jobs', 'text');

    $log = [];
    try { $log['renovaciones']  = cs_job_renovaciones($pdo); }        catch (Throwable $e) { $log['renovaciones'] = 'ERR ' . $e->getMessage(); }
    try { $log['facturas']      = cs_job_facturas_vencidas($pdo); }   catch (Throwable $e) { $log['facturas'] = 'ERR ' . $e->getMessage(); }
    try { $log['cumplimiento']  = cs_job_compliance($pdo); }          catch (Throwable $e) { $log['cumplimiento'] = 'ERR ' . $e->getMessage(); }
    try { $log['documentos']    = cs_job_documentos($pdo); }          catch (Throwable $e) { $log['documentos'] = 'ERR ' . $e->getMessage(); }
    try { $log['lead_score']    = cs_job_lead_scores($pdo); }         catch (Throwable $e) { $log['lead_score'] = 'ERR ' . $e->getMessage(); }
    try { $log['campanas']      = cs_job_campaign_sender($pdo); }     catch (Throwable $e) { $log['campanas'] = 'ERR ' . $e->getMessage(); }
    try { $log['cotizaciones']  = cs_job_quotes_expiry($pdo); }       catch (Throwable $e) { $log['cotizaciones'] = 'ERR ' . $e->getMessage(); }
    try { $log['portal']        = cs_job_portal_cleanup($pdo); }      catch (Throwable $e) { $log['portal'] = 'ERR ' . $e->getMessage(); }
    try { $log['polizas']       = cs_job_policies_expired($pdo); }    catch (Throwable $e) { $log['polizas'] = 'ERR ' . $e->getMessage(); }

    cs_setting_set('jobs_last_log', json_encode($log, JSON_UNESCAPED_UNICODE), 'system', 'Log de jobs', 'text');
    return $log;
}

/**
 * RenovacionAlerts (diario 08:00):
 *  1) crea cs_renovaciones para pólizas activas dentro de su ventana de alerta
 *  2) actualiza days_to_expiry y risk_level de las gestiones vivas
 *  3) notifica al agente y envía la plantilla renewal_reminder al cliente
 */
function cs_job_renovaciones(PDO $pdo): string {
    $today = date('Y-m-d');
    $created = 0;

    $rows = $pdo->query("SELECT * FROM cs_polizas
                          WHERE deleted_at IS NULL AND status = 'activa' AND end_date IS NOT NULL
                            AND date(end_date) >= '{$today}'
                            AND " . cs_sql_days_diff($pdo, 'date(end_date)', "'{$today}'") . " <= renewal_alert_days")->fetchAll();
    foreach ($rows as $p) {
        $st = $pdo->prepare('SELECT id FROM cs_renovaciones WHERE policy_id = ? AND expiry_date = ?');
        $st->execute([(int)$p['id'], $p['end_date']]);
        if ($st->fetchColumn()) continue;

        $days = cs_days_until($p['end_date']);
        $risk = $days !== null && $days < 7 ? 'alto' : ($days !== null && $days <= 30 ? 'medio' : 'bajo');
        $pdo->prepare('INSERT INTO cs_renovaciones (policy_id, client_id, client_name_cache, policy_number_cache, insurance_type_cache, company_name_cache, agent_id, expiry_date, days_to_expiry, alert_sent_at, status, risk_level, previous_premium)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([(int)$p['id'], $p['client_id'], $p['client_name_cache'], $p['policy_number'],
                       $p['insurance_type'], $p['company_name_cache'], $p['agent_id'], $p['end_date'],
                       $days, date('Y-m-d H:i:s'), 'pendiente', $risk, $p['premium_annual']]);
        $created++;
        cs_notify(1, 'renovacion', 'Renovación próxima: ' . $p['policy_number'],
            ($p['client_name_cache'] ?? '') . ' · vence ' . cs_date_es($p['end_date']),
            'router.php?view=correduria_renovaciones');
        if (!empty($p['client_id'])) {
            cs_send_template('renewal_reminder', (int)$p['client_id'], [
                'policy_number' => (string)$p['policy_number'],
                'expiry_date'   => cs_date_es($p['end_date']),
            ]);
        }
    }

    // refresco de countdown + riesgo de las renovaciones vivas
    foreach ($pdo->query("SELECT id, expiry_date FROM cs_renovaciones WHERE status IN ('pendiente','contactado','en_negociacion')")->fetchAll() as $r) {
        $days = cs_days_until($r['expiry_date']);
        $risk = $days !== null && $days < 7 ? 'alto' : ($days !== null && $days <= 30 ? 'medio' : 'bajo');
        $pdo->prepare("UPDATE cs_renovaciones SET days_to_expiry = ?, risk_level = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$days, $risk, (int)$r['id']]);
    }
    return "creadas {$created}";
}

/** FacturaVencida (diario 09:00): pendiente + due_date pasada → vencida + aviso. */
function cs_job_facturas_vencidas(PDO $pdo): string {
    $today = date('Y-m-d');
    $n = 0;
    foreach ($pdo->query("SELECT * FROM cs_facturas WHERE deleted_at IS NULL AND status = 'pendiente' AND due_date IS NOT NULL AND date(due_date) < date('{$today}')")->fetchAll() as $f) {
        $pdo->prepare("UPDATE cs_facturas SET status = 'vencida', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$f['id']]);
        cs_audit('facturacion', (int)$f['id'], 'cambiar_estado', 'status', 'pendiente', 'vencida');
        cs_notify(1, 'impago', 'Factura vencida sin pagar: ' . $f['invoice_number'],
            ($f['client_name_cache'] ?? '') . ' · ' . cs_money($f['total']),
            'router.php?view=correduria_factura_detalle&id=' . (int)$f['id']);
        if (!empty($f['client_id'])) {
            cs_log_comm(['client_id' => (int)$f['client_id'], 'policy_id' => $f['policy_id'], 'channel' => 'email',
                         'subject' => 'Recordatorio de pago ' . $f['invoice_number'],
                         'outcome' => 'Aviso automático de impago']);
        }
        $n++;
    }
    $pdo->exec("UPDATE cs_factura_pagos SET status = 'vencido' WHERE status = 'pendiente' AND due_date IS NOT NULL AND date(due_date) < date('{$today}')");
    return "marcadas {$n}";
}

/** ComplianceAlerts (diario 08:30). */
function cs_job_compliance(PDO $pdo): string {
    $today = date('Y-m-d');
    // caducar documentos firmados con expiry pasada
    $pdo->exec("UPDATE cs_compliance_docs SET status = 'caducado', updated_at = CURRENT_TIMESTAMP
                WHERE status IN ('firmado','entregado') AND expiry_date IS NOT NULL AND date(expiry_date) < date('{$today}')");
    // avisos de caducidad a 30 días
    $n = 0;
    foreach ($pdo->query("SELECT * FROM cs_compliance_docs WHERE status != 'caducado' AND expiry_date IS NOT NULL
                           AND date(expiry_date) BETWEEN date('{$today}') AND date('{$today}', '+30 days')")->fetchAll() as $d) {
        cs_notify(1, 'cumplimiento', 'Documento de cumplimiento caduca pronto',
            cs_compliance_types()[$d['doc_type']] . ' de ' . ($d['client_name_cache'] ?? 'cliente #' . $d['client_id']) . ' · ' . cs_date_es($d['expiry_date']),
            'router.php?view=correduria_cumplimiento');
        $n++;
    }
    // clientes sin RGPD (aviso agregado, uno por día)
    $sinRgpd = (int)$pdo->query('SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND gdpr_consent = 0')->fetchColumn();
    if ($sinRgpd > 0) {
        cs_notify(1, 'cumplimiento', $sinRgpd . ' cliente(s) sin consentimiento RGPD',
            'Revisa la sección RGPD del módulo de cumplimiento.',
            'router.php?view=correduria_cumplimiento&tab=rgpd');
    }
    return "avisos {$n}, sin RGPD {$sinRgpd}";
}

/** DocumentoExpiry (diario 09:00): documentos con caducidad a ≤30 días. */
function cs_job_documentos(PDO $pdo): string {
    $today = date('Y-m-d');
    $n = 0;
    foreach ($pdo->query("SELECT d.*, f.original_name FROM cs_documents d LEFT JOIN cs_files f ON f.id = d.file_id
                          WHERE d.deleted_at IS NULL AND d.expiry_date IS NOT NULL
                            AND date(d.expiry_date) BETWEEN date('{$today}') AND date('{$today}', '+30 days')")->fetchAll() as $d) {
        cs_notify(1, 'documento', 'Documento caduca pronto: ' . ($d['original_name'] ?? '#' . $d['id']),
            'Caducidad ' . cs_date_es($d['expiry_date']), 'router.php?view=correduria_documentos');
        $n++;
    }
    return "avisos {$n}";
}

/** LeadScoreUpdate (horario en producción): recalcula scores del pipeline vivo. */
function cs_job_lead_scores(PDO $pdo): string {
    $n = 0;
    foreach ($pdo->query("SELECT * FROM cs_prospectos WHERE deleted_at IS NULL AND stage NOT IN ('ganado','perdido')")->fetchAll() as $p) {
        $score = cs_lead_score($p);
        if ($score !== (int)$p['score']) {
            $pdo->prepare('UPDATE cs_prospectos SET score = ? WHERE id = ?')->execute([$score, (int)$p['id']]);
            $n++;
        }
    }
    return "recalculados {$n}";
}

/** CampaignSender (cada 5 min en producción): envía campañas programadas. */
function cs_job_campaign_sender(PDO $pdo): string {
    $now = date('Y-m-d H:i:s');
    $n = 0;
    foreach ($pdo->query("SELECT * FROM cs_campaigns WHERE status = 'programada' AND scheduled_at IS NOT NULL AND scheduled_at <= '{$now}'")->fetchAll() as $c) {
        $pdo->prepare("UPDATE cs_campaigns SET status = 'enviada', sent_at = ? WHERE id = ?")->execute([$now, (int)$c['id']]);
        $pdo->prepare("UPDATE cs_campaign_recipients SET status = 'enviado', sent_at = ? WHERE campaign_id = ? AND status = 'pendiente'")
            ->execute([$now, (int)$c['id']]);
        cs_notify(1, 'campana', 'Campaña enviada: ' . $c['name'],
            $c['recipient_count'] . ' destinatarios', 'router.php?view=correduria_campana_detalle&id=' . (int)$c['id']);
        $n++;
    }
    return "enviadas {$n}";
}

/** Cotizaciones enviadas cuya validez pasó → vencida. */
function cs_job_quotes_expiry(PDO $pdo): string {
    $today = date('Y-m-d');
    $st = $pdo->prepare("UPDATE cs_cotizaciones SET status = 'vencida', updated_at = CURRENT_TIMESTAMP
                          WHERE deleted_at IS NULL AND status = 'enviada' AND valid_until IS NOT NULL AND date(valid_until) < date(?)");
    $st->execute([$today]);
    return 'caducadas ' . $st->rowCount();
}

/** PortalActivationCleanup (diario): tokens de activación >7 días. */
function cs_job_portal_cleanup(PDO $pdo): string {
    $st = $pdo->prepare("UPDATE cs_portal_users SET activation_token = NULL
                          WHERE activation_token IS NOT NULL AND updated_at < '" . date('Y-m-d H:i:s', strtotime('-7 days')) . "'");
    $st->execute();
    return 'tokens limpiados ' . $st->rowCount();
}

/** Pólizas activas con end_date pasada → estado vencida (coherencia de cartera). */
function cs_job_policies_expired(PDO $pdo): string {
    $today = date('Y-m-d');
    $n = 0;
    foreach ($pdo->query("SELECT id, policy_number FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa' AND end_date IS NOT NULL AND date(end_date) < date('{$today}')")->fetchAll() as $p) {
        $pdo->prepare("UPDATE cs_polizas SET status = 'vencida', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$p['id']]);
        cs_audit('polizas', (int)$p['id'], 'cambiar_estado', 'status', 'activa', 'vencida');
        $n++;
    }
    return "vencidas {$n}";
}
