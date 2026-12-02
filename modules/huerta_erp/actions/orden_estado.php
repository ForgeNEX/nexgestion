<?php
/**
 * Cambio de estado de una o varias órdenes (ids[] o id). Cerrar como "realizado" genera la
 * producción del técnico (tec_orden_upsert → tec_orden_generar_produccion). Reabrir borra la hora
 * de cierre. Una orden certificada no cambia de estado.
 * POST: ids[]|id, estado*, observaciones (opcional, se añade a las de la orden)
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.gestionar', 'tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';

try {
    $ids = tec_fib_ids($_POST);
    $estado = (string) ($_POST['estado'] ?? '');
    if ($ids === []) {
        return ['ok' => false, 'error' => 'No hay órdenes seleccionadas.'];
    }
    if (!tec_estado_orden_valido($estado)) {
        return ['ok' => false, 'error' => 'Elige un estado válido.'];
    }
    $estados = tec_estados_orden();
    $nota = trim((string) ($_POST['observaciones'] ?? ''));
    $cambiadas = 0;
    $prod = 0;
    $sinProd = 0;
    $bloq = 0;
    $retiradas = 0;
    $pdo->beginTransaction();
    foreach (tec_fib_ordenes_por_ids($pdo, $ids) as $o) {
        if ((string) $o['estado'] === 'certificada' && $estado !== 'certificada') {
            $bloq++;
            continue;
        }
        $d = ['operadora_id' => (int) $o['operadora_id'], 'codigo_externo' => (string) $o['codigo_externo'], 'estado' => $estado];
        if (!($estados[$estado]['cerrada'] ?? false)) {
            $d['cerrada_at'] = null;
        }
        if ($nota !== '') {
            $d['observaciones'] = mb_substr(trim((string) $o['observaciones'] . "\n" . substr(tec_now(), 0, 16) . ' · ' . $nota), 0, 2000);
        }
        $r = tec_orden_upsert($pdo, $d, 'manual');
        if (($estados[(string) $o['estado']]['cerrada'] ?? false) && !($estados[$estado]['cerrada'] ?? false)) {
            $retiradas += tec_fib_reabrir_produccion($pdo, (int) $o['id']);
        }
        if ($r['accion'] === 'actualizada') {
            $cambiadas++;
        }
        if ($estado === 'realizado' && (string) $o['linea'] === 'fibra') {
            $chk = $pdo->prepare('SELECT produccion_generada FROM tec_ordenes WHERE id = :id');
            $chk->execute([':id' => (int) $o['id']]);
            if ((int) $chk->fetchColumn() === 1 && (int) $o['produccion_generada'] !== 1) {
                $prod++;
            } elseif ((int) $o['produccion_generada'] !== 1) {
                $sinProd++;
            }
        }
        tec_log($pdo, 'orden', (int) $o['id'], 'estado', $o['estado'] . ' → ' . $estado, $o['tecnico_id'] !== null ? (int) $o['tecnico_id'] : null);
    }
    $pdo->commit();
    $msg = $cambiadas . ' ' . ($cambiadas === 1 ? 'orden pasa' : 'órdenes pasan') . ' a «' . $estados[$estado]['label'] . '».';
    if ($prod) {
        $msg .= ' ' . $prod . ' ' . ($prod === 1 ? 'producción generada' : 'producciones generadas') . '.';
    }
    if ($sinProd) {
        $msg .= ' ' . $sinProd . ' sin producción (falta técnico o tipo de trabajo del baremo, o el ajuste está desactivado).';
    }
    if ($retiradas) {
        $msg .= ' ' . $retiradas . ' línea(s) de producción pendiente retirada(s) al reabrir.';
    }
    if ($bloq) {
        $msg .= ' ' . $bloq . ' certificada(s) no se tocan.';
    }
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] orden_estado: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el estado: ' . $e->getMessage()];
}
