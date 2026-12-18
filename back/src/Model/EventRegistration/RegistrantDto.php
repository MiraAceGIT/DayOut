<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use JsonSerializable;

/** Un inscrit, vu par le createur de l'evenement : nom, prenom et ecole, jamais l'e-mail ni l'id du compte. */
final readonly class RegistrantDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $firstName,
        public string $lastName,
        public ?string $school,
        public string $status,
        public string $registeredAt,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'id'           => $this->id,
            'firstName'    => $this->firstName,
            'lastName'     => $this->lastName,
            'school'       => $this->school,
            'status'       => $this->status,
            'registeredAt' => $this->registeredAt,
        ];
    }
}
