<?php
declare(strict_types=1);

namespace Tests\Unit\Model\EventRegistration;

use App\Model\Event\EventRecord;
use App\Model\Event\EventStatus;
use App\Model\EventRegistration\EventRegistrationDomainService;
use App\Model\EventRegistration\EventRegistrationException;
use App\Model\EventRegistration\EventRegistrationRecord;
use App\Model\EventRegistration\EventRegistrationStatus;
use DateTimeImmutable;
use Tests\Support\Ids;
use Tests\TestCase;

final class EventRegistrationDomainServiceTest extends TestCase
{
    private const NOW = '2030-01-10T10:00:00+00:00';

    private static function student(): string
    {
        return Ids::of(9);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW);
    }

    private static function event(string $startAt = '2030-01-12T18:00:00+00:00', ?string $creatorId = null): EventRecord
    {
        return new EventRecord(
            id: Ids::of(5), creatorId: $creatorId ?? Ids::of(2), status: EventStatus::Published,
            startAt: $startAt, endAt: '2030-01-31T23:00:00+00:00', isPaid: false, priceCents: 0, registeredCount: 0,
        );
    }

    private static function registration(EventRegistrationStatus $status): EventRegistrationRecord
    {
        return new EventRegistrationRecord(Ids::of(7), Ids::of(5), self::student(), $status, '2030-01-01T00:00:00+00:00', str_repeat('a', 32));
    }

    private function refused(string $code, callable $check): void
    {
        $e = $this->assertThrows(EventRegistrationException::class, $check);
        $this->assertSame($code, $e->errorCode);
    }

    public function testAStudentRegistersToAnEventThatHasNotStartedEvenAfterCancelling(): void
    {
        EventRegistrationDomainService::checkCanRegister(self::event(), null, self::student(), self::now());
        EventRegistrationDomainService::checkCanRegister(
            self::event(), self::registration(EventRegistrationStatus::Cancelled), self::student(), self::now()
        );
        EventRegistrationDomainService::checkCanRegister(self::event('2030-01-10T10:00:01+00:00'), null, self::student(), self::now());

        $this->refused('EVENT_STARTED', fn () => EventRegistrationDomainService::checkCanRegister(
            self::event(self::NOW), null, self::student(), self::now()
        ));
    }

    public function testCreatorsCannotRegisterToTheirOwnEvent(): void
    {
        $this->refused('OWN_EVENT', fn () => EventRegistrationDomainService::checkCanRegister(
            self::event(creatorId: self::student()), null, self::student(), self::now()
        ));
    }

    public function testAnActiveRegistrationCannotBeTakenTwice(): void
    {
        foreach ([EventRegistrationStatus::Registered, EventRegistrationStatus::Attended, EventRegistrationStatus::NoShow] as $status) {
            $this->refused('ALREADY_REGISTERED', fn () => EventRegistrationDomainService::checkCanRegister(
                self::event(), self::registration($status), self::student(), self::now()
            ));
        }
    }

    public function testUnregisteringIsPossibleUntilTheEventStarts(): void
    {
        $registration = self::registration(EventRegistrationStatus::Registered);

        $this->assertSame($registration, EventRegistrationDomainService::checkCanUnregister(self::event(), $registration, self::now()));
        $this->refused('EVENT_STARTED', fn () => EventRegistrationDomainService::checkCanUnregister(
            self::event(self::NOW), $registration, self::now()
        ));
    }

    public function testUnregisteringWithoutAnActiveRegistrationIsNotFound(): void
    {
        $this->refused('REGISTRATION_NOT_FOUND', fn () => EventRegistrationDomainService::checkCanUnregister(
            self::event(), null, self::now()
        ));
        $this->refused('REGISTRATION_NOT_FOUND', fn () => EventRegistrationDomainService::checkCanUnregister(
            self::event(), self::registration(EventRegistrationStatus::Cancelled), self::now()
        ));
    }
}
