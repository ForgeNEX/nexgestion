<?php
declare(strict_types=1);

namespace App\Channels;

final class ChannelProviderRegistry
{
    /** @var array<string,ChannelProviderInterface> */
    private array $providers = [];

    public function register(ChannelProviderInterface $provider): void
    {
        $key = strtolower(trim($provider->providerKey()));
        if ($key === '') {
            return;
        }
        $this->providers[$key] = $provider;
    }

    public function get(string $providerKey): ?ChannelProviderInterface
    {
        $key = strtolower(trim($providerKey));
        return $this->providers[$key] ?? null;
    }

    /**
     * @return string[]
     */
    public function keys(): array
    {
        return array_keys($this->providers);
    }
}

