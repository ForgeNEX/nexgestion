<?php
// gestor_rrss/actions/marca_save.php — Alta / edición de marca (branding completo).
// En alta: evento marca.creada + se convierte en la marca activa del usuario.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_marca_form', 'permission' => 'rrss_marca_form.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $id       = (int) ($_POST['id'] ?? 0);
    $nombre   = trim((string) ($_POST['nombre'] ?? ''));
    $clientId = (int) ($_POST['client_id'] ?? 0);
    if ($nombre === '') {
        return ['ok' => false, 'error' => 'El nombre de la marca es obligatorio.'];
    }
    if ($clientId <= 0) {
        return ['ok' => false, 'error' => 'Selecciona el cliente al que pertenece la marca.'];
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE id = ?');
    $st->execute([$clientId]);
    if ((int) $st->fetchColumn() === 0) {
        return ['ok' => false, 'error' => 'El cliente seleccionado no existe.'];
    }

    // Campos de branding (todos los de gr_marcas editables)
    $color = static function (string $k, string $def): string {
        $v = trim((string) ($_POST[$k] ?? ''));
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : $def;
    };
    $tonos = ['cercano', 'formal', 'ventas', 'divertido', 'inspirador', 'tecnico'];
    $tono = in_array($_POST['tono'] ?? '', $tonos, true) ? (string) $_POST['tono'] : 'cercano';
    $estado = in_array($_POST['estado'] ?? '', ['activa', 'pausada'], true) ? (string) $_POST['estado'] : 'activa';
    $idioma = trim((string) ($_POST['idioma'] ?? 'es')) ?: 'es';

    // hashtags / keywords llegan como JSON string desde los inputs de chips
    $hashtags = gr_json_dec($_POST['hashtags_json'] ?? '[]');
    $keywords = gr_json_dec($_POST['keywords_json'] ?? '[]');
    $hashtags = array_values(array_filter(array_map(static fn($h) => trim((string) $h), $hashtags), static fn($h) => $h !== ''));
    $keywords = array_values(array_filter(array_map(static fn($k) => trim((string) $k), $keywords), static fn($k) => $k !== ''));

    $campos = [
        'client_id'        => $clientId,
        'nombre'           => $nombre,
        'logo_url'         => trim((string) ($_POST['logo_url'] ?? '')) ?: null,
        'icono_url'        => trim((string) ($_POST['icono_url'] ?? '')) ?: null,
        'color_primario'   => $color('color_primario', '#4f46e5'),
        'color_secundario' => $color('color_secundario', '#0ea5e9'),
        'sector'           => trim((string) ($_POST['sector'] ?? '')) ?: null,
        'descripcion'      => trim((string) ($_POST['descripcion'] ?? '')) ?: null,
        'tono'             => $tono,
        'idioma'           => $idioma,
        'web'              => trim((string) ($_POST['web'] ?? '')) ?: null,
        'contacto'         => trim((string) ($_POST['contacto'] ?? '')) ?: null,
        'audiencia'        => trim((string) ($_POST['audiencia'] ?? '')) ?: null,
        'zona'             => trim((string) ($_POST['zona'] ?? '')) ?: null,
        'hashtags_json'    => gr_json_enc($hashtags),
        'keywords_json'    => gr_json_enc($keywords),
        'notas'            => trim((string) ($_POST['notas'] ?? '')) ?: null,
        'estado'           => $estado,
    ];

    if ($id > 0) {
        if (!gr_brand_allowed($pdo, $id)) {
            return ['ok' => false, 'error' => 'No tienes acceso a esa marca.'];
        }
        $set = implode(', ', array_map(static fn($k) => "$k = ?", array_keys($campos)));
        $vals = array_values($campos);
        $vals[] = $id;
        $pdo->prepare("UPDATE gr_marcas SET $set, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute($vals);
        return ['ok' => true, 'id' => $id, 'message' => 'Marca «' . $nombre . '» actualizada.'];
    }

    $cols = implode(', ', array_keys($campos));
    $qs = implode(', ', array_fill(0, count($campos), '?'));
    $pdo->prepare("INSERT INTO gr_marcas ($cols, api_brand_id) VALUES ($qs, ?)")
        ->execute(array_merge(array_values($campos), ['brand_sim_' . dechex(crc32($nombre . microtime()))]));
    $nuevoId = (int) $pdo->lastInsertId();

    gr_evento($pdo, 'marca.creada', $nuevoId, 'Marca «' . $nombre . '» dada de alta', ['nombre' => $nombre, 'client_id' => $clientId], null, 'marca', $nuevoId);
    gr_set_active_brand($pdo, $nuevoId);

    return ['ok' => true, 'id' => $nuevoId, 'message' => 'Marca «' . $nombre . '» creada y activada. Ya puedes conectar sus cuentas.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss marca_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la marca.'];
}
