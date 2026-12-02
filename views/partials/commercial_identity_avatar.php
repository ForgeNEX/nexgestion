<?php
/** @var string $commercialIdentityEntityType */
/** @var array<string,mixed> $commercialIdentityRow */

require_once dirname(__DIR__, 2) . '/src/CRM/CommercialIdentity.php';

$commercialIdentityEntityType = (string) ($commercialIdentityEntityType ?? '');
$commercialIdentityRow = is_array($commercialIdentityRow ?? null) ? $commercialIdentityRow : [];
$commercialIdentitySize = max(16, min(192, (int) ($commercialIdentitySize ?? 48)));
$commercialIdentityClass = trim((string) ($commercialIdentityClass ?? ''));
$commercialIdentityAlt = trim((string) ($commercialIdentityAlt ?? ''));
$commercialIdentity = \App\CRM\CommercialIdentity::fromRow($commercialIdentityEntityType, $commercialIdentityRow);
$commercialIdentityUrl = $commercialIdentity['media_id'] > 0
    ? 'router.php?media_action=download&id=' . $commercialIdentity['media_id'] . '&inline=1'
    : user_avatar_url($commercialIdentity['style'], $commercialIdentity['seed'], $commercialIdentitySize);
$commercialIdentityName = trim((string) ($commercialIdentityRow['name'] ?? ''));
$commercialIdentityInitial = mb_strtoupper(mb_substr($commercialIdentityName !== '' ? $commercialIdentityName : '?', 0, 1, 'UTF-8'), 'UTF-8');
?>
<span class="relative inline-grid place-items-center overflow-hidden rounded-full border border-secondary/20 bg-tertiary/15 text-xs font-bold text-tertiary <?php echo s($commercialIdentityClass); ?>" data-commercial-identity-avatar="1">
    <span aria-hidden="true"><?php echo s($commercialIdentityInitial); ?></span>
    <img src="<?php echo s($commercialIdentityUrl); ?>" alt="<?php echo s($commercialIdentityAlt); ?>" width="<?php echo $commercialIdentitySize; ?>" height="<?php echo $commercialIdentitySize; ?>" class="absolute inset-0 h-full w-full object-cover" onerror="this.remove()">
</span>
