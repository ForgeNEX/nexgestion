<?php
// action formato_save — guarda las specs de formato de una plataforma.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_ajustes', 'permission' => 'rrss_ajustes.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $plataforma = (string) ($_POST['plataforma'] ?? '');
    $pl = gr_platform($plataforma);
    if (!$pl) { return ['ok' => false, 'error' => 'Plataforma no soportada.']; }

    $maxTexto = max(0, (int) ($_POST['max_texto'] ?? 0));
    $hOpt = max(0, (int) ($_POST['hashtags_optimos'] ?? 0));
    $hMax = max(0, (int) ($_POST['max_hashtags'] ?? 0));
    $carrusel = max(0, (int) ($_POST['carrusel_max'] ?? 0));
    if ($hMax > 0 && $hOpt > $hMax) {
        return ['ok' => false, 'error' => 'Los hashtags recomendados no pueden superar el máximo.'];
    }
    if ($maxTexto > 200000) { return ['ok' => false, 'error' => 'El máximo de caracteres no es razonable.']; }

    // Partimos de los defaults para conservar ratios/medidas y solo pisamos lo editable.
    $specs = gr_format_defaults()[$plataforma] ?? [];
    $specs['max_texto'] = $maxTexto;
    $specs['hashtags_optimos'] = $hOpt;
    $specs['max_hashtags'] = $hMax;
    if ($carrusel > 0) { $specs['carrusel_max'] = $carrusel; } else { unset($specs['carrusel_max']); }
    $specs['requiere_media'] = !empty($_POST['requiere_media']);
    $specs['requiere_video'] = !empty($_POST['requiere_video']);
    $rec = trim((string) ($_POST['recomendaciones'] ?? ''));
    if ($rec !== '') { $specs['recomendaciones'] = $rec; }

    $chk = $pdo->prepare('SELECT id FROM gr_formatos WHERE plataforma = ?');
    $chk->execute([$plataforma]);
    if ($chk->fetchColumn()) {
        $pdo->prepare('UPDATE gr_formatos SET specs_json = ?, updated_at = CURRENT_TIMESTAMP WHERE plataforma = ?')
            ->execute([gr_json_enc($specs), $plataforma]);
    } else {
        $pdo->prepare('INSERT INTO gr_formatos (plataforma, specs_json, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)')
            ->execute([$plataforma, gr_json_enc($specs)]);
    }

    return ['ok' => true, 'message' => 'Formato de ' . $pl['nombre'] . ' actualizado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss formato_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el formato.'];
}
