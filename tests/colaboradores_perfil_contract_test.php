<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/colaboradores';
$tabs = ['perfil', 'empresa', 'rol', 'contratos', 'evaluacion', 'facturacion', 'dashboard', 'clientes'];
$expectedActions = [
    'perfil' => ['update', 'custom_field_values_save'],
    'empresa' => ['update_empresa', 'custom_field_values_save'],
    'rol' => ['update_rol', 'custom_field_values_save'],
    'contratos' => ['add_contrato', 'delete_contrato', 'custom_field_values_save'],
    'evaluacion' => ['add_evaluacion', 'add_hito', 'add_incidencia', 'custom_field_values_save'],
    'facturacion' => ['add_pago', 'add_factura', 'custom_field_values_save'],
    'dashboard' => [],
    'clientes' => ['link_cliente', 'unlink_cliente', 'custom_field_values_save'],
];

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "colaboradores_perfil_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

if (isset($argv[1]) && str_starts_with($argv[1], '--render=')) {
    [$tab, $mode] = array_pad(explode(':', substr($argv[1], 9), 2), 2, 'ver');
    require_once $root . '/helpers.php';
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT)');
    $pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
    $pdo->exec("INSERT INTO col_colaboradores (nombre, apellidos, telefono, email_personal, cargo, fecha_alta) VALUES ('Ada', 'Prueba', '600000000', 'ada@example.test', 'Gestora', '2026-09-25')");
    $colaboradorId = (int) $pdo->lastInsertId();
    $insertField = $pdo->prepare('INSERT INTO col_custom_fields (seccion, campo_nombre, campo_label, campo_tipo) VALUES (?, ?, ?, ?)');
    foreach (array_diff($tabs, ['dashboard']) as $section) $insertField->execute([$section, 'fixture', 'Campo fixture', 'text']);
    $pdo->exec("INSERT INTO col_contratos (colaborador_id, tipo, fecha_inicio) VALUES ({$colaboradorId}, 'laboral', '2026-01-01')");
    $pdo->exec("INSERT INTO clients (name, email) VALUES ('Cliente fixture', 'cliente@example.test')");
    $clientId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO col_clientes_rel (colaborador_id, cliente_id, fecha_vinculacion) VALUES ({$colaboradorId}, {$clientId}, '2026-01-01')");
    $current_group_id = 1;
    $gestor_modulos = new class($mode) {
        public function __construct(private string $mode) {}
        public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
        {
            return $module === 'colaboradores'
                && ($permission === 'colaboradores_perfil.ver'
                    || ($this->mode === 'editar' && $permission === 'colaboradores_perfil.editar')
                    || ($this->mode === 'gestionar' && $permission === 'col_section_settings.gestionar'));
        }
    };
    $module_action_result = null;
    $_SESSION = ['user_id' => 7, 'group_id' => 1];
    $_GET = ['id' => $colaboradorId, 'tab' => $tab];
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    include $moduleRoot . '/views/perfil.php';
    $html = (string) ob_get_clean();
    echo base64_encode($html);
    exit(0);
}

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$render = static function (string $tab, string $mode) use ($root): string {
    $command = [PHP_BINARY, __FILE__, '--render=' . $tab . ':' . $mode];
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('No se pudo iniciar el proceso de render.');
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) throw new RuntimeException("Render {$tab}/{$mode} falló: {$stderr}");
    $html = base64_decode(trim((string) $stdout), true);
    if (!is_string($html)) throw new RuntimeException("Render {$tab}/{$mode} no devolvió HTML válido.");
    return $html;
};

try {
    foreach ($tabs as $tab) {
        foreach (['ver', 'editar', 'gestionar'] as $mode) {
            $html = $render($tab, $mode);
            $assert(str_contains($html, 'data-module-root="colaboradores"'), "{$tab}/{$mode}: conserva la raíz del módulo.");
            $assert(str_contains($html, 'hx-target="#main-content"'), "{$tab}/{$mode}: conserva el target HTMX.");
            $assert(str_contains($html, 'aria-current="page"'), "{$tab}/{$mode}: anuncia la pestaña actual.");
            $assert(str_contains($html, 'ui-selectable--tab'), "{$tab}/{$mode}: usa el contrato de pestañas seleccionables.");

            if ($mode !== 'editar') {
                $assert(!preg_match('/<button\b[^>]*type="submit"/i', $html), "{$tab}/{$mode}: no ofrece envíos sin permiso .editar.");
                $assert(!str_contains($html, 'col-foto-file'), "{$tab}/{$mode}: no ofrece carga de foto.");
                $assert(!str_contains($html, 'col-contrato-file'), "{$tab}/{$mode}: no ofrece carga de contrato.");
            }
            if ($mode === 'gestionar') $assert(str_contains($html, 'view=col_section_settings'), "{$tab}/gestionar: muestra la configuración de sección con su permiso exacto.");
            else $assert(!str_contains($html, 'view=col_section_settings'), "{$tab}/{$mode}: no filtra la capacidad .gestionar.");
            if ($tab === 'perfil' && $mode === 'editar') {
                $assert(str_contains($html, 'name="nombre"'), 'perfil/editar: conserva los nombres de campo existentes.');
                $assert(str_contains($html, 'data-core-select-engine="native"'), 'perfil/editar: monta los selectores cortos en CoreSelect nativo.');
            }
            if ($mode === 'editar') {
                foreach ($expectedActions[$tab] as $action) {
                    $assert(str_contains($html, 'action=' . $action), "{$tab}/editar: conserva la acción {$action}.");
                }
            }
            if ($tab === 'clientes') {
                $assert(str_contains($html, 'action=search_clientes'), "clientes/{$mode}: conserva la búsqueda GET de clientes.");
                if ($mode === 'editar') $assert(str_contains($html, 'action=link_cliente'), 'clientes/editar: conserva la acción de vinculación.');
            }
        }
    }
} catch (Throwable $error) {
    $failures[] = $error->getMessage();
}

if ($failures !== []) {
    fwrite(STDERR, "colaboradores_perfil_contract_test: FAIL\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "colaboradores_perfil_contract_test: OK (8 pestañas × .ver/.editar/.gestionar)\n");
