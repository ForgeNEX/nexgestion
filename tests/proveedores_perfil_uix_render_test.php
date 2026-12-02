<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/proveedores';
$tabs = ['resumen', 'datos', 'contactos', 'productos', 'pedidos', 'documentos', 'evaluacion', 'notas', 'cf_1'];

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "proveedores_perfil_uix_render_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

$renderTab = static function (string $tab) use ($root, $moduleRoot): array {
    require_once $root . '/helpers.php';
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
    $pdo->exec("INSERT INTO prov_proveedores (nombre, email, fecha_alta) VALUES ('Proveedor fixture', 'fixture@example.test', '2026-09-24')");
    $providerId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO prov_contactos (proveedor_id, nombre, cargo, telefono, email) VALUES ({$providerId}, 'Contacto fixture', 'Compras', '600123123', 'contacto@example.test')");
    $contactId = (int) $pdo->lastInsertId();
    $productName = "Producto');window.__provXss=1;//";
    $insertProduct = $pdo->prepare('INSERT INTO prov_productos (nombre, codigo) VALUES (?, ?)');
    $insertProduct->execute([$productName, 'SKU-1']);
    $productId = (int) $pdo->lastInsertId();
    $insertLink = $pdo->prepare('INSERT INTO prov_proveedor_producto (proveedor_id, producto_id, precio_compra, moneda) VALUES (?, ?, 12.50, ?)');
    $insertLink->execute([$providerId, $productId, "EUR');window.__provXss=2;//"]);
    $priceLinkId = (int) $pdo->lastInsertId();
    $insertHistory = $pdo->prepare('INSERT INTO prov_historial_precios (proveedor_producto_id, precio, precio_anterior, moneda, fecha_registro, usuario_nombre) VALUES (?, ?, ?, ?, ?, ?)');
    $insertHistory->execute([$priceLinkId, 12.50, 10.00, 'EUR', '2026-09-24 10:00:00', "</script><script>window.__provXss=3</script>"]);
    $pdo->exec("INSERT INTO prov_documentos (proveedor_id, nombre_archivo, ruta_archivo) VALUES ({$providerId}, 'factura.pdf', 'uploads/factura.pdf')");
    $pdo->exec("INSERT INTO prov_notas (proveedor_id, nota) VALUES ({$providerId}, 'Nota fixture')");
    $pdo->exec("INSERT INTO prov_evaluaciones (proveedor_id, calificacion, comentario) VALUES ({$providerId}, 4, 'Evaluación fixture')");
    $pdo->exec("INSERT INTO prov_incidencias (proveedor_id, titulo, fecha_apertura) VALUES ({$providerId}, 'Incidencia fixture', '2026-09-24')");
    $pdo->exec("INSERT INTO prov_etiquetas (nombre) VALUES ('Etiqueta fixture'), ('Etiqueta libre')");
    $labelIds = $pdo->query('SELECT id FROM prov_etiquetas ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec("INSERT INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES ({$providerId}, " . (int) $labelIds[0] . ')');

    $sectionFields = [
        ['datos', 'razon', 'Razón fixture', 'text', 1, ''],
        ['datos', 'sector_compras', 'Sector compra', 'dropdown', 0, 'Directo||Indirecto'],
        ['datos', 'observaciones', 'Observaciones', 'textarea', 0, ''],
        ['datos', 'confirmado', 'Confirmado', 'checkbox', 0, ''],
        ['contactos', 'preferencia', 'Preferencia contacto', 'dropdown', 0, 'Email||Teléfono'],
        ['productos', 'referencia_ext', 'Referencia externa', 'text', 0, ''],
    ];
    $insertSectionField = $pdo->prepare('INSERT INTO prov_section_cf (seccion, campo_nombre, campo_label, campo_tipo, requerido, visible, opciones) VALUES (?, ?, ?, ?, ?, 1, ?)');
    foreach ($sectionFields as $field) $insertSectionField->execute($field);
    $pdo->exec("INSERT INTO prov_custom_fields (entidad, nombre, label, tipo, opciones_json, visible) VALUES ('proveedor', 'segmento', 'Segmento fixture', 'select', '[\"A\",\"B\"]', 1)");

    $GLOBALS['pdo'] = $pdo;
    $current_group_id = 1;
    $gestor_modulos = new class {
        public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
        {
            return $module === 'proveedores' && $permission === 'prov_section_settings.gestionar';
        }
    };
    $module_action_result = null;
    $_SESSION = ['user_id' => 7, 'group_id' => 1];
    $_GET = ['id' => $providerId, 'tab' => $tab];
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';

    $warnings = [];
    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
        if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
        $warnings[] = $message;
        return true;
    });
    ob_start();
    include $moduleRoot . '/views/perfil.php';
    $html = (string) ob_get_clean();
    restore_error_handler();

    return ['html' => $html, 'warnings' => $warnings, 'provider_id' => $providerId, 'contact_id' => $contactId, 'product_id' => $productId, 'price_link_id' => $priceLinkId];
};

if (isset($argv[1]) && str_starts_with($argv[1], '--render=')) {
    try {
        $tab = substr($argv[1], strlen('--render='));
        $result = $renderTab($tab);
        echo json_encode([
            'html' => base64_encode($result['html']),
            'warnings' => $result['warnings'],
            'provider_id' => $result['provider_id'],
            'contact_id' => $result['contact_id'],
            'product_id' => $result['product_id'],
            'price_link_id' => $result['price_link_id'],
        ], JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR);
        exit(1);
    }
    exit(0);
}

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$expectHxPost = [
    'datos' => ['action=update&tab=datos', 'action=etiqueta_assign&tab=datos'],
    'contactos' => ['action=add_contacto&tab=contactos', 'action=update_contacto&tab=contactos', 'action=delete_contacto&tab=contactos'],
    'productos' => ['action=add_producto_perfil&tab=productos', 'action=toggle_disponibilidad_perfil&tab=productos', 'action=delete_producto_rel_perfil&tab=productos'],
    'documentos' => ['action=upload_documento&tab=documentos', 'action=delete_documento&tab=documentos'],
    'evaluacion' => ['action=add_evaluacion&tab=evaluacion', 'action=add_incidencia&tab=evaluacion'],
    'notas' => ['action=create_nota&tab=notas', 'action=delete_nota&tab=notas'],
    'cf_1' => ['action=custom_field_values_save&tab=cf_1'],
];
$expectedNames = [
    'datos' => ['nif_cif', 'telefono', 'email', 'persona_contacto', 'ciudad', 'provincia', 'direccion', 'estado', 'scfv_1', 'scfv_2', 'scfv_3', 'scfv_4'],
    'contactos' => ['nombre', 'cargo', 'telefono', 'email', 'scfv_5'],
    'productos' => ['producto_nombre', 'producto_codigo', 'precio_compra', 'moneda', 'disponibilidad', 'scfv_6'],
    'documentos' => ['tipo', 'archivo'],
    'evaluacion' => ['calificacion', 'tipo', 'comentario', 'fecha_eval', 'titulo', 'fecha_apertura', 'estado', 'descripcion'],
    'notas' => ['nota'],
    'cf_1' => ['cfv_1'],
];

foreach ($tabs as $tab) {
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--render=' . $tab],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root
    );
    if (!is_resource($process)) {
        $assert(false, "Se pudo iniciar el render aislado de {$tab}.");
        continue;
    }
    fclose($pipes[0]);
    $payload = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $result = json_decode((string) $payload, true);
    $assert($exitCode === 0 && is_array($result) && !isset($result['error']), "El render de {$tab} termina correctamente: " . ($result['error'] ?? trim($stderr)));
    if (!is_array($result) || isset($result['error'])) continue;
    $assert(($result['warnings'] ?? []) === [], "El render de {$tab} no produce warnings.");
    $html = base64_decode((string) ($result['html'] ?? ''), true);
    $assert(is_string($html) && $html !== '', "El render de {$tab} devuelve HTML.");
    if (!is_string($html) || $html === '') continue;

    $document = new DOMDocument();
    $oldLibxmlState = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($oldLibxmlState);
    $assert($loaded, "El HTML de {$tab} se puede parsear.");
    if (!$loaded) continue;
    $xpath = new DOMXPath($document);
    $assert($xpath->query('//div[@data-module-root="proveedores"]')->length === 1, "El root del módulo se conserva en {$tab}.");

    foreach ($xpath->query('//input[@type and not(@type="hidden")] | //select | //textarea') ?: [] as $control) {
        $type = strtolower($control->getAttribute('type'));
        if ($control->tagName === 'input' && $type === 'file') {
            $assert($control->hasAttribute('data-core-filepond'), "El file input de {$tab} usa CoreFilePond.");
        } else {
            $classes = preg_split('/\s+/', trim($control->getAttribute('class'))) ?: [];
            $assert(in_array('ui-field', $classes, true), "El control {$control->getAttribute('name')} de {$tab} emite CoreForm/CoreChoice.");
        }
        if ($control->tagName === 'select') {
            $assert($control->hasAttribute('data-core-select'), "El select {$control->getAttribute('name')} de {$tab} declara CoreSelect.");
        }
        if (!$control->hasAttribute('aria-label') && !$control->hasAttribute('aria-labelledby')) {
            $labels = $xpath->query('ancestor::label[1]', $control);
            if ($labels === false || $labels->length === 0) {
                $id = $control->getAttribute('id');
                $labelsByFor = $id !== '' ? $xpath->query('//label[@for="' . $id . '"]') : false;
                $assert($labelsByFor !== false && $labelsByFor->length > 0, "El control {$control->getAttribute('name')} de {$tab} conserva nombre accesible.");
            }
        }
    }

    foreach ($xpath->query('//button') ?: [] as $button) {
        $classes = preg_split('/\s+/', trim($button->getAttribute('class'))) ?: [];
        $assert(in_array('ui-btn', $classes, true), "El botón «" . trim($button->textContent) . "» de {$tab} usa CoreButton.");
    }
    foreach ($expectHxPost[$tab] ?? [] as $route) {
        $assert(str_contains($html, $route), "El target POST {$route} se conserva en {$tab}.");
    }
    foreach ($expectedNames[$tab] ?? [] as $name) {
        $assert($xpath->query('//*[@name="' . $name . '"]')->length > 0, "El nombre de campo {$name} se conserva en {$tab}.");
    }
    foreach ($xpath->query('//form[@hx-post]') ?: [] as $form) {
        $assert($form->getAttribute('hx-target') === '#main-content', "El target HTMX del formulario se conserva en {$tab}.");
    }
}

$uploadRender = null;
foreach ($tabs as $tab) {
    if ($tab !== 'documentos') continue;
    $process = proc_open([PHP_BINARY, __FILE__, '--render=' . $tab], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (is_resource($process)) {
        fclose($pipes[0]);
        $uploadRender = json_decode((string) stream_get_contents($pipes[1]), true);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }
}
if (is_array($uploadRender) && isset($uploadRender['html'])) {
    $uploadHtml = base64_decode((string) $uploadRender['html'], true) ?: '';
    $assert(str_contains($uploadHtml, 'hx-encoding="multipart/form-data"'), 'La subida mantiene encoding multipart explícito para HTMX.');
    $assert(str_contains($uploadHtml, 'data-core-filepond-max-file-size="20MB"') && str_contains($uploadHtml, 'data-core-filepond-multiple="false"'), 'CoreFilePond conserva límites de un archivo y 20 MB.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "proveedores_perfil_uix_render_test: OK (9 pestañas renderizadas sobre SQLite :memory:)\n");
