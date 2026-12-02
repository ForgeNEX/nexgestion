<?php
/**
 * FLOTA · hook ai.context.customer — aporta al asistente IA del core el
 * contexto de vehículos del cliente: reservas y compras (con importes y
 * estados) y el vehículo que entregó como parte de pago si lo hay.
 * Devuelve texto plano (contrato del hook).
 */
$hookTexto = static function (int $clientId): string {
    try {
        $pdo = $GLOBALS['pdo'];
        require_once __DIR__ . '/../includes/helpers.php';

        $out = [];
        $st = $pdo->prepare("SELECT o.tipo, o.estado, o.fecha, o.importe_senal, o.precio_final,
                                    v.matricula, v.marca, v.modelo, v.anio
                             FROM fl_operaciones o JOIN fl_vehiculos v ON v.id = o.vehiculo_id
                             WHERE o.cliente_id = ? ORDER BY o.id DESC LIMIT 6");
        $st->execute([$clientId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $importe = $o['tipo'] === 'reserva'
                ? sprintf('señal %.2f €', (float)$o['importe_senal'])
                : sprintf('importe %.2f €', (float)$o['precio_final']);
            $out[] = sprintf('%s de %s %s %d (%s) el %s, %s — estado de la operación: %s.',
                $o['tipo'] === 'reserva' ? 'Reserva' : 'Compra',
                $o['marca'], $o['modelo'], (int)$o['anio'], $o['matricula'],
                fl_date_es($o['fecha']), $importe,
                fl_estados_operacion()[$o['estado']]['label'] ?? $o['estado']);
        }
        $st = $pdo->prepare("SELECT matricula, marca, modelo, anio, fecha_adquisicion
                             FROM fl_vehiculos WHERE origen_cliente_id = ? AND deleted_at IS NULL LIMIT 3");
        $st->execute([$clientId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $out[] = sprintf('Entregó como origen/parte de pago el %s %s %d (%s) el %s.',
                $v['marca'], $v['modelo'], (int)$v['anio'], $v['matricula'], fl_date_es($v['fecha_adquisicion']));
        }
        return $out ? "Contexto Flota (compraventa de vehículos):\n- " . implode("\n- ", $out) : '';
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
            'module' => 'flota',
            'entity' => 'customer',
            'items'  => [[
                'type'        => 'external.summary',
                'title'       => 'Flota',
                'summary'     => $text,
                'priority'    => 'medium',
                'tokens_hint' => (int) ceil(strlen($text) / 4),
            ]],
        ]);
    }
    return $text;
};
