<?php
declare(strict_types=1);

namespace App\Cache;

use Throwable;

/**
 * Decodes cache values written by serialize() without allowing object graphs.
 */
final class SerializedCachePayload
{
    public static function decode(string $payload, mixed &$value): bool
    {
        set_error_handler(static fn (): bool => true);
        try {
            $decoded = unserialize($payload, ['allowed_classes' => false]);
        } catch (Throwable) {
            return false;
        } finally {
            restore_error_handler();
        }

        if (($decoded === false && $payload !== 'b:0;') || !self::isSupportedValue($decoded)) {
            return false;
        }

        // Cache writers always use serialize(). Requiring its canonical form
        // rejects trailing or otherwise malformed payload data too.
        if (serialize($decoded) !== $payload) {
            return false;
        }

        $value = $decoded;
        return true;
    }

    private static function isSupportedValue(mixed $value, int $depth = 0): bool
    {
        if ($depth > 64 || is_object($value) || is_resource($value)) {
            return false;
        }
        if (!is_array($value)) {
            return true;
        }

        foreach ($value as $item) {
            if (!self::isSupportedValue($item, $depth + 1)) {
                return false;
            }
        }

        return true;
    }
}
