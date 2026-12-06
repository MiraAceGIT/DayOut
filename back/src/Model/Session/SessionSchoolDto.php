<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\Validation\Invariant;
use App\Shared\Geo;
use JsonSerializable;

/**
 * Ecole de l'utilisateur pour la session : nom court et coordonnees pour le depart des itineraires.
 * @see SessionUserDto::$school
 */
final readonly class SessionSchoolDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $shortName,
        public ?float $latitude,
        public ?float $longitude,
    ) {
        Invariant::check($this, ['id' => 'uuid', 'shortName' => 'required|string', 'latitude' => 'nullable|' . Geo::LATITUDE_RULE, 'longitude' => 'nullable|' . Geo::LONGITUDE_RULE]);
    }

    /** @return array{id: string, shortName: string, latitude: ?float, longitude: ?float} */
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
