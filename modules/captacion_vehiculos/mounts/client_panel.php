<?php
/**
 * CAPTACIÓN · mount client.profile.panels — captaciones vinculadas al cliente
 * que se está viendo en el CRM. El core expone el id del cliente en
 * $client_id / $clientId / $client['id'] según la versión: se toman los tres.
 */
require_once __DIR__ . '/../includes/ui.php';

$cvClientId = (int)($client_id ?? $clientId ?? ($client['id'] ?? 0));
$cvFilas = [];
if ($cvClientId > 0) {
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT * FROM cv_captaciones
                                        WHERE cliente_id = ? AND deleted_at IS NULL
                                        ORDER BY id DESC LIMIT 8');
        $st->execute([$cvClientId]);
        $cvFilas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $cvFilas = []; }
}

$cvHtml = '';
if (!$cvFilas) {
    $cvHtml = '<p class="text-[12.5px] text-slate-500 py-2">Este contacto no tiene captaciones registradas.</p>';
} else {
    $cvHtml = '<div class="divide-y divide-slate-100">';
    foreach ($cvFilas as $c) {
        $cvHtml .= '<a href="router.php?view=capt_ficha&id=' . (int)$c['id'] . '"'
                 . ' hx-get="router.php?view=capt_ficha&id=' . (int)$c['id'] . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'
                 . ' class="flex items-center justify-between gap-3 py-2 hover:bg-slate-50 rounded-md px-1 transition-colors">'
                 . '<span class="flex items-center gap-2 min-w-0">'
                 . cv_semaforo_dot($c)
                 . '<span class="text-[12.5px] font-medium text-slate-700 truncate">' . s(cv_captacion_label($c)) . '</span>'
                 . '</span>'
                 . '<span class="flex items-center gap-2 shrink-0">'
                 . cv_opt_badge('estado', (string)$c['estado'])
                 . '<span class="text-[11px] text-slate-500">' . s(cv_date_es((string)($c['fecha_deteccion'] ?: $c['created_at']))) . '</span>'
                 . '</span></a>';
    }
    $cvHtml .= '</div>';
}

echo cv_integration_panel(
    'captacion_vehiculos', 'crosshair', 'Captaciones del contacto', $cvHtml,
    'router.php?view=capt_panel&q=' . rawurlencode((string)($client['name'] ?? '')), 'Ver captaciones'
);
