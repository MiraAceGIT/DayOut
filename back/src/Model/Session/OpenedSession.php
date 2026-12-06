<?php
declare(strict_types=1);

namespace App\Model\Session;

final readonly class OpenedSession
{
    public function __construct(
        public string $token,
        public SessionDto $session,
        public int $ttlSeconds,
    ) {
    }
}
