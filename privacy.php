<?php
/**
 * Public transparency page for the tenant's privacy information.
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$tenantIdentity = app_tenant_public_identity($pdo);
$tenantName = (string) $tenantIdentity['name'];
$tenantLegalName = (string) $tenantIdentity['legal_name'];
$tenantTaxId = (string) $tenantIdentity['tax_id'];
$tenantEmail = (string) $tenantIdentity['email'];
$tenantWebsite = (string) $tenantIdentity['website'];
$tenantPrivacyUrl = (string) $tenantIdentity['privacy_policy_url'];
$privacyContactUrl = $tenantEmail === ''
    ? ''
    : 'mailto:' . rawurlencode($tenantEmail) . '?subject=' . rawurlencode('Solicitud RGPD - ' . $tenantName);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Privacidad y derechos RGPD - <?php echo s($tenantName); ?></title>
    <link rel="icon" type="image/x-icon" href="<?php echo s(app_asset_url('assets/favicon.ico')); ?>">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <main class="min-h-screen px-5 py-10 sm:px-8 sm:py-16">
        <div class="mx-auto w-full max-w-2xl">
            <a href="<?php echo s(app_path('portal.php')); ?>" class="inline-flex items-center text-sm font-semibold text-teal-700 hover:text-teal-800 transition-colors">Volver al portal de clientes</a>

            <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-10">
                <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="<?php echo s($tenantName); ?>" class="h-12 w-auto">
                <p class="mt-8 text-sm font-semibold text-teal-700">Privacidad y transparencia</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Tus datos en <?php echo s($tenantName); ?></h1>
                <p class="mt-4 max-w-prose text-base leading-7 text-slate-600"><strong class="font-semibold text-slate-800"><?php echo s($tenantName); ?></strong> es la entidad responsable de atender tus derechos. Aquí puedes conocer cómo solicitar acceso, rectificación, supresión y oposición.</p>

                <div class="mt-8 grid gap-4 sm:grid-cols-2">
                    <?php if ($tenantPrivacyUrl !== ''): ?>
                        <a href="<?php echo s($tenantPrivacyUrl); ?>" target="_blank" rel="noopener noreferrer" class="rounded-xl border border-slate-200 p-5 transition-colors hover:border-teal-300 hover:bg-teal-50">
                            <h2 class="font-semibold text-slate-900">Privacidad de la plataforma</h2>
                            <p class="mt-1 text-sm leading-6 text-slate-600">Consulta la información del CRM. Este enlace no sustituye una solicitud dirigida al responsable.</p>
                        </a>
                    <?php endif; ?>
                    <a id="derechos" href="<?php echo s($privacyContactUrl !== '' ? $privacyContactUrl : app_path('portal.php')); ?>" class="rounded-xl border border-slate-200 p-5 transition-colors hover:border-teal-300 hover:bg-teal-50">
                        <h2 class="font-semibold text-slate-900">Solicitud RGPD</h2>
                        <p class="mt-1 text-sm leading-6 text-slate-600">Solicita la baja o eliminación de datos con una petición identificada.</p>
                    </a>
                </div>

                <section class="mt-8 rounded-xl bg-slate-50 p-5">
                    <h2 class="font-semibold text-slate-900">Cómo solicitar la eliminación de datos</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Si tienes acceso al portal, inicia sesión y usa la sección Privacidad para registrar una solicitud verificable. Si no puedes acceder, contacta con <?php echo s($tenantName); ?> para que pueda comprobar tu identidad antes de tramitarla.</p>
                    <?php if ($privacyContactUrl !== ''): ?>
                        <a href="<?php echo s($privacyContactUrl); ?>" class="inline-flex mt-4 text-sm font-semibold text-teal-700 hover:text-teal-800 transition-colors">Contactar para ejercer derechos</a>
                    <?php endif; ?>
                </section>

                <?php if ($tenantLegalName !== '' || $tenantTaxId !== '' || $tenantEmail !== '' || $tenantWebsite !== ''): ?>
                    <section class="mt-8 border-t border-slate-200 pt-6">
                        <h2 class="text-sm font-semibold text-slate-900">Datos del responsable del tratamiento</h2>
                        <dl class="mt-3 grid gap-2 text-sm text-slate-600">
                            <?php if ($tenantLegalName !== ''): ?><div><dt class="inline font-medium text-slate-800">Razón social:</dt> <dd class="inline"><?php echo s($tenantLegalName); ?></dd></div><?php endif; ?>
                            <?php if ($tenantTaxId !== ''): ?><div><dt class="inline font-medium text-slate-800">Identificación fiscal:</dt> <dd class="inline"><?php echo s($tenantTaxId); ?></dd></div><?php endif; ?>
                            <?php if ($tenantEmail !== ''): ?><div><dt class="inline font-medium text-slate-800">Contacto:</dt> <dd class="inline"><a href="mailto:<?php echo rawurlencode($tenantEmail); ?>" class="text-teal-700 hover:text-teal-800"><?php echo s($tenantEmail); ?></a></dd></div><?php endif; ?>
                            <?php if ($tenantWebsite !== ''): ?><div><dt class="inline font-medium text-slate-800">Web:</dt> <dd class="inline"><a href="<?php echo s($tenantWebsite); ?>" target="_blank" rel="noopener noreferrer" class="text-teal-700 hover:text-teal-800"><?php echo s($tenantWebsite); ?></a></dd></div><?php endif; ?>
                        </dl>
                    </section>
                <?php endif; ?>
            </section>
        </div>
    </main>
</body>
</html>
