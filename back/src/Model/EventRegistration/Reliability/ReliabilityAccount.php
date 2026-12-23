<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use DateTimeImmutable;

/** Score d'un membre et fin de sa pause eventuelle (colonnes de users). */
final readonly class ReliabilityAccount
{
    public function __construct(
        public int $score,
        public ?DateTimeImmutable $pausedUntil,
    ) {
    }

    public function isPausedAt(DateTimeImmutable $now): bool
    {
        return $this->pausedUntil !== null && $this->pausedUntil > $now;
    }
}
