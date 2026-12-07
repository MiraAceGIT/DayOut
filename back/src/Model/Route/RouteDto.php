<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\Validation\Invariant;
use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;

final readonly class RouteDto implements JsonSerializable
{
    /** @param list<RouteSectionDto> $sections */
    public function __construct(
        public TravelMode $mode,
        public int $durationSeconds,
        public ?int $distanceMeters,
        public DateTimeImmutable $departureAt,
        public DateTimeImmutable $arrivalAt,
        public int $transfers,
        public array $sections,
    ) {
        Invariant::check($this, ['durationSeconds' => 'int|min:0', 'distanceMeters' => 'nullable|int|min:0', 'transfers' => 'int|min:0']);
        Invariant::that($this, $arrivalAt >= $departureAt, 'arrivalAt', 'Must not be before departureAt');
        Invariant::listOf($this, 'sections', $sections, RouteSectionDto::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'mode'            => $this->mode->value,
            'durationSeconds' => $this->durationSeconds,
            'distanceMeters'  => $this->distanceMeters,
            'departureAt'     => $this->departureAt->format(DateTimeInterface::ATOM),
            'arrivalAt'       => $this->arrivalAt->format(DateTimeInterface::ATOM),
            'transfers'       => $this->transfers,
            'sections'        => $this->sections,
        ];
    }

    /** @param array<string, mixed> $data forme de jsonSerialize() (relue depuis le cache) */
    public static function fromArray(array $data): self
    {
        return new self(
            TravelMode::from((string) $data['mode']),
            (int) $data['durationSeconds'],
            isset($data['distanceMeters']) ? (int) $data['distanceMeters'] : null,
            new DateTimeImmutable((string) $data['departureAt']),
            new DateTimeImmutable((string) $data['arrivalAt']),
            (int) $data['transfers'],
            array_values(array_map(static fn (mixed $s): RouteSectionDto => RouteSectionDto::fromArray((array) $s), (array) $data['sections'])),
        );
    }
}
