<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\Invariant;
use App\Model\User\CreatorStatus;
use App\Model\User\Role;
use JsonSerializable;

final readonly class ProfileDto implements JsonSerializable
{
    /** @param list<string> $interests */
    public function __construct(
        public string $id,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $avatarUrl,
        public ?string $pendingEmail,
        public Role $role,
        public CreatorStatus $creatorStatus,
        public ?ProfileSchoolDto $school,
        public array $interests,
        public int $searchRadiusKm,
    ) {
        Invariant::check($this, [
            'id'           => 'uuid',
            'firstName'    => 'required|string',
            'lastName'     => 'required|string',
            'email'        => 'required|string',
            'avatarUrl'    => 'nullable|filled|string',
            'pendingEmail' => 'nullable|filled|string',
        ]);
    }

    /**
     * @return array{id: string, firstName: string, lastName: string, email: string, avatarUrl: ?string, pendingEmail: ?string, role: string,
     *               creatorStatus: string, school: ?ProfileSchoolDto, interests: list<string>, searchRadiusKm: int}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'email' => $this->email,
            'avatarUrl' => $this->avatarUrl,
            'pendingEmail' => $this->pendingEmail,
            'role' => $this->role->value,
            'creatorStatus' => $this->creatorStatus->value,
            'school' => $this->school,
            'interests' => $this->interests,
            'searchRadiusKm' => $this->searchRadiusKm,
        ];
    }
}
