<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Validation\Invariant;
use App\Model\Route\TravelTime\TravelTime;
use JsonSerializable;

/** Trajet entre deux evenements consecutifs du planning. */
final readonly class PlanningLegDto implements JsonSerializable
{
    public function __construct(
        public string $fromEventId,
        public string $toEventId,
        public int $gapSeconds,
        public ?TravelTime $travel,
        public LegStatus $status,
    ) {
        Invariant::check($this, ['fromEventId' => 'uuid', 'toEventId' => 'uuid']);
        Invariant::that($this, $fromEventId !== $toEventId, 'toEventId', 'Must differ from fromEventId');
        Invariant::that($this, ($travel === null) === in_array($status, [LegStatus::Overlap, LegStatus::Unknown], true),
            'travel', 'Must be computed unless the events overlap or a place is unknown');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'fromEventId'   => $this->fromEventId,
            'toEventId'     => $this->toEventId,
            'gapSeconds'    => $this->gapSeconds,
            'travel'        => $this->travel,
            'marginSeconds' => $this->travel === null ? null : $this->gapSeconds - $this->travel->durationSeconds,
            'status'        => $this->status->value,
            'conflict'      => $this->status->isConflict(),
        ];
    }
}
