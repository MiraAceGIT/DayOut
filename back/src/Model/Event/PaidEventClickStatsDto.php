<?php
declare(strict_types=1);

namespace App\Model\Event;

use JsonSerializable;

final readonly class PaidEventClickStatsDto implements JsonSerializable
{
    public const WEIGHT_PER_CLICK = 0.5;

    public function __construct(
        public string $eventId,
        public int $uniqueClicks,
        public float $participationsEstimees,
        public bool $recordedNow,
    ) {
    }

    public static function fromClicks(string $eventId, int $uniqueClicks, bool $recordedNow = false): self
    {
        $estimated = round($uniqueClicks * self::WEIGHT_PER_CLICK, 1);

        return new self(
            eventId: $eventId,
            uniqueClicks: $uniqueClicks,
            participationsEstimees: $estimated,
            recordedNow: $recordedNow,
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'eventId'                => $this->eventId,
            'uniqueClicks'           => $this->uniqueClicks,
            'participationsEstimees' => $this->participationsEstimees,
            'recordedNow'            => $this->recordedNow,
        ];
    }
}
