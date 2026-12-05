<?php
declare(strict_types=1);

namespace App\Model\Route;

/** `train` regroupe RER, Transilien et trains. */
enum TransitMode: string
{
    case Metro = 'metro';
    case Train = 'train';
    case Tram = 'tram';
    case Bus = 'bus';
}
