<?php
declare(strict_types=1);

namespace Tests\Unit\Model\EventRegistration\Reliability;

use App\Model\EventRegistration\Reliability\AttendanceEventKind;
use App\Model\EventRegistration\Reliability\ReliabilityDomainService;
use App\Model\EventRegistration\Reliability\ReliabilityLevel;
use App\Model\EventRegistration\Reliability\ReliabilityRules;
use DateTimeImmutable;
use LogicException;
use Tests\TestCase;

final class ReliabilityDomainServiceTest extends TestCase
{
    /**
     * Rejoue une suite d'evenements depuis un compte neuf, comme le fera le recalcul.
     * @param list<AttendanceEventKind> $kinds
     * @return list<array{int, ReliabilityLevel}> score et niveau apres chaque evenement
     */
    private static function replay(array $kinds): array
    {
        $score = ReliabilityRules::START_SCORE;
        $pastEvents = 0;
        $steps = [];
        foreach ($kinds as $i => $kind) {
            $score = ReliabilityDomainService::apply($score, ReliabilityDomainService::delta($kind, $i === 0));
            if ($kind !== AttendanceEventKind::CancelledLate) {
                $pastEvents++;
            }
            $steps[] = [$score, ReliabilityDomainService::level($score, $pastEvents)];
        }
        return $steps;
    }

    public function testEachScoreGivesItsLevelOnceTheNewcomerPeriodIsOver(): void
    {
        $levels = [
            100 => ReliabilityLevel::Exemplary, 75 => ReliabilityLevel::Exemplary,
            74 => ReliabilityLevel::Reliable,   50 => ReliabilityLevel::Reliable,
            49 => ReliabilityLevel::Irregular,  30 => ReliabilityLevel::Irregular,
            29 => ReliabilityLevel::Paused,     0 => ReliabilityLevel::Paused,
        ];
        foreach ($levels as $score => $level) {
            $this->assertSame($level, ReliabilityDomainService::level($score, 3), "score $score");
        }
    }

    public function testANewcomerStaysNewcomerForThreeEventsUnlessHeFallsUnderFifty(): void
    {
        $this->assertSame(ReliabilityLevel::Newcomer, ReliabilityDomainService::level(60, 0));
        $this->assertSame(ReliabilityLevel::Newcomer, ReliabilityDomainService::level(70, 2));
        $this->assertSame(ReliabilityLevel::Reliable, ReliabilityDomainService::level(70, 3));
        $this->assertSame(ReliabilityLevel::Irregular, ReliabilityDomainService::level(45, 1));
        $this->assertSame(ReliabilityLevel::Paused, ReliabilityDomainService::level(15, 2));
    }

    public function testPresenceAbsenceAndLateCancellationFollowTheScale(): void
    {
        $this->assertSame(5, ReliabilityDomainService::delta(AttendanceEventKind::Attended, false));
        $this->assertSame(-15, ReliabilityDomainService::delta(AttendanceEventKind::NoShow, false));
        $this->assertSame(-5, ReliabilityDomainService::delta(AttendanceEventKind::CancelledLate, false));
        $this->assertThrows(LogicException::class, fn () => ReliabilityDomainService::delta(AttendanceEventKind::Corrected, false));
    }

    public function testTheJokerOnlyErasesAnAbsence(): void
    {
        $this->assertSame(0, ReliabilityDomainService::delta(AttendanceEventKind::NoShow, true));
        $this->assertSame(-5, ReliabilityDomainService::delta(AttendanceEventKind::CancelledLate, true));
        $this->assertSame(5, ReliabilityDomainService::delta(AttendanceEventKind::Attended, true));
    }

    public function testASchoolYearStartsOnTheFirstOfSeptember(): void
    {
        $year = static fn (string $at): array => array_map(
            static fn (DateTimeImmutable $d): string => $d->format('Y-m-d H:i'),
            ReliabilityDomainService::schoolYear(new DateTimeImmutable($at)),
        );

        $this->assertSame(['2026-09-01 00:00', '2027-09-01 00:00'], $year('2026-09-01T00:00:00+00:00'));
        $this->assertSame(['2026-09-01 00:00', '2027-09-01 00:00'], $year('2027-08-31T23:59:00+00:00'));
        $this->assertSame(['2025-09-01 00:00', '2026-09-01 00:00'], $year('2026-08-31T22:00:00+00:00'));
        $this->assertSame(['2026-09-01 00:00', '2027-09-01 00:00'], $year('2026-12-18T10:00:00+01:00'));
    }

    public function testACorrectionGivesBackTheLostPointsPlusAPresence(): void
    {
        $this->assertSame(20, ReliabilityDomainService::correctionDelta(-15));
        $this->assertSame(5, ReliabilityDomainService::correctionDelta(0)); // absence couverte par le joker
    }

    public function testTheScoreStaysBetweenZeroAndAHundred(): void
    {
        $this->assertSame(100, ReliabilityDomainService::apply(98, 5));
        $this->assertSame(0, ReliabilityDomainService::apply(10, -15));
        $this->assertSame(45, ReliabilityDomainService::apply(60, -15));
    }

    public function testAPauseStartsUnderThirtyAndLastsSevenDays(): void
    {
        $this->assertFalse(ReliabilityDomainService::isPauseScore(30));
        $this->assertTrue(ReliabilityDomainService::isPauseScore(29));
        $this->assertFalse(
            ReliabilityDomainService::isPauseScore(ReliabilityDomainService::apply(ReliabilityRules::SCORE_AFTER_PAUSE, ReliabilityRules::ABSENCE)),
            'after a pause (45), one absence is not enough to be paused again',
        );
        $this->assertSame(
            '2030-01-17T20:00:00+00:00',
            ReliabilityDomainService::pausedUntil(new DateTimeImmutable('2030-01-10T20:00:00+00:00'))->format(DATE_ATOM),
        );
    }

    public function testUnregisteringLessThanADayBeforeTheStartIsLate(): void
    {
        $start = new DateTimeImmutable('2030-01-12T18:00:00+00:00');

        $this->assertFalse(ReliabilityDomainService::isLateCancellation($start, new DateTimeImmutable('2030-01-11T17:00:00+00:00')));
        $this->assertFalse(ReliabilityDomainService::isLateCancellation($start, new DateTimeImmutable('2030-01-11T18:00:00+00:00')));
        $this->assertTrue(ReliabilityDomainService::isLateCancellation($start, new DateTimeImmutable('2030-01-11T18:00:01+00:00')));
    }

    public function testANewcomerWhoMissesEverythingIsPausedAtTheFourthAbsence(): void
    {
        $absent = AttendanceEventKind::NoShow;

        $this->assertSame([
            [60, ReliabilityLevel::Newcomer],
            [45, ReliabilityLevel::Irregular],
            [30, ReliabilityLevel::Irregular],
            [15, ReliabilityLevel::Paused],
        ], self::replay([$absent, $absent, $absent, $absent]));
    }

    public function testAnExemplaryMemberIsPausedAtTheFourthAbsenceInARow(): void
    {
        $present = AttendanceEventKind::Attended;
        $absent = AttendanceEventKind::NoShow;

        $steps = self::replay([$present, $present, $present, $absent, $absent, $absent, $absent]);

        $this->assertSame([75, ReliabilityLevel::Exemplary], $steps[2]);
        $this->assertSame([[60, ReliabilityLevel::Reliable], [45, ReliabilityLevel::Irregular],
            [30, ReliabilityLevel::Irregular], [15, ReliabilityLevel::Paused]], array_slice($steps, 3));
    }
}
