<?php
declare(strict_types=1);

namespace App\Model\Route\TravelTime;

use App\Core\Validation\Invariant;
use App\Model\Route\TravelMode;
use JsonSerializable;

final readonly class TravelTime implements JsonSerializable
{
    /** @param list<array{float, float}> $path [latitude, longitude], vide pour une estimation */
    public function __construct(
        public TravelMode $mode,
        public int $durationSeconds,
        public int $distanceMeters,
        public TravelSource $source,
        public array $path = [],
    ) {
        Invariant::check($this, ['durationSeconds' => 'int|min:0', 'distanceMeters' => 'int|min:0']);
        Invariant::path($this, 'path', $path);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'mode'            => $this->mode->value,
            'durationSeconds' => $this->durationSeconds,
            'distanceMeters'  => $this->distanceMeters,
            'source'          => $this->source->value,
            'path'            => $this->path,
        ];
    }
}
