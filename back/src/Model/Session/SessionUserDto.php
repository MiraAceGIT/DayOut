<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\Validation\Invariant;
use App\Model\User\CreatorStatus;
use App\Model\User\Role;
use JsonSerializable;

/** Compte connecte tel que le front l'affiche : identifiant public (UUID), ni e-mail ni donnee sensible. */
final readonly class SessionUserDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $firstName,
        public Role $role,
        public CreatorStatus $creatorStatus,
        public ?SessionSchoolDto $school = null,
    ) {
        Invariant::check($this, ['id' => 'uuid', 'firstName' => 'required|string']);
    }

    /** @return array{id: string, firstName: string, role: string, creatorStatus: string, school: ?SessionSchoolDto} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'firstName' => $this->firstName,
            'role' => $this->role->value,
            'creatorStatus' => $this->creatorStatus->value,
            'school' => $this->school,
        ];
    }
}
