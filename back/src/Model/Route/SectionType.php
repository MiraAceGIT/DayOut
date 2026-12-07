<?php
declare(strict_types=1);

namespace App\Model\Route;

enum SectionType: string
{
    case Walk = 'walk';
    case Cycle = 'cycle';
    case Drive = 'drive';
    case Transit = 'transit';
    case Transfer = 'transfer';
    case Wait = 'wait';

    public static function forStreet(TravelMode $mode): self
    {
        return match ($mode) {
            TravelMode::Cycling => self::Cycle,
            TravelMode::Driving => self::Drive,
            TravelMode::Walking, TravelMode::Transit => self::Walk,
        };
    }
}
