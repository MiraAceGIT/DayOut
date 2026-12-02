<?php
declare(strict_types=1);

namespace App\Model\Dto\User;

use App\Model\Enums\CreatorStatus;
use App\Model\Enums\Role;
use JsonSerializable;

/**
 * Reponse de POST /v1/users : le compte cree, pas encore confirme. Sans `id` : la meme reponse est renvoyee pour une
 * adresse qui a deja un compte et pour un robot (piege), un identifiant les distinguerait (et l'auto-increment
 * revelerait le nombre de comptes).
 */
final readonly class RegisteredUserDto implements JsonSerializable
{
    public function __construct(
        public string $email,
        public string $firstName,
        public Role $role,
        public CreatorStatus $creatorStatus,
        public bool $emailVerified,
        // Lien de confirmation, seulement en mode demo (MAIL_DEMO=true) ; sinon null.
        public ?string $demoConfirmationUrl = null,
    ) {
    }

    /** @return array{email: string, firstName: string, role: string, creatorStatus: string,
     *  emailVerified: bool, demoConfirmationUrl: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'email' => $this->email,
            'firstName' => $this->firstName,
            'role' => $this->role->value,
            'creatorStatus' => $this->creatorStatus->value,
            'emailVerified' => $this->emailVerified,
            'demoConfirmationUrl' => $this->demoConfirmationUrl,
        ];
    }
}
