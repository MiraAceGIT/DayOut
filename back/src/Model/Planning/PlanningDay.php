<?php
declare(strict_types=1);

namespace App\Model\Planning;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;

final readonly class PlanningDay
{
    public const TIMEZONE = 'Europe/Paris';

    private function __construct(
        public string $date,
        private DateTimeImmutable $start,
        private DateTimeImmutable $end,
    ) {
    }

    /** @param string $date YYYY-MM-DD, deja valide */
    public static function of(string $date): self
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone(self::TIMEZONE))
            ?: throw new LogicException("Invalid planning day: $date");
        return new self($date, $start, $start->modify('+1 day'));
    }

    public function overlaps(string $startAt, string $endAt): bool
    {
        return new DateTimeImmutable($startAt) < $this->end && new DateTimeImmutable($endAt) > $this->start;
    }
}
