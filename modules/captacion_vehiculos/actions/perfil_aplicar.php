<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · perfil_aplicar.
 *
 * Aplica un perfil guardado a la configuración actual: actualiza lo que ya
 * existe (por clave) y añade lo que falta. NO elimina nada que no venga en el
 * perfil, para no destruir configuración ni dejar campos con datos huérfanos.
 *
 * Los campos protegidos solo reciben el nombre visible del perfil: su
 * visibilidad y su tipo no se tocan nunca (control de duplicados).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_cfg_log')) {
    function cv_cfg_log(string $ambito, string $objeto, string $accion, string $detalle = '', $old = null, $new = null): void {
        try {
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_config_log
                (ambito, objeto, accion, detalle, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$ambito, $objeto, $accion, $detalle, cv_current_user_id(), cv_current_user_name(), cv_now()]);
        } catch (Throwable $e) { error_log('[captacion config_log] ' . $e->getMessage()); }
        cv_audit(null, 'config', $ambito . ' · ' . $objeto, $old, $new, $accion . ($detalle !== '' ? ' — ' . $detalle : ''));
    }
}

if (!function_exists('cv_perfil_validar')) {
    /**
     * Comprueba que el JSON tiene la forma de un perfil del módulo.
     * Devuelve ['ok'=>bool, 'msg'=>string, 'resumen'=>array].
     */
    function cv_perfil_validar($p): array {
        if (!is_array($p)) {
            return ['ok' => false, 'msg' => 'El contenido no es un objeto JSON válido.', 'resumen' => []];
        }
        if (isset($p['modulo']) && (string)$p['modulo'] !== 'captacion_vehiculos') {
            return ['ok' => false, 'msg' => 'Ese perfil es del módulo «' . (string)$p['modulo'] . '», no de Captación de vehículos.', 'resumen' => []];
        }
        $secciones = [
            'pestanas'  => ['clave', 'nombre'],
            'bloques'   => ['clave', 'nombre'],
            'campos'    => ['clave', 'etiqueta'],
            'opciones'  => ['lista', 'clave'],
            'checklist' => ['clave', 'nombre'],
        ];
        $resumen = [];
        $hay = false;
        foreach ($secciones as $sec => $req) {
            if (!isset($p[$sec])) { $resumen[$sec] = 0; continue; }
            if (!is_array($p[$sec])) {
                return ['ok' => false, 'msg' => 'La sección «' . $sec . '» del perfil no es una lista.', 'resumen' => []];
            }
            foreach ($p[$sec] as $i => $fila) {
                if (!is_array($fila)) {
                    return ['ok' => false, 'msg' => 'La fila ' . ($i + 1) . ' de «' . $sec . '» no tiene el formato esperado.', 'resumen' => []];
                }
                foreach ($req as $k) {
                    if (!isset($fila[$k]) || trim((string)$fila[$k]) === '') {
                        return ['ok' => false,
                                'msg' => 'A la fila ' . ($i + 1) . ' de «' . $sec . '» le falta el dato obligatorio «' . $k . '».',
                                'resumen' => []];
                    }
                }
            }
            $resumen[$sec] = count($p[$sec]);
            if ($resumen[$sec] > 0) $hay = true;
        }
        if (isset($p['ajustes']) && !is_array($p['ajustes'])) {
            return ['ok' => false, 'msg' => 'La sección «ajustes» del perfil no es un objeto clave/valor.', 'resumen' => []];
        }
        $resumen['ajustes'] = isset($p['ajustes']) ? count($p['ajustes']) : 0;
        if ($resumen['ajustes'] > 0) $hay = true;
        if (!$hay) {
            return ['ok' => false, 'msg' => 'El perfil no contiene ninguna sección con contenido.', 'resumen' => []];
        }
        return ['ok' => true, 'msg' => 'Estructura correcta.', 'resumen' => $resumen];
    }
}

if (!function_exists('cv_perfil_aplicar')) {
    /** Vuelca el perfil sobre la configuración actual. Devuelve el recuento por sección. */
    function cv_perfil_aplicar(array $p): array {
        $pdo = $GLOBALS['pdo'];
        $r = ['pestanas' => 0, 'bloques' => 0, 'campos' => 0, 'opciones' => 0, 'checklist' => 0, 'ajustes' => 0, 'fallidos' => []];

        foreach (($p['pestanas'] ?? []) as $x) {
            $clave = (string)$x['clave'];
            $st = $pdo->prepare('SELECT id FROM cv_pestanas WHERE clave = ?');
            $st->execute([$clave]);
            $id = (int)($st->fetchColumn() ?: 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE cv_pestanas SET nombre = ?, icono = ?, orden = ?, oculto = ? WHERE id = ?')
                    ->execute([(string)$x['nombre'], $x['icono'] ?? null, (int)($x['orden'] ?? 0), (int)($x['oculto'] ?? 0), $id]);
            } else {
                $pdo->prepare('INSERT INTO cv_pestanas (clave, nombre, icono, orden, oculto, es_sistema, created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$clave, (string)$x['nombre'], $x['icono'] ?? null, (int)($x['orden'] ?? 0),
                               (int)($x['oculto'] ?? 0), (int)($x['es_sistema'] ?? 0), cv_now()]);
            }
            $r['pestanas']++;
        }

        foreach (($p['bloques'] ?? []) as $x) {
            $clave = (string)$x['clave'];
            $st = $pdo->prepare('SELECT id FROM cv_bloques WHERE clave = ?');
            $st->execute([$clave]);
            $id = (int)($st->fetchColumn() ?: 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE cv_bloques SET nombre = ?, icono = ?, pestana = ?, orden = ?, oculto = ? WHERE id = ?')
                    ->execute([(string)$x['nombre'], $x['icono'] ?? null, (string)($x['pestana'] ?? 'resumen'),
                               (int)($x['orden'] ?? 0), (int)($x['oculto'] ?? 0), $id]);
            } else {
                $pdo->prepare('INSERT INTO cv_bloques (clave, nombre, icono, pestana, orden, oculto, es_sistema, created_at)
                               VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$clave, (string)$x['nombre'], $x['icono'] ?? null, (string)($x['pestana'] ?? 'resumen'),
                               (int)($x['orden'] ?? 0), (int)($x['oculto'] ?? 0), (int)($x['es_sistema'] ?? 0), cv_now()]);
            }
            $r['bloques']++;
        }

        foreach (($p['campos'] ?? []) as $x) {
            $clave = (string)$x['clave'];
            $st = $pdo->prepare('SELECT id, protegido FROM cv_campos WHERE clave = ?');
            $st->execute([$clave]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && (int)$row['protegido'] === 1) {
                // Campo protegido: del perfil solo se acepta el nombre visible.
                $pdo->prepare('UPDATE cv_campos SET etiqueta = ?, orden = ? WHERE id = ?')
                    ->execute([(string)$x['etiqueta'], (int)($x['orden'] ?? 0), (int)$row['id']]);
                $r['campos']++;
                continue;
            }
            if ($row) {
                $pdo->prepare('UPDATE cv_campos SET bloque = ?, etiqueta = ?, tipo = ?, obligatorio = ?, valor_defecto = ?, ayuda = ?,
                                   validaciones = ?, lista = ?, relacion = ?, formula = ?, orden = ?, oculto = ?, en_tabla = ?,
                                   filtrable = ?, exportable = ? WHERE id = ?')
                    ->execute([(string)($x['bloque'] ?? ''), (string)$x['etiqueta'], (string)($x['tipo'] ?? 'texto'),
                               (int)($x['obligatorio'] ?? 0), $x['valor_defecto'] ?? null, $x['ayuda'] ?? null,
                               $x['validaciones'] ?? null, $x['lista'] ?? null, $x['relacion'] ?? null, $x['formula'] ?? null,
                               (int)($x['orden'] ?? 0), (int)($x['oculto'] ?? 0), (int)($x['en_tabla'] ?? 0),
                               (int)($x['filtrable'] ?? 0), (int)($x['exportable'] ?? 1), (int)$row['id']]);
            } else {
                $pdo->prepare('INSERT INTO cv_campos (bloque, clave, etiqueta, tipo, obligatorio, valor_defecto, ayuda, validaciones,
                                   lista, relacion, formula, orden, oculto, en_tabla, filtrable, exportable, es_sistema, protegido, created_at)
                               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([(string)($x['bloque'] ?? ''), $clave, (string)$x['etiqueta'], (string)($x['tipo'] ?? 'texto'),
                               (int)($x['obligatorio'] ?? 0), $x['valor_defecto'] ?? null, $x['ayuda'] ?? null,
                               $x['validaciones'] ?? null, $x['lista'] ?? null, $x['relacion'] ?? null, $x['formula'] ?? null,
                               (int)($x['orden'] ?? 0), (int)($x['oculto'] ?? 0), (int)($x['en_tabla'] ?? 0),
                               (int)($x['filtrable'] ?? 0), (int)($x['exportable'] ?? 1), (int)($x['es_sistema'] ?? 0),
                               (int)($x['protegido'] ?? 0), cv_now()]);
            }
            $r['campos']++;
        }

        foreach (($p['opciones'] ?? []) as $x) {
            $lista = (string)$x['lista'];
            $clave = (string)$x['clave'];
            $st = $pdo->prepare('SELECT id FROM cv_opciones WHERE lista = ? AND clave = ?');
            $st->execute([$lista, $clave]);
            $id = (int)($st->fetchColumn() ?: 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE cv_opciones SET etiqueta = ?, color = ?, icono = ?, orden = ?, es_defecto = ?, oculto = ? WHERE id = ?')
                    ->execute([(string)($x['etiqueta'] ?? $clave), (string)($x['color'] ?? 'slate'), $x['icono'] ?? null,
                               (int)($x['orden'] ?? 0), (int)($x['es_defecto'] ?? 0), (int)($x['oculto'] ?? 0), $id]);
            } else {
                $pdo->prepare('INSERT INTO cv_opciones (lista, clave, etiqueta, color, icono, orden, es_defecto, oculto, es_sistema, created_at)
                               VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$lista, $clave, (string)($x['etiqueta'] ?? $clave), (string)($x['color'] ?? 'slate'),
                               $x['icono'] ?? null, (int)($x['orden'] ?? 0), (int)($x['es_defecto'] ?? 0),
                               (int)($x['oculto'] ?? 0), (int)($x['es_sistema'] ?? 0), cv_now()]);
            }
            $r['opciones']++;
        }

        foreach (($p['checklist'] ?? []) as $x) {
            $clave = (string)$x['clave'];
            $st = $pdo->prepare('SELECT id FROM cv_doc_items WHERE clave = ?');
            $st->execute([$clave]);
            $id = (int)($st->fetchColumn() ?: 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE cv_doc_items SET nombre = ?, orden = ?, acepta_adjunto = ?, adjunto_obligatorio = ?,
                                   obligatorio_inventario = ?, oculto = ? WHERE id = ?')
                    ->execute([(string)$x['nombre'], (int)($x['orden'] ?? 0), (int)($x['acepta_adjunto'] ?? 1),
                               (int)($x['adjunto_obligatorio'] ?? 0), (int)($x['obligatorio_inventario'] ?? 0),
                               (int)($x['oculto'] ?? 0), $id]);
            } else {
                $pdo->prepare('INSERT INTO cv_doc_items (clave, nombre, orden, acepta_adjunto, adjunto_obligatorio,
                                   obligatorio_inventario, es_sistema, oculto, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$clave, (string)$x['nombre'], (int)($x['orden'] ?? 0), (int)($x['acepta_adjunto'] ?? 1),
                               (int)($x['adjunto_obligatorio'] ?? 0), (int)($x['obligatorio_inventario'] ?? 0),
                               (int)($x['es_sistema'] ?? 0), (int)($x['oculto'] ?? 0), cv_now()]);
            }
            $r['checklist']++;
        }

        foreach (($p['ajustes'] ?? []) as $clave => $valor) {
            if (!preg_match('/^[a-z0-9_]{2,120}$/i', (string)$clave)) continue;
            if (cv_setting_set((string)$clave, (string)$valor)) $r['ajustes']++;
            else $r['fallidos'][] = (string)$clave;
        }

        cv_campos_reset();
        return $r;
    }
}

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_perfiles', $id) : null;
if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese perfil ya no existe.']);

$payload = json_decode((string)$row['payload'], true);
$check   = cv_perfil_validar($payload);
if (!$check['ok']) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El perfil «' . (string)$row['nombre'] . '» no se puede aplicar: ' . $check['msg']]);
}

$res = cv_perfil_aplicar($payload);

cv_cfg_log('perfil', (string)$row['nombre'], 'importar',
    'Perfil aplicado · ' . $res['campos'] . ' campos, ' . $res['bloques'] . ' bloques, ' . $res['pestanas']
    . ' pestañas, ' . $res['opciones'] . ' opciones, ' . $res['checklist'] . ' documentos, ' . $res['ajustes'] . ' ajustes');

$msg = 'Perfil «' . (string)$row['nombre'] . '» aplicado: ' . $res['campos'] . ' campos, ' . $res['bloques']
     . ' bloques, ' . $res['pestanas'] . ' pestañas, ' . $res['opciones'] . ' opciones, ' . $res['checklist']
     . ' documentos y ' . $res['ajustes'] . ' ajustes.';
if ($res['fallidos']) {
    $msg .= ' No se pudieron guardar estos ajustes: ' . implode(', ', $res['fallidos']) . '.';
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => $msg, 'resultado' => $res]);
}

return cv_action_respond(['ok' => true, 'resultado' => $res, 'msg' => $msg]);
