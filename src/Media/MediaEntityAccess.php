<?php
declare(strict_types=1);

namespace App\Media;

use App\Modulos\GestorModulos;

final class MediaEntityAccess
{
    /**
     * @param array<string,mixed> $runtime
     * @return array{recognized:bool,can_view:bool,can_write:bool,not_found:bool,provider:string,message:string}
     */
    public static function resolve(GestorModulos $modules, array $runtime): array
    {
        $collector = new MediaEntityAccessCollector();
        $modules->do_hook('media.entity.access', $collector, $runtime + [
            'module_manager' => $modules,
        ]);

        return $collector->result();
    }
}
