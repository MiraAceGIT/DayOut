<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

/** Echecs par client, tous comptes confondus : arrete un robot qui essaie un mot de passe courant sur des centaines d'adresses. */
final class LoginAttemptRateLimit extends LoginFailureRateLimit
{
    protected const BUCKET = 'login_failure_client';

    protected function maxHits(): int
    {
        return $this->config->rateLimitLoginFailuresPerClient;
    }
}
