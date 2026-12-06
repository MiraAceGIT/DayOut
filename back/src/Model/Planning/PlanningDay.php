<?php
declare(strict_types=1);

namespace App\Model\Planning;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;

/** Journee d'un planning, de minuit a minuit heure de Paris : les evenements sont en Ile-de-France. */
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

    /** Un evenement de plusieurs jours compte pour chacun de ses jours. */
    public function overlaps(string $startAt, string $endAt): bool
    {
        return new DateTimeImmutable($startAt) < $this->end && new DateTimeImmutable($endAt) > $this->start;
    }
}
