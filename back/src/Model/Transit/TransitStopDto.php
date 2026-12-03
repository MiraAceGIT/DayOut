<?php
declare(strict_types=1);

namespace App\Model\Transit;

use JsonSerializable;

final readonly class TransitStopDto implements JsonSerializable
{
    /** @param list<string> $lines */
    public function __construct(
        public string $name,
        public TransitMode $mode,
        public array $lines,
        public float $latitude,
        public float $longitude,
        public int $walkingDistanceMeters,
        public int $walkingMinutes,
    ) {
    }

    /** @param array<string, mixed> $data forme de jsonSerialize() (relue depuis le cache) */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['name'],
            TransitMode::from((string) $data['mode']),
            array_values(array_map('strval', (array) $data['lines'])),
            (float) $data['latitude'],
            (float) $data['longitude'],
            (int) $data['walkingDistanceMeters'],
            (int) $data['walkingMinutes'],
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'name'                  => $this->name,
            'mode'                  => $this->mode->value,
            'lines'                 => $this->lines,
            'latitude'              => $this->latitude,
            'longitude'             => $this->longitude,
            'walkingDistanceMeters' => $this->walkingDistanceMeters,
            'walkingMinutes'        => $this->walkingMinutes,
        ];
    }
}
