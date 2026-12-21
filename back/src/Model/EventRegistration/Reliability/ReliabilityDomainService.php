<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;

/** Regles du score de fiabilite, sans base de donnees : bareme, niveaux, joker, pause. */
final class ReliabilityDomainService
{
    /** @param int $pastEvents presences et absences deja comptees */
    public static function level(int $score, int $pastEvents): ReliabilityLevel
    {
        if (self::isPauseScore($score)) {
            return ReliabilityLevel::Paused;
        }
        if ($score < ReliabilityRules::RELIABLE_MIN) {
            return ReliabilityLevel::Irregular;
        }
        if ($pastEvents < ReliabilityRules::NEWCOMER_EVENTS) {
            return ReliabilityLevel::Newcomer;
        }
        return $score >= ReliabilityRules::EXEMPLARY_MIN ? ReliabilityLevel::Exemplary : ReliabilityLevel::Reliable;
    }

    /**
     * Points d'une presence, d'une absence ou d'une desinscription tardive.
     * Joker : une absence couverte par le joker ne coute rien ; il ne couvre ni les presences ni les desinscriptions.
     */
    public static function delta(AttendanceEventKind $kind, bool $joker = false): int
    {
        return match ($kind) {
            AttendanceEventKind::Attended      => ReliabilityRules::PRESENCE,
            AttendanceEventKind::NoShow        => $joker ? 0 : ReliabilityRules::ABSENCE,
            AttendanceEventKind::CancelledLate => ReliabilityRules::LATE_CANCELLATION,
            default => throw new LogicException("No fixed points for {$kind->value}"),
        };
    }

    /**
     * Annee scolaire d'un evenement, pour le joker : du 1er septembre (inclus) au 1er septembre suivant (exclu), UTC.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    public static function schoolYear(DateTimeImmutable $at): array
    {
        $utc = $at->setTimezone(new DateTimeZone('UTC'));
        $year = (int) $utc->format('Y');
        if ((int) $utc->format('n') < ReliabilityRules::SCHOOL_YEAR_START_MONTH) {
            $year--;
        }
        $start = new DateTimeImmutable(sprintf('%d-%02d-01 00:00:00', $year, ReliabilityRules::SCHOOL_YEAR_START_MONTH),
            new DateTimeZone('UTC'));

        return [$start, $start->modify('+1 year')];
    }

    /** Une absence corrigee devient une presence : on rend les points perdus et on ajoute ceux d'une presence. */
    public static function correctionDelta(int $absenceDelta): int
    {
        return ReliabilityRules::PRESENCE - $absenceDelta;
    }

    /** Le score reste entre 0 et 100. */
    public static function apply(int $score, int $delta): int
    {
        return max(ReliabilityRules::MIN_SCORE, min(ReliabilityRules::MAX_SCORE, $score + $delta));
    }

    public static function isPauseScore(int $score): bool
    {
        return $score < ReliabilityRules::IRREGULAR_MIN;
    }

    public static function pausedUntil(DateTimeImmutable $from): DateTimeImmutable
    {
        return $from->modify('+' . ReliabilityRules::PAUSE_DAYS . ' days');
    }

    /** Moins de 24 h avant le debut : la desinscription coute des points. */
    public static function isLateCancellation(DateTimeImmutable $startAt, DateTimeImmutable $now): bool
    {
        return $now > $startAt->modify('-' . ReliabilityRules::LATE_CANCELLATION_HOURS . ' hours');
    }

}
