<?php
declare(strict_types=1);

namespace App\Booking\Profile;

final class RestaurantBookingProfile implements BookingProfileInterface
{
    public function getCode(): string
    {
        return 'restaurant';
    }

    public function getLabel(): string
    {
        return 'Reservas de restaurante';
    }

    public function getCapabilities(): array
    {
        return [
            'services_catalog' => true,
            'appointments' => true,
            'availability_lookup' => true,
            'calendar_projection' => true,
            'public_booking' => true,
            'resources' => true,
            'resource_groups' => true,
            'resource_layouts' => true,
            'advanced_reports' => true,
            'party_size' => true,
            'waitlist' => true,
            'turns' => true,
            'zones' => true,
            'floor_plan' => true,
            'asset_assignment' => false,
            'vehicle_context' => false,
            'room_stay' => false,
        ];
    }

    public function getUiConfig(): array
    {
        return [
            'mode' => 'restaurant',
            'primary_views' => ['calendar', 'diary', 'floor_plan', 'reservations', 'reports'],
            'supports_diary' => true,
            'supports_floor_plan' => true,
            'supports_reports' => true,
        ];
    }
}
