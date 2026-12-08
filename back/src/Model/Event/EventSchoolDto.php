<?php
declare(strict_types=1);

namespace App\Model\Event;

use JsonSerializable;

/**
 * Ecole a laquelle un evenement est reserve : le front l'affiche et la compare a l'ecole du compte connecte.
 * @see EventDto::$schoolRestricted (null : ouvert a toutes les ecoles)
 */
final readonly class EventSchoolDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $shortName,
    ) {
    }

    /** @return array{id: string, shortName: string} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'shortName' => $this->shortName,
        ];
    }
}
