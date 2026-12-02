<?php
declare(strict_types=1);

namespace App\Booking;

use App\Booking\Profile\BookingProfileInterface;
use App\Booking\Profile\GenericBookingProfile;
use App\Booking\Profile\RestaurantBookingProfile;
use PDO;

final class BookingProfileManager
{
    /** @var array<string, BookingProfileInterface>|null */
    private ?array $profiles = null;

    public function __construct(private PDO $pdo)
    {
    }

    public function getSettings(): array
    {
        $settings = BookingEngineSettings::load($this->pdo);
        $profiles = $this->allProfiles();
        $profileCode = (string) ($settings['profile'] ?? 'generic');
        if (!isset($profiles[$profileCode])) {
            $settings['profile'] = 'generic';
        }

        return $settings;
    }

    public function saveSettings(array $payload): array
    {
        $current = $this->getSettings();
        $merged = array_replace_recursive($current, $payload);
        $normalized = BookingEngineSettings::normalize($merged);

        if (!$this->hasProfile((string) $normalized['profile'])) {
            throw new \InvalidArgumentException('El perfil de booking solicitado no está soportado todavía.');
        }

        return BookingEngineSettings::save($this->pdo, $normalized);
    }

    public function getActiveProfile(): BookingProfileInterface
    {
        $settings = $this->getSettings();
        $profileCode = (string) ($settings['profile'] ?? 'generic');
        return $this->profile($profileCode) ?? $this->profile('generic');
    }

    public function getProfilePayload(): array
    {
        $settings = $this->getSettings();
        $profile = $this->getActiveProfile();

        return [
            'enabled' => (bool) ($settings['enabled'] ?? true),
            'profile' => $profile->getCode(),
            'label' => $profile->getLabel(),
            'timezone' => (string) ($settings['timezone'] ?? 'Europe/Madrid'),
            'calendar_projection' => (string) ($settings['calendar_projection'] ?? 'core_calendar_events'),
            'features' => $settings['features'] ?? [],
        ];
    }

    public function getCapabilitiesPayload(): array
    {
        $settings = $this->getSettings();
        $activeProfile = $this->getActiveProfile();
        $profiles = [];
        foreach ($this->allProfiles() as $profile) {
            $profiles[] = [
                'code' => $profile->getCode(),
                'label' => $profile->getLabel(),
                'is_active' => $profile->getCode() === $activeProfile->getCode(),
            ];
        }

        return [
            'engine' => [
                'enabled' => (bool) ($settings['enabled'] ?? true),
                'active_profile' => $activeProfile->getCode(),
                'calendar_projection' => (string) ($settings['calendar_projection'] ?? 'core_calendar_events'),
                'timezone' => (string) ($settings['timezone'] ?? 'Europe/Madrid'),
            ],
            'profiles' => $profiles,
            'active_capabilities' => $activeProfile->getCapabilities(),
            'ui' => $activeProfile->getUiConfig(),
            'settings_features' => $settings['features'] ?? [],
        ];
    }

    public function hasProfile(string $code): bool
    {
        return isset($this->allProfiles()[strtolower(trim($code))]);
    }

    private function profile(string $code): ?BookingProfileInterface
    {
        $key = strtolower(trim($code));
        return $this->allProfiles()[$key] ?? null;
    }

    /** @return array<string, BookingProfileInterface> */
    private function allProfiles(): array
    {
        if ($this->profiles !== null) {
            return $this->profiles;
        }

        $generic = new GenericBookingProfile();
        $restaurant = new RestaurantBookingProfile();
        $this->profiles = [
            $generic->getCode() => $generic,
            $restaurant->getCode() => $restaurant,
        ];

        return $this->profiles;
    }
}
