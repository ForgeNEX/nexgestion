<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/CRM/CommercialIdentity.php';

use App\CRM\CommercialIdentity;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$identity = CommercialIdentity::fromRow('prospect', ['id' => 42, 'name' => 'Ada Lovelace']);
$assert($identity === ['style' => 'initials', 'seed' => 'prospect:42:Ada Lovelace', 'media_id' => 0], 'El fallback DiceBear es estable por entidad y registro.');
$assert(CommercialIdentity::fromRow('client', ['id' => 7, 'avatar_style' => 'bottts', 'avatar_seed' => ' Equipo ', 'avatar_media_id' => 9]) === ['style' => 'bottts', 'seed' => 'Equipo', 'media_id' => 9], 'La identidad persistida conserva preset y foto referenciada.');
$assert(!CommercialIdentity::supportsEntity('ticket') && CommercialIdentity::normalizeStyle('desconocido') === 'initials', 'La capacidad queda limitada a Clientes y Prospectos.');

$root = dirname(__DIR__);
$mysql = (string) file_get_contents($root . '/db/migrations/mysql/20260912_000207_add_commercial_identity_avatars.sql');
$sqlite = (string) file_get_contents($root . '/db/migrations/sqlite/20260912_000207_add_commercial_identity_avatars.sql');
$assert(str_contains($mysql, 'avatar_media_id') && str_contains($sqlite, 'avatar_media_id'), 'Las migraciones MySQL y SQLite persisten la referencia MediaLibrary.');
$download = (string) file_get_contents($root . '/actions/media/download.php');
$assert(str_contains($download, "'client' => 'clientes.ver'") && str_contains($download, "'prospect' => 'prospectos.ver'") && str_contains($download, 'canView($row, $viewerUserId, $isAdminGroup, $entityAccess)'), 'La lectura de foto de entidad se autoriza por permiso de Cliente o Prospecto.');
$conversion = (string) file_get_contents($root . '/src/Application/Service/ProspectService.php');
$assert(str_contains($conversion, 'CommercialIdentity::fromRow(\'prospect\', $prospect)') && str_contains($conversion, 'avatar_style, avatar_seed, avatar_media_id'), 'La conversión conserva la identidad comercial dentro de la transacción existente.');
$avatarPartial = (string) file_get_contents($root . '/views/partials/commercial_identity_avatar.php');
$assert(str_contains($avatarPartial, 'user_avatar_url') && str_contains($avatarPartial, 'router.php?media_action=download&id='), 'La primitive usa DiceBear existente o el descargador MediaLibrary protegido.');
$form = (string) file_get_contents($root . '/views/partials/commercial_identity_form.php');
$service = (string) file_get_contents($root . '/src/CRM/CommercialIdentityService.php');
$router = (string) file_get_contents($root . '/router.php');
$assert(str_contains($form, 'data-core-filepond') && str_contains($form, 'multipart/form-data') && str_contains($service, "'access_scope' => 'entity'"), 'El control compartido usa CoreFilePond y toda foto queda en MediaLibrary con alcance de entidad.');
$assert(str_contains($router, "'identity' => 'clientes.editar'") && str_contains($router, "'identity' => 'prospectos.editar'") && str_contains($service, 'deleteReplacedPhoto'), 'La edición tiene permiso de la entidad y reemplaza la foto previa sin conservar huérfanos.');
$dashboardStats = (string) file_get_contents($root . '/actions/dashboard/stats.php');
$dashboard = (string) file_get_contents($root . '/views/dashboard.php');
$assert(str_contains($dashboardStats, 'avatar_media_id') && str_contains($dashboard, "'list_recent_leads'") && str_contains($dashboard, "'prospectos.ver'") && str_contains($dashboard, 'commercialIdentityRow = $lead'), 'La bandeja de Dashboard reutiliza la identidad del lead y sólo se ofrece con permiso de Prospectos.');
$assert(str_contains($dashboardStats, 'dashboard_column_exists($pdo, \'prospects\', \'avatar_style\')') && str_contains($dashboardStats, 'ORDER BY created_at DESC, id DESC') && str_contains($dashboard, 'crm.dashboard.recent-leads.filters.v1') && str_contains($dashboard, 'data-dashboard-widget-menu-panel') && str_contains($dashboard, 'data-dashboard-recent-leads-source'), 'Los diez leads recientes siguen siendo compatibles con esquemas sin avatar y sus filtros locales persisten sin recargar el panel ni superponerse a otro widget.');
$prospectCreate = (string) file_get_contents($root . '/actions/prospectos/create.php');
$prospectView = (string) file_get_contents($root . '/views/prospectos.php');
$clientView = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$picker = (string) file_get_contents($root . '/views/partials/commercial_identity_picker.php');
$assert(str_contains($prospectCreate, 'avatar_style, avatar_seed') && str_contains($prospectCreate, "dashboard:stats:v6") && str_contains($prospectView, 'prospect-avatar-style') && str_contains($picker, 'data-commercial-identity-style-choice') && str_contains($picker, 'media_url') && str_contains($clientView, 'commercial_identity_picker.php'), 'El alta comercial permite comparar presets visuales, persiste su semilla y refresca la bandeja reciente.');
$assert(!str_contains($prospectView, '<select id="prospect-avatar-style"') && !str_contains($clientView, '<select id="client-avatar-style"'), 'Clientes y Prospectos no degradan la elección visual de avatar a un selector sin previsualización.');
$assert(str_contains($avatarPartial, 'onerror="this.remove()"') && str_contains($avatarPartial, 'commercialIdentityInitial'), 'La primitive conserva una inicial HTML cuando la imagen DiceBear o la foto no puede cargarse.');

if ($failures !== []) { fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL); exit(1); }
echo "commercial_identity_contract_test: OK\n";
