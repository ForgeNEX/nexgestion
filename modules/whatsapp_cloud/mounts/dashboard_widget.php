<?php
/**
 * mount dashboard.widgets (widget_id="whatsapp_kpis") — tarjeta KPI de
 * WhatsApp para el dashboard general del CRM. Totalmente defensivo: si algo
 * falla no debe romper el dashboard ajeno, se muestran placeholders "—".
 */

if (!isset($pdo) || !($pdo instanceof PDO)) { return; }

require_once __DIR__ . '/../includes/helpers.php';

$waAbiertas = null;
$waPendientes = null;
$waNoLeidasHoy = null;
$waTiempoRespuestaTxt = '—';

try {
    $waAbiertas = (int) $pdo->query("SELECT COUNT(*) FROM wa_conversaciones WHERE estado = 'abierta' AND archivada = 0")->fetchColumn();
} catch (Throwable $e) { $waAbiertas = null; }

try {
    $waPendientes = (int) $pdo->query("SELECT COUNT(*) FROM wa_conversaciones WHERE estado = 'pendiente' AND archivada = 0")->fetchColumn();
} catch (Throwable $e) { $waPendientes = null; }

try {
    $hoy = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(no_leidos), 0) FROM wa_conversaciones
        WHERE archivada = 0 AND no_leidos > 0 AND ultimo_mensaje_en >= :desde");
    $stmt->execute(['desde' => $hoy . ' 00:00:00']);
    $waNoLeidasHoy = (int) $stmt->fetchColumn();
} catch (Throwable $e) { $waNoLeidasHoy = null; }

try {
    $desde7d = date('Y-m-d H:i:s', time() - 7 * 86400);
    $stmt = $pdo->prepare("SELECT primer_mensaje_en, primera_respuesta_en FROM wa_conversaciones
        WHERE creado_en >= :desde AND primer_mensaje_en IS NOT NULL AND primera_respuesta_en IS NOT NULL");
    $stmt->execute(['desde' => $desde7d]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $totalSegundos = 0;
    $n = 0;
    foreach ($rows as $r) {
        $t1 = strtotime((string) $r['primer_mensaje_en']);
        $t2 = strtotime((string) $r['primera_respuesta_en']);
        if ($t1 && $t2 && $t2 >= $t1) {
            $totalSegundos += ($t2 - $t1);
            $n++;
        }
    }
    if ($n > 0) {
        $mediaMin = (int) round(($totalSegundos / $n) / 60);
        if ($mediaMin < 60) {
            $waTiempoRespuestaTxt = $mediaMin . ' min';
        } else {
            $waTiempoRespuestaTxt = round($mediaMin / 60, 1) . ' h';
        }
    } else {
        $waTiempoRespuestaTxt = '—';
    }
} catch (Throwable $e) { $waTiempoRespuestaTxt = '—'; }
?>
<div data-module-root="whatsapp" class="rounded-xl border bg-white p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-semibold flex items-center gap-2" style="color:#1e293b">
            <i data-lucide="message-circle" style="width:16px;height:16px;color:#25D366"></i>WhatsApp · Resumen
        </h3>
        <a href="router.php?view=wa_inbox" hx-get="router.php?view=wa_inbox" hx-target="#main-content"
           hx-swap="innerHTML" hx-push-url="true" class="text-xs font-medium" style="color:#128C7E">Abrir →</a>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:12px">
        <div style="flex:1;min-width:90px">
            <div class="text-xl font-bold" style="color:#1e293b"><?= $waAbiertas === null ? '—' : $waAbiertas ?></div>
            <div class="text-xs" style="color:#64748b">Abiertas</div>
        </div>
        <div style="flex:1;min-width:90px">
            <div class="text-xl font-bold" style="color:<?= $waPendientes ? '#d97706' : '#1e293b' ?>"><?= $waPendientes === null ? '—' : $waPendientes ?></div>
            <div class="text-xs" style="color:#64748b">Pendientes</div>
        </div>
        <div style="flex:1;min-width:90px">
            <div class="text-xl font-bold" style="color:<?= $waNoLeidasHoy ? '#dc2626' : '#1e293b' ?>"><?= $waNoLeidasHoy === null ? '—' : $waNoLeidasHoy ?></div>
            <div class="text-xs" style="color:#64748b">No leídos hoy</div>
        </div>
        <div style="flex:1;min-width:90px">
            <div class="text-xl font-bold" style="color:#128C7E"><?= htmlspecialchars($waTiempoRespuestaTxt, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="text-xs" style="color:#64748b">1ª respuesta (7d)</div>
        </div>
    </div>
</div>
