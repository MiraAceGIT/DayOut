<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Request;
use App\Model\Session\LoginDto;

/**
 * Echecs par compte (adresse e-mail), pas par client : deviner le mot de passe d'un etudiant en changeant d'IP ne
 * sert a rien. Partage par POST /v1/sessions et POST /v1/verification-links.
 */
final class LoginRateLimit extends LoginFailureRateLimit
{
    protected const BUCKET = 'login_failure';

    protected function maxHits(): int
    {
        return $this->config->rateLimitLoginFailuresPerAccount;
    }

    /** Meme compte que LoginDto ; sans e-mail, le client (la requete sera refusee en 422). */
    protected function key(Request $request): string
    {
        $email = $request->json()['email'] ?? null;
        $normalized = is_string($email) ? LoginDto::normalizeEmail($email) : '';
        return $normalized !== '' ? 'email:' . $normalized : parent::key($request);
    }
}
