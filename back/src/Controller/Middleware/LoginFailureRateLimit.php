<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;
use App\Core\Response;

/**
 * Routes qui verifient un mot de passe (connexion, renvoi du lien) : seuls les echecs comptent, sur 15 minutes
 * (ticket SCRUM-42 : 5 essais / 15 min). Une connexion reussie ne consomme rien.
 */
abstract class LoginFailureRateLimit extends RateLimit
{
    protected const WINDOW_SECONDS = 900;

    protected function keepsHit(?Response $response): bool
    {
        return $response === null || $response->status >= 400;
    }
}
