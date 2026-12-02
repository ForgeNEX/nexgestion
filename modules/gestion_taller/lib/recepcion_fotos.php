<?php
/**
 * Fotos del vehículo tomadas en la recepción.
 *
 * Se guardan igual que las fotos de la app móvil y los documentos de la orden
 * (`gtot_subir_fichero`): fichero en el almacén de subidas del core
 * (`app_module_upload_dir('gestion_taller', 'ot_documentos')`) y fila en
 * `mod_gt_ot_documentos` (área «general»). Así aparecen solas en la pestaña
 * Documentos de la orden de trabajo y en la app móvil.
 */

if (!function_exists('gt_recepcion_fotos_max')) {
    /** Número máximo de fotos por recepción. */
    function gt_recepcion_fotos_max(): int
    {
        return 12;
    }
}

if (!function_exists('gt_recepcion_fotos_mimes')) {
    /** Tipos de imagen admitidos (MIME real del contenido → extensión con la que se guarda). */
    function gt_recepcion_fotos_mimes(): array
    {
        return [
            'image/jpeg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/heic' => 'heic',
            'image/heif' => 'heic',
        ];
    }
}

if (!function_exists('gt_recepcion_fotos_lista')) {
    /**
     * Normaliza `$_FILES['recepcion_fotos']` (múltiple o simple) a una lista y
     * descarta los huecos sin fichero.
     * @return list<array{name:string,type:string,tmp_name:string,error:int,size:int}>
     */
    function gt_recepcion_fotos_lista($campo): array
    {
        $lista = [];
        if (!is_array($campo)) {
            return [];
        }
        if (is_array($campo['name'] ?? null)) {
            foreach ($campo['name'] as $i => $nombre) {
                $lista[] = [
                    'name' => (string) $nombre,
                    'type' => (string) ($campo['type'][$i] ?? ''),
                    'tmp_name' => (string) ($campo['tmp_name'][$i] ?? ''),
                    'error' => (int) ($campo['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                    'size' => (int) ($campo['size'][$i] ?? 0),
                ];
            }
        } else {
            $lista[] = [
                'name' => (string) ($campo['name'] ?? ''),
                'type' => (string) ($campo['type'] ?? ''),
                'tmp_name' => (string) ($campo['tmp_name'] ?? ''),
                'error' => (int) ($campo['error'] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int) ($campo['size'] ?? 0),
            ];
        }
        return array_values(array_filter($lista, static fn (array $f): bool => $f['error'] !== UPLOAD_ERR_NO_FILE && $f['name'] !== ''));
    }
}

if (!function_exists('gt_recepcion_fotos_app')) {
    /**
     * Fotos que manda la app nativa del core (`staff_mobile`): acepta
     * multipart (`recepcion_fotos[]` o `photos[]`) o, en el cuerpo JSON,
     * `photos` como lista de base64 / data URI o de objetos {name, data}.
     * El base64 se vuelca a ficheros temporales marcados `servidor` para que
     * pasen por la MISMA validación que la recepción web.
     * @return list<array<string,mixed>>
     */
    function gt_recepcion_fotos_app(array $payload): array
    {
        $lista = gt_recepcion_fotos_lista($_FILES['recepcion_fotos'] ?? ($_FILES['photos'] ?? null));
        $fotos = $payload['photos'] ?? ($payload['recepcion_fotos'] ?? null);
        if (!is_array($fotos)) {
            return $lista;
        }
        foreach (array_values($fotos) as $i => $foto) {
            $nombre = is_array($foto) ? (string) ($foto['name'] ?? '') : '';
            $datos = is_array($foto) ? (string) ($foto['data'] ?? $foto['base64'] ?? '') : (string) $foto;
            if ($datos === '') {
                continue;
            }
            if (preg_match('/^data:[^;,]*;base64,/i', $datos, $m)) {
                $datos = substr($datos, strlen($m[0]));
            }
            $binario = base64_decode(preg_replace('/\s+/', '', $datos), true);
            $tmp = $binario !== false ? tempnam(sys_get_temp_dir(), 'gtrf') : false;
            if ($tmp === false || @file_put_contents($tmp, $binario) === false) {
                $lista[] = ['name' => $nombre !== '' ? $nombre : 'foto ' . ($i + 1), 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0];
                continue;
            }
            $lista[] = [
                'name' => $nombre !== '' ? $nombre : 'foto ' . ($i + 1),
                'type' => '',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($binario),
                'servidor' => true,
            ];
        }
        return $lista;
    }
}

if (!function_exists('gt_recepcion_fotos_limpiar')) {
    /** Borra los temporales creados desde base64 que no llegaron a guardarse. */
    function gt_recepcion_fotos_limpiar(array $lista): void
    {
        foreach ($lista as $f) {
            if (!empty($f['servidor']) && is_file((string) $f['tmp_name'])) {
                @unlink((string) $f['tmp_name']);
            }
        }
    }
}

if (!function_exists('gt_recepcion_foto_mime')) {
    /** MIME real del contenido del fichero (no el que declara el navegador). */
    function gt_recepcion_foto_mime(string $ruta): string
    {
        $mime = '';
        if (function_exists('finfo_open')) {
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = (string) @finfo_file($fi, $ruta);
                @finfo_close($fi);
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $mime = (string) @mime_content_type($ruta);
        }
        if (($mime === '' || $mime === 'application/octet-stream') && function_exists('getimagesize')) {
            $info = @getimagesize($ruta);
            $mime = is_array($info) ? (string) ($info['mime'] ?? '') : $mime;
        }
        return strtolower($mime);
    }
}

if (!function_exists('gt_recepcion_fotos_validar')) {
    /**
     * Comprueba TODAS las fotos antes de crear la orden: si alguna no vale, no
     * se registra nada y el usuario puede corregirla.
     * @return array{ok:bool,error?:string,fotos?:list<array<string,mixed>>}
     */
    function gt_recepcion_fotos_validar(array $lista): array
    {
        if (count($lista) > gt_recepcion_fotos_max()) {
            return ['ok' => false, 'error' => 'Como máximo se admiten ' . gt_recepcion_fotos_max() . ' fotos por recepción.'];
        }
        $mimes = gt_recepcion_fotos_mimes();
        $fotos = [];
        foreach ($lista as $i => $f) {
            $nombre = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 120);
            $cual = '«' . ($nombre !== '' ? $nombre : 'foto ' . ($i + 1)) . '»';
            if ((int) $f['error'] === UPLOAD_ERR_INI_SIZE || (int) $f['error'] === UPLOAD_ERR_FORM_SIZE) {
                return ['ok' => false, 'error' => 'La foto ' . $cual . ' es demasiado grande.'];
            }
            if ((int) $f['error'] !== UPLOAD_ERR_OK) {
                return ['ok' => false, 'error' => 'La foto ' . $cual . ' no llegó completa. Vuelve a añadirla.'];
            }
            $tmp = (string) $f['tmp_name'];
            $subido = $tmp !== '' && (is_uploaded_file($tmp) || (!empty($f['servidor']) && is_file($tmp)) || (defined('GT_TEST_UPLOADS') && is_file($tmp)));
            if (!$subido) {
                return ['ok' => false, 'error' => 'La foto ' . $cual . ' no se recibió correctamente.'];
            }
            $tam = (int) $f['size'];
            if ($tam <= 0 || $tam > 15 * 1024 * 1024) {
                return ['ok' => false, 'error' => 'La foto ' . $cual . ' está vacía o supera 15 MB.'];
            }
            $mime = gt_recepcion_foto_mime($tmp);
            if (!isset($mimes[$mime])) {
                return ['ok' => false, 'error' => 'El fichero ' . $cual . ' no es una imagen (JPG, PNG, WEBP, GIF o HEIC).'];
            }
            $fotos[] = ['tmp_name' => $tmp, 'size' => $tam, 'type' => $mime, 'ext' => $mimes[$mime], 'error' => UPLOAD_ERR_OK];
        }
        return ['ok' => true, 'fotos' => $fotos];
    }
}

if (!function_exists('gt_recepcion_fotos_guardar')) {
    /**
     * Guarda las fotos ya validadas en la orden recién creada.
     * @return array{guardadas:int,error:string}
     */
    function gt_recepcion_fotos_guardar(PDO $pdo, int $orderId, array $fotos, ?int $userId): array
    {
        if ($fotos === []) {
            return ['guardadas' => 0, 'error' => ''];
        }
        require_once __DIR__ . '/orden_flujo_acciones.php';
        gtot_ensure_schema($pdo);
        $bien = 0;
        $error = '';
        foreach (array_values($fotos) as $i => $f) {
            $sub = gtot_subir_fichero($pdo, $orderId, [
                'name' => 'Recepción · foto ' . ($i + 1) . '.' . $f['ext'],
                'type' => $f['type'],
                'tmp_name' => $f['tmp_name'],
                'error' => UPLOAD_ERR_OK,
                'size' => $f['size'],
            ], 'general', $userId ?: null);
            if (!empty($sub['ok'])) {
                $bien++;
            } else {
                $error = (string) ($sub['error'] ?? 'No se pudo guardar una foto.');
            }
        }
        return ['guardadas' => $bien, 'error' => $error];
    }
}
