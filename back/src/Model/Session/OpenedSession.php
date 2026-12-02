<?php
declare(strict_types=1);

namespace App\Model\Session;

/** Session tout juste ouverte : `token` part dans le cookie (jamais dans le JSON), `session` dans la reponse. */
final readonly class OpenedSession
{
    public function __construct(
        public string $token,
        public SessionDto $session,
        public int $ttlSeconds,
    ) {
    }
}
