<?php
require_once dirname(__DIR__, 3) . '/db.php';
require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__) . '/lib/template_store.php';

$slug = strtolower(trim((string) ($_GET['slug'] ?? $_POST['slug'] ?? '')));
if ($slug === '') {
    http_response_code(404);
    echo '<h1>404</h1><p>Landing no encontrada.</p>';
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM mod_landing_builder_pages WHERE slug = ? AND status = ? LIMIT 1');
$stmt->execute([$slug, 'published']);
$landing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$landing) {
    http_response_code(404);
    echo '<h1>404</h1><p>Landing no publicada.</p>';
    exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_require_same_origin_for_public_write('html');
    $honeypot = trim((string) ($_POST['company_website'] ?? ''));
    if ($honeypot !== '') {
        $errors[] = 'Solicitud inválida.';
    }

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    $consent = isset($_POST['consent']) ? 1 : 0;

    if ($fullName === '') {
        $errors[] = 'El nombre es obligatorio.';
    }
    if ($email === '' && $phone === '') {
        $errors[] = 'Indica email o teléfono.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email inválido.';
    }
    if ($consent !== 1) {
        $errors[] = 'Debes aceptar la política de privacidad.';
    }

    if (!$errors) {
        try {
            $prospectId = 0;

            $existing = null;
            if ($email !== '') {
                $stmtExisting = $pdo->prepare('SELECT id, notes FROM prospects WHERE email = ? LIMIT 1');
                $stmtExisting->execute([$email]);
                $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$existing && $phone !== '') {
                $stmtExisting = $pdo->prepare('SELECT id, notes FROM prospects WHERE phone = ? LIMIT 1');
                $stmtExisting->execute([$phone]);
                $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            $noteChunk = '[Landing:' . (string) ($landing['slug'] ?? '') . '] ' . date('Y-m-d H:i') . ' - ' . ($message !== '' ? $message : 'CTA sin mensaje');

            if ($existing) {
                $prospectId = (int) ($existing['id'] ?? 0);
                $notesCurrent = trim((string) ($existing['notes'] ?? ''));
                $mergedNotes = $notesCurrent === '' ? $noteChunk : ($notesCurrent . "\n" . $noteChunk);

                $upd = $pdo->prepare('UPDATE prospects SET name = COALESCE(NULLIF(name, \'\'), :name), phone = COALESCE(NULLIF(phone, \'\'), :phone), source = :source, notes = :notes WHERE id = :id');
                $upd->execute([
                    ':name' => $fullName,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':source' => 'landing:' . (string) ($landing['slug'] ?? ''),
                    ':notes' => $mergedNotes,
                    ':id' => $prospectId,
                ]);
            } else {
                $ins = $pdo->prepare('INSERT INTO prospects (name, prospect_type, email, phone, source, status, notes) VALUES (:name, :prospect_type, :email, :phone, :source, :status, :notes)');
                $ins->execute([
                    ':name' => $fullName,
                    ':prospect_type' => 'persona',
                    ':email' => $email !== '' ? $email : null,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':source' => 'landing:' . (string) ($landing['slug'] ?? ''),
                    ':status' => 'nuevo',
                    ':notes' => $noteChunk,
                ]);
                $prospectId = (int) $pdo->lastInsertId();
            }

            $utm = [
                'utm_source' => (string) ($_GET['utm_source'] ?? ''),
                'utm_medium' => (string) ($_GET['utm_medium'] ?? ''),
                'utm_campaign' => (string) ($_GET['utm_campaign'] ?? ''),
                'utm_term' => (string) ($_GET['utm_term'] ?? ''),
                'utm_content' => (string) ($_GET['utm_content'] ?? ''),
            ];

            $ip = app_client_ip();
            $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));

            // MVP actual: persistimos solo en core prospects para evitar duplicidad y
            // garantizar que los leads sobrevivan si se desinstala el módulo.
            // Los metadatos UTM/IP/UA quedan embebidos en la nota del prospecto.
            $metaNote = '[META] utm=' . json_encode($utm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $metaNote .= ' ip=' . ($ip !== '' ? $ip : 'n/a');
            $metaNote .= ' ua=' . ($ua !== '' ? mb_substr($ua, 0, 160) : 'n/a');
            $append = $metaNote;
            $stmtNotes = $pdo->prepare('SELECT notes FROM prospects WHERE id = ? LIMIT 1');
            $stmtNotes->execute([$prospectId]);
            $existingNotes = trim((string) ($stmtNotes->fetchColumn() ?: ''));
            $finalNotes = $existingNotes === '' ? $append : ($existingNotes . "\n" . $append);
            $updMeta = $pdo->prepare('UPDATE prospects SET notes = :notes WHERE id = :id');
            $updMeta->execute([
                ':notes' => $finalNotes,
                ':id' => $prospectId,
            ]);

            $success = trim((string) ($landing['cta_success_message'] ?? ''));
            if ($success === '') {
                $success = 'Gracias, te contactaremos pronto.';
            }
        } catch (Throwable $e) {
            error_log('landing_builder public submit: ' . $e->getMessage());
            $errors[] = 'No se pudo enviar el formulario. Inténtalo de nuevo.';
        }
    }
}

$title = trim((string) ($landing['hero_title'] ?? 'Landing'));
$subtitle = trim((string) ($landing['hero_subtitle'] ?? ''));
$logoUrl = trim((string) ($landing['logo_url'] ?? ''));
$heroImage = trim((string) ($landing['hero_image_url'] ?? ''));
$footerText = trim((string) ($landing['footer_text'] ?? ''));
$ctaButton = trim((string) ($landing['cta_button_text'] ?? 'Quiero información'));
$projectRoot = dirname(__DIR__, 3);
landing_builder_ensure_templates_seeded($projectRoot);

$formErrorsHtml = '';
foreach ($errors as $e) {
    $formErrorsHtml .= '<div class="msg err">' . s((string) $e) . '</div>';
}
$successHtml = $success !== '' ? '<div class="msg ok">' . s($success) . '</div>' : '';
$leadFormHtml = '
<article class="form">
  ' . $successHtml . '
  ' . $formErrorsHtml . '
  <form method="post" action="">
    <input type="hidden" name="slug" value="' . s($slug) . '">
    <input type="text" name="company_website" value="" style="display:none" tabindex="-1" autocomplete="off">
    <div class="row">
      <input class="input" type="text" name="full_name" placeholder="Nombre y apellidos" required>
      <input class="input" type="email" name="email" placeholder="Email">
      <input class="input" type="text" name="phone" placeholder="Teléfono">
      <textarea class="txt" name="message" placeholder="Cuéntanos qué necesitas"></textarea>
      <label class="legal"><input type="checkbox" name="consent" value="1" required> Acepto la política de privacidad.</label>
      <button class="btn" type="submit">' . s($ctaButton !== '' ? $ctaButton : 'Enviar') . '</button>
    </div>
  </form>
</article>';

$templateKey = trim((string) ($landing['template_key'] ?? ''));
$templateList = landing_builder_list_templates($projectRoot);
$templateKey = landing_builder_normalize_template_key($templateKey, $templateList);
$templateHtml = landing_builder_load_template_html($projectRoot, $templateKey);
if (is_string($templateHtml) && trim($templateHtml) !== '') {
    $replacements = [
        '{{logo_url}}' => s($logoUrl !== '' ? $logoUrl : 'https://dummyimage.com/320x90/0f172a/ffffff&text=TU+LOGO'),
        '{{hero_image_url}}' => s($heroImage !== '' ? $heroImage : 'https://images.unsplash.com/photo-1552664730-d307ca884978?q=80&w=1400&auto=format&fit=crop'),
        '{{landing_name}}' => s((string) ($landing['name'] ?? 'Landing')),
        '{{landing_slug}}' => s($slug),
        '{{hero_title}}' => s($title),
        '{{hero_subtitle}}' => nl2br(s($subtitle)),
        '{{footer_text}}' => s($footerText),
        '{{cta_button_text}}' => s($ctaButton),
        '{{lead_form}}' => $leadFormHtml,
    ];
    $rendered = strtr($templateHtml, $replacements);
    if (!str_contains($rendered, '<article class="form">') && !str_contains($rendered, '{{lead_form}}')) {
        if (str_contains($rendered, '</body>')) {
            $rendered = str_replace('</body>', $leadFormHtml . '</body>', $rendered);
        } else {
            $rendered .= $leadFormHtml;
        }
    }
    echo $rendered;
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo s($title); ?></title>
<style>
:root{--ink:#0f172a;--muted:#475569;--bg:#f8fafc;--card:#ffffff;--brand:#0ea5e9;--brand-2:#0284c7}
*{box-sizing:border-box}body{margin:0;font-family:Segoe UI,Tahoma,sans-serif;color:var(--ink);background:linear-gradient(160deg,#f8fafc,#e2e8f0)}
.wrap{max-width:1120px;margin:0 auto;padding:20px}
.hero{display:grid;grid-template-columns:1.1fr .9fr;gap:24px;align-items:stretch}
.card{background:var(--card);border:1px solid #cbd5e1;border-radius:18px;overflow:hidden;box-shadow:0 24px 60px rgba(15,23,42,.12)}
.copy{padding:34px}.logo{max-height:56px;max-width:220px;margin-bottom:20px}.h1{font-size:clamp(30px,5vw,52px);line-height:1.03;margin:0 0 14px;font-weight:900}.sub{font-size:18px;color:var(--muted);margin:0 0 20px;line-height:1.5}
.media{min-height:360px;background:#0f172a center/cover no-repeat}
.form{padding:24px;background:#fff;border-left:1px solid #e2e8f0}
.row{display:grid;gap:12px}.input,.txt{width:100%;padding:12px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:15px}.txt{min-height:110px;resize:vertical}
.btn{display:inline-block;width:100%;padding:13px 16px;background:linear-gradient(90deg,var(--brand),var(--brand-2));border:0;color:#fff;font-weight:800;border-radius:10px;cursor:pointer}
.msg{margin:0 0 12px;padding:10px 12px;border-radius:10px;font-size:14px}.ok{background:#dcfce7;color:#166534;border:1px solid #86efac}.err{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
.legal{font-size:12px;color:#64748b;margin-top:8px}.foot{text-align:center;color:#64748b;font-size:12px;margin-top:16px}
@media (max-width:900px){.hero{grid-template-columns:1fr}.form{border-left:0;border-top:1px solid #e2e8f0}}
</style>
</head>
<body>
<main class="wrap">
  <section class="hero card">
    <article class="copy">
      <?php if ($logoUrl !== ''): ?><img class="logo" src="<?php echo s($logoUrl); ?>" alt="Logo"><?php endif; ?>
      <h1 class="h1"><?php echo s($title); ?></h1>
      <?php if ($subtitle !== ''): ?><p class="sub"><?php echo nl2br(s($subtitle)); ?></p><?php endif; ?>
    </article>
    <article class="media" style="background-image:url('<?php echo s($heroImage !== '' ? $heroImage : 'https://images.unsplash.com/photo-1552664730-d307ca884978?q=80&w=1400&auto=format&fit=crop'); ?>');"></article>

    <article class="form">
      <?php if ($success !== ''): ?><div class="msg ok"><?php echo s($success); ?></div><?php endif; ?>
      <?php foreach ($errors as $e): ?><div class="msg err"><?php echo s((string) $e); ?></div><?php endforeach; ?>

      <form method="post" action="">
        <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
        <input type="text" name="company_website" value="" style="display:none" tabindex="-1" autocomplete="off">
        <div class="row">
          <input class="input" type="text" name="full_name" placeholder="Nombre y apellidos" required>
          <input class="input" type="email" name="email" placeholder="Email">
          <input class="input" type="text" name="phone" placeholder="Teléfono">
          <textarea class="txt" name="message" placeholder="Cuéntanos qué necesitas"></textarea>
          <label class="legal"><input type="checkbox" name="consent" value="1" required> Acepto la política de privacidad.</label>
          <button class="btn" type="submit"><?php echo s($ctaButton !== '' ? $ctaButton : 'Enviar'); ?></button>
        </div>
      </form>
    </article>
  </section>
  <?php if ($footerText !== ''): ?><div class="foot"><?php echo s($footerText); ?></div><?php endif; ?>
</main>
</body>
</html>
