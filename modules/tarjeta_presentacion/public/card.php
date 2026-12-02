<?php
require_once dirname(__DIR__, 3) . '/db.php';
require_once dirname(__DIR__, 3) . '/helpers.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

$slug = trim((string) ($_GET['slug'] ?? ''));
if ($slug === '') {
    http_response_code(404);
    echo '<h1>Tarjeta no encontrada</h1>';
    exit;
}

$stmt = $pdo->prepare("SELECT c.*, u.name AS owner_name, u.email AS owner_email FROM mod_tarjeta_presentacion_cards c INNER JOIN users u ON u.id = c.user_id WHERE c.slug = ? AND c.is_public = 1 LIMIT 1");
$stmt->execute([$slug]);
$card = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$card) {
    http_response_code(404);
    echo '<h1>Tarjeta no encontrada</h1>';
    exit;
}

$name = trim((string) ($card['display_name'] ?? $card['owner_name'] ?? 'Tarjeta'));
$headline = trim((string) ($card['headline'] ?? ''));
$bio = trim((string) ($card['bio'] ?? ''));
$company = trim((string) ($card['company_name'] ?? ''));
$phone = trim((string) ($card['contact_phone'] ?? ''));
$whatsapp = trim((string) ($card['contact_whatsapp'] ?? ''));
$email = trim((string) ($card['contact_email'] ?? $card['owner_email'] ?? ''));
$bookingUrl = trim((string) ($card['booking_url'] ?? ''));
$websiteUrl = trim((string) ($card['website_url'] ?? ''));
$linkedinUrl = trim((string) ($card['linkedin_url'] ?? ''));
$instagramUrl = trim((string) ($card['instagram_url'] ?? ''));
$avatar = trim((string) ($card['avatar_path'] ?? ''));
$banner = trim((string) ($card['banner_path'] ?? ''));
$theme = trim((string) ($card['theme'] ?? 'ocean'));
$links = json_decode((string) ($card['custom_links_json'] ?? '[]'), true);
if (!is_array($links)) {
    $links = [];
}

$themes = [
    'ocean' => ['#0f172a', '#0ea5e9', '#38bdf8', '#e0f2fe'],
    'forest' => ['#052e16', '#15803d', '#34d399', '#dcfce7'],
    'sunset' => ['#431407', '#c2410c', '#fb923c', '#ffedd5'],
    'night' => ['#111827', '#7c3aed', '#a78bfa', '#ede9fe'],
];
$palette = $themes[$theme] ?? $themes['ocean'];

$avatarUrl = $avatar !== '' ? app_path($avatar) : '';
$bannerUrl = $banner !== '' ? app_path($banner) : '';
$waDigits = preg_replace('/\D+/', '', $whatsapp);
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo s($name); ?> · Tarjeta</title>
  <style>
    :root { --bg0: <?php echo s($palette[0]); ?>; --bg1: <?php echo s($palette[1]); ?>; --bg2: <?php echo s($palette[2]); ?>; --ink: <?php echo s($palette[3]); ?>; }
    * { box-sizing: border-box; }
    body { margin:0; font-family: "Segoe UI", Tahoma, sans-serif; color: #e5e7eb; background: radial-gradient(1200px 600px at 20% -10%, var(--bg2), transparent), radial-gradient(900px 500px at 110% 10%, var(--bg1), transparent), linear-gradient(140deg, var(--bg0), #020617); min-height:100vh; }
    .wrap { max-width: 760px; margin: 0 auto; padding: 24px 16px 48px; }
    .card { background: rgba(15, 23, 42, 0.58); border: 1px solid rgba(148,163,184,0.25); border-radius: 22px; overflow: hidden; box-shadow: 0 25px 80px rgba(0,0,0,.35); backdrop-filter: blur(8px); }
    .hero { position:relative; min-height: 210px; background: linear-gradient(135deg, rgba(14,165,233,.45), rgba(59,130,246,.28)); }
    .hero img.banner { width:100%; height:210px; object-fit:cover; display:block; filter:saturate(1.08) contrast(1.03); }
    .overlay { position:absolute; inset:0; background: linear-gradient(180deg, transparent, rgba(2,6,23,.8)); }
    .identity { position:absolute; left:20px; right:20px; bottom:16px; display:flex; gap:14px; align-items:center; }
    .avatar { width:88px; height:88px; border-radius:18px; border:2px solid rgba(255,255,255,.55); background:#0b1220; object-fit:cover; }
    .avatar.ph { display:flex; align-items:center; justify-content:center; font-size:28px; font-weight:800; color:white; background: linear-gradient(145deg, rgba(56,189,248,.75), rgba(37,99,235,.8)); }
    .name { font-size: clamp(28px, 6vw, 48px); line-height:1; margin:0; color:white; letter-spacing:.3px; font-weight:900; text-shadow: 0 4px 18px rgba(0,0,0,.45); }
    .sub { margin-top:8px; font-size:15px; color:#dbeafe; }
    .body { padding: 20px; }
    .bio { color:#cbd5e1; line-height:1.55; margin:0 0 16px; }
    .grid { display:grid; grid-template-columns: 1fr 1fr; gap:10px; }
    .btn { display:flex; align-items:center; justify-content:center; text-decoration:none; border-radius:12px; padding:11px 10px; color:#fff; font-weight:700; border:1px solid rgba(148,163,184,.3); background: rgba(30,41,59,.65); }
    .btn:hover { transform: translateY(-1px); background: rgba(51,65,85,.85); }
    .links { margin-top: 16px; display:grid; gap:10px; }
    .link { display:block; text-decoration:none; color:white; font-weight:700; background: linear-gradient(90deg, rgba(2,132,199,.5), rgba(37,99,235,.5)); border: 1px solid rgba(125,211,252,.35); border-radius:12px; padding:12px 14px; }
    .footer { margin-top: 14px; color:#94a3b8; font-size:12px; text-align:center; }
    @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } .identity{left:14px; right:14px;} .avatar{width:74px; height:74px;} }
  </style>
</head>
<body>
  <main class="wrap">
    <article class="card">
      <div class="hero">
        <?php if ($bannerUrl !== ''): ?><img class="banner" src="<?php echo s($bannerUrl); ?>" alt="Banner"><?php endif; ?>
        <div class="overlay"></div>
        <div class="identity">
          <?php if ($avatarUrl !== ''): ?>
            <img class="avatar" src="<?php echo s($avatarUrl); ?>" alt="<?php echo s($name); ?>">
          <?php else: ?>
            <div class="avatar ph"><?php echo s(strtoupper(substr($name, 0, 1))); ?></div>
          <?php endif; ?>
          <div>
            <h1 class="name"><?php echo s($name); ?></h1>
            <div class="sub">
              <?php echo s($headline !== '' ? $headline : ($company !== '' ? $company : '')); ?>
              <?php if ($headline !== '' && $company !== ''): ?> · <?php echo s($company); ?><?php endif; ?>
            </div>
          </div>
        </div>
      </div>
      <div class="body">
        <?php if ($bio !== ''): ?><p class="bio"><?php echo nl2br(s($bio)); ?></p><?php endif; ?>
        <div class="grid">
          <?php if ($phone !== ''): ?><a class="btn" href="tel:<?php echo s($phone); ?>">Llamar</a><?php endif; ?>
          <?php if ($waDigits !== ''): ?><a class="btn" href="https://wa.me/<?php echo s($waDigits); ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
          <?php if ($email !== ''): ?><a class="btn" href="mailto:<?php echo s($email); ?>">Email</a><?php endif; ?>
          <?php if ($bookingUrl !== ''): ?><a class="btn" href="<?php echo s($bookingUrl); ?>" target="_blank" rel="noopener">Reservar cita</a><?php endif; ?>
          <?php if ($websiteUrl !== ''): ?><a class="btn" href="<?php echo s($websiteUrl); ?>" target="_blank" rel="noopener">Web</a><?php endif; ?>
          <?php if ($linkedinUrl !== ''): ?><a class="btn" href="<?php echo s($linkedinUrl); ?>" target="_blank" rel="noopener">LinkedIn</a><?php endif; ?>
          <?php if ($instagramUrl !== ''): ?><a class="btn" href="<?php echo s($instagramUrl); ?>" target="_blank" rel="noopener">Instagram</a><?php endif; ?>
        </div>
        <?php if (!empty($links)): ?>
          <div class="links">
            <?php foreach ($links as $link): ?>
              <?php
              $title = trim((string) ($link['title'] ?? ''));
              $url = trim((string) ($link['url'] ?? ''));
              if ($title === '' || $url === '') { continue; }
              ?>
              <a class="link" href="<?php echo s($url); ?>" target="_blank" rel="noopener"><?php echo s($title); ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="footer">Tarjeta digital</div>
      </div>
    </article>
  </main>
</body>
</html>
