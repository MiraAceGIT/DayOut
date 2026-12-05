<?php
declare(strict_types=1);

namespace App\Model\Route;

enum TravelMode: string
{
    case Transit = 'transit';
    case Walking = 'walking';
    case Cycling = 'cycling';
    case Driving = 'driving';
}
