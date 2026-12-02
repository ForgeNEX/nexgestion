<?php
/**
 * Grupo Huerta · Motor de precios e integraciones entre dominios (el corazón del CRM).
 *
 * Consolida precios REALES en vivo para el motor de presupuestos y ejecuta las
 * integraciones de la columna vertebral:
 *
 *   material   → hue_precio_material(): 1º tarifa de proveedor (preferida o la más
 *                barata con menos de 12 meses), 2º catálogo propio, 3º histórico de
 *                presupuestos aceptados, 4º banco externo de precios. Si no hay dato
 *                real → precio 0 y fuente 'manual' (regla dura: NADA inventado).
 *   mano obra  → hue_coste_hora(): coste real por categoría calculado de partes validados,
 *                si no convenio, si no media de plantilla.
 *   aceptar    → hue_presupuesto_aceptar(): obra + baseline + pedidos borrador.
 *   costes     → hue_coste_add()/hue_coste_real_obra(): libro mayor idempotente.
 *   control    → hue_desviacion_obra(), hue_obra_progreso(), hue_riesgos_calcular().
 *
 * Toda función devuelve la fuente del dato para que la UI la muestre siempre.
 * Fechas en BD siempre ISO (Y-m-d); formato es-ES solo en textos de salida.
 */

require_once __DIR__ . '/helpers.php';

/* ── Utilidades internas del motor ──────────────────────────────────────────── */

if (!function_exists('hue_engine_tipo_obra_label')) {
    /** Etiqueta legible del enum tipo_obra/tipo_proyecto (uso interno del motor). */
    function hue_engine_tipo_obra_label(?string $tipo): string
    {
        $map = [
            'reforma_integral' => 'Reforma integral',
            'bano'             => 'Baño',
            'cocina'           => 'Cocina',
            'obra_nueva'       => 'Obra nueva',
            'local'            => 'Local comercial',
            'rehabilitacion'   => 'Rehabilitación',
            'fachada'          => 'Fachada',
            'otro'             => 'Otro',
        ];
        $tipo = (string)$tipo;
        return $map[$tipo] ?? ucfirst(str_replace('_', ' ', $tipo));
    }
}

/* ── 1 · Precio de material: cascada de fuentes reales ──────────────────────── */

/**
 * Devuelve el mejor precio REAL disponible para un material.
 * Cascada (en orden de confianza): tarifa proveedor → catálogo propio →
 * histórico de obras aceptadas → banco externo → manual (0, sin inventar).
 *
 * @return array{precio: float, fuente: string, proveedor_id: ?int, detalle: string}
 */
function hue_precio_material(PDO $pdo, ?int $materialId, ?string $codigo = null, ?string $descripcion = null): array
{
    $codigo      = trim((string)$codigo);
    $descripcion = trim((string)$descripcion);

    if ($materialId) {
        // Completar codigo/descripcion desde la ficha para las fuentes de respaldo
        $st = $pdo->prepare('SELECT codigo, nombre FROM hue_materiales WHERE id = ?');
        $st->execute([$materialId]);
        if ($mat = $st->fetch(PDO::FETCH_ASSOC)) {
            if ($codigo === '')      $codigo = (string)$mat['codigo'];
            if ($descripcion === '') $descripcion = (string)$mat['nombre'];
        } else {
            $materialId = null; // id huérfano: seguir con codigo/descripcion
        }
    } else {
        // Sin id: localizar el material por código exacto o nombre parecido
        if ($codigo !== '') {
            $st = $pdo->prepare('SELECT id FROM hue_materiales WHERE codigo = ? LIMIT 1');
            $st->execute([$codigo]);
            $materialId = (int)$st->fetchColumn() ?: null;
        }
        if (!$materialId && $descripcion !== '') {
            $st = $pdo->prepare('SELECT id FROM hue_materiales WHERE nombre LIKE ? LIMIT 1');
            $st->execute(['%' . $descripcion . '%']);
            $materialId = (int)$st->fetchColumn() ?: null;
        }
    }

    // a) Tarifas de proveedor: la preferida gana siempre; si no hay preferida,
    //    la más barata actualizada en los últimos 12 meses (una tarifa vieja ya
    //    no es un precio real de compra). Tarifas a 0 = sin dato, se ignoran.
    if ($materialId) {
        $st = $pdo->prepare('SELECT t.precio, t.proveedor_id, t.fecha_actualizacion, p.nombre AS proveedor
                               FROM hue_tarifas t JOIN hue_proveedores p ON p.id = t.proveedor_id
                              WHERE t.material_id = ? AND t.preferido = 1 AND t.precio > 0
                              ORDER BY t.fecha_actualizacion DESC LIMIT 1');
        $st->execute([$materialId]);
        $tarifa = $st->fetch(PDO::FETCH_ASSOC);
        if (!$tarifa) {
            $st = $pdo->prepare("SELECT t.precio, t.proveedor_id, t.fecha_actualizacion, p.nombre AS proveedor
                                   FROM hue_tarifas t JOIN hue_proveedores p ON p.id = t.proveedor_id
                                  WHERE t.material_id = ? AND t.precio > 0
                                    AND date(t.fecha_actualizacion) >= " . hue_sql_date_add_months($pdo, -12) . "
                                  ORDER BY t.precio ASC LIMIT 1");
            $st->execute([$materialId]);
            $tarifa = $st->fetch(PDO::FETCH_ASSOC);
        }
        if ($tarifa) {
            return [
                'precio'       => round((float)$tarifa['precio'], 2),
                'fuente'       => 'proveedor',
                'proveedor_id' => (int)$tarifa['proveedor_id'],
                'detalle'      => 'Tarifa ' . $tarifa['proveedor'] . ' (' . hue_date_es(substr((string)$tarifa['fecha_actualizacion'], 0, 10)) . ')',
            ];
        }
    }

    // b) Catálogo propio: código exacto primero, descripción parecida después
    $cat = null;
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT codigo, precio FROM hue_catalogo WHERE codigo = ? AND precio > 0 LIMIT 1');
        $st->execute([$codigo]);
        $cat = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$cat && $descripcion !== '') {
        $st = $pdo->prepare('SELECT codigo, precio FROM hue_catalogo WHERE descripcion LIKE ? AND precio > 0 LIMIT 1');
        $st->execute(['%' . $descripcion . '%']);
        $cat = $st->fetch(PDO::FETCH_ASSOC);
    }
    if ($cat) {
        return [
            'precio'       => round((float)$cat['precio'], 2),
            'fuente'       => 'catalogo',
            'proveedor_id' => null,
            'detalle'      => 'Catálogo propio (' . $cat['codigo'] . ')',
        ];
    }

    // c) Histórico: media de lo que costó realmente en presupuestos ACEPTADOS
    //    (solo precios > 0: un 0 histórico es ausencia de dato, no un precio)
    $hist = null;
    if ($codigo !== '') {
        $st = $pdo->prepare("SELECT AVG(pa.precio_material) AS media, COUNT(DISTINCT pa.presupuesto_id) AS n
                               FROM hue_presupuesto_partidas pa
                               JOIN hue_presupuestos pr ON pr.id = pa.presupuesto_id
                              WHERE pr.estado = 'aceptado' AND pa.precio_material > 0 AND pa.codigo = ?");
        $st->execute([$codigo]);
        $hist = $st->fetch(PDO::FETCH_ASSOC);
        if (!$hist || (int)$hist['n'] === 0) $hist = null;
    }
    if (!$hist && $descripcion !== '') {
        $st = $pdo->prepare("SELECT AVG(pa.precio_material) AS media, COUNT(DISTINCT pa.presupuesto_id) AS n
                               FROM hue_presupuesto_partidas pa
                               JOIN hue_presupuestos pr ON pr.id = pa.presupuesto_id
                              WHERE pr.estado = 'aceptado' AND pa.precio_material > 0 AND pa.descripcion LIKE ?");
        $st->execute(['%' . $descripcion . '%']);
        $hist = $st->fetch(PDO::FETCH_ASSOC);
        if (!$hist || (int)$hist['n'] === 0) $hist = null;
    }
    if ($hist) {
        return [
            'precio'       => round((float)$hist['media'], 2),
            'fuente'       => 'historial',
            'proveedor_id' => null,
            'detalle'      => 'Media de ' . (int)$hist['n'] . ' obras',
        ];
    }

    // d) Banco de precios externo (BC3/FIEBDC/PREOC importados o banco propio)
    $ban = null;
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT precio_base, fuente FROM hue_precios WHERE codigo = ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
        $st->execute([$codigo]);
        $ban = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$ban && $descripcion !== '') {
        $st = $pdo->prepare('SELECT precio_base, fuente FROM hue_precios WHERE descripcion LIKE ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
        $st->execute(['%' . $descripcion . '%']);
        $ban = $st->fetch(PDO::FETCH_ASSOC);
    }
    if ($ban) {
        return [
            'precio'       => round((float)$ban['precio_base'], 2),
            'fuente'       => 'banco',
            'proveedor_id' => null,
            'detalle'      => 'Banco de precios (' . $ban['fuente'] . ')',
        ];
    }

    // e) Sin dato real: precio 0 y fuente manual — jamás un número mágico
    return ['precio' => 0.0, 'fuente' => 'manual', 'proveedor_id' => null, 'detalle' => 'Sin dato real — introducir a mano'];
}

/* ── 2 · Coste/hora de mano de obra ─────────────────────────────────────────── */

/**
 * Coste/hora para una categoría de oficio.
 * 1º coste real calculado desde partes validados (hue_recalcular_coste_hora), 2º convenio,
 * 3º media de la plantilla activa, 4º sin dato (0, manual).
 *
 * @return array{coste: float, fuente: string, detalle: string}
 */
function hue_coste_hora(PDO $pdo, ?string $categoria): array
{
    $categoria = trim((string)$categoria);
    if ($categoria !== '') {
        $st = $pdo->prepare('SELECT coste_hora_real, coste_hora_convenio FROM hue_categorias WHERE nombre = ? LIMIT 1');
        $st->execute([$categoria]);
        if ($cat = $st->fetch(PDO::FETCH_ASSOC)) {
            // El coste real (recalculado del job) manda; un real a 0 se trata como sin dato
            if ($cat['coste_hora_real'] !== null && (float)$cat['coste_hora_real'] > 0) {
                return ['coste' => round((float)$cat['coste_hora_real'], 2), 'fuente' => 'rrhh', 'detalle' => 'Coste real calculado de partes validados'];
            }
            if ((float)$cat['coste_hora_convenio'] > 0) {
                return ['coste' => round((float)$cat['coste_hora_convenio'], 2), 'fuente' => 'rrhh', 'detalle' => 'Convenio construcción'];
            }
        }
    }
    // Sin categoría (o sin dato en ella): media del coste/hora de la plantilla activa.
    // Se excluyen trabajadores con coste 0 (ausencia de dato) para no falsear la media.
    $media = $pdo->query("SELECT AVG(coste_hora) FROM hue_trabajadores WHERE estado = 'activo' AND coste_hora > 0")->fetchColumn();
    if ($media !== false && $media !== null && (float)$media > 0) {
        return ['coste' => round((float)$media, 2), 'fuente' => 'rrhh', 'detalle' => 'Media plantilla'];
    }
    return ['coste' => 0.0, 'fuente' => 'manual', 'detalle' => 'Sin dato'];
}

/* ── 3 · Consolidación de una partida (en memoria, NO persiste) ─────────────── */

/**
 * Recalcula los precios de una partida contra las fuentes reales y devuelve la
 * partida actualizada + '_cambios' (strings legibles de lo que cambió).
 * Regla "nada inventado": si el motor no encuentra fuente real, se RESPETA el
 * precio manual existente en vez de machacarlo con 0.
 */
function hue_consolidar_partida(PDO $pdo, array $partida): array
{
    $cambios  = [];
    $oldMat   = round((float)($partida['precio_material'] ?? 0), 2);
    $oldMo    = round((float)($partida['precio_mano_obra'] ?? 0), 2);
    $ind      = round((float)($partida['precio_indirecto'] ?? 0), 2);
    $cantidad = (float)($partida['cantidad'] ?? 1);

    // ── Material: cascada de fuentes reales ──
    $matId = (isset($partida['material_id']) && $partida['material_id'] !== null && $partida['material_id'] !== '')
        ? (int)$partida['material_id'] : null;
    $res    = hue_precio_material($pdo, $matId, (string)($partida['codigo'] ?? ''), (string)($partida['descripcion'] ?? ''));
    $newMat = $oldMat;
    if ($res['fuente'] !== 'manual') {
        $newMat = round((float)$res['precio'], 2);
        // El proveedor elegido es el de la fuente; si el precio viene de catálogo/
        // histórico/banco no hay proveedor asociado y se limpia el anterior.
        $partida['proveedor_id'] = $res['proveedor_id'];
    }
    $cambioMat = abs($newMat - $oldMat) >= 0.005;
    if ($cambioMat) {
        $cambios[] = 'material: ' . hue_money($oldMat) . ' → ' . hue_money($newMat) . ' (' . $res['fuente'] . ')';
    }
    $partida['precio_material'] = $newMat;

    // ── Mano de obra: horas de rendimiento × coste/hora de la categoría ──
    $newMo = $oldMo;
    $horas = (float)($partida['horas_mo'] ?? 0);
    if ($horas > 0) {
        $ch = hue_coste_hora($pdo, (string)($partida['categoria_mo'] ?? ''));
        if ($ch['fuente'] !== 'manual') { // sin dato de RRHH no se toca el valor manual
            $newMo = round($horas * (float)$ch['coste'], 2);
        }
    }
    $cambioMo = abs($newMo - $oldMo) >= 0.005;
    if ($cambioMo) {
        $cambios[] = 'mano de obra: ' . hue_money($oldMo) . ' → ' . hue_money($newMo) . ' (rrhh)';
    }
    $partida['precio_mano_obra'] = $newMo;

    // ── Fuente resultante: la del material; si SOLO cambió la MO, 'rrhh' ──
    $partida['fuente_precio'] = $partida['fuente_precio'] ?? 'manual';
    if ($res['fuente'] !== 'manual') {
        $partida['fuente_precio'] = $res['fuente'];
    }
    if (!$cambioMat && $cambioMo) {
        $partida['fuente_precio'] = 'rrhh';
    }

    // ── Totales de la partida ──
    $partida['precio_unitario'] = round($newMat + $newMo + $ind, 2);
    $partida['importe']         = round($cantidad * $partida['precio_unitario'], 2);
    $partida['_cambios']        = $cambios;
    return $partida;
}

/* ── 4 · Totales PEM → PEC ──────────────────────────────────────────────────── */

/**
 * Cálculo estándar de contrata: cada concepto es un % sobre el PEM y el PEC es
 * la suma (PEM + GG + BI + indirectos + margen), todo redondeado a 2 decimales.
 *
 * @return array{pem: float, gg: float, bi: float, indirectos: float, margen: float, pec: float}
 */
function hue_calc_totales(float $pem, float $ggPct, float $biPct, float $indPct, float $margenPct): array
{
    $pem    = round($pem, 2);
    $gg     = round($pem * $ggPct / 100, 2);
    $bi     = round($pem * $biPct / 100, 2);
    $ind    = round($pem * $indPct / 100, 2);
    $margen = round($pem * $margenPct / 100, 2);
    $pec    = round($pem + $gg + $bi + $ind + $margen, 2);
    return ['pem' => $pem, 'gg' => $gg, 'bi' => $bi, 'indirectos' => $ind, 'margen' => $margen, 'pec' => $pec];
}

/* ── 5 · Recálculo completo de un presupuesto ───────────────────────────────── */

/**
 * Recalcula unitario/importe de cada partida (cantidad × (mat+mo+ind)), suma el
 * PEM, aplica los % del presupuesto y persiste pem/pec. Devuelve los totales.
 */
function hue_recalc_presupuesto(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM hue_presupuestos WHERE id = ?');
    $st->execute([$id]);
    $pre = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pre) return hue_calc_totales(0, 0, 0, 0, 0); // presupuesto inexistente → todo a 0

    $st = $pdo->prepare('SELECT id, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe
                           FROM hue_presupuesto_partidas WHERE presupuesto_id = ?');
    $st->execute([$id]);
    $upd = $pdo->prepare('UPDATE hue_presupuesto_partidas SET precio_unitario = ?, importe = ? WHERE id = ?');

    $pem = 0.0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $unitario = round((float)$p['precio_material'] + (float)$p['precio_mano_obra'] + (float)$p['precio_indirecto'], 2);
        $importe  = round((float)$p['cantidad'] * $unitario, 2);
        if (abs($unitario - (float)$p['precio_unitario']) >= 0.005 || abs($importe - (float)$p['importe']) >= 0.005) {
            $upd->execute([$unitario, $importe, (int)$p['id']]);
        }
        $pem += $importe;
    }

    $tot = hue_calc_totales($pem, (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);
    $pdo->prepare("UPDATE hue_presupuestos SET pem = ?, pec = ?, updated_at = " . hue_sql_now($pdo) . " WHERE id = ?")
        ->execute([$tot['pem'], $tot['pec'], $id]);
    return $tot;
}

/* ── 6 · Consolidación en vivo de todo el presupuesto ───────────────────────── */

/**
 * Pasa cada partida por hue_consolidar_partida(), persiste lo que cambió,
 * recalcula totales y audita. Devuelve el detalle legible de los cambios.
 *
 * @return array{ok: bool, cambios: array, pem: float, pec: float}
 */
function hue_consolidar_presupuesto(PDO $pdo, int $presupuestoId): array
{
    $st = $pdo->prepare('SELECT id FROM hue_presupuestos WHERE id = ?');
    $st->execute([$presupuestoId]);
    if (!$st->fetchColumn()) {
        return ['ok' => false, 'error' => 'Presupuesto no encontrado', 'cambios' => [], 'pem' => 0.0, 'pec' => 0.0];
    }

    $st = $pdo->prepare('SELECT * FROM hue_presupuesto_partidas WHERE presupuesto_id = ? ORDER BY orden, id');
    $st->execute([$presupuestoId]);
    $upd = $pdo->prepare('UPDATE hue_presupuesto_partidas
                             SET precio_material = ?, precio_mano_obra = ?, precio_unitario = ?, importe = ?,
                                 fuente_precio = ?, proveedor_id = ?
                           WHERE id = ?');

    $cambios = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $c = hue_consolidar_partida($pdo, $p);
        if (!empty($c['_cambios'])) {
            $prov = ($c['proveedor_id'] === null || $c['proveedor_id'] === '') ? null : (int)$c['proveedor_id'];
            $upd->execute([
                $c['precio_material'], $c['precio_mano_obra'], $c['precio_unitario'], $c['importe'],
                $c['fuente_precio'], $prov, (int)$p['id'],
            ]);
            $etiqueta = trim((string)$p['codigo']) !== '' ? (string)$p['codigo'] : 'partida #' . (int)$p['id'];
            foreach ($c['_cambios'] as $txt) {
                $cambios[] = $etiqueta . ' · ' . $txt;
            }
        }
    }

    $tot = hue_recalc_presupuesto($pdo, $presupuestoId);
    hue_audit('presupuestos', 'hue_presupuestos', $presupuestoId, 'consolidar', null, null, count($cambios) . ' cambio(s) de precio');
    return ['ok' => true, 'cambios' => $cambios, 'pem' => $tot['pem'], 'pec' => $tot['pec']];
}

/* ── 7 · Aceptar presupuesto: LA integración estrella ───────────────────────── */

/**
 * Acepta un presupuesto (borrador/enviado) y, en una única transacción:
 *  a) presupuesto → 'aceptado' y su oportunidad → ganada/firma
 *  b) crea la obra (baseline financiero: importe_contratado = PEC)
 *  c) genera pedidos BORRADOR agrupados por proveedor con las líneas de material
 *  d) notifica al agente/creador y deja rastro de auditoría
 *
 * @return array ['ok'=>true,'obra_id'=>int,'pedidos'=>int[]] o ['ok'=>false,'error'=>string]
 */
function hue_presupuesto_aceptar(PDO $pdo, int $id, int $userId = 1): array
{
    $st = $pdo->prepare('SELECT * FROM hue_presupuestos WHERE id = ?');
    $st->execute([$id]);
    $pre = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pre) return ['ok' => false, 'error' => 'Presupuesto no encontrado'];
    if (!in_array($pre['estado'], ['borrador', 'enviado'], true)) {
        return ['ok' => false, 'error' => 'Solo se puede aceptar un presupuesto en borrador o enviado (estado actual: ' . $pre['estado'] . ')'];
    }

    $hoy   = date('Y-m-d');
    $ownTx = !$pdo->inTransaction(); // no anidar si el llamante ya abrió transacción
    try {
        if ($ownTx) $pdo->beginTransaction();

        // a) Presupuesto aceptado; si nació de una oportunidad, ésta pasa a ganada/firma
        $pdo->prepare("UPDATE hue_presupuestos SET estado = 'aceptado', updated_at = " . hue_sql_now($pdo) . " WHERE id = ?")->execute([$id]);
        if (!empty($pre['oportunidad_id'])) {
            $pdo->prepare("UPDATE hue_oportunidades SET estado = 'ganada', etapa = 'firma', etapa_desde = " . hue_sql_now($pdo) . ", updated_at = " . hue_sql_now($pdo) . " WHERE id = ?")
                ->execute([(int)$pre['oportunidad_id']]);
        }

        // b) Obra: reutilizar si ya existe (idempotencia), si no crearla con el baseline
        $obraId = 0;
        if (!empty($pre['obra_id'])) {
            $st = $pdo->prepare('SELECT id FROM hue_obras WHERE id = ?');
            $st->execute([(int)$pre['obra_id']]);
            $obraId = (int)$st->fetchColumn();
        }
        if (!$obraId) {
            $st = $pdo->prepare('SELECT id FROM hue_obras WHERE presupuesto_id = ? LIMIT 1');
            $st->execute([$id]);
            $obraId = (int)$st->fetchColumn();
        }
        if (!$obraId) {
            $st = $pdo->prepare('SELECT name FROM clients WHERE id = ?');
            $st->execute([(int)$pre['client_id']]);
            $cliente    = (string)($st->fetchColumn() ?: ('Cliente #' . (int)$pre['client_id']));
            $numeroObra = hue_next_number($pdo, 'OBR');
            // Umbral de desviación por defecto configurable en hue_settings
            $umbral = (float)hue_setting_get('hue_umbral_desviacion', 10);
            $pdo->prepare('INSERT INTO hue_obras (numero, nombre, client_id, tipo_obra, presupuesto_id, fecha_inicio, fecha_fin_prevista, estado, importe_contratado, umbral_desviacion_pct)
                           VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $numeroObra,
                    hue_engine_tipo_obra_label((string)$pre['tipo_obra']) . ' · ' . $cliente,
                    (int)$pre['client_id'],
                    (string)$pre['tipo_obra'],
                    $id,
                    $hoy,
                    date('Y-m-d', strtotime($hoy . ' +90 days')), // planificación inicial estándar: 90 días
                    'planificacion',
                    round((float)$pre['pec'], 2), // baseline = PEC aceptado (read-only)
                    $umbral > 0 ? $umbral : 10,
                ]);
            $obraId = (int)$pdo->lastInsertId();
            hue_audit('proyectos', 'hue_obras', $obraId, 'crear', null, null, $numeroObra);
        } else {
            $st = $pdo->prepare('SELECT numero FROM hue_obras WHERE id = ?');
            $st->execute([$obraId]);
            $numeroObra = (string)$st->fetchColumn();
        }
        $pdo->prepare('UPDATE hue_presupuestos SET obra_id = ? WHERE id = ?')->execute([$obraId, $id]);

        // c) Pedidos borrador: partidas con material real (>0), agrupadas por proveedor
        $st = $pdo->prepare('SELECT * FROM hue_presupuesto_partidas WHERE presupuesto_id = ? AND precio_material > 0 ORDER BY orden, id');
        $st->execute([$id]);
        $grupos = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $prov = !empty($p['proveedor_id']) ? (int)$p['proveedor_id'] : 0; // 0 = sin proveedor asignado
            $grupos[$prov][] = $p;
        }
        // Las partidas sin proveedor van juntas en un pedido al proveedor activo con
        // mejor calidad (desempate por puntualidad). Sin proveedores dados de alta,
        // ese grupo se omite (no se puede pedir a nadie).
        if (isset($grupos[0])) {
            $mejor = (int)$pdo->query("SELECT id FROM hue_proveedores WHERE estado = 'activo' ORDER BY calidad DESC, puntualidad DESC, id ASC LIMIT 1")->fetchColumn();
            if ($mejor > 0) {
                $grupos[$mejor] = array_merge($grupos[$mejor] ?? [], $grupos[0]);
            }
            unset($grupos[0]);
        }

        $pedidoIds = [];
        $insPed = $pdo->prepare('INSERT INTO hue_pedidos (numero, proveedor_id, obra_id, presupuesto_id, origen, estado, importe, fecha) VALUES (?,?,?,?,?,?,?,?)');
        $insLin = $pdo->prepare('INSERT INTO hue_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe) VALUES (?,?,?,?,?,?)');
        foreach ($grupos as $provId => $parts) {
            $total = 0.0;
            foreach ($parts as $p) {
                $total += round((float)$p['cantidad'] * (float)$p['precio_material'], 2);
            }
            $numPed = hue_next_number($pdo, 'OC');
            $insPed->execute([$numPed, (int)$provId, $obraId, $id, 'presupuesto', 'borrador', round($total, 2), $hoy]);
            $pid = (int)$pdo->lastInsertId();
            foreach ($parts as $p) {
                $insLin->execute([
                    $pid,
                    !empty($p['material_id']) ? (int)$p['material_id'] : null,
                    (string)$p['descripcion'],
                    (float)$p['cantidad'],
                    round((float)$p['precio_material'], 2),
                    round((float)$p['cantidad'] * (float)$p['precio_material'], 2),
                ]);
            }
            hue_audit('compras', 'hue_pedidos', $pid, 'crear', null, null, $numPed . ' (desde ' . $pre['numero'] . ')');
            $pedidoIds[] = $pid;
        }

        // d) Notificaciones + auditoría del cambio de estado
        hue_audit('presupuestos', 'hue_presupuestos', $id, 'aceptar', 'estado', $pre['estado'], 'aceptado');
        $destino = (int)($pre['created_by'] ?? 0) ?: $userId;
        hue_notify($destino, 'exito', 'Presupuesto aceptado: ' . $pre['numero'],
            'Obra ' . $numeroObra . ' · PEC ' . hue_money($pre['pec']) . ' · ' . count($pedidoIds) . ' pedido(s) en borrador',
            'router.php?view=hue_proyecto_detalle&id=' . $obraId);
        if (!empty($pre['oportunidad_id'])) {
            $st = $pdo->prepare('SELECT agente_id FROM hue_oportunidades WHERE id = ?');
            $st->execute([(int)$pre['oportunidad_id']]);
            $agente = (int)$st->fetchColumn();
            if ($agente > 0 && $agente !== $destino) {
                hue_notify($agente, 'exito', 'Oportunidad ganada: presupuesto ' . $pre['numero'],
                    'El cliente aceptó el presupuesto. Obra ' . $numeroObra . ' creada.',
                    'router.php?view=hue_proyecto_detalle&id=' . $obraId);
            }
        }

        if ($ownTx) $pdo->commit();
        return ['ok' => true, 'obra_id' => $obraId, 'pedidos' => $pedidoIds];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/* ── 8 · Libro mayor de costes: alta idempotente ────────────────────────────── */

/**
 * Inserta un coste real en hue_costes. IDEMPOTENTE por (origen, origen_id): si la
 * fila origen ya imputó coste, se ACTUALIZA importe/concepto en vez de duplicar
 * (respaldado por el índice único parcial uq_go_costes_origen).
 */
function hue_coste_add(PDO $pdo, int $obraId, string $categoria, string $origen, ?int $origenId, string $concepto, float $importe, ?string $fecha = null, ?int $partidaId = null): bool
{
    $fecha   = ($fecha !== null && $fecha !== '') ? $fecha : date('Y-m-d');
    $importe = round($importe, 2);
    try {
        if ($origenId !== null) {
            $st = $pdo->prepare('SELECT id FROM hue_costes WHERE origen = ? AND origen_id = ? LIMIT 1');
            $st->execute([$origen, $origenId]);
            $existe = (int)$st->fetchColumn();
            if ($existe) {
                $pdo->prepare('UPDATE hue_costes SET importe = ?, concepto = ?, fecha = ?, categoria = ?, partida_id = ? WHERE id = ?')
                    ->execute([$importe, $concepto, $fecha, $categoria, $partidaId, $existe]);
                return true;
            }
        }
        $pdo->prepare('INSERT INTO hue_costes (obra_id, partida_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$obraId, $partidaId, $categoria, $origen, $origenId, $concepto, $importe, $fecha]);
        return true;
    } catch (PDOException $e) {
        // Carrera contra el índice único (origen, origen_id): reintentar como UPDATE
        if ($origenId !== null) {
            try {
                $st = $pdo->prepare('UPDATE hue_costes SET importe = ?, concepto = ?, fecha = ? WHERE origen = ? AND origen_id = ?');
                $st->execute([$importe, $concepto, $fecha, $origen, $origenId]);
                return $st->rowCount() > 0;
            } catch (PDOException $e2) {
                return false;
            }
        }
        return false;
    }
}

/* ── 9 · Coste real acumulado por obra ──────────────────────────────────────── */

/**
 * Total y desglose por categoría del libro mayor hue_costes de una obra.
 * Categorías no estándar se agregan a 'otros' para no perder importe.
 *
 * @return array{total: float, por_categoria: array}
 */
function hue_coste_real_obra(PDO $pdo, int $obraId): array
{
    $por = ['materiales' => 0.0, 'mano_obra' => 0.0, 'subcontratas' => 0.0, 'otros' => 0.0];
    $st  = $pdo->prepare('SELECT categoria, SUM(importe) AS total FROM hue_costes WHERE obra_id = ? GROUP BY categoria');
    $st->execute([$obraId]);
    $total = 0.0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cat = isset($por[$r['categoria']]) ? (string)$r['categoria'] : 'otros';
        $por[$cat] += (float)$r['total'];
        $total     += (float)$r['total'];
    }
    foreach ($por as $k => $v) {
        $por[$k] = round($v, 2);
    }
    return ['total' => round($total, 2), 'por_categoria' => $por];
}

/* ── 10 · Desviación financiera de la obra ──────────────────────────────────── */

/**
 * Compara el coste REAL ACUMULADO contra el baseline TOTAL (importe_contratado).
 * pct = (real − baseline) / baseline × 100 (0 si el baseline es 0).
 * Solo el sobrecoste (pct > 0) dispara estados de alerta:
 *   ok (pct < umbral/2) · riesgo (pct < umbral) · desviada (pct >= umbral).
 *
 * @return array{baseline: float, real: float, desviacion: float, pct: float, estado: string}
 */
function hue_desviacion_obra(PDO $pdo, array $obra): array
{
    $baseline = round((float)($obra['importe_contratado'] ?? 0), 2);
    $real     = hue_coste_real_obra($pdo, (int)($obra['id'] ?? 0))['total'];
    $desv     = round($real - $baseline, 2);
    $pct      = $baseline > 0 ? round(($real - $baseline) / $baseline * 100, 2) : 0.0;

    $umbral = (float)($obra['umbral_desviacion_pct'] ?? 10);
    if ($umbral <= 0) $umbral = 10;

    if ($pct <= 0) {
        $estado = 'ok'; // por debajo del baseline nunca hay alerta de sobrecoste
    } elseif ($pct >= $umbral) {
        $estado = 'desviada';
    } elseif ($pct >= $umbral / 2) {
        $estado = 'riesgo';
    } else {
        $estado = 'ok';
    }
    return ['baseline' => $baseline, 'real' => $real, 'desviacion' => $desv, 'pct' => $pct, 'estado' => $estado];
}

/* ── 11 · Progreso de obra desde el cronograma ──────────────────────────────── */

/**
 * Progreso = media del progreso de las tareas del cronograma PONDERADA por la
 * duración de cada tarea en días (mín. 1: una tarea de un día también pesa).
 * Sin cronograma no se inventa nada: se devuelve el progreso actual sin tocarlo.
 * Persiste hue_obras.progreso_pct y devuelve el valor.
 */
function hue_obra_progreso(PDO $pdo, int $obraId): float
{
    $st = $pdo->prepare('SELECT progreso_pct, fecha_inicio, fecha_fin FROM hue_crono_tareas WHERE obra_id = ?');
    $st->execute([$obraId]);
    $tareas = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!$tareas) {
        $st = $pdo->prepare('SELECT progreso_pct FROM hue_obras WHERE id = ?');
        $st->execute([$obraId]);
        return round((float)$st->fetchColumn(), 2);
    }

    $sumPeso = 0.0;
    $sumProg = 0.0;
    foreach ($tareas as $t) {
        $ini  = strtotime((string)$t['fecha_inicio']);
        $fin  = strtotime((string)$t['fecha_fin']);
        $dias = ($ini && $fin && $fin > $ini) ? (int)round(($fin - $ini) / 86400) : 1;
        $dias = max(1, $dias);
        $sumPeso += $dias;
        $sumProg += (float)$t['progreso_pct'] * $dias;
    }
    $prog = $sumPeso > 0 ? round($sumProg / $sumPeso, 2) : 0.0;
    $prog = max(0.0, min(100.0, $prog));

    $pdo->prepare("UPDATE hue_obras SET progreso_pct = ?, updated_at = " . hue_sql_now($pdo) . " WHERE id = ?")->execute([$prog, $obraId]);
    return $prog;
}

/* ── 12 · Coste/hora real por categoría desde partes validados ─────────────── */

/**
 * Por categoría: media PONDERADA POR HORAS del coste/hora individual de sus
 * trabajadores sobre las horas de los PARTES VALIDADOS de los últimos 90 días
 * (las horas imputadas a obra; el fichaje de presencia lo lleva el fichador
 * del core y no se duplica aquí). Solo se actualizan las categorías con horas
 * en ese periodo. Trabajadores con coste_hora <= 0 (sin dato) no aportan a la
 * media, para no falsearla a la baja. Devuelve el nº de categorías actualizadas.
 */
function hue_recalcular_coste_hora(PDO $pdo): int
{
    $rows = $pdo->query("SELECT t.categoria, SUM(p.horas * t.coste_hora) / SUM(p.horas) AS media
                           FROM hue_partes p
                           JOIN hue_trabajadores t ON t.id = p.trabajador_id
                          WHERE p.estado = 'validado' AND date(p.fecha) >= " . hue_sql_date_add_days($pdo, -90) . " AND p.horas > 0 AND t.coste_hora > 0
                          GROUP BY t.categoria")->fetchAll(PDO::FETCH_ASSOC);

    $n   = 0;
    $upd = $pdo->prepare("UPDATE hue_categorias SET coste_hora_real = ?, updated_at = " . hue_sql_now($pdo) . " WHERE nombre = ?");
    foreach ($rows as $r) {
        $upd->execute([round((float)$r['media'], 2), (string)$r['categoria']]);
        if ($upd->rowCount() > 0) $n++; // solo cuenta si la categoría existe en el maestro
    }
    return $n;
}

/* ── 13 · Riesgos por reglas sobre datos reales ─────────────────────────────── */

/**
 * Detecta riesgos (retraso/sobrecoste/calidad) en obras en ejecución/planificación.
 * Sin duplicar: si ya hay riesgo activo del mismo tipo se actualiza; si la
 * condición desapareció, el riesgo activo pasa a 'gestionado'.
 * Devuelve el nº de riesgos activos tras el cálculo.
 *
 * Heurística de PROBABILIDAD (0-100), documentada:
 *  - retraso:    40 + 15 por tarea vencida (+10 si hay hito vencido), tope 95.
 *                Cada tarea vencida aumenta la probabilidad de arrastre; un hito
 *                vencido compromete directamente la fecha de entrega.
 *  - sobrecoste: 50 + 2 × pct de desviación ya consumida, tope 95. A más
 *                desviación acumulada, más probable cerrar fuera de baseline.
 *  - calidad:    30 + 10 por incidencia repetida del mismo tipo, tope 90.
 *                Un defecto recurrente apunta a un problema sistémico.
 */
function hue_riesgos_calcular(PDO $pdo): int
{
    $hoy   = date('Y-m-d');
    $obras = $pdo->query("SELECT * FROM hue_obras WHERE estado IN ('ejecucion','planificacion')")->fetchAll(PDO::FETCH_ASSOC);

    $selRiesgo = $pdo->prepare("SELECT id FROM hue_riesgos WHERE obra_id = ? AND tipo = ? AND estado = 'activo' LIMIT 1");
    $updRiesgo = $pdo->prepare('UPDATE hue_riesgos SET nivel = ?, probabilidad = ?, descripcion = ?, recomendacion = ? WHERE id = ?');
    $insRiesgo = $pdo->prepare("INSERT INTO hue_riesgos (obra_id, tipo, nivel, probabilidad, descripcion, recomendacion, estado) VALUES (?,?,?,?,?,?,'activo')");
    $cerrar    = $pdo->prepare("UPDATE hue_riesgos SET estado = 'gestionado', gestionado_at = " . hue_sql_now($pdo) . " WHERE obra_id = ? AND tipo = ? AND estado = 'activo'");

    foreach ($obras as $obra) {
        $obraId     = (int)$obra['id'];
        $detectados = []; // tipo => [nivel, probabilidad, descripcion, recomendacion]

        // (a) RETRASO: tareas del cronograma con fecha fin pasada y avance < 100%
        $st = $pdo->prepare('SELECT nombre, es_hito FROM hue_crono_tareas
                              WHERE obra_id = ? AND date(fecha_fin) < date(?) AND progreso_pct < 100
                              ORDER BY fecha_fin ASC');
        $st->execute([$obraId, $hoy]);
        $vencidas = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($vencidas) {
            $n = count($vencidas);
            $hito = false;
            $nombres = [];
            foreach ($vencidas as $i => $t) {
                if ((int)$t['es_hito'] === 1) $hito = true;
                if ($i < 3) $nombres[] = (string)$t['nombre'];
            }
            // Nivel alto con más de 2 tareas vencidas o si hay un hito comprometido
            $detectados['retraso'] = [
                ($n > 2 || $hito) ? 'alto' : 'medio',
                min(95, 40 + 15 * $n + ($hito ? 10 : 0)),
                $n . ' tarea(s) del cronograma vencidas sin completar' . ($hito ? ' (incluye hito)' : '') . ': '
                    . implode(', ', $nombres) . ($n > 3 ? '…' : ''),
                'Replanificar el cronograma: priorizar "' . $vencidas[0]['nombre'] . '", reasignar recursos y ajustar las fechas de las tareas dependientes.',
            ];
        }

        // (b) SOBRECOSTE: la desviación financiera manda (riesgo→medio, desviada→alto)
        $d = hue_desviacion_obra($pdo, $obra);
        if ($d['estado'] === 'riesgo' || $d['estado'] === 'desviada') {
            $detectados['sobrecoste'] = [
                $d['estado'] === 'desviada' ? 'alto' : 'medio',
                min(95, 50 + 2 * max(0, $d['pct'])),
                'Coste real ' . hue_money($d['real']) . ' frente a baseline ' . hue_money($d['baseline'])
                    . ' (desviación +' . number_format($d['pct'], 1, ',', '.') . '%)',
                'Congelar compras no críticas, revisar los pedidos abiertos y renegociar tarifas de los materiales con mayor peso en la obra.',
            ];
        }

        // (c) CALIDAD: 3 o más incidencias del MISMO tipo en la obra o en su cliente
        $st = $pdo->prepare('SELECT tipo, COUNT(*) AS n FROM hue_incidencias
                              WHERE obra_id = ? OR (client_id IS NOT NULL AND client_id = ?)
                              GROUP BY tipo HAVING COUNT(*) >= 3
                              ORDER BY n DESC LIMIT 1');
        $st->execute([$obraId, (int)$obra['client_id']]);
        if ($inc = $st->fetch(PDO::FETCH_ASSOC)) {
            $detectados['calidad'] = [
                'medio',
                min(90, 30 + 10 * (int)$inc['n']),
                (int)$inc['n'] . ' incidencias de tipo "' . $inc['tipo'] . '" en la obra o su cliente',
                'Auditar el origen de los defectos "' . $inc['tipo'] . '" (material/subcontrata/proceso) y reforzar el control de calidad en las siguientes fases.',
            ];
        }

        // Upsert por (obra, tipo) + cierre automático de condiciones desaparecidas
        foreach (['retraso', 'sobrecoste', 'calidad'] as $tipo) {
            if (isset($detectados[$tipo])) {
                [$nivel, $prob, $desc, $rec] = $detectados[$tipo];
                $selRiesgo->execute([$obraId, $tipo]);
                $rid = (int)$selRiesgo->fetchColumn();
                if ($rid) {
                    $updRiesgo->execute([$nivel, $prob, $desc, $rec, $rid]);
                } else {
                    $insRiesgo->execute([$obraId, $tipo, $nivel, $prob, $desc, $rec]);
                }
            } else {
                $cerrar->execute([$obraId, $tipo]); // la condición ya no se da
            }
        }
    }

    return (int)$pdo->query("SELECT COUNT(*) FROM hue_riesgos WHERE estado = 'activo'")->fetchColumn();
}

/* ── 14 · Scoring de leads (reglas transparentes) ───────────────────────────── */

/**
 * Clasificación IA del lead con reglas visibles (score 0-100):
 *  - presupuesto_estimado: >50.000 € +30 · >20.000 € +20 · >8.000 € +10
 *  - canal: referido +20 · web/idealista/fotocasa +12 · google_ads/meta_ads +8
 *  - tipo_proyecto: obra_nueva/reforma_integral +15 · cocina/bano +8
 *  - interacciones registradas del lead: +5 cada una (máximo +20)
 *  - datos de contacto completos (email Y teléfono): +5
 *  - clasificación: caliente ≥60 · templado ≥30 · frio el resto
 *  - probabilidad de cierre = min(95, score): nunca prometemos certeza
 *
 * @return array{score: int, clasificacion: string, prob: float}
 */
function hue_lead_score(PDO $pdo, array $lead): array
{
    $score = 0;

    // Presupuesto estimado: el importe manda en el interés comercial
    $presu = (float)($lead['presupuesto_estimado'] ?? 0);
    if ($presu > 50000)     $score += 30;
    elseif ($presu > 20000) $score += 20;
    elseif ($presu > 8000)  $score += 10;

    // Canal: el referido convierte mucho más que la captación fría
    $canal = (string)($lead['canal'] ?? '');
    if ($canal === 'referido')                                     $score += 20;
    elseif (in_array($canal, ['web', 'idealista', 'fotocasa'], true)) $score += 12;
    elseif (in_array($canal, ['google_ads', 'meta_ads'], true))       $score += 8;

    // Tipo de proyecto: los de mayor ticket puntúan más
    $tipo = (string)($lead['tipo_proyecto'] ?? '');
    if (in_array($tipo, ['obra_nueva', 'reforma_integral'], true)) $score += 15;
    elseif (in_array($tipo, ['cocina', 'bano'], true))             $score += 8;

    // Interacciones: el engagement real registrado en el timeline
    $leadId = (int)($lead['id'] ?? 0);
    if ($leadId > 0) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM hue_interacciones WHERE entity_type = 'lead' AND entity_id = ?");
        $st->execute([$leadId]);
        $score += min(20, 5 * (int)$st->fetchColumn());
    }

    // Contacto completo: se puede trabajar por ambos canales
    if (trim((string)($lead['email'] ?? '')) !== '' && trim((string)($lead['telefono'] ?? '')) !== '') {
        $score += 5;
    }

    $score = max(0, min(100, $score));
    $clas  = $score >= 60 ? 'caliente' : ($score >= 30 ? 'templado' : 'frio');
    return ['score' => $score, 'clasificacion' => $clas, 'prob' => (float)min(95, $score)];
}

/* ── 15 · Resumen en lenguaje natural del presupuesto ───────────────────────── */

/**
 * Texto honesto en español comparando el PEC con la media de presupuestos del
 * mismo tipo de obra (excluyéndose a sí mismo). Si no hay similares, lo dice.
 * Margen bruto estimado = (PEC − PEM) / PEC: lo que queda por encima del coste
 * de ejecución material.
 */
function hue_resumen_ia_presupuesto(PDO $pdo, array $pre): string
{
    $pec    = round((float)($pre['pec'] ?? 0), 2);
    $pem    = round((float)($pre['pem'] ?? 0), 2);
    $tipo   = hue_engine_tipo_obra_label((string)($pre['tipo_obra'] ?? ''));
    $margen = $pec > 0 ? round(($pec - $pem) / $pec * 100, 1) : 0.0;

    $st = $pdo->prepare('SELECT AVG(pec) AS media, COUNT(*) AS n FROM hue_presupuestos WHERE tipo_obra = ? AND pec > 0 AND id != ?');
    $st->execute([(string)($pre['tipo_obra'] ?? ''), (int)($pre['id'] ?? 0)]);
    $sim = $st->fetch(PDO::FETCH_ASSOC) ?: ['media' => 0, 'n' => 0];
    $n   = (int)$sim['n'];

    $txt = 'Presupuesto de ' . $tipo . ' por ' . hue_money($pec) . ': ';
    if ($n > 0 && (float)$sim['media'] > 0) {
        $media = round((float)$sim['media'], 2);
        $dif   = round(($pec - $media) / $media * 100, 1);
        if (abs($dif) < 0.05) {
            $txt .= 'en línea con la media de ' . $n . ' presupuestos similares (media ' . hue_money($media) . ').';
        } else {
            $txt .= 'un ' . number_format(abs($dif), 1, ',', '.') . '% por ' . ($dif > 0 ? 'encima' : 'debajo')
                . ' de la media de ' . $n . ' presupuestos similares (media ' . hue_money($media) . ').';
        }
    } else {
        // Honestidad: sin histórico comparable no se inventa una referencia
        $txt .= 'sin presupuestos similares de este tipo en el histórico para comparar.';
    }
    $txt .= ' Margen bruto estimado ' . number_format($margen, 1, ',', '.') . '%.';
    return $txt;
}
