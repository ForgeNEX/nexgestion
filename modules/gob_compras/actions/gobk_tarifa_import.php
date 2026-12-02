<?php
/**
 * tarifa_import · Actualización MASIVA de tarifas desde CSV pegado.
 * Formato: codigo;precio;proveedor   (una tarifa por línea; el proveedor se
 * busca por nombre exacto y, si no hay match, por coincidencia parcial).
 * Reutiliza la misma lógica de negocio que tarifa_save (UPSERT por
 * material×proveedor, historial si cambia el precio, contador de subidas
 * >5% para avisar al usuario) sin duplicarla.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_tarifas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$contenido = (string)($_POST['contenido'] ?? '');
if (trim($contenido) === '') return ['ok' => false, 'msg' => 'Pega el contenido CSV a importar (código;precio;proveedor).', 'type' => 'error'];

$lineas = preg_split('/\r\n|\r|\n/', $contenido);
$ok = 0; $subidas = 0; $errores = []; $lnNum = 0;

$selMat      = $pdo->prepare('SELECT id FROM gob_materiales WHERE codigo = ? LIMIT 1');
$selProv     = $pdo->prepare('SELECT id FROM gob_proveedores WHERE LOWER(nombre) = LOWER(?) LIMIT 1');
$selProvLike = $pdo->prepare('SELECT id FROM gob_proveedores WHERE nombre LIKE ? LIMIT 1');
$selTar      = $pdo->prepare('SELECT * FROM gob_tarifas WHERE material_id = ? AND proveedor_id = ? LIMIT 1');

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    foreach ($lineas as $raw) {
        $lnNum++;
        $ln = trim($raw);
        if ($ln === '') continue;
        $campos = strpos($ln, ';') !== false ? explode(';', $ln) : explode(',', $ln);
        if (count($campos) < 3) { $errores[] = "Línea $lnNum: formato inválido (se esperaba código;precio;proveedor)."; continue; }

        $cod  = trim($campos[0]);
        $pre  = gob_dec($campos[1] ?? '0');
        $prov = trim($campos[2] ?? '');
        if (in_array(strtolower($cod), ['codigo', 'código'], true)) continue; // cabecera

        if ($cod === '' || $pre === null || $pre < 0 || $prov === '') { $errores[] = "Línea $lnNum: datos incompletos."; continue; }

        $selMat->execute([$cod]);
        $matId = (int)$selMat->fetchColumn();
        if (!$matId) { $errores[] = "Línea $lnNum: material '$cod' no encontrado en el catálogo."; continue; }

        $selProv->execute([$prov]);
        $provId = (int)$selProv->fetchColumn();
        if (!$provId) {
            $selProvLike->execute(['%' . $prov . '%']);
            $provId = (int)$selProvLike->fetchColumn();
        }
        if (!$provId) { $errores[] = "Línea $lnNum: proveedor '$prov' no encontrado."; continue; }

        $precio = round((float)$pre, 2);
        $selTar->execute([$matId, $provId]);
        $existente = $selTar->fetch(PDO::FETCH_ASSOC);

        if ($existente) {
            $tarifaId = (int)$existente['id'];
            $anterior = (float)$existente['precio'];
            if (abs($anterior - $precio) > 0.0001) {
                $pdo->prepare('INSERT INTO gob_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES (?,?,?,?)')
                    ->execute([$tarifaId, $anterior, $precio, date('Y-m-d H:i:s')]);
                $pdo->prepare("UPDATE gob_tarifas SET precio = ?, fecha_actualizacion = " . gob_sql_now($pdo) . " WHERE id = ?")
                    ->execute([$precio, $tarifaId]);
                gob_audit('compras', 'gob_tarifas', $tarifaId, 'precio', 'precio', $anterior, $precio);
                if ($anterior > 0 && (($precio - $anterior) / $anterior) * 100 > 5) $subidas++;
            }
        } else {
            $pdo->prepare("INSERT INTO gob_tarifas (material_id, proveedor_id, precio, unidad, preferido, fecha_actualizacion) VALUES (?,?,?,?,0, " . gob_sql_now($pdo) . ")")
                ->execute([$matId, $provId, $precio, 'ud']);
            $tarifaId = (int)$pdo->lastInsertId();
            gob_audit('compras', 'gob_tarifas', $tarifaId, 'crear', null, null, 'import CSV');
        }
        $ok++;
    }

    gob_audit('compras', 'gob_tarifas', 0, 'importar', null, null, $ok . ' tarifa(s) importadas por CSV');
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al importar: ' . $e->getMessage(), 'type' => 'error'];
}

if (!$ok) {
    return ['ok' => false, 'msg' => 'No se importó ninguna tarifa. ' . implode(' ', array_slice($errores, 0, 5)), 'type' => 'error'];
}

$msg = $ok . ' tarifa(s) importadas/actualizadas.';
if ($subidas > 0) $msg .= ' ' . $subidas . ' con subida >5% (revisa las alertas).';
if ($errores) $msg .= ' ' . count($errores) . ' línea(s) con error: ' . implode(' | ', array_slice($errores, 0, 3)) . (count($errores) > 3 ? '…' : '');
return ['ok' => true, 'msg' => $msg, 'type' => $errores ? 'warning' : 'success'];
