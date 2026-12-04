<?php
declare(strict_types=1);

namespace App\Model\Session;

/** Session valable : l'id du compte (UUID) et ce que l'API renvoie. */
final readonly class AuthenticatedSession
{
    public function __construct(
        public string $userId,
        public SessionDto $session,
    ) {
    }
}
