<?php

if (!function_exists('profile_collection_color')) {
    /**
     * Devuelve colores de superficie claros y estables para listas de perfil.
     * El valor se mantiene en servidor para que el primer render no dependa de JS.
     */
    function profile_collection_color(string $kind, string $value = '', bool $isOverdue = false): string
    {
        $normalizedKind = strtolower(trim($kind));
        $normalizedValue = mb_strtolower(trim($value), 'UTF-8');

        if ($normalizedKind === 'task') {
            if (in_array($normalizedValue, ['completada', 'realizada', 'completed', 'done'], true)) {
                return '#BBF7D0';
            }
            if (in_array($normalizedValue, ['cancelada', 'cancelado', 'cancelled'], true)) {
                return '#FECDD3';
            }
            if ($isOverdue) {
                return '#FECDD3';
            }
            if (in_array($normalizedValue, ['hoy', 'today'], true)) {
                return '#FDE68A';
            }
            return '#BAE6FD';
        }

        if ($normalizedKind === 'appointment') {
            return match ($normalizedValue) {
                'confirmed', 'confirmada', 'confirmado' => '#C7D2FE',
                'completed', 'completada', 'completado' => '#BBF7D0',
                'cancelled', 'cancelada', 'cancelado', 'rejected', 'rechazada', 'rechazado' => '#FECDD3',
                'pending', 'pendiente' => '#FDE68A',
                default => '#CBD5E1',
            };
        }

        if ($normalizedKind === 'campaign') {
            return match ($normalizedValue) {
                'sent', 'enviada', 'enviado' => '#BBF7D0',
                'scheduled', 'programada', 'programado' => '#BAE6FD',
                'paused', 'pausada', 'pausado' => '#FDE68A',
                'failed', 'fallida', 'fallido', 'error' => '#FECDD3',
                default => '#CBD5E1',
            };
        }

        if ($normalizedKind === 'mail') {
            return match ($normalizedValue) {
                'needs_reply', 'pending', 'pendiente' => '#FDE68A',
                'closed', 'archived', 'estable' => '#BBF7D0',
                'error', 'failed' => '#FECDD3',
                default => '#BAE6FD',
            };
        }

        return '#CBD5E1';
    }
}
?>
<style data-profile-collection-styles="1">
    .profile-collection-card {
        --profile-collection-color: #BAE6FD;
        position: relative;
        overflow: hidden;
        border-color: color-mix(in srgb, var(--profile-collection-color) 52%, var(--color-secondary) 18%);
        background: color-mix(in srgb, var(--profile-collection-color) 17%, var(--color-surface, #fff));
        box-shadow: 0 12px 24px -22px color-mix(in srgb, var(--profile-collection-color) 75%, var(--color-primary));
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .profile-collection-card::before {
        content: '';
        position: absolute;
        inset: 0 auto 0 0;
        width: .35rem;
        background: var(--profile-collection-color);
    }
    .profile-collection-card:hover,
    .profile-collection-card:focus-within {
        transform: translateY(-1px);
        box-shadow: 0 18px 28px -24px color-mix(in srgb, var(--profile-collection-color) 82%, var(--color-primary));
    }
    .profile-collection-card .profile-collection-badge {
        border-color: color-mix(in srgb, var(--profile-collection-color) 68%, var(--color-secondary) 14%);
        background: color-mix(in srgb, var(--profile-collection-color) 38%, transparent);
        color: var(--color-primary);
    }
    .profile-collection-card .profile-collection-title {
        color: var(--color-primary);
    }
    @media (prefers-reduced-motion: reduce) {
        .profile-collection-card { transition: none; }
        .profile-collection-card:hover,
        .profile-collection-card:focus-within { transform: none; }
    }
</style>
