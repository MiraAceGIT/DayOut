<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use App\Model\Event\EventRecord;
use App\Shared\DateFormatter;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Periode ou les entrees se valident : du debut du jour J (heure de Paris) jusqu'a la fin de l'evenement.
 * Apres la fin, les inscrits non scannes passent absents (AttendanceClosureService) : les deux bornes coincident.
 */
final readonly class CheckInWindow
{
    public function __construct(public DateTimeImmutable $opensAt, public DateTimeImmutable $closesAt)
    {
    }

    public static function of(EventRecord $event): self
    {
        $utc = new DateTimeZone('UTC');
        $startAt = new DateTimeImmutable($event->startAt, $utc);

        return new self(
            $startAt->setTimezone(new DateTimeZone(DateFormatter::TIMEZONE))->setTime(0, 0)->setTimezone($utc),
            new DateTimeImmutable($event->endAt, $utc),
        );
    }

    public function isOpenAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->opensAt && $now < $this->closesAt;
    }
}
