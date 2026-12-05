<?php
declare(strict_types=1);

namespace App\Model\Transit;

use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;

final readonly class JourneyDto implements JsonSerializable
{
    /** @param list<JourneySectionDto> $sections */
    public function __construct(
        public int $durationSeconds,
        public DateTimeImmutable $departureAt,
        public DateTimeImmutable $arrivalAt,
        public int $transfers,
        public array $sections,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'durationSeconds' => $this->durationSeconds,
            'departureAt'     => $this->departureAt->format(DateTimeInterface::ATOM),
            'arrivalAt'       => $this->arrivalAt->format(DateTimeInterface::ATOM),
            'transfers'       => $this->transfers,
            'sections'        => $this->sections,
        ];
    }
}
