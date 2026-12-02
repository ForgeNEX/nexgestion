<?php

namespace App\Payments;

class PaymentProviderRegistry
{
    /** @var array<string,PaymentProviderInterface> */
    private array $providers = [];

    public function register(PaymentProviderInterface $provider): void
    {
        $code = strtolower(trim($provider->getCode()));
        if ($code === '') {
            return;
        }
        $this->providers[$code] = $provider;
    }

    public function get(string $code): ?PaymentProviderInterface
    {
        $key = strtolower(trim($code));
        return $this->providers[$key] ?? null;
    }

    /**
     * @return array<string,PaymentProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }
}

