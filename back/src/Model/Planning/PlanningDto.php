<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Validation\Invariant;
use App\Model\Event\EventDto;
use App\Model\Route\TravelMode;
use JsonSerializable;

final readonly class PlanningDto implements JsonSerializable
{
    /**
     * @param list<EventDto> $events ordre chronologique
     * @param list<PlanningLegDto> $legs un trajet entre deux evenements non annules consecutifs, estime a vol d'oiseau
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $day,
        public TravelMode $travelMode,
        public array $events,
        public array $legs,
    ) {
        Invariant::check($this, ['id' => 'uuid', 'name' => PlanningCreateDto::NAME_RULE, 'day' => 'date']);
        Invariant::listOf($this, 'events', $events, EventDto::class);
        Invariant::listOf($this, 'legs', $legs, PlanningLegDto::class);
        Invariant::that($this, count($legs) < max(1, count($events)), 'legs', 'At most one leg between two consecutive events');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'day'        => $this->day,
            'travelMode' => $this->travelMode->value,
            'events'     => $this->events,
            'legs'       => $this->legs,
        ];
    }
}
