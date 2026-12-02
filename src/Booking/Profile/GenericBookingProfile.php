<?php
declare(strict_types=1);

namespace App\Booking\Profile;

final class GenericBookingProfile implements BookingProfileInterface
{
    public function getCode(): string
    {
        return 'generic';
    }

    public function getLabel(): string
    {
        return 'Reservas genéricas';
    }

    public function getCapabilities(): array
    {
        return [
            'services_catalog' => true,
            'appointments' => true,
            'availability_lookup' => true,
            'calendar_projection' => true,
            'public_booking' => true,
            'resources' => false,
            'resource_groups' => false,
            'resource_layouts' => false,
            'advanced_reports' => false,
            'party_size' => false,
            'waitlist' => false,
            'turns' => false,
            'zones' => false,
            'floor_plan' => false,
            'asset_assignment' => false,
            'vehicle_context' => false,
            'room_stay' => false,
        ];
    }

    public function getUiConfig(): array
    {
        return [
            'mode' => 'generic',
            'primary_views' => ['calendar', 'appointments', 'services'],
            'supports_diary' => false,
            'supports_floor_plan' => false,
            'supports_reports' => false,
        ];
    }
}
