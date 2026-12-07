<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Validation\Invariant;
use App\Model\Route\TravelMode;
use JsonSerializable;

final readonly class PlanningSummaryDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $name,
        public string $day,
        public TravelMode $travelMode,
        public int $eventCount,
    ) {
        Invariant::check($this, [
            'id'         => 'uuid',
            'name'       => PlanningCreateDto::NAME_RULE,
            'day'        => 'date',
            'eventCount' => 'int|min:0',
        ]);
    }

    /** @return array{id: string, name: string, day: string, travelMode: string, eventCount: int} */
    public function jsonSerialize(): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'day'        => $this->day,
            'travelMode' => $this->travelMode->value,
            'eventCount' => $this->eventCount,
        ];
    }
}
