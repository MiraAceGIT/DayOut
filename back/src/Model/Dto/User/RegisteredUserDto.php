<?php
declare(strict_types=1);

namespace App\Model\Dto\User;

use App\Model\Enums\CreatorStatus;
use App\Model\Enums\Role;
use JsonSerializable;

/** Sans `id` : la meme reponse sert aux adresses deja prises et aux robots (anti-enumeration). */
final readonly class RegisteredUserDto implements JsonSerializable
{
    public function __construct(
        public string $email,
        public string $firstName,
        public Role $role,
        public CreatorStatus $creatorStatus,
        public bool $emailVerified,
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
