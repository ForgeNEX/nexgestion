<?php
/**
 * Grupo Huerta · COBROS (tesorería del fork, «COBROS» del organigrama).
 *
 * La facturación la aporta el CORE: el módulo no emite facturas a cliente.
 * hue_tesoreria guarda los cobros previstos/realizados (por cliente, obra y
 * certificación, con el nº de la factura del core como referencia), los pagos
 * (p. ej. de facturas de proveedor) y los depósitos. Este fichero comparte el
 * filtrado entre la vista hue_tesoreria y su exportación.
 *
 * Un movimiento «previsto» cuya fecha ya pasó cuenta como VENCIDO aunque el
 * job diario aún no lo haya marcado (estado efectivo).
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('hue_tes_cliente_expr')) {
    /** Cliente de un movimiento: el suyo o, solo en cobros, el de su obra (un pago a proveedor no es del cliente). */
    function hue_tes_cliente_expr(): string {
        return "CASE WHEN t.tipo = 'cobro' THEN COALESCE(t.client_id, o.client_id) ELSE t.client_id END";
    }
}

if (!function_exists('hue_tes_from_sql')) {
    /** FROM común: movimiento + obra + cliente (propio o, en cobros, el de la obra) + certificación + factura de proveedor. */
    function hue_tes_from_sql(): string {
        return "FROM hue_tesoreria t
                LEFT JOIN hue_obras o ON o.id = t.obra_id
                LEFT JOIN clients cl ON cl.id = " . hue_tes_cliente_expr() . "
                LEFT JOIN hue_certificaciones ce ON ce.id = t.certificacion_id
                LEFT JOIN hue_facturas f ON f.id = t.factura_id";
    }
}

if (!function_exists('hue_tes_filtros')) {
    /**
     * WHERE + parámetros posicionales + chips a partir de $src ($_GET o $_POST+$_GET).
     * Filtros: q, tipo, est (previsto|vencido|realizado, efectivo), cli, obra.
     * @return array{0:string,1:array,2:array}
     */
    function hue_tes_filtros(array $src): array {
        $where = '1=1'; $params = []; $chips = [];
        $hoy = date('Y-m-d');
        $q = trim((string)($src['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (t.concepto LIKE ? OR f.numero LIKE ? OR t.factura_ref LIKE ? OR cl.name LIKE ? OR ce.numero LIKE ?)';
            for ($i = 0; $i < 5; $i++) $params[] = "%$q%";
            $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
        }
        $tipo = (string)($src['tipo'] ?? '');
        if (isset(hue_tipos_tesoreria()[$tipo])) {
            $where .= ' AND t.tipo = ?'; $params[] = $tipo;
            $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . hue_tipos_tesoreria()[$tipo]['label']];
        }
        $est = (string)($src['est'] ?? '');
        if ($est === 'vencido') {
            $where .= " AND (t.estado = 'vencido' OR (t.estado = 'previsto' AND t.fecha_prevista < ?))"; $params[] = $hoy;
        } elseif ($est === 'previsto') {
            $where .= " AND t.estado = 'previsto' AND t.fecha_prevista >= ?"; $params[] = $hoy;
        } elseif ($est === 'realizado') {
            $where .= " AND t.estado = 'realizado'";
        }
        if (isset(hue_estados_tesoreria()[$est])) {
            $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_tesoreria()[$est]['label']];
        }
        $cli = (int)($src['cli'] ?? 0);
        if ($cli > 0) {
            $where .= ' AND ' . hue_tes_cliente_expr() . ' = ?'; $params[] = $cli;
            $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . hue_client_name($cli)];
        }
        $obra = (int)($src['obra'] ?? 0);
        if ($obra > 0) {
            $where .= ' AND t.obra_id = ?'; $params[] = $obra;
            $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . hue_obra_label($obra)];
        }
        return [$where, $params, $chips];
    }
}

if (!function_exists('hue_tes_estado_efectivo')) {
    /** 'vencido' si está previsto con fecha pasada; si no, su estado guardado. */
    function hue_tes_estado_efectivo(array $m): string {
        if (($m['estado'] ?? '') === 'previsto' && (string)($m['fecha_prevista'] ?? '') !== '' && (string)$m['fecha_prevista'] < date('Y-m-d')) {
            return 'vencido';
        }
        return (string)($m['estado'] ?? 'previsto');
    }
}
