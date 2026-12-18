<?php
declare(strict_types=1);

namespace App\Model\Weather;

/** Ce que la page peut afficher pour la meteo d'un evenement. */
enum WeatherStatus: string
{
    case Forecast = 'forecast';
    /** Trop loin : la prevision arrivera a partir de availableFrom. */
    case TooFar = 'too_far';
    case Past = 'past';
    case NoLocation = 'no_location';
}
