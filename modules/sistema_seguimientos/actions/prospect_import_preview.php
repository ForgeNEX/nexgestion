<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Lee un CSV subido, detecta duplicados contra la base existente, asigna un
 * sector heurístico por fila y persiste el lote en un archivo temporal
 * identificado por token. El usuario decide incluir/excluir cada fila,
 * cambiar el sector propuesto y resolver duplicados antes de confirmar.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$file = $_FILES['csv_file'] ?? null;
$sheetUrl  = trim((string)gpc_post('sheet_url', ''));
$sheetUrls = trim((string)gpc_post('sheet_urls', ''));

// Recopilar fuentes (tmpPath => label de origen) en orden.
$sources = []; // [['path' => string, 'label' => string, 'cleanup' => bool]]

if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    $tmp = (string)($file['tmp_name'] ?? '');
    if (!is_readable($tmp)) return ['ok' => false, 'error' => 'No se pudo leer el archivo subido.'];
    $sources[] = ['path' => $tmp, 'label' => 'upload: ' . (string)($file['name'] ?? 'csv'), 'cleanup' => false];
}

$urlList = [];
if ($sheetUrl !== '')  $urlList[] = $sheetUrl;
if ($sheetUrls !== '') {
    foreach (preg_split('/\r?\n/', $sheetUrls) as $line) {
        $line = trim($line); if ($line === '') continue;
        $urlList[] = $line;
    }
}

// Trae una URL devolviendo [body, error]. Prueba cURL (mejor con redirects/HTTPS)
// y, si no está disponible, cae a file_get_contents con contexto.
$fetchUrl = static function (string $url): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 6,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_USERAGENT      => 'NEXGestion-Import/1.0',
            CURLOPT_HTTPHEADER     => ['Accept: text/csv, text/plain;q=0.9, */*;q=0.5'],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch) ?: '';
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype= (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($body === false || $body === '') {
            return [null, $err !== '' ? "no se pudo descargar ($err)" : "respuesta vacía"];
        }
        if ($code >= 400) {
            return [null, "el servidor respondió HTTP $code"];
        }
        return [$body, '', $ctype];
    }
    if (!ini_get('allow_url_fopen')) {
        return [null, 'el servidor no permite descargar URLs (allow_url_fopen=Off y cURL no instalado)'];
    }
    $ctx = stream_context_create(['http' => [
        'timeout' => 12, 'follow_location' => 1, 'method' => 'GET',
        'header' => "User-Agent: NEXGestion-Import/1.0\r\nAccept: text/csv\r\n",
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false || $body === '') return [null, 'no se pudo descargar (sin conexión o URL bloqueada)'];
    return [$body, ''];
};

$urlErrors = []; // [['url' => string, 'reason' => string]]
foreach ($urlList as $u) {
    $original = $u;
    $isGoogle = (bool)preg_match('~^https://docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)~', $u, $m);

    // Para Google Sheets probamos varios endpoints en cascada (cada hoja se
    // comparte/publica distinto, y un solo formato suele devolver 400):
    //   1. /export?format=csv&gid=N   (requiere "Cualquiera con el enlace")
    //   2. /export?format=csv         (sin gid: primera pestaña)
    //   3. /pub?output=csv&gid=N      (solo si está "Publicado en la web")
    //   4. /pub?output=csv            (publicado, primera pestaña)
    //   5. /gviz/tq?tqx=out:csv&gid=N (gviz, tolerante con permisos)
    $urlsToTry = [];
    if ($isGoogle) {
        $docId = $m[1];
        $gidMatch = []; preg_match('/[?&#]gid=(\d+)/', $u, $gidMatch);
        $gid = $gidMatch[1] ?? null;
        if (str_contains($u, '/pub')) {
            $urlsToTry[] = $u;
        } else {
            if ($gid !== null) $urlsToTry[] = "https://docs.google.com/spreadsheets/d/$docId/export?format=csv&gid=$gid";
            $urlsToTry[] = "https://docs.google.com/spreadsheets/d/$docId/export?format=csv";
            if ($gid !== null) $urlsToTry[] = "https://docs.google.com/spreadsheets/d/$docId/pub?output=csv&gid=$gid";
            $urlsToTry[] = "https://docs.google.com/spreadsheets/d/$docId/pub?output=csv";
            if ($gid !== null) $urlsToTry[] = "https://docs.google.com/spreadsheets/d/$docId/gviz/tq?tqx=out:csv&gid=$gid";
            $urlsToTry[] = "https://docs.google.com/spreadsheets/d/$docId/gviz/tq?tqx=out:csv";
        }
    } else {
        $urlsToTry[] = $u;
    }

    if (!filter_var($urlsToTry[0], FILTER_VALIDATE_URL)) {
        $urlErrors[] = ['url' => $original, 'reason' => 'URL no válida'];
        continue;
    }

    $body = null; $lastErr = '';
    foreach ($urlsToTry as $tryUrl) {
        [$tryBody, $tryErr] = $fetchUrl($tryUrl);
        if ($tryBody === null) { $lastErr = $tryErr; continue; }
        $trim = ltrim($tryBody);
        if (stripos($trim, '<!doctype') === 0 || stripos($trim, '<html') === 0) {
            $lastErr = $isGoogle ? 'Google devolvió HTML (la hoja podría no ser pública)' : 'el servidor devolvió HTML en vez de CSV';
            continue;
        }
        // gviz envuelve el CSV en JSON-padding; desempaquetar si toca
        if (preg_match('~^/\*O_o\*/\s*google\.visualization\.Query\.setResponse\((.+)\);?\s*$~s', $trim, $gm)) {
            $j = json_decode($gm[1], true);
            if (is_array($j) && !empty($j['table'])) {
                $cols = array_map(static fn($c) => (string)($c['label'] ?? $c['id'] ?? ''), $j['table']['cols'] ?? []);
                $rowsOut = [$cols];
                foreach ($j['table']['rows'] ?? [] as $r) {
                    $row = [];
                    foreach ($r['c'] ?? [] as $cell) $row[] = (string)($cell['v'] ?? '');
                    $rowsOut[] = $row;
                }
                $tmpH = fopen('php://temp', 'r+');
                foreach ($rowsOut as $r) fputcsv($tmpH, $r);
                rewind($tmpH);
                $tryBody = stream_get_contents($tmpH);
                fclose($tmpH);
            }
        }
        $body = $tryBody;
        break;
    }

    if ($body === null) {
        $reason = $isGoogle
            ? 'no se pudo descargar como CSV (' . ($lastErr ?: 'todas las variantes /export, /pub y /gviz fallaron') . '). En la hoja: Compartir → "Cualquier persona con el enlace" → Lector. O Archivo → Compartir → Publicar en la web → CSV.'
            : ($lastErr ?: 'no se pudo descargar');
        $urlErrors[] = ['url' => $original, 'reason' => $reason];
        continue;
    }

    $tmp = tempnam(sys_get_temp_dir(), 'gpc_sheet_');
    file_put_contents($tmp, $body);
    $sources[] = ['path' => $tmp, 'label' => $original, 'cleanup' => true];
}

if (!$sources) {
    if ($urlErrors) {
        $detail = [];
        foreach ($urlErrors as $e) {
            $short = strlen($e['url']) > 60 ? substr($e['url'], 0, 57) . '…' : $e['url'];
            $detail[] = $short . ' — ' . $e['reason'];
        }
        return ['ok' => false, 'error' => 'No se pudo importar ninguna URL: ' . implode(' · ', $detail)];
    }
    return ['ok' => false, 'error' => 'Sube un archivo CSV o pega una o varias URLs de Google Sheets que sean accesibles.'];
}

// ── Estructuras necesarias ─────────────────────────────────────────────────
$sectors        = gpc_sectors($pdo, true);
$sectorsByName  = []; // nombre lowercase → ['id','name']
$sectorsBySlug  = [];
$subsBySector   = []; // sectorId → [['id','name'], ...]
foreach ($sectors as $sec) {
    $sectorsByName[mb_strtolower((string)$sec['name'])] = ['id' => (int)$sec['id'], 'name' => (string)$sec['name']];
    $sectorsBySlug[(string)$sec['slug']] = ['id' => (int)$sec['id'], 'name' => (string)$sec['name']];
    $subsBySector[(int)$sec['id']] = array_map(
        static fn($s) => ['id' => (int)$s['id'], 'name' => (string)$s['name']],
        $sec['subsectors'] ?? []
    );
}

$existingByEmail = [];
$existingByPhone = [];
try {
    foreach ($pdo->query('SELECT id, name, email, mobile_phone FROM mod_gpc_prospects')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        if (!empty($r['email']))        $existingByEmail[mb_strtolower((string)$r['email'])] = ['id' => (int)$r['id'], 'name' => (string)$r['name']];
        if (!empty($r['mobile_phone'])) $existingByPhone[(string)$r['mobile_phone']]          = ['id' => (int)$r['id'], 'name' => (string)$r['name']];
    }
} catch (Throwable $e) {}

$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');

// Heurística de sector (la misma de ai_classify)
$heuristic = [
    'restaurante|bar|cafetería|cafeteria|hotel|hostal|tasca|cocina'   => 'hosteleria',
    'tienda|moda|boutique|alimentaci|farmacia|supermercado|óptica|optica' => 'retail',
    'asesor|gestor|consultor|marketing|agencia|seo|publicidad'        => 'servicios',
    'clínica|clinica|dentista|veterinaria|hospital|fisio'             => 'salud',
    'construcc|reformas|promotor|inmobiliar|obras'                    => 'construccion',
];

// ── Token cliente para progreso en vivo (opcional) ────────────────────────
$clientToken = preg_replace('/[^a-f0-9]/', '', (string)gpc_post('progress_token', ''));
$progressPath = $clientToken ? (sys_get_temp_dir() . '/gpc_import_progress_' . $clientToken . '.json') : null;
$reportProgress = function(int $rowsRead, int $dups, int $inv, string $status) use ($progressPath) {
    if ($progressPath === null) return;
    @file_put_contents($progressPath, json_encode([
        'status'    => $status,
        'rows_done' => $rowsRead,
        'dups'      => $dups,
        'invalid'   => $inv,
        'ts'        => time(),
    ]));
};

// ── Parsear CSV ────────────────────────────────────────────────────────────
$rows = []; $rowsRead = 0; $dupCount = 0; $invalidCount = 0;
$seenInBatchEmail = []; $seenInBatchPhone = [];
$allUnmappedHeaders = []; // rawHeaderName => first sample value (across all sources)
$reportProgress(0, 0, 0, 'reading');
// Aliases por campo lógico → posibles nombres de columna en la cabecera del CSV
$columnAliases = [
    'tipo'      => ['tipo','type','tipo_contacto','contact_type'],
    'nombre'    => ['nombre','name','persona','contacto','contact','full_name','razon','razón','razon_social','razón_social'],
    'empresa'   => ['empresa','company','company_name','razon_social_empresa','organizacion','organización','organization','negocio','business'],
    'movil'     => ['movil','móvil','mobile','mobile_phone','telefono_movil','teléfono_móvil','celular','whatsapp'],
    'fijo'      => ['fijo','landline','landline_phone','telefono','teléfono','phone','telefono_fijo','teléfono_fijo'],
    'email'     => ['email','correo','correo_electronico','correo_electrónico','mail','e-mail','e_mail'],
    'direccion' => ['direccion','dirección','address','domicilio','calle','street'],
    'provincia' => ['provincia','province','region','región','estado','state','ciudad','city','localidad','poblacion','población'],
    'web'       => ['web','sitio_web','sitio web','website','url','pagina_web','página_web','site'],
    'sectorHint'=> ['sector','sector_sugerido','sector sugerido','sectores','categoria','categoría','category','rubro','industry','industria'],
    'etiquetas' => ['etiquetas','tags','tag','labels','etiqueta','label'],
    'notas'     => ['notas','notes','observaciones','comentarios','comments','obs','description','descripcion','descripción'],
    'mensaje'   => ['mensaje','message','mensaje_personalizado','msg','texto','plantilla_mensaje','default_message','mensaje_predeterminado'],
];

$normalizeKey = static function (string $s): string {
    $s = mb_strtolower(trim($s));
    // Sustituir caracteres no alfanuméricos por '_'
    $s = preg_replace('/[\s\-\.\\/]+/u', '_', $s);
    // Quitar acentos básicos para comparar (sin Normalizer para portabilidad)
    $from = ['á','é','í','ó','ú','ü','ñ','À','È','Ì','Ò','Ù'];
    $to   = ['a','e','i','o','u','u','n','a','e','i','o','u'];
    $s = str_replace($from, $to, $s);
    return preg_replace('/[^a-z0-9_]/', '', $s);
};

// Abre un CSV garantizando UTF-8: quita BOM y convierte UTF-16 / Windows-1252
// a UTF-8 para que emojis y caracteres especiales no se corrompan (◆ / �).
$openCsvUtf8 = static function (string $path) {
    $raw = (string)@file_get_contents($path);
    if ($raw === '') return fopen($path, 'r');
    // mbstring si está disponible; si no, iconv (//IGNORE evita abortar la conversión)
    $conv = static function (string $s, string $from): string {
        $out = function_exists('mb_convert_encoding')
            ? @mb_convert_encoding($s, 'UTF-8', $from)
            : @iconv($from, 'UTF-8//IGNORE', $s);
        return ($out === false || $out === null) ? $s : (string)$out;
    };
    $isUtf8 = static function (string $s): bool {
        return function_exists('mb_check_encoding')
            ? mb_check_encoding($s, 'UTF-8')
            : (bool)preg_match('//u', $s);
    };
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        // BOM UTF-8: quitarlo para que no contamine la primera cabecera
        $raw = substr($raw, 3);
    } elseif (str_starts_with($raw, "\xFF\xFE")) {
        $raw = $conv(substr($raw, 2), 'UTF-16LE');
    } elseif (str_starts_with($raw, "\xFE\xFF")) {
        $raw = $conv(substr($raw, 2), 'UTF-16BE');
    } elseif (($nulPos = strpos($raw, "\0")) !== false) {
        // UTF-16 sin BOM (heurística: bytes nulos intercalados). En LE el nulo
        // de un carácter ASCII cae en posición impar; en BE, en posición par.
        $raw = $conv($raw, ($nulPos % 2 === 1) ? 'UTF-16LE' : 'UTF-16BE');
    } elseif (!$isUtf8($raw)) {
        // CSV típico de Excel en Windows: Windows-1252 (superconjunto de ISO-8859-1)
        $raw = $conv($raw, 'Windows-1252');
    }
    $h = fopen('php://temp', 'r+');
    if ($h === false) return false;
    fwrite($h, $raw);
    rewind($h);
    return $h;
};

foreach ($sources as $srcIdx => $src) {
    $sourceLabel = (string)$src['label'];
    $h = $openCsvUtf8($src['path']);
    if ($h === false) continue;
    $header = fgetcsv($h, 0, ',', '"', '\\') ?: [];

    // Construir índice columna lógica → posición en la fila a partir de la cabecera
    $colIndex = []; // logical => csv_index
    foreach ($header as $i => $rawName) {
        $key = $normalizeKey((string)$rawName);
        if ($key === '') continue;
        foreach ($columnAliases as $logical => $aliases) {
            if (in_array($key, array_map($normalizeKey, $aliases), true)) {
                // Sólo asignamos la primera columna que matchee cada campo
                if (!isset($colIndex[$logical])) $colIndex[$logical] = $i;
                break;
            }
        }
    }

    // Fallback: si la cabecera no mapeó nada (CSV sin cabecera o desconocida),
    // caemos al orden posicional clásico para no romper plantillas antiguas.
    $usePositional = empty($colIndex);
    if ($usePositional) {
        $colIndex = [
            'tipo' => 0, 'nombre' => 1, 'empresa' => 2, 'movil' => 3, 'fijo' => 4,
            'email' => 5, 'direccion' => 6, 'provincia' => 7, 'web' => 8,
            'sectorHint' => 9, 'etiquetas' => 10, 'notas' => 11, 'mensaje' => 12,
        ];
    }

    // Columnas NO reconocidas por ningún alias → el usuario las mapeará manualmente
    $mappedCols = array_values($colIndex); // índices de columna ya asignados
    $unmappedIdxMap = []; // csvColIdx => rawHeaderName
    foreach ($header as $i => $rawName) {
        $rawName = trim((string)$rawName);
        if ($rawName === '' || in_array($i, $mappedCols, true)) continue;
        $unmappedIdxMap[$i] = $rawName;
        if (!array_key_exists($rawName, $allUnmappedHeaders)) {
            $allUnmappedHeaders[$rawName] = '';
        }
    }

    $pick = static function (array $row, array $index, string $logical): string {
        if (!isset($index[$logical])) return '';
        $i = $index[$logical];
        return (string)($row[$i] ?? '');
    };

    while (($r = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
        if (!array_filter($r)) continue;
        $rowsRead++;
        $tipo       = $pick($r, $colIndex, 'tipo');
        $nombre     = $pick($r, $colIndex, 'nombre');
        $empresa    = $pick($r, $colIndex, 'empresa');
        $movil      = $pick($r, $colIndex, 'movil');
        $fijo       = $pick($r, $colIndex, 'fijo');
        $email      = $pick($r, $colIndex, 'email');
        $direccion  = $pick($r, $colIndex, 'direccion');
        $provincia  = $pick($r, $colIndex, 'provincia');
        $web        = $pick($r, $colIndex, 'web');
        $sectorHint = $pick($r, $colIndex, 'sectorHint');
        $etiquetas  = $pick($r, $colIndex, 'etiquetas');
        $notas      = $pick($r, $colIndex, 'notas');
        $mensaje    = $pick($r, $colIndex, 'mensaje');
        // Saltar filas placeholder de plantilla (ej. la fila de ejemplo
        // típica que se cuela debajo de la cabecera: "NOMBRE DEL CENTRO",
        // "DIRECCIÓN", "EMAIL", etc.). Si el nombre coincide con alias
        // de columna o términos placeholder, ignoramos la fila entera.
        $nameNorm = mb_strtolower(trim((string)$nombre));
        $addrNorm = mb_strtolower(trim((string)$direccion));
        $compNorm = mb_strtolower(trim((string)$empresa));
        $emailRawNorm = mb_strtolower(trim((string)$email));
        $placeholderNames = [
            'nombre','nombre del centro','nombre del prospecto','nombre del cliente',
            'nombre de la empresa','nombre de la persona','nombre del contacto',
            'name','company name','contact name','ejemplo','example','demo',
            'placeholder','sample','razon social','razón social','prueba','test',
        ];
        $isPlaceholder = false;
        if (in_array($nameNorm, $placeholderNames, true)) $isPlaceholder = true;
        // Heurística secundaria: si al menos 2 campos contienen literalmente
        // su propio nombre de columna (ej. address="dirección"), es plantilla
        if (!$isPlaceholder) {
            $hits = 0;
            if ($addrNorm     !== '' && in_array($addrNorm,     ['direccion','dirección','address','domicilio'], true)) $hits++;
            if ($compNorm     !== '' && in_array($compNorm,     ['empresa','company','razón social','razon social','company name'], true)) $hits++;
            if ($emailRawNorm !== '' && in_array($emailRawNorm, ['email','correo','correo electrónico','correo electronico','e-mail','mail'], true)) $hits++;
            if ($hits >= 2) $isPlaceholder = true;
        }
        if ($isPlaceholder) continue;

        // Fallback razonable si "nombre" vino vacío pero hay empresa
        if ($nombre === '' && $empresa !== '') $nombre = $empresa;
        $tipo  = strtoupper(trim((string)$tipo)) ?: 'COMPANY';
        if (!in_array($tipo, ['COMPANY','PERSON','FREELANCER'], true)) $tipo = 'COMPANY';
        $movil = gpc_normalize_phone((string)$movil, $prefix);
        $fijo  = gpc_normalize_phone((string)$fijo, $prefix);
        $emailLc = $email ? mb_strtolower(trim((string)$email)) : '';
        $emailOk = $email === '' || gpc_valid_email((string)$email);
        if (!$emailOk) $invalidCount++;

        // Claves para deduplicar: solo usamos email VÁLIDO y teléfonos con
        // longitud razonable. Si no, basura compartida ("info", "-", "0")
        // marcaría como duplicada toda fila posterior.
        $emailKey = ($emailLc !== '' && $emailOk) ? $emailLc : '';
        $phoneKey = ($movil && strlen($movil) >= 8)  ? $movil   : '';

        // Detección de duplicados (base + dentro del propio CSV)
        $dupBase = null; $dupReason = null;
        if ($emailKey && isset($existingByEmail[$emailKey])) {
            $dupBase = $existingByEmail[$emailKey]; $dupReason = 'email';
        }
        if (!$dupBase && $phoneKey && isset($existingByPhone[$phoneKey])) {
            $dupBase = $existingByPhone[$phoneKey]; $dupReason = 'teléfono';
        }
        $dupInBatch = false;
        if ($emailKey && isset($seenInBatchEmail[$emailKey])) { $dupInBatch = true; $dupReason = $dupReason ?: 'email'; }
        if (!$dupInBatch && $phoneKey && isset($seenInBatchPhone[$phoneKey])) { $dupInBatch = true; $dupReason = $dupReason ?: 'teléfono'; }
        if ($emailKey) $seenInBatchEmail[$emailKey] = true;
        if ($phoneKey) $seenInBatchPhone[$phoneKey] = true;
        if ($dupBase || $dupInBatch) $dupCount++;

        // Propuesta de sector
        $proposedSector = null; $confidence = 0.0;
        $blob = mb_strtolower(trim((string)$nombre . ' ' . (string)$empresa . ' ' . (string)$web . ' ' . (string)$sectorHint));
        // 1) hint explícito en CSV (formato "Sector > Subsector" o solo "Sector")
        if ($sectorHint) {
            $hint = trim((string)$sectorHint);
            $first = trim(explode('>', $hint, 2)[0]);
            $low = mb_strtolower($first);
            if (isset($sectorsByName[$low])) { $proposedSector = $sectorsByName[$low]; $confidence = 0.95; }
        }
        // 2) heurística por palabras clave
        if (!$proposedSector) {
            foreach ($heuristic as $rx => $slug) {
                if (preg_match('/' . $rx . '/u', $blob)) {
                    if (isset($sectorsBySlug[$slug])) { $proposedSector = $sectorsBySlug[$slug]; $confidence = 0.7; }
                    break;
                }
            }
        }
        // 3) Fallback al sector "otros" si existe
        if (!$proposedSector && isset($sectorsBySlug['otros'])) { $proposedSector = $sectorsBySlug['otros']; $confidence = 0.3; }

        // Recoger valores de columnas no reconocidas
        $extraCols = [];
        foreach ($unmappedIdxMap as $ci => $rawName) {
            $val = trim((string)($r[$ci] ?? ''));
            if ($val === '') continue;
            $extraCols[$rawName] = $val;
            if ($allUnmappedHeaders[$rawName] === '') $allUnmappedHeaders[$rawName] = $val;
        }

        $rows[] = [
            'idx'       => count($rows),
            'tipo'      => $tipo,
            'nombre'    => trim((string)$nombre),
            'empresa'   => trim((string)$empresa),
            'movil'     => $movil,
            'fijo'      => $fijo,
            'email'     => trim((string)$email),
            'direccion' => trim((string)$direccion),
            'provincia' => trim((string)$provincia),
            'web'       => trim((string)$web),
            'etiquetas' => trim((string)$etiquetas),
            'notas'     => trim((string)$notas),
            'mensaje'   => trim((string)$mensaje),
            'extra_cols' => $extraCols,
            'sector_proposed_id'   => $proposedSector['id']   ?? null,
            'sector_proposed_name' => $proposedSector['name'] ?? null,
            'sector_confidence'    => $confidence,
            'dup_base_id'   => $dupBase['id']   ?? null,
            'dup_base_name' => $dupBase['name'] ?? null,
            'dup_in_batch'  => $dupInBatch,
            'dup_reason'    => $dupReason,
            'invalid_email' => !$emailOk,
            'source_idx'    => $srcIdx + 1,
            'source_label'  => $sourceLabel,
        ];
        if ($rowsRead % 25 === 0) {
            $reportProgress($rowsRead, $dupCount, $invalidCount, 'reading');
        }
    }
    fclose($h);
    if (!empty($src['cleanup'])) @unlink($src['path']);
}
$reportProgress($rowsRead, $dupCount, $invalidCount, 'done');

// Persistir el batch en BD (con fallback a fichero temporal).
$token = bin2hex(random_bytes(16));
$userId = (int)($_SESSION['user_id'] ?? 0) ?: null;
$sourcesForDb = array_map(fn($s) => ['label' => $s['label']], $sources);
// JSON_INVALID_UTF8_SUBSTITUTE: si quedara algún byte inválido, json_encode
// devolvería false y se perdería el lote entero; mejor sustituir ese byte.
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
$sourcesJson = json_encode(['sources' => $sourcesForDb, 'unmapped_headers' => $allUnmappedHeaders], $jsonFlags);
try {
    $pdo->prepare("INSERT INTO mod_gpc_import_batches (token,user_id,rows_json,sources_json,row_count) VALUES(?,?,?,?,?)")
        ->execute([$token, $userId, json_encode($rows, $jsonFlags), $sourcesJson, count($rows)]);
} catch(Throwable $e) {
    $batchPath = sys_get_temp_dir().'/gpc_import_'.$token.'.json';
    @file_put_contents($batchPath, json_encode(['created_at'=>date('c'),'rows'=>$rows], $jsonFlags));
}
$batchUnmappedHeaders = $allUnmappedHeaders;

// ── Render formulario interactivo ──────────────────────────────────────────
$srcCount = count($sources);
$reviewLeftovers      = false;
$reviewHeaderTitle    = 'Importar · Revisar y confirmar';
$reviewHeaderSubtitle = "Detectados $rowsRead registros desde $srcCount fuente"
    . ($srcCount === 1 ? '' : 's')
    . " · $dupCount duplicados · $invalidCount con email inválido.";
$reviewFlash = ['ok' => true, 'message' => 'Revisa, ajusta el sector si lo necesitas y pulsa Importar.'];

require __DIR__ . '/../views/_prospect_import_review.php';
exit;
