<?php
declare(strict_types=1);

namespace App\CRM;

/**
 * Persistent, non-public commercial identity for CRM clients and prospects.
 * A stored photo is referenced by core_media; otherwise consumers render the
 * deterministic DiceBear preset and seed returned here.
 */
final class CommercialIdentity
{
    public const DEFAULT_STYLE = 'initials';

    /** @var array<string,true> */
    private const STYLES = [
        'initials' => true,
        'avataaars' => true,
        'bottts' => true,
        'identicon' => true,
        'lorelei' => true,
    ];

    /** @return array<string,string> Estilo persistible => etiqueta visible. */
    public static function styleCatalog(): array
    {
        return [
            'initials' => 'Iniciales',
            'avataaars' => 'Ilustración',
            'bottts' => 'Robot',
            'identicon' => 'Geométrico',
            'lorelei' => 'Retrato',
        ];
    }

    public static function supportsEntity(string $entityType): bool
    {
        return in_array(strtolower(trim($entityType)), ['client', 'prospect'], true);
    }

    /** @return array{style:string,seed:string,media_id:int} */
    public static function fromRow(string $entityType, array $row): array
    {
        $id = max(0, (int) ($row['id'] ?? 0));
        $name = trim((string) ($row['name'] ?? ''));
        $style = self::normalizeStyle((string) ($row['avatar_style'] ?? ''));
        $seed = self::normalizeSeed((string) ($row['avatar_seed'] ?? ''));
        if ($seed === '') {
            $seed = self::seedFor($entityType, $id, $name);
        }
        return [
            'style' => $style,
            'seed' => $seed,
            'media_id' => max(0, (int) ($row['avatar_media_id'] ?? 0)),
        ];
    }

    public static function normalizeStyle(string $style): string
    {
        $style = strtolower(trim($style));
        return isset(self::STYLES[$style]) ? $style : self::DEFAULT_STYLE;
    }

    public static function normalizeSeed(string $seed): string
    {
        $seed = trim(preg_replace('/\s+/u', ' ', $seed) ?? '');
        return mb_substr($seed, 0, 120, 'UTF-8');
    }

    public static function seedFor(string $entityType, int $id, string $name = ''): string
    {
        $prefix = self::supportsEntity($entityType) ? strtolower(trim($entityType)) : 'contact';
        $value = self::normalizeSeed($name);
        return $value !== '' ? $prefix . ':' . $id . ':' . $value : $prefix . ':' . $id;
    }
}
