<?php
declare(strict_types=1);

namespace App\Model\School;

use JsonSerializable;

final readonly class SchoolDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $shortName,
        public string $emailDomain,
        public ?string $city,
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {
    }

    /** @return array{id: string, name: string, shortName: ?string, emailDomain: string, city: ?string, latitude: ?float, longitude: ?float} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'shortName' => $this->shortName,
            'emailDomain' => $this->emailDomain,
            'city' => $this->city,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
