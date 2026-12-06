<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Model\Event\EventDto;
use App\Model\Event\EventStatus;
use App\Model\Route\GeoPoint;
use App\Model\Route\TravelMode;
use App\Model\Route\TravelTime\TravelTimer;
use DateTimeImmutable;

/** Deroule de la journee : ordre des evenements, trajets entre deux evenements consecutifs et conflits d'horaire. */
final class PlanningSchedule
{
    /**
     * @param list<EventDto> $events
     * @return list<EventDto>
     */
    public static function chronological(array $events): array
    {
        usort($events, static fn (EventDto $a, EventDto $b): int => [self::time($a->startAt), self::time($a->endAt), $a->id]
            <=> [self::time($b->startAt), self::time($b->endAt), $b->id]);
        return $events;
    }

    /**
     * Un evenement annule ne compte pas : on va directement du precedent au suivant.
     * @param list<EventDto> $events ordre chronologique
     * @return list<PlanningLegDto>
     */
    public static function legs(array $events, TravelMode $mode, TravelTimer $timer): array
    {
        $active = array_values(array_filter($events, static fn (EventDto $e): bool => $e->status !== EventStatus::Cancelled->value));
        $legs = [];
        for ($i = 1, $n = count($active); $i < $n; $i++) {
            $legs[] = self::leg($active[$i - 1], $active[$i], $mode, $timer);
        }
        return $legs;
    }

    private static function leg(EventDto $from, EventDto $to, TravelMode $mode, TravelTimer $timer): PlanningLegDto
    {
        $gap = self::time($to->startAt) - self::time($from->endAt);
        $origin = self::place($from);
        $destination = self::place($to);
        // Chevauchement : le conflit est certain, inutile de payer un calcul d'itineraire.
        $travel = $gap >= 0 && $origin !== null && $destination !== null
            ? $timer->travelTime($mode, $origin, $destination, $to->startAt)
            : null;

        return new PlanningLegDto($from->id, $to->id, $gap, $travel, LegStatus::of($gap, $travel?->durationSeconds));
    }

    private static function place(EventDto $event): ?GeoPoint
    {
        return $event->latitude === null || $event->longitude === null ? null : new GeoPoint($event->latitude, $event->longitude);
    }

    private static function time(string $iso): int
    {
        return (new DateTimeImmutable($iso))->getTimestamp();
    }
}
