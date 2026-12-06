<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

/** Valeurs de registrations.status. */
enum EventRegistrationStatus: string
{
    case Registered = 'registered';
    case Cancelled = 'cancelled';
    case Attended = 'attended';
    case NoShow = 'no_show';

    public function isActive(): bool
    {
        return $this !== self::Cancelled;
    }
}
