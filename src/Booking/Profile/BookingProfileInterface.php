<?php
declare(strict_types=1);

namespace App\Booking\Profile;

interface BookingProfileInterface
{
    public function getCode(): string;

    public function getLabel(): string;

    public function getCapabilities(): array;

    public function getUiConfig(): array;
}
