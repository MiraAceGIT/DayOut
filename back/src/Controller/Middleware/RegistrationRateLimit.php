<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

/**
 * POST /v1/users : inscriptions reussies par client et par heure (RATE_LIMIT_REGISTRATIONS_PER_HOUR, 5 par defaut).
 * Chaque inscription envoie un mail : sans limite, un robot pourrait inonder des boites mail d'ecole. Un formulaire
 * refuse ne compte pas ici (voir RegistrationAttemptRateLimit). Une adresse qui a deja un compte repond aussi 201
 * (anti-enumeration) et compte donc ; son mail « compte existant » est en plus limite a un par adresse et par heure.
 */
final class RegistrationRateLimit extends RateLimit
{
    protected const BUCKET = 'registration';

    protected const COUNT_ONLY_SUCCESS = true;

    protected function maxHits(): int
    {
        return $this->config->rateLimitRegistrations;
    }
}
