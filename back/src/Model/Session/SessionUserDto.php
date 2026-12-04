<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Model\Creator\CreatorStatus;
use App\Model\User\Role;
use JsonSerializable;

/**
 * Ecole de l'utilisateur pour la session : nom court et coordonnees pour le depart des itineraires.
 * @see SessionUserDto::$school
 */
final readonly class SessionSchoolDto implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $shortName,
        public ?float $latitude,
        public ?float $longitude,
    ) {
    }

    /** @return array{id: int, shortName: string, latitude: ?float, longitude: ?float} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'shortName' => $this->shortName,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}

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
