<?php
declare(strict_types=1);

namespace App\Model\Enums;

/** Valeurs de `registrations.status` (ENUM MariaDB). `attended` / `no_show` sont poses par le scan des QR codes. */
enum RegistrationStatus: string
{
    case Registered = 'registered';
    case Cancelled = 'cancelled';
    case Attended = 'attended';
    case NoShow = 'no_show';
}
