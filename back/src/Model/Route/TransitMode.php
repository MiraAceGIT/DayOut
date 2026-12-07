<?php
declare(strict_types=1);

namespace App\Model\Route;

enum TransitMode: string
{
    case Metro = 'metro';
    case Train = 'train';
    case Tram = 'tram';
    case Bus = 'bus';
}
