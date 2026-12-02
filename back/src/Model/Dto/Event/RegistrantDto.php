<?php
declare(strict_types=1);

namespace App\Model\Dto\Event;

use JsonSerializable;

/** Une ligne du suivi des inscrits : nom, prenom et ecole, jamais l'e-mail ni l'identifiant de l'etudiant. */
final readonly class RegistrantDto implements JsonSerializable
{
    public const PRESENT = 'present';
    public const ABSENT = 'absent';

    /** @param self::PRESENT|self::ABSENT|null $presence null avant la fin de l'event et pour un event payant */
    public function __construct(
        public string $lastName,
        public string $firstName,
        public ?string $school,
        public string $registeredAt,
        public ?string $presence,
    ) {
    }

    /** @return array{last_name: string, first_name: string, school: ?string, registered_at: string, presence: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'last_name'     => $this->lastName,
            'first_name'    => $this->firstName,
            'school'        => $this->school,
            'registered_at' => $this->registeredAt,
            'presence'      => $this->presence,
        ];
    }
}
