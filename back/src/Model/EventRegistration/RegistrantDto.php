<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use JsonSerializable;

/** Un inscrit, vu par le createur de l'evenement : nom, prenom et ecole, jamais l'e-mail ni l'id du compte. */
final readonly class RegistrantDto implements JsonSerializable
{
    public const PRESENT = 'present';
    public const ABSENT = 'absent';

    /** @param self::PRESENT|self::ABSENT|null $presence null tant que la presence n'est pas relevee */
    public function __construct(
        public string $id,
        public string $firstName,
        public string $lastName,
        public ?string $school,
        public string $registeredAt,
        public ?string $presence,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'id'           => $this->id,
            'firstName'    => $this->firstName,
            'lastName'     => $this->lastName,
            'school'       => $this->school,
            'registeredAt' => $this->registeredAt,
            'presence'     => $this->presence,
        ];
    }
}
