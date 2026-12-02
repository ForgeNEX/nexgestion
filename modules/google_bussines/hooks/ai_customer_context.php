<?php
/**
 * GOOGLE BUSINESS · hook ai.context.customer — aporta al asistente IA del core
 * el estado de las fichas de Google del cliente: completitud, valoración,
 * reseñas pendientes y última publicación. Devuelve texto plano (contrato).
 */
$hookTexto = static function (int $clientId): string {
    try {
        $pdo = $GLOBALS['pdo'];
        require_once __DIR__ . '/../includes/helpers.php';

        $st = $pdo->prepare('SELECT * FROM gb_listings WHERE cliente_id = ? AND deleted_at IS NULL ORDER BY nombre LIMIT 5');
        $st->execute([$clientId]);
        $fichas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$fichas) return '';

        $out = [];
        foreach ($fichas as $l) {
            $id = (int)$l['id'];
            $q = $pdo->prepare('SELECT AVG(rating), COUNT(*), SUM(CASE WHEN respondida = 0 THEN 1 ELSE 0 END) FROM gb_reviews WHERE listing_id = ?');
            $q->execute([$id]);
            [$avg, $tot, $pend] = $q->fetch(PDO::FETCH_NUM) ?: [null, 0, 0];
            $q = $pdo->prepare("SELECT MAX(fecha_publicado) FROM gb_posts WHERE listing_id = ? AND estado = 'publicado'");
            $q->execute([$id]);
            $ultPost = $q->fetchColumn();
            $out[] = sprintf('Ficha "%s" (%s): completitud %d%%, valoración media %s con %d reseñas (%d sin responder), última publicación %s.',
                $l['nombre'], $l['categoria_principal'] ?: 'sin categoría', (int)$l['completitud'],
                $avg !== null ? number_format((float)$avg, 1, ',', '.') . '★' : 'sin datos',
                (int)$tot, (int)$pend,
                $ultPost ? gb_date_es($ultPost) : 'nunca');
        }
        return "Contexto Google Business (fichas de Google Maps/Búsqueda del cliente):\n- " . implode("\n- ", $out);
    } catch (Throwable $e) {
        return '';
    }
};

/*
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el core invoca el callable con
 * (int $clientId, $collector). Si el colector expone addBlock() el bloque se
 * registra ahí; en cualquier caso se devuelve el texto plano de arriba.
 */
return static function (int $clientId = 0, mixed $collector = null) use ($hookTexto): string {
    $text = $clientId > 0 ? $hookTexto($clientId) : '';
    if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
        $collector->addBlock([
            'module' => 'google_bussines',
            'entity' => 'customer',
            'items'  => [[
                'type'        => 'external.summary',
                'title'       => 'Google Business',
                'summary'     => $text,
                'priority'    => 'medium',
                'tokens_hint' => (int) ceil(strlen($text) / 4),
            ]],
        ]);
    }
    return $text;
};
