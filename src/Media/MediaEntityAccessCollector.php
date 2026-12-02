<?php
declare(strict_types=1);

namespace App\Media;

/**
 * Resultado compartido para que los modulos autoricen sus entidades en el
 * gestor documental del core sin acoplar el conector a tablas sectoriales.
 */
final class MediaEntityAccessCollector
{
    private bool $recognized = false;
    private bool $canView = false;
    private bool $canWrite = false;
    private bool $notFound = false;
    private string $provider = '';
    private string $message = '';

    public function resolve(
        string $provider,
        bool $canView,
        bool $canWrite = false,
        string $message = '',
        bool $notFound = false
    ): void {
        $provider = strtolower(trim($provider));
        if ($provider === '') {
            return;
        }

        // Una denegacion reconocida prevalece sobre una concesion previa. De
        // este modo una entidad ambigua nunca se abre por accidente.
        if ($this->recognized && !$this->canView) {
            return;
        }

        $this->recognized = true;
        $this->canView = $canView;
        $this->canWrite = $canView && $canWrite;
        $this->notFound = $notFound;
        $this->provider = $provider;
        $this->message = trim($message);
    }

    /** @return array{recognized:bool,can_view:bool,can_write:bool,not_found:bool,provider:string,message:string} */
    public function result(): array
    {
        return [
            'recognized' => $this->recognized,
            'can_view' => $this->canView,
            'can_write' => $this->canWrite,
            'not_found' => $this->notFound,
            'provider' => $this->provider,
            'message' => $this->message,
        ];
    }
}
