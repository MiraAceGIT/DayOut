<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use JsonSerializable;

/** Ce que le membre voit de sa fiabilite : son niveau, son score (0 a 100) et la fin de sa suspension. */
final readonly class MyReliabilityDto implements JsonSerializable
{
    public function __construct(
        public ReliabilityLevel $level,
        public int $score,
        public ?string $pausedUntil,
    ) {
    }

    /** @return array{level: string, score: int, pausedUntil: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'level' => $this->level->value,
            'score' => $this->score,
            'pausedUntil' => $this->pausedUntil,
        ];
    }
}
