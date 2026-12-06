<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\Validation\Invariant;
use JsonSerializable;

/** `csrfToken` : a renvoyer en X-CSRF-Token sur chaque ecriture ; le jeton de session reste dans le cookie httpOnly. */
final readonly class SessionDto implements JsonSerializable
{
    public function __construct(
        public SessionUserDto $user,
        public string $csrfToken,
        public string $expiresAt,
    ) {
        Invariant::check($this, ['csrfToken' => 'required|string', 'expiresAt' => 'datetime']);
    }

    /** @return array{user: SessionUserDto, csrfToken: string, expiresAt: string} */
    public function jsonSerialize(): array
    {
        return ['user' => $this->user, 'csrfToken' => $this->csrfToken, 'expiresAt' => $this->expiresAt];
    }
}
