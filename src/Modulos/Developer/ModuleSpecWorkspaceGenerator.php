<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/** Builds the reviewed tenant-owned files for a normalized staff_crud ModuleSpec. */
final class ModuleSpecWorkspaceGenerator
{
    /**
     * Las rutas que ESTE generador escribe, sin generar nada.
     *
     * Existe para que la receta -`ModuleRecipeResolver`- anuncie exactamente
     * lo que el backend produce. La lista se escribia a mano alli y llevaba
     * tres rutas de la receta de servicios que la generacion BORRA
     * -`actions/create_servicio.php`, `actions/update_servicio.php`,
     * `views/servicios.php`-: un agente que leyera la receta iba a buscar
     * archivos que no existen. Una prueba compara esta lista con las claves
     * reales de `staffCrud()`.
     *
     * @return list<string>
     */
    public static function generatedPaths(string $profile = 'staff_crud'): array
    {
        return [
            'manifest.json',
            'lib.php',
            'actions/create_item.php',
            'actions/update_item.php',
            'views/items.php',
            ...match ($profile) {
                'entity_profile_extension' => ['mounts/profile_panel.php'],
                'dashboard_charts' => ['mounts/sidebar_link.php', 'mounts/dashboard_widget.php'],
                default => ['mounts/sidebar_link.php'],
            },
            'db/install.mysql.sql',
            'db/install.sqlite.sql',
            'db/uninstall.mysql.sql',
            'db/uninstall.sqlite.sql',
        ];
    }

    /**
     * Genera el árbol del perfil que pida el spec ya normalizado.
     *
     * @return array<string,string>
     */
    public function generate(string $slug, string $name, array $spec): array
    {
        return match ($spec['profile'] ?? '') {
            'entity_profile_extension' => $this->entityProfileExtension($slug, $name, $spec),
            'dashboard_charts' => $this->dashboardCharts($slug, $name, $spec),
            default => $this->staffCrud($slug, $name, $spec),
        };
    }

    /**
     * RESUMEN GRÁFICO. El mismo CRUD que `staff_crud` -los datos hay que
     * poder mantenerlos en algún sitio- más un widget de dashboard que
     * agrega la tabla propia y la pinta con ECharts.
     *
     * @return array<string,string> Relative workspace path => source.
     */
    public function dashboardCharts(string $slug, string $name, array $spec): array
    {
        $files = $this->staffCrud($slug, $name, $spec);
        $files['mounts/dashboard_widget.php'] = $this->dashboardWidgetSource($slug, $name, $spec);
        return $files;
    }

    /**
     * PANEL DE FICHA. El mismo CRUD que `staff_crud` -misma tabla, mismas
     * actions, misma vista propia- con el acceso de sidebar sustituido por un
     * panel dentro de la ficha del cliente o del prospecto.
     *
     * El panel es de LECTURA y enlaza: resume los últimos registros de esa
     * ficha y lleva a la vista propia con el dueño ya preseleccionado. No
     * pinta un formulario suyo, porque una action lanzada desde un mount no
     * tiene dónde devolver su resultado -el contrato de action responde a la
     * vista que la invoca, no al fragmento de una ficha ajena-.
     *
     * @return array<string,string> Relative workspace path => source.
     */
    public function entityProfileExtension(string $slug, string $name, array $spec): array
    {
        $files = $this->staffCrud($slug, $name, $spec);
        unset($files['mounts/sidebar_link.php']);
        $files['mounts/profile_panel.php'] = $this->profilePanelSource($slug, $name, $spec);
        return $files;
    }

    /** @return array<string,string> Relative workspace path => source. */
    public function staffCrud(string $slug, string $name, array $spec): array
    {
        $manifest = (new ModuleSpecManifestEmitter())->emit($slug, $name, $spec);
        $sql = (new ModuleSpecSqlEmitter())->emit($spec);
        $table = (string) $spec['identifiers']['table'];

        return [
            'manifest.json' => json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            'lib.php' => $this->librarySource($slug, $spec),
            'actions/create_item.php' => $this->actionSource($slug, 'create'),
            'actions/update_item.php' => $this->actionSource($slug, 'update'),
            'views/items.php' => $this->viewSource($slug, $name, $spec),
            'mounts/sidebar_link.php' => $this->mountSource($slug, $name, $manifest),
            'db/install.mysql.sql' => $sql['mysql'],
            'db/install.sqlite.sql' => $sql['sqlite'],
            'db/uninstall.mysql.sql' => "DROP TABLE IF EXISTS {$table};\n",
            'db/uninstall.sqlite.sql' => "DROP TABLE IF EXISTS {$table};\n",
        ];
    }

    private function librarySource(string $slug, array $spec): string
    {
        $fields = var_export($spec['entity']['fields'], true);
        $table = (string) $spec['identifiers']['table'];
        $prefix = $slug . '_';
        $template = <<<'PHP'
<?php
declare(strict_types=1);

function {{PREFIX}}fields(): array
{
    return {{FIELDS}};
}

function {{PREFIX}}order_options(): array
{
    $options = [];
    foreach ({{PREFIX}}fields() as $field) {
        $options[$field['key'] . '_asc'] = $field['label'];
    }
    return $options;
}

function {{PREFIX}}page_sizes(): array
{
    return [10, 25, 50];
}

function {{PREFIX}}list(PDO $pdo, string $query, string $sort, int $page, int $perPage): array
{
    $fields = {{PREFIX}}fields();
    $keys = array_column($fields, 'key');
    $orders = {{PREFIX}}order_options();
    $defaultSort = array_key_first($orders) ?: '';
    $sort = isset($orders[$sort]) ? $sort : $defaultSort;
    $sortKey = preg_replace('/_asc$/', '', $sort) ?: ($keys[0] ?? 'id');
    $where = ['1=1'];
    $parameters = [];
    if ($query !== '') {
        $parts = [];
        foreach ($keys as $key) {
            $parts[] = $key . ' LIKE :q';
        }
        if ($parts !== []) {
            $where[] = '(' . implode(' OR ', $parts) . ')';
            $parameters[':q'] = '%' . $query . '%';
        }
    }
    $conditions = implode(' AND ', $where);
    $count = $pdo->prepare('SELECT COUNT(*) FROM {{TABLE}} WHERE ' . $conditions);
    $count->execute($parameters);
    $total = (int) $count->fetchColumn();
    $perPage = in_array($perPage, {{PREFIX}}page_sizes(), true) ? $perPage : 10;
    $lastPage = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $lastPage);
    $offset = ($page - 1) * $perPage;
    $statement = $pdo->prepare('SELECT id, ' . implode(', ', $keys) . ' FROM {{TABLE}} WHERE ' . $conditions . ' ORDER BY ' . $sortKey . ' ASC LIMIT ' . $perPage . ' OFFSET ' . $offset);
    $statement->execute($parameters);
    return ['rows' => $statement->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => $total, 'page' => $page];
}

function {{PREFIX}}chart_series(PDO $pdo, string $dimension, string $measureKind, string $measureField, int $limit = 8): array
{
    // Dimensión y medida se comprueban contra los fields DECLARADOS: nunca
    // llegan a la consulta un nombre de columna que el spec no publique.
    $keys = array_column({{PREFIX}}fields(), 'key');
    if (!in_array($dimension, $keys, true)) return [];
    if ($measureKind === 'sum' && !in_array($measureField, $keys, true)) return [];
    $aggregate = $measureKind === 'sum' ? 'COALESCE(SUM(' . $measureField . '), 0)' : 'COUNT(*)';
    $limit = max(1, min(20, $limit));
    $statement = $pdo->query('SELECT ' . $dimension . ' AS bucket, ' . $aggregate . ' AS total FROM {{TABLE}} GROUP BY ' . $dimension . ' ORDER BY total DESC LIMIT ' . $limit);
    $labels = [];
    $values = [];
    foreach ($statement === false ? [] : ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
        $labels[] = (string) ($row['bucket'] ?? '') === '' ? 'Sin valor' : (string) $row['bucket'];
        $values[] = round((float) ($row['total'] ?? 0), 2);
    }
    return ['labels' => $labels, 'values' => $values];
}

function {{PREFIX}}list_by_host(PDO $pdo, string $hostKey, int $hostId, int $limit = 5): array
{
    $keys = array_column({{PREFIX}}fields(), 'key');
    if ($hostId <= 0 || !in_array($hostKey, $keys, true)) return [];
    $limit = max(1, min(25, $limit));
    $statement = $pdo->prepare('SELECT id, ' . implode(', ', $keys) . ' FROM {{TABLE}} WHERE ' . $hostKey . ' = :host ORDER BY id DESC LIMIT ' . $limit);
    $statement->execute([':host' => $hostId]);
    return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function {{PREFIX}}count_by_host(PDO $pdo, string $hostKey, int $hostId): int
{
    $keys = array_column({{PREFIX}}fields(), 'key');
    if ($hostId <= 0 || !in_array($hostKey, $keys, true)) return 0;
    $statement = $pdo->prepare('SELECT COUNT(*) FROM {{TABLE}} WHERE ' . $hostKey . ' = :host');
    $statement->execute([':host' => $hostId]);
    return (int) $statement->fetchColumn();
}

function {{PREFIX}}find(PDO $pdo, int $id): ?array
{
    if ($id <= 0) return null;
    $statement = $pdo->prepare('SELECT * FROM {{TABLE}} WHERE id = :id LIMIT 1');
    $statement->execute([':id' => $id]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function {{PREFIX}}validate(array $input, ?\App\Modulos\ModuleEntityRelationService $relations = null): array
{
    $data = [];
    foreach ({{PREFIX}}fields() as $field) {
        $key = $field['key'];
        $type = $field['type'];
        $raw = $input[$key] ?? '';
        $value = is_string($raw) ? trim($raw) : $raw;
        if ($type === 'boolean') {
            $value = !empty($raw) ? 1 : 0;
        } elseif ($type === 'integer') {
            $value = filter_var($value, FILTER_VALIDATE_INT);
            if ($value === false) return ['ok' => false, 'error' => 'El campo ' . $field['label'] . ' debe ser un número entero.', 'data' => []];
        } elseif ($type === 'decimal') {
            $value = str_replace(',', '.', (string) $value);
            if ($value !== '' && !is_numeric($value)) return ['ok' => false, 'error' => 'El campo ' . $field['label'] . ' debe ser decimal.', 'data' => []];
        } elseif ($type === 'select' && $value !== '' && !in_array((string) $value, $field['options'], true)) {
            return ['ok' => false, 'error' => 'El valor de ' . $field['label'] . ' no pertenece al catálogo.', 'data' => []];
        } elseif ($type === 'relation' && $value !== '') {
            $id = filter_var($value, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0 || $relations === null || $relations->resolve((string) $field['target'], (int) $id) === null) return ['ok' => false, 'error' => 'La relación ' . $field['label'] . ' no es válida o ya no está disponible.', 'data' => []];
            $value = $id;
        }
        if (!empty($field['required']) && $type !== 'boolean' && $value === '') {
            return ['ok' => false, 'error' => 'El campo ' . $field['label'] . ' es obligatorio.', 'data' => []];
        }
        $data[$key] = $value === '' ? null : $value;
    }
    return ['ok' => true, 'error' => '', 'data' => $data];
}

function {{PREFIX}}insert(PDO $pdo, array $data): void
{
    $keys = array_column({{PREFIX}}fields(), 'key');
    $statement = $pdo->prepare('INSERT INTO {{TABLE}} (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')');
    $statement->execute(array_combine(array_map(static fn(string $key): string => ':' . $key, $keys), array_map(static fn(string $key): mixed => $data[$key] ?? null, $keys)) ?: []);
}

function {{PREFIX}}update(PDO $pdo, int $id, array $data): void
{
    $keys = array_column({{PREFIX}}fields(), 'key');
    $statement = $pdo->prepare('UPDATE {{TABLE}} SET ' . implode(', ', array_map(static fn(string $key): string => $key . ' = :' . $key, $keys)) . ' WHERE id = :id');
    $parameters = array_combine(array_map(static fn(string $key): string => ':' . $key, $keys), array_map(static fn(string $key): mixed => $data[$key] ?? null, $keys)) ?: [];
    $parameters[':id'] = $id;
    $statement->execute($parameters);
}
PHP;
        return str_replace(['{{PREFIX}}', '{{FIELDS}}', '{{TABLE}}'], [$prefix, $fields, $table], $template) . "\n";
    }

    private function actionSource(string $slug, string $operation): string
    {
        $prefix = $slug . '_';
        $view = $slug . '_items';
        $entity = $operation === 'create' ? 'creado' : 'actualizado';
        $body = $operation === 'create'
            ? "{$prefix}insert(\$pdo, \$entry['data']);"
            : "\$id = (int) (\$_POST['id'] ?? 0);\nif (\$id <= 0 || {$prefix}find(\$pdo, \$id) === null) return ['ok' => false, 'error' => 'El registro ya no existe.'];\n    {$prefix}update(\$pdo, \$id, \$entry['data']);";
        return "<?php\ndeclare(strict_types=1);\n\nrequire_once __DIR__ . '/_guard.php';\n\$guard = {$prefix}action_bootstrap(['{$view}.gestionar'], ['POST']);\nif (!\$guard['ok']) return \$guard;\nrequire_once __DIR__ . '/../lib.php';\nglobal \$gestor_modulos, \$current_group_id;\n\$relations = new \\App\\Modulos\\ModuleEntityRelationService(\$pdo, \$gestor_modulos, \$current_group_id);\n\$entry = {$prefix}validate(\$_POST, \$relations);\nif (!\$entry['ok']) return ['ok' => false, 'error' => \$entry['error']];\ntry {\n    {$body}\n} catch (Throwable \$exception) {\n    error_log('[{$slug}] {$operation}_item: ' . \$exception->getMessage());\n    return ['ok' => false, 'error' => 'No se pudo guardar el registro.'];\n}\nreturn ['ok' => true, 'message' => 'Registro {$entity} correctamente.'];\n";
    }

    private function viewSource(string $slug, string $name, array $spec): string
    {
        $prefix = $slug . '_';
        $view = $slug . '_items';
        $plural = var_export((string) $spec['entity']['plural'], true);
        $singular = var_export((string) $spec['entity']['singular'], true);
        $title = var_export($name, true);
        $template = <<<'PHP'
<?php
declare(strict_types=1);

use App\UI\List\ListAction;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../lib.php';
$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$ok = ($result['ok'] ?? null) === true;
$view = '{{VIEW}}';
$adminUrl = 'admin.php?view=' . $view;
$routeUrl = 'router.php?view=' . $view;
$fields = {{PREFIX}}fields();
$query = trim((string) ($_GET['q'] ?? ''));
$orders = {{PREFIX}}order_options();
$sort = trim((string) ($_GET['sort'] ?? array_key_first($orders)));
if (!isset($orders[$sort])) $sort = (string) array_key_first($orders);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 10);
$list = {{PREFIX}}list($pdo, $query, $sort, $page, $perPage);
$edit = {{PREFIX}}find($pdo, (int) ($_GET['open_edit'] ?? 0));
$create = trim((string) ($_GET['open_create'] ?? '')) === '1';
/*
 * Al abrir el alta desde un panel de ficha, el dueño llega por la URL como id
 * y NADA MAS: la etiqueta se resuelve aquí, en servidor, con el permiso de la
 * sesión. Nunca se acepta un label del navegador ni se persiste ninguno.
 */
$relationPrefill = [];
if ($edit === null && $create) {
    foreach ($fields as $relationField) {
        if (($relationField['type'] ?? '') !== 'relation') continue;
        $prefillId = (int) ($_GET[(string) $relationField['key']] ?? 0);
        if ($prefillId > 0) $relationPrefill[(string) $relationField['key']] = $prefillId;
    }
}
$relationIdentities = [];
if ($edit !== null || $relationPrefill !== []) {
    global $gestor_modulos, $current_group_id;
    $relations = new \App\Modulos\ModuleEntityRelationService($pdo, $gestor_modulos, $current_group_id);
    foreach ($fields as $relationField) {
        if (($relationField['type'] ?? '') !== 'relation') continue;
        $relationKey = (string) $relationField['key'];
        $relationId = (int) ($edit[$relationKey] ?? $relationPrefill[$relationKey] ?? 0);
        if ($relationId <= 0) continue;
        try {
            $identity = $relations->resolve((string) ($relationField['target'] ?? ''), $relationId);
            if ($identity !== null) $relationIdentities[$relationKey] = $identity;
        } catch (\RuntimeException) {
            // No revelar una identidad que la sesión ya no puede consultar.
        }
    }
    // Un id que la sesión no puede ver no se preselecciona.
    $relationPrefill = array_intersect_key($relationPrefill, $relationIdentities);
}
$formOpen = !$ok && ($create || $edit !== null);
$action = $edit === null ? 'create_item' : 'update_item';
$formContext = $edit === null ? '&open_create=1' : '&open_edit=' . (int) $edit['id'];
foreach ($relationPrefill as $prefillKey => $prefillValue) $formContext .= '&' . rawurlencode((string) $prefillKey) . '=' . (int) $prefillValue;
$moduleHeroTitle = {{PLURAL}};
$moduleHeroDescription = {{TITLE}};
$moduleHeroOnCanvas = true;
$moduleHeroSectionClass = 'mb-6';
ob_start(); ?>
<a href="<?php echo s($adminUrl . '&open_create=1'); ?>" hx-get="<?php echo s($routeUrl . '&open_create=1'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl . '&open_create=1'); ?>" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Nuevo</a>
<?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
<div class="space-y-6" data-core-select-engine="native">
<?php if ($ok || ($result['error'] ?? '') !== ''): ?>
    <div data-action-feedback="1" data-feedback-type="<?php echo $ok ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($ok ? (string) ($result['message'] ?? 'Guardado.') : (string) $result['error']); ?>" hidden></div>
<?php endif; ?>
<?php if ($formOpen): ?>
<div id="{{SLUG}}-item-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
<div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="{{SLUG}}-item-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
<header class="core-pines-modal__header"><div><h3 id="{{SLUG}}-item-modal-title" class="text-xl font-display font-bold text-primary"><?php echo $edit === null ? 'Nuevo ' . {{SINGULAR}} : 'Editar ' . {{SINGULAR}}; ?></h3></div><a href="<?php echo s($adminUrl); ?>" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</a></header>
<form method="post" action="<?php echo s($routeUrl . '&action=' . $action . $formContext); ?>" hx-post="<?php echo s($routeUrl . '&action=' . $action . $formContext); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="core-pines-modal__form"><div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
<?php if ($edit !== null): ?><input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>"><?php endif; ?>
<?php foreach ($fields as $field): $key = $field['key']; $value = (string) ($edit[$key] ?? $relationPrefill[$key] ?? ''); $relationIdentity = $relationIdentities[$key] ?? []; ?>
<div<?php echo $field['type'] === 'textarea' ? ' class="md:col-span-2"' : ''; ?>><label for="{{SLUG}}-<?php echo s($key); ?>" class="<?php echo s(ui_field_label_classes()); ?>"><?php echo s($field['label']); ?></label>
<?php if ($field['type'] === 'textarea'): ?><textarea class="<?php echo s(ui_field_classes('textarea')); ?>" id="{{SLUG}}-<?php echo s($key); ?>" name="<?php echo s($key); ?>"<?php echo !empty($field['required']) ? ' required' : ''; ?>><?php echo s($value); ?></textarea>
<?php elseif ($field['type'] === 'select'): ?><select class="<?php echo s(ui_field_classes('select')); ?>" id="{{SLUG}}-<?php echo s($key); ?>" name="<?php echo s($key); ?>" data-core-select data-core-select-search="false"<?php echo !empty($field['required']) ? ' required' : ''; ?>><option value="">Selecciona</option><?php foreach ($field['options'] as $option): ?><option value="<?php echo s($option); ?>"<?php echo $option === $value ? ' selected' : ''; ?>><?php echo s($option); ?></option><?php endforeach; ?></select>
<?php elseif ($field['type'] === 'relation'): ?><div data-core-entity-select data-core-entity-target="<?php echo s($field['target']); ?>" data-core-entity-name="<?php echo s($key); ?>" data-core-entity-value="<?php echo s($value); ?>" data-core-entity-label="<?php echo s((string) ($relationIdentity['label'] ?? '')); ?>" data-core-entity-secondary="<?php echo s((string) ($relationIdentity['secondary'] ?? '')); ?>" data-core-entity-placeholder="<?php echo s('Buscar ' . strtolower($field['label']) . '…'); ?>"></div>
<?php elseif ($field['type'] === 'boolean'): ?><label class="flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="<?php echo s($key); ?>" value="1" class="<?php echo s(ui_field_classes('choice')); ?>"<?php echo $edit === null || !empty($edit[$key]) ? ' checked' : ''; ?>><span><?php echo s($field['label']); ?></span></label>
<?php else: ?><input class="<?php echo s(ui_field_classes('text')); ?>" id="{{SLUG}}-<?php echo s($key); ?>" type="<?php echo $field['type'] === 'decimal' ? 'number' : ($field['type'] === 'integer' ? 'number' : ($field['type'] === 'datetime' ? 'datetime-local' : $field['type'])); ?>" name="<?php echo s($key); ?>"<?php echo $field['type'] === 'decimal' ? ' step="0.01"' : ''; ?><?php echo !empty($field['required']) ? ' required' : ''; ?> value="<?php echo s($value); ?>">
<?php endif; ?></div><?php endforeach; ?>
</div><div class="core-pines-modal__footer"><a href="<?php echo s($adminUrl); ?>" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Guardar</button></div></form>
</section></div></div>
<?php endif; ?>
<?php $columns = []; foreach ($fields as $field) $columns[] = ListColumn::text($field['key'], $field['label'], $field['key']);
$definition = new ListDefinition('{{SLUG}}-items', {{PLURAL}}, $columns, rowActions: [new ListAction('edit', 'Editar', attributes: static function (array $row) use ($adminUrl, $routeUrl): array { $url = $adminUrl . '&open_edit=' . (int) ($row['id'] ?? 0); return ['href' => $url, 'hx-get' => $routeUrl . '&open_edit=' . (int) ($row['id'] ?? 0), 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $url]; })], search: ListSearch::server('q', 'Buscar', array_column($fields, 'key')), sort: new ListSort($orders, (string) array_key_first($orders), 'sort'), pagination: ListPagination::paged({{PREFIX}}page_sizes(), 10, 'page', 'per_page'), navigation: new ListNavigation($routeUrl, $adminUrl), surface: new ListSurface('{{SLUG}}-items', '{{SLUG}}:items:v1', contractVersion: 'v2'));
$state = new ListState(search: $query, sort: $sort, page: (int) $list['page'], perPage: $perPage); $coreListDefinition = $definition; $coreListState = $state; $coreListResult = new ListResult($list['rows'], (int) $list['total'], 'No hay registros que mostrar.'); $coreListRowsMode = 'columns'; include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?>
</div>
<?php if ($formOpen): ?><script data-fragment-script="{{SLUG}}-item-modal">(function(){var root=document.getElementById('{{SLUG}}-item-modal');if(root&&window.CorePines){window.CorePines.mountModals(root.parentNode||document);window.CorePines.openModal(root);}}());</script><?php endif; ?>
PHP;
        return str_replace(['{{PREFIX}}', '{{VIEW}}', '{{PLURAL}}', '{{SINGULAR}}', '{{TITLE}}', '{{SLUG}}'], [$prefix, $view, $plural, $singular, $title, $slug], $template) . "\n";
    }

    /**
     * El panel que se pinta DENTRO de la ficha de cliente o prospecto.
     *
     * Lee el id del contexto que entrega el point -nunca de la URL, del
     * referer ni de una consulta a tablas core-, y si no llega no pinta nada.
     * La piel sale de las primitivas públicas: el propio `validate_module`
     * audita la conformidad UI del módulo con línea base cero.
     */
    /**
     * El widget del dashboard.
     *
     * Tres cosas que no son negociables y por eso las escribe el generador:
     * la serie llega como JSON -no interpolada dentro del `<script>`, que es
     * lo que rompe un fragmento HTMX a medias-, ECharts se pide por su loader
     * público -ni CDN ni vendor copiado- y el montaje es idempotente: tras
     * cada swap se vuelve a montar sólo dentro de su propio root.
     */
    private function dashboardWidgetSource(string $slug, string $name, array $spec): string
    {
        $prefix = $slug . '_';
        $view = $slug . '_items';
        $chart = (array) ($spec['chart'] ?? []);
        $template = <<<'PHP'
<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

$series = {{PREFIX}}chart_series($pdo, '{{DIMENSION}}', '{{MEASUREKIND}}', '{{MEASUREFIELD}}', 8);
$adminUrl = 'admin.php?view={{VIEW}}';
$routeUrl = 'router.php?view={{VIEW}}';
$widgetId = '{{SLUG}}-dashboard-widget';
$payload = [
    'type' => '{{TYPE}}',
    'labels' => $series['labels'] ?? [],
    'values' => $series['values'] ?? [],
    'measure' => {{MEASURELABEL}},
];
?>
<section class="space-y-3" data-module-widget="{{SLUG}}">
    <header class="flex items-center justify-between gap-3">
        <h3 class="text-sm font-semibold text-primary"><?php echo s({{TITLE}}); ?></h3>
        <a href="<?php echo s($adminUrl); ?>" hx-get="<?php echo s($routeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> inline-flex">Ver detalle</a>
    </header>
    <?php if (($payload['labels'] ?? []) === []): ?>
        <p class="text-sm text-secondary">Todavía no hay datos suficientes para el resumen.</p>
    <?php else: ?>
        <script type="application/json" id="<?php echo s($widgetId); ?>-data"><?php echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
        <div id="<?php echo s($widgetId); ?>" class="h-48 w-full" data-module-chart="{{SLUG}}"></div>
        <script data-fragment-script="<?php echo s($widgetId); ?>">
        (function () {
            var root = document.getElementById('{{SLUG}}-dashboard-widget');
            var source = document.getElementById('{{SLUG}}-dashboard-widget-data');
            if (!root || !source || root.dataset.chartMounted === '1') return;
            var payload;
            try { payload = JSON.parse(source.textContent || '{}'); } catch (error) { return; }
            if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') return;
            root.dataset.chartMounted = '1';
            window.CRMAssetLoader.load('echarts').then(function () {
                if (!window.echarts) return;
                var chart = window.echarts.init(root);
                var donut = payload.type === 'donut';
                chart.setOption(donut
                    ? { tooltip: { trigger: 'item' }, series: [{ type: 'pie', radius: ['45%', '70%'], data: payload.labels.map(function (label, index) { return { name: label, value: payload.values[index] }; }) }] }
                    : { tooltip: { trigger: 'axis' }, grid: { left: 40, right: 12, top: 16, bottom: 24 }, xAxis: { type: 'category', data: payload.labels }, yAxis: { type: 'value' }, series: [{ name: payload.measure, type: payload.type, data: payload.values }] });
                if (window.ResizeObserver) { new window.ResizeObserver(function () { chart.resize(); }).observe(root); }
            }).catch(function () { root.dataset.chartMounted = ''; });
        }());
        </script>
    <?php endif; ?>
</section>
PHP;
        return str_replace(
            ['{{PREFIX}}', '{{VIEW}}', '{{SLUG}}', '{{TYPE}}', '{{DIMENSION}}', '{{MEASUREKIND}}', '{{MEASUREFIELD}}', '{{MEASURELABEL}}', '{{TITLE}}'],
            [
                $prefix,
                $view,
                $slug,
                (string) ($chart['type'] ?? 'bar'),
                (string) ($chart['dimension'] ?? ''),
                (string) ($chart['measure']['kind'] ?? 'count'),
                (string) ($chart['measure']['field'] ?? ''),
                var_export((string) ($chart['measure_label'] ?? 'Registros'), true),
                var_export($name, true),
            ],
            $template
        ) . "\n";
    }

    private function profilePanelSource(string $slug, string $name, array $spec): string
    {
        $prefix = $slug . '_';
        $view = $slug . '_items';
        $host = (array) ($spec['host'] ?? []);
        $hostKey = (string) ($host['key'] ?? 'client_id');
        $context = (string) ($host['context'] ?? 'module_mount_client_id');
        $plural = var_export((string) $spec['entity']['plural'], true);
        $template = <<<'PHP'
<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

// El dueño llega SIEMPRE del contexto del point. Sin él no hay panel.
$hostId = isset(${{CONTEXT}}) ? (int) ${{CONTEXT}} : 0;
if ($hostId <= 0) {
    return;
}

$rows = {{PREFIX}}list_by_host($pdo, '{{HOSTKEY}}', $hostId, 5);
$total = {{PREFIX}}count_by_host($pdo, '{{HOSTKEY}}', $hostId);
$fields = array_values(array_filter({{PREFIX}}fields(), static fn(array $field): bool => $field['key'] !== '{{HOSTKEY}}'));
$labelField = (string) ($fields[0]['key'] ?? 'id');
$adminUrl = 'admin.php?view={{VIEW}}';
$routeUrl = 'router.php?view={{VIEW}}';
$createUrl = '&open_create=1&{{HOSTKEY}}=' . $hostId;
?>
<section class="space-y-3" data-module-panel="{{SLUG}}">
    <header class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <h3 class="text-sm font-semibold text-primary"><?php echo s({{PLURAL}}); ?></h3>
            <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>"><?php echo (int) $total; ?></span>
        </div>
        <a href="<?php echo s($adminUrl . $createUrl); ?>" hx-get="<?php echo s($routeUrl . $createUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl . $createUrl); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Nuevo</a>
    </header>
    <?php if ($rows === []): ?>
        <p class="text-sm text-secondary">Todavía no hay registros para esta ficha.</p>
    <?php else: ?>
        <ul class="divide-y divide-secondary/15">
            <?php foreach ($rows as $row): ?>
                <li class="flex items-center justify-between gap-3 py-2">
                    <span class="truncate text-sm text-primary"><?php echo s((string) ($row[$labelField] ?? ('#' . (int) ($row['id'] ?? 0)))); ?></span>
                    <a href="<?php echo s($adminUrl . '&open_edit=' . (int) ($row['id'] ?? 0)); ?>" hx-get="<?php echo s($routeUrl . '&open_edit=' . (int) ($row['id'] ?? 0)); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl . '&open_edit=' . (int) ($row['id'] ?? 0)); ?>" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> inline-flex">Abrir</a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($total > count($rows)): ?>
            <a href="<?php echo s($adminUrl); ?>" hx-get="<?php echo s($routeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> inline-flex">Ver todos</a>
        <?php endif; ?>
    <?php endif; ?>
</section>
PHP;
        return str_replace(
            ['{{PREFIX}}', '{{VIEW}}', '{{PLURAL}}', '{{SLUG}}', '{{HOSTKEY}}', '{{CONTEXT}}'],
            [$prefix, $view, $plural, $slug, $hostKey, $context],
            $template
        ) . "
";
    }

    private function mountSource(string $slug, string $name, array $manifest): string
    {
        $view = (string) $manifest['views'][0]['id'];
        return "<?php\ndeclare(strict_types=1);\n?>\n<a href=\"admin.php?view={$view}\" hx-get=\"router.php?view={$view}\" hx-target=\"#main-content\" hx-swap=\"innerHTML\" hx-push-url=\"admin.php?view={$view}\" class=\"group flex items-center gap-3 rounded-md border border-secondary/20 bg-surface px-3 py-2 hover:border-tertiary/30\"><span class=\"inline-flex h-8 w-8 items-center justify-center rounded-md bg-tertiary/10 text-tertiary\"><i data-core-icon=\"clipboard\" class=\"w-4 h-4\"></i></span><span class=\"text-xs font-semibold text-primary\">" . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</span></a>\n";
    }
}
