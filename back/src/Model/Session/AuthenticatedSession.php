<?php
declare(strict_types=1);

namespace App\Model\Session;

final readonly class AuthenticatedSession
{
    public function __construct(
        public string $userId,
        public SessionDto $session,
    ) {
    }
}
