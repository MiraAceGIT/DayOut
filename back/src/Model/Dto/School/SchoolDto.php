<?php
declare(strict_types=1);

namespace App\Model\Dto\School;

use JsonSerializable;

/** Ecole active : `emailDomain` permet au formulaire d'inscription de verifier l'adresse saisie. */
final readonly class SchoolDto implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $shortName,
        public string $emailDomain,
        public ?string $city,
    ) {
    }

    /** @return array{id: int, name: string, shortName: ?string, emailDomain: string, city: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'shortName' => $this->shortName,
            'emailDomain' => $this->emailDomain,
            'city' => $this->city,
        ];
    }
}
