<?php
declare(strict_types=1);

namespace App\Model\Session;

/** Session valable : l'id interne du compte (droits, services) et ce que l'API renvoie (id public). */
final readonly class AuthenticatedSession
{
    public function __construct(
        public int $userId,
        public SessionDto $session,
    ) {
    }
}
