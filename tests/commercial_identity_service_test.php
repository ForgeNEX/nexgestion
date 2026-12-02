<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/CRM/CommercialIdentity.php';
require_once dirname(__DIR__) . '/src/CRM/CommercialIdentityService.php';
require_once dirname(__DIR__) . '/src/Media/MediaLibrary.php';

use App\CRM\CommercialIdentityService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, avatar_style TEXT, avatar_seed TEXT, avatar_media_id INTEGER)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, avatar_style TEXT, avatar_seed TEXT, avatar_media_id INTEGER)');
$pdo->exec("INSERT INTO clients (id, name, avatar_style, avatar_seed, avatar_media_id) VALUES (4, 'Ada Cliente', 'identicon', 'old', 17)");
$pdo->exec("INSERT INTO clients (id, name, avatar_style, avatar_seed, avatar_media_id) VALUES (5, 'Foto Cliente', 'initials', 'old', 18)");
$pdo->exec("INSERT INTO prospects (id, name, avatar_style, avatar_seed, avatar_media_id) VALUES (8, 'Ada Prospecto', 'initials', 'old', NULL)");

$client = CommercialIdentityService::update($pdo, 'client', 4, 9, ['avatar_style' => 'lorelei', 'avatar_action' => 'preset']);
$prospect = CommercialIdentityService::update($pdo, 'prospect', 8, 9, ['avatar_style' => 'bottts', 'avatar_action' => 'preset']);
$preservedPhoto = CommercialIdentityService::update($pdo, 'client', 5, 9, ['avatar_style' => 'identicon']);
$clientRow = $pdo->query('SELECT avatar_style, avatar_seed, avatar_media_id FROM clients WHERE id = 4')->fetch(PDO::FETCH_ASSOC);
$photoClientRow = $pdo->query('SELECT avatar_style, avatar_seed, avatar_media_id FROM clients WHERE id = 5')->fetch(PDO::FETCH_ASSOC);
$prospectRow = $pdo->query('SELECT avatar_style, avatar_seed, avatar_media_id FROM prospects WHERE id = 8')->fetch(PDO::FETCH_ASSOC);

// Las fotos grandes se entregan a MediaLibrary ya optimizadas y como WebP.
$sourcePath = tempnam(sys_get_temp_dir(), 'commercial-avatar-source-');
$sourceImage = imagecreatetruecolor(1200, 1200);
for ($y = 0; $y < 1200; $y += 4) {
    for ($x = 0; $x < 1200; $x += 4) {
        $color = imagecolorallocate($sourceImage, ($x * 13 + $y * 7) % 256, ($x * 3 + $y * 17) % 256, ($x * 19 + $y * 5) % 256);
        imagefilledrectangle($sourceImage, $x, $y, $x + 3, $y + 3, $color);
    }
}
imagepng($sourceImage, $sourcePath, 0);
imagedestroy($sourceImage);
$prepare = new ReflectionMethod(CommercialIdentityService::class, 'preparePhotoUpload');
$optimized = $prepare->invoke(null, ['tmp_name' => $sourcePath, 'name' => 'foto.png', 'size' => filesize($sourcePath), 'error' => UPLOAD_ERR_OK]);
$optimizedPath = (string) ($optimized['temporary_path'] ?? '');
@unlink($sourcePath);

if (!($client['ok'] ?? false) || !($prospect['ok'] ?? false) || !($preservedPhoto['ok'] ?? false)
    || $clientRow !== ['avatar_style' => 'lorelei', 'avatar_seed' => 'client:4:Ada Cliente', 'avatar_media_id' => null]
    || $photoClientRow !== ['avatar_style' => 'identicon', 'avatar_seed' => 'client:5:Foto Cliente', 'avatar_media_id' => 18]
    || $prospectRow !== ['avatar_style' => 'bottts', 'avatar_seed' => 'prospect:8:Ada Prospecto', 'avatar_media_id' => null]
    || !($optimized['ok'] ?? false)
    || (string) (($optimized['file']['type'] ?? '')) !== 'image/webp'
    || (int) (($optimized['file']['size'] ?? 0)) > 900 * 1024) {
    if ($optimizedPath !== '') @unlink($optimizedPath);
    fwrite(STDERR, "commercial_identity_service_test: FAIL\n");
    exit(1);
}
if ($optimizedPath !== '') @unlink($optimizedPath);
echo "commercial_identity_service_test: OK\n";
