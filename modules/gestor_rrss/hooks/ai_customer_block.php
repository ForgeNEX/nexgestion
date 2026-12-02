<?php
// hook ai.context.customer — bloque de contexto IA sobre la presencia social del cliente.
// Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable que el core
// invoca con (int $clientId, $collector). Si el colector expone addBlock() se registra el
// bloque ahí y, en cualquier caso, se devuelve texto plano ('' si no aplica).

return static function (int $clientId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'gestor_rrss',
                'entity' => 'customer',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'Presencia en redes sociales',
                    'summary'     => $text,
                    'priority'    => 'medium',
                    'tokens_hint' => (int) ceil(strlen($text) / 4),
                ]],
            ]);
        }
        return $text;
    };

    require_once dirname(__DIR__) . '/includes/helpers.php';

    $grCid = $clientId > 0 ? $clientId : (int) ($_GET['client_id'] ?? 0);
    if ($grCid <= 0) { return ''; }

    try {
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) { return ''; }
        $st = $pdo->prepare('SELECT * FROM gr_marcas WHERE client_id = ? ORDER BY nombre');
        $st->execute([$grCid]);
        $marcas = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$marcas) { return ''; }

        $out = "PRESENCIA EN REDES SOCIALES (gestor_rrss):\n";
        foreach ($marcas as $m) {
            $mid = (int) $m['id'];
            $cu = $pdo->prepare("SELECT plataforma, estado, followers FROM gr_cuentas WHERE marca_id = ? AND estado <> 'desconectada'");
            $cu->execute([$mid]);
            $cuentas = $cu->fetchAll(PDO::FETCH_ASSOC);
            $desde = date('Y-m-d', strtotime('-30 days'));
            $pp = $pdo->prepare("SELECT COUNT(*) FROM gr_posts WHERE marca_id = ? AND estado IN ('publicado','parcial') AND published_at >= ?");
            $pp->execute([$mid, $desde]);
            $pend = $pdo->prepare("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id = ? AND estado = 'nueva'");
            $pend->execute([$mid]);
            $neg = $pdo->prepare("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id = ? AND estado = 'nueva' AND sentimiento = 'negativo'");
            $neg->execute([$mid]);
            $out .= '- Marca «' . $m['nombre'] . '» (' . ($m['sector'] ?? 's/sector') . '): ';
            $plats = [];
            foreach ($cuentas as $c) {
                $plats[] = $c['plataforma'] . ($c['estado'] === 'expirada' ? ' [EXPIRADA]' : '')
                         . ((int) $c['followers'] > 0 ? ' (' . number_format((int) $c['followers'], 0, ',', '.') . ' seg.)' : '');
            }
            $out .= ($plats ? implode(', ', $plats) : 'sin cuentas conectadas') . '. ';
            $out .= 'Publicaciones últimos 30 días: ' . (int) $pp->fetchColumn() . '. ';
            $out .= 'Interacciones sin responder: ' . (int) $pend->fetchColumn();
            $n = (int) $neg->fetchColumn();
            if ($n > 0) { $out .= ' (¡' . $n . ' negativas!)'; }
            $out .= ".\n";
        }
        return $emit($out);
    } catch (Throwable $e) {
        return '';
    }
};
