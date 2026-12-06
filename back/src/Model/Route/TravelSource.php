<?php
declare(strict_types=1);

namespace App\Model\Route;

enum TravelSource: string
{
    case Routing = 'routing';
    case Estimate = 'estimate';
}
