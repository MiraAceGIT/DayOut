<?php
declare(strict_types=1);

namespace Tests\Unit\Model\EventRegistration\Attendance;

use App\Core\Validation\ValidationException;
use App\Model\Event\EventRecord;
use App\Model\Event\EventStatus;
use App\Model\EventRegistration\Attendance\CheckInCreateDto;
use App\Model\EventRegistration\Attendance\CheckInDomainService;
use App\Model\EventRegistration\Attendance\CheckInException;
use App\Model\EventRegistration\Attendance\CheckInToken;
use App\Model\EventRegistration\Attendance\CheckInWindow;
use App\Model\EventRegistration\EventRegistrationRecord;
use App\Model\EventRegistration\EventRegistrationStatus;
use DateTimeImmutable;
use Tests\Support\Ids;
use Tests\TestCase;

final class CheckInRulesTest extends TestCase
{
    private const TOKEN = '3f9a1c0b77de0a419b2ec5f04d18e6a3';

    private static function creator(): string
    {
        return Ids::of(2);
    }

    /** 12/01/2030 de 18 h a 22 h UTC, soit 19 h - 23 h a Paris. */
    private static function event(string $startAt = '2030-01-12 18:00:00', string $endAt = '2030-01-12 22:00:00'): EventRecord
    {
        return new EventRecord(
            id: Ids::of(5), creatorId: self::creator(), status: EventStatus::Published,
            startAt: $startAt, endAt: $endAt, isPaid: false, priceCents: 0, registeredCount: 1,
        );
    }

    private static function at(string $utc): DateTimeImmutable
    {
        return new DateTimeImmutable($utc . '+00:00');
    }

    private static function registration(EventRegistrationStatus $status): EventRegistrationRecord
    {
        return new EventRegistrationRecord(Ids::of(7), Ids::of(5), Ids::of(9), $status, '2030-01-01T00:00:00+00:00', self::TOKEN);
    }

    private function refused(string $code, callable $check): CheckInException
    {
        $e = $this->assertThrows(CheckInException::class, $check);
        $this->assertSame($code, $e->errorCode);
        return $e;
    }

    public function testTheWindowOpensAtMidnightInParisAndClosesWhenTheEventEnds(): void
    {
        $window = CheckInWindow::of(self::event());

        // Minuit a Paris en hiver = 23 h UTC la veille.
        $this->assertSame(['2030-01-11T23:00:00+00:00', '2030-01-12T22:00:00+00:00'],
            [$window->opensAt->format(DATE_ATOM), $window->closesAt->format(DATE_ATOM)]);
        $this->assertFalse($window->isOpenAt(self::at('2030-01-11 22:59:59')), 'day before');
        $this->assertTrue($window->isOpenAt(self::at('2030-01-11 23:00:00')), 'midnight in Paris');
        $this->assertTrue($window->isOpenAt(self::at('2030-01-12 21:59:59')), 'last second');
        $this->assertFalse($window->isOpenAt(self::at('2030-01-12 22:00:00')), 'ended');
    }

    public function testAnEventOverSeveralDaysStaysOpenUntilItsEnd(): void
    {
        $window = CheckInWindow::of(self::event('2030-07-10 08:00:00', '2030-07-12 20:00:00'));

        // Heure d'ete : minuit a Paris = 22 h UTC.
        $this->assertSame('2030-07-09T22:00:00+00:00', $window->opensAt->format(DATE_ATOM));
        $this->assertTrue($window->isOpenAt(self::at('2030-07-11 12:00:00')));
    }

    public function testOnlyTheCreatorChecksInAndOnlyDuringTheWindow(): void
    {
        CheckInDomainService::checkCanCheckIn(self::event(), self::creator(), self::at('2030-01-12 18:30:00'));

        $this->refused('CHECK_IN_FORBIDDEN', fn () => CheckInDomainService::checkCanCheckIn(self::event(), Ids::of(1), self::at('2030-01-12 18:30:00')));
        $closed = $this->refused('CHECK_IN_NOT_OPEN',
            fn () => CheckInDomainService::checkCanCheckIn(self::event(), self::creator(), self::at('2030-01-10 18:30:00')));
        $this->assertSame(['2030-01-11T23:00:00+00:00', '2030-01-12T22:00:00+00:00'],
            [$closed->details['opensAt'], $closed->details['closesAt']]);
        $this->refused('CHECK_IN_NOT_OPEN', fn () => CheckInDomainService::checkCanCheckIn(self::event(), self::creator(), self::at('2030-01-13 09:00:00')));
    }

    public function testOnlyAnActiveRegistrationNotYetScannedIsAFirstEntry(): void
    {
        $this->assertTrue(CheckInDomainService::isFirstEntry(self::registration(EventRegistrationStatus::Registered)));
        $this->assertFalse(CheckInDomainService::isFirstEntry(self::registration(EventRegistrationStatus::Attended)));
        foreach ([EventRegistrationStatus::Cancelled, EventRegistrationStatus::NoShow] as $status) {
            $this->refused('CHECK_IN_TOKEN_INVALID', fn () => CheckInDomainService::isFirstEntry(self::registration($status)));
        }
    }

    public function testACodeTypedByHandIsNormalized(): void
    {
        $this->assertSame(self::TOKEN, CheckInCreateDto::fromArray(['token' => ' 3F9A 1C0B-77de 0a41 9b2e c5f0 4d18 e6a3 '])->token);
        $this->assertSame('3f9a 1c0b 77de 0a41 9b2e c5f0 4d18 e6a3', CheckInToken::format(self::TOKEN));
        $this->assertSame(1, preg_match(CheckInToken::PATTERN, CheckInToken::generate()));
        $this->assertNotSame(CheckInToken::generate(), CheckInToken::generate());
    }

    public function testAMalformedCodeIsAValidationError(): void
    {
        foreach ([[], ['token' => 42], ['token' => ''], ['token' => substr(self::TOKEN, 1)], ['token' => self::TOKEN . '0'],
            ['token' => str_repeat('g', 32)], ['token' => str_repeat('a', 65)]] as $body) {
            $e = $this->assertThrows(ValidationException::class, fn () => CheckInCreateDto::fromArray($body), (string) json_encode($body));
            $this->assertSame(['token'], array_keys($e->errors));
        }
    }
}
