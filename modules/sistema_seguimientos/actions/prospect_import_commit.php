<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Confirma la importación: lee el lote tmp identificado por token, aplica
 * las decisiones por fila (incluir, sector, dup_action: skip/merge/duplicate)
 * y persiste en mod_gpc_prospects + history.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$token = preg_replace('/[^a-f0-9]/', '', (string)gpc_post('token', ''));
if (!$token || strlen($token) < 16) {
    return ['ok' => false, 'error' => 'Token de importación inválido.'];
}

$batchPath = sys_get_temp_dir() . '/gpc_import_' . $token . '.json';
$batch = null;
$rows  = [];

// Leer desde BD primero
try {
    $st = $pdo->prepare("SELECT rows_json FROM mod_gpc_import_batches WHERE token = ? LIMIT 1");
    $st->execute([$token]);
    $dbRow = $st->fetch(PDO::FETCH_ASSOC);
    if ($dbRow) {
        $rows  = json_decode((string)$dbRow['rows_json'], true) ?: [];
        $batch = ['rows' => $rows, 'created_at' => date('c')];
    }
} catch (Throwable $e) {}

// Fallback a fichero temporal
if (!$rows && is_readable($batchPath)) {
    $fileBatch = json_decode((string)file_get_contents($batchPath), true);
    $rows  = is_array($fileBatch['rows'] ?? null) ? $fileBatch['rows'] : [];
    $batch = $fileBatch ?: $batch;
}

if (!$rows) return ['ok' => false, 'error' => 'El lote de importación ya no está disponible. Vuelve a subir el CSV.'];

$include      = array_flip(array_map('intval', (array)($_POST['include']    ?? [])));
$sectorMap    = (array)($_POST['sector_id']    ?? []);
$subsectorMap = (array)($_POST['subsector_id'] ?? []);
$dupActions   = (array)($_POST['dup_action']   ?? []);
$applyTagIds = array_values(array_filter(array_map('intval', (array)($_POST['apply_tag_ids'] ?? []))));

// Sector / subsector lote: si el usuario elige uno explícitamente, se aplica
// SIEMPRE a todos los prospectos importados (pisa la propuesta heurística por
// fila). Si no se elige nada en el bloque, manda el sector propio de la fila.
$applySectorId    = (int)($_POST['apply_sector_id']    ?? 0) ?: null;
$applySubsectorId = (int)($_POST['apply_subsector_id'] ?? 0) ?: null;
// Validar que el subsector elegido pertenece al sector elegido.
if ($applySubsectorId && $applySectorId) {
    try {
        $st = $pdo->prepare("SELECT 1 FROM mod_gpc_sectors WHERE id = ? AND parent_id = ?");
        $st->execute([$applySubsectorId, $applySectorId]);
        if (!$st->fetchColumn()) $applySubsectorId = null;
    } catch (Throwable $e) { $applySubsectorId = null; }
} elseif ($applySubsectorId && !$applySectorId) {
    $applySubsectorId = null;
}

$created = 0; $merged = 0; $skipped = 0; $duplicated = 0; $errors = 0;
$leftoverRows = []; // filas que el usuario no marcó: se quedan en el lote para una segunda pasada
$batchNewIds  = []; // ids creados en este lote (para verificar asignaciones al final)
$userId = (int)($_SESSION['user_id'] ?? 0) ?: null;

// Aplicar mapeo de columnas no reconocidas (col_map[rawHeader] => fieldName)
$colMap = array_filter((array)($_POST['col_map'] ?? []));

// Mapeos "custom:Nombre" → campo personalizado (mod_gpc_custom_fields/values).
// Se separan del mapeo estándar y se resuelve (o crea) el campo una sola vez.
$customColFields = []; // rawHeader => field_id
foreach ($colMap as $rawHeader => $fieldName) {
    if (!is_string($fieldName) || !str_starts_with($fieldName, 'custom:')) continue;
    unset($colMap[$rawHeader]);
    $label = trim(substr($fieldName, 7));
    if ($label === '') continue;
    try {
        $st = $pdo->prepare("SELECT id FROM mod_gpc_custom_fields WHERE field_label = ? LIMIT 1");
        $st->execute([$label]);
        $fieldId = (int)$st->fetchColumn();
        if (!$fieldId) {
            $key = str_replace('-', '_', gpc_slugify($label));
            $st = $pdo->prepare("SELECT id FROM mod_gpc_custom_fields WHERE field_key = ? LIMIT 1");
            $st->execute([$key]);
            $fieldId = (int)$st->fetchColumn();
            if (!$fieldId) {
                $pdo->prepare("INSERT INTO mod_gpc_custom_fields (field_key, field_label, field_type, options, required, visible, order_pos)
                               VALUES (?, ?, 'text', NULL, 0, 1, 100)")->execute([$key, $label]);
                $fieldId = (int)$pdo->lastInsertId();
            }
        }
        if ($fieldId > 0) $customColFields[$rawHeader] = $fieldId;
    } catch (Throwable $e) {}
}

// Guarda en mod_gpc_custom_values los datos de las columnas mapeadas como custom.
$gpcSaveCustomValues = function (int $prospectId, array $row) use ($pdo, $customColFields): void {
    if (!$customColFields || $prospectId <= 0) return;
    foreach ($customColFields as $rawHeader => $fieldId) {
        $val = trim((string)(($row['extra_cols'] ?? [])[$rawHeader] ?? ''));
        if ($val === '') continue;
        try {
            // Portable: comprobar existencia y luego insertar/actualizar (SQLite y MySQL).
            $chk = $pdo->prepare("SELECT id FROM mod_gpc_custom_values WHERE prospect_id = ? AND field_id = ?");
            $chk->execute([$prospectId, $fieldId]);
            $cvId = (int)$chk->fetchColumn();
            if ($cvId) {
                $pdo->prepare("UPDATE mod_gpc_custom_values SET valor = ? WHERE id = ?")->execute([$val, $cvId]);
            } else {
                $pdo->prepare("INSERT INTO mod_gpc_custom_values (prospect_id, field_id, valor) VALUES (?,?,?)")->execute([$prospectId, $fieldId, $val]);
            }
        } catch (Throwable $e) {}
    }
};

if ($colMap) {
    foreach ($rows as &$row) {
        foreach ($colMap as $rawHeader => $fieldName) {
            if (!$fieldName || $fieldName === 'ignore') continue;
            $val = trim((string)(($row['extra_cols'] ?? [])[$rawHeader] ?? ''));
            if ($val === '') continue;
            // Solo rellenar si el campo de destino está vacío
            if (empty($row[$fieldName])) $row[$fieldName] = $val;
        }
    }
    unset($row);
}

foreach ($rows as $row) {
    $idx = (int)($row['idx'] ?? -1);
    if ($idx < 0)                  { $errors++; continue; }
    if (!isset($include[$idx]))    { $leftoverRows[] = $row; continue; }

    $name = trim((string)($row['nombre'] ?? ''));
    if ($name === '') { $errors++; continue; }

    // Preferir el mensaje enviado desde el formulario de revisión sobre el del lote.
    if (isset($_POST['mensaje'][$idx])) {
        $row['mensaje'] = trim((string)$_POST['mensaje'][$idx]);
    }

    $isDup = !empty($row['dup_base_id']) || !empty($row['dup_in_batch']);
    $action = (string)($dupActions[$idx] ?? 'skip');
    if ($isDup && !empty($row['dup_base_id']) && $action === 'skip') { $skipped++; continue; }

    $rowSectorChosen    = (int)($sectorMap[$idx]    ?? 0) ?: null;
    $rowSubsectorChosen = (int)($subsectorMap[$idx] ?? 0) ?: null;
    $rowProposedSector  = (int)($row['sector_proposed_id'] ?? 0) ?: null;

    // Sector: per-row es la fuente de verdad. El JS de la pantalla sincroniza
    // bulk → per-row al cambiar el bloque superior, así que normalmente ya
    // viene con el valor correcto. Como respaldo, si la fila sigue con la
    // propuesta heurística (no la cambió el usuario) y el bloque superior
    // tiene un sector, aplicamos el del bloque.
    $sectorId    = $rowSectorChosen;
    $subsectorId = $rowSubsectorChosen;
    if ($applySectorId !== null && $rowSectorChosen === $rowProposedSector) {
        $sectorId    = $applySectorId;
        if ($rowSubsectorChosen === null) $subsectorId = $applySubsectorId;
    }
    // Si el subsector no pertenece al sector elegido (p.ej. tras un cambio de sector
    // que no recargó las opciones), lo descartamos para no romper la integridad.
    if ($subsectorId && $sectorId) {
        $owns = $pdo->prepare("SELECT 1 FROM mod_gpc_sectors WHERE id = ? AND parent_id = ?");
        $owns->execute([$subsectorId, $sectorId]);
        if (!$owns->fetchColumn()) $subsectorId = null;
    } elseif ($subsectorId && !$sectorId) {
        $subsectorId = null;
    }

    try {
        if ($isDup && !empty($row['dup_base_id']) && $action === 'merge') {
            $dupId = (int)$row['dup_base_id'];
            // Si la fila tiene sector/subsector elegido (por usuario o por sync),
            // lo aplicamos al duplicado base (pisa cualquier valor anterior).
            // Si la fila no tiene, sólo rellenamos cuando el duplicado no lo tenía.
            $sectorSql    = $sectorId    !== null ? "?" : "COALESCE(sector_id, ?)";
            $subsectorSql = $subsectorId !== null ? "?" : "COALESCE(subsector_id, ?)";
            $pdo->prepare("UPDATE mod_gpc_prospects SET
                    company_name = COALESCE(NULLIF(company_name,''), ?),
                    mobile_phone = COALESCE(NULLIF(mobile_phone,''), ?),
                    landline_phone = COALESCE(NULLIF(landline_phone,''), ?),
                    email = COALESCE(NULLIF(email,''), ?),
                    address = COALESCE(NULLIF(address,''), ?),
                    province = COALESCE(NULLIF(province,''), ?),
                    website = COALESCE(NULLIF(website,''), ?),
                    sector_id = $sectorSql,
                    subsector_id = $subsectorSql,
                    notes = COALESCE(NULLIF(notes,''), ?),
                    default_message = COALESCE(NULLIF(default_message,''), ?),
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?")
                ->execute([
                    (string)($row['empresa'] ?? '') ?: null,
                    (string)($row['movil'] ?? '') ?: null,
                    (string)($row['fijo'] ?? '') ?: null,
                    (string)($row['email'] ?? '') ?: null,
                    (string)($row['direccion'] ?? '') ?: null,
                    (string)($row['provincia'] ?? '') ?: null,
                    gpc_normalize_url((string)($row['web'] ?? '')) ?: null,
                    $sectorId,
                    $subsectorId,
                    (string)($row['notas'] ?? '') ?: null,
                    (string)($row['mensaje'] ?? '') ?: null,
                    $dupId,
                ]);

            // Etiquetas: añadir al duplicado las del lote + las de la fila (no
            // borramos las que ya tuviera el registro existente).
            $mergeTagIds = $applyTagIds;
            if (!empty($row['etiquetas'])) {
                foreach (explode('|', (string)$row['etiquetas']) as $tag) {
                    $tag = trim($tag); if ($tag === '') continue;
                    try {
                        $st = $pdo->prepare("SELECT id FROM mod_gpc_tags WHERE name = ? LIMIT 1");
                        $st->execute([$tag]);
                        $tid = (int)$st->fetchColumn();
                        if (!$tid) {
                            $pdo->prepare("INSERT INTO mod_gpc_tags (name) VALUES (?)")->execute([$tag]);
                            $tid = (int)$pdo->lastInsertId();
                        }
                        if ($tid > 0) $mergeTagIds[] = $tid;
                    } catch (Throwable $e) {}
                }
            }
            if ($mergeTagIds) {
                // Portable: comprobar existencia y luego insertar (evita "INSERT OR IGNORE"
                // de SQLite vs "INSERT IGNORE" de MySQL).
                $chk = $pdo->prepare("SELECT 1 FROM mod_gpc_prospect_tags WHERE prospect_id = ? AND tag_id = ?");
                $ins = $pdo->prepare("INSERT INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (?, ?)");
                foreach (array_unique($mergeTagIds) as $tid) {
                    $tid = (int)$tid; if ($tid <= 0) continue;
                    try {
                        $chk->execute([$dupId, $tid]);
                        if (!$chk->fetchColumn()) $ins->execute([$dupId, $tid]);
                    } catch (Throwable $e) {}
                }
            }

            $gpcSaveCustomValues($dupId, $row);

            gpc_log_event($pdo, $dupId, 'imported', "Datos fusionados desde importación CSV (lote $token)", ['action' => 'merge', 'token' => $token]);
            $merged++;
            continue;
        }

        $tipo = (string)($row['tipo'] ?? 'COMPANY');
        $geo = gpc_geocode_from_province((string)($row['provincia'] ?? '') ?: null);
        $pdo->prepare("INSERT INTO mod_gpc_prospects
            (type, name, company_name, mobile_phone, landline_phone, email, address, province, website,
             sector_id, subsector_id, latitude, longitude, section, status, source, lead_score, notes, default_message, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([
                $tipo,
                $name,
                (string)($row['empresa'] ?? '') ?: null,
                (string)($row['movil'] ?? '') ?: null,
                (string)($row['fijo'] ?? '') ?: null,
                (string)($row['email'] ?? '') ?: null,
                (string)($row['direccion'] ?? '') ?: null,
                (string)($row['provincia'] ?? '') ?: null,
                gpc_normalize_url((string)($row['web'] ?? '')) ?: null,
                $sectorId,
                $subsectorId,
                $geo['lat'] ?? null,
                $geo['lng'] ?? null,
                'PROSPECTS',
                'NUEVO',
                'import_csv',
                'cold',
                (string)($row['notas'] ?? '') ?: null,
                (string)($row['mensaje'] ?? '') ?: null,
                $userId,
            ]);
        $newId = (int)$pdo->lastInsertId();
        if ($newId) $batchNewIds[] = $newId;

        $gpcSaveCustomValues($newId, $row);

        // Auto-asignar al usuario que importa para que aparezca en "Mis prospectos"
        if ($userId && $newId) {
            try {
                $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'mysql') {
                    $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, 'owner')
                                   ON DUPLICATE KEY UPDATE role = VALUES(role)")->execute([$newId, $userId]);
                } else {
                    $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, 'owner')
                                   ON CONFLICT(prospect_id, user_id) DO UPDATE SET role = excluded.role")->execute([$newId, $userId]);
                }
            } catch (Throwable $e) {}
        }

        // Etiquetas: del CSV ("tag1|tag2") + las que el usuario marcó para todo el lote
        $tagIds = $applyTagIds; // empieza con las globales del lote
        $rowTagIds = array_values(array_filter(array_map('intval', (array)($_POST['tag_ids'][$idx] ?? []))));
        $tagIds = array_unique(array_merge($tagIds, $rowTagIds));
        if (!empty($row['etiquetas'])) {
            foreach (explode('|', (string)$row['etiquetas']) as $tag) {
                $tag = trim($tag); if ($tag === '') continue;
                try {
                    $st = $pdo->prepare("SELECT id FROM mod_gpc_tags WHERE name = ? LIMIT 1");
                    $st->execute([$tag]);
                    $tid = (int)$st->fetchColumn();
                    if (!$tid) {
                        $pdo->prepare("INSERT INTO mod_gpc_tags (name) VALUES (?)")->execute([$tag]);
                        $tid = (int)$pdo->lastInsertId();
                    }
                    if ($tid > 0) $tagIds[] = $tid;
                } catch (Throwable $e) {}
            }
        }
        if ($tagIds) gpc_set_tags($pdo, $newId, array_unique($tagIds));

        gpc_log_event($pdo, $newId, 'imported', "Importado desde CSV (lote $token)", [
            'token' => $token,
            'action' => $isDup ? 'duplicate' : 'created',
            'sector_confidence' => $row['sector_confidence'] ?? null,
            'source_idx'   => $row['source_idx']   ?? 1,
            'source_label' => $row['source_label'] ?? null,
        ]);
        if ($isDup) $duplicated++; else $created++;
    } catch (Throwable $e) {
        $errors++;
    }
}

// ── Recuperación: garantizar que cada prospecto creado tiene asignación ────
// Si el bloque de auto-asignación falló (o la sesión cambió a mitad de lote),
// reinsertamos la asignación owner. Sin usuario en sesión no se puede asignar:
// se deja sin propietario a propósito.
if ($batchNewIds && $userId) {
    try {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM mod_gpc_assignments WHERE prospect_id = ?");
        $ins = $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, 'owner')");
        foreach ($batchNewIds as $nid) {
            $chk->execute([$nid]);
            if ((int)$chk->fetchColumn() === 0) {
                try { $ins->execute([$nid, $userId]); } catch (Throwable $e) {}
            }
        }
    } catch (Throwable $e) {}
}

// ── Filas que quedan pendientes (no marcadas por el usuario) ───────────────
// Reescribimos el lote para que el usuario pueda volver a revisarlas y decidir
// si las importa o las descarta. Sólo borramos el archivo si no queda nada.
if ($leftoverRows) {
    try {
        $pdo->prepare("UPDATE mod_gpc_import_batches SET rows_json=?, row_count=?, updated_at=CURRENT_TIMESTAMP WHERE token=?")
            ->execute([json_encode($leftoverRows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), count($leftoverRows), $token]);
    } catch (Throwable $e) {}
    @file_put_contents($batchPath, json_encode([
        'created_at' => $batch['created_at'] ?? date('c'),
        'rows'       => $leftoverRows,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

    // Preparar contexto para reutilizar la partial de revisión
    $sectors        = gpc_sectors($pdo, true);
    $subsBySector   = [];
    foreach ($sectors as $sec) {
        $subsBySector[(int)$sec['id']] = array_map(
            static fn($s) => ['id' => (int)$s['id'], 'name' => (string)$s['name']],
            $sec['subsectors'] ?? []
        );
    }
    $rows         = $leftoverRows;
    $sources      = []; // ya no aplicamos la leyenda de fuentes en esta pasada
    $rowsRead     = count($leftoverRows);
    $dupCount     = 0;
    $invalidCount = 0;
    foreach ($leftoverRows as $r) {
        if (!empty($r['dup_base_id']) || !empty($r['dup_in_batch'])) $dupCount++;
        if (!empty($r['invalid_email'])) $invalidCount++;
    }

    $summaryParts = [];
    if ($created)    $summaryParts[] = "$created nuevos";
    if ($merged)     $summaryParts[] = "$merged fusionados";
    if ($duplicated) $summaryParts[] = "$duplicated duplicados";
    if ($skipped)    $summaryParts[] = "$skipped omitidos";
    if ($errors)     $summaryParts[] = "$errors errores";
    $summary = $summaryParts ? implode(', ', $summaryParts) : 'sin cambios';

    $reviewLeftovers      = true;
    $reviewHeaderTitle    = 'Importar · Pendientes de revisar';
    $reviewHeaderSubtitle = "Quedan $rowsRead filas sin importar. Decide cuáles incluir o cancela la importación.";
    $reviewFlash = [
        'ok'      => true,
        'message' => "Importación parcial completada · $summary. Las filas no marcadas siguen disponibles.",
    ];

    require __DIR__ . '/../views/_prospect_import_review.php';
    exit;
}

try { $pdo->prepare("DELETE FROM mod_gpc_import_batches WHERE token=?")->execute([$token]); } catch(Throwable $e) {}
@unlink($batchPath);

// Redirige a "Mis prospectos" para que el usuario vea su lote etiquetado
$_GET['mode'] = 'list';
$_GET['mine'] = '1';
return [
    'ok' => true,
    'message' => "Importación completada · $created nuevos, $merged fusionados, $duplicated duplicados, $skipped omitidos" . ($errors ? ", $errors errores" : ''),
];
