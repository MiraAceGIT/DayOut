<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Core\Validation\ValidationException;
use App\Model\Event\EventDomainService;
use App\Model\Event\EventException;
use App\Model\Event\EventRecord;
use App\Model\Event\EventStatus;
use App\Model\Event\EventUpdateDto;
use DateTimeImmutable;
use Tests\Support\Ids;
use Tests\TestCase;

final class EventDomainServiceTest extends TestCase
{
    private static function event(EventStatus $status = EventStatus::Draft, int $registered = 0): EventRecord
    {
        return new EventRecord(
            id: Ids::of(5), creatorId: Ids::of(2), status: $status,
            startAt: '2030-01-01T20:00:00+00:00', endAt: '2030-01-02T02:00:00+00:00',
            isPaid: false, priceCents: 0, registeredCount: $registered,
        );
    }

    /** @param array<string, mixed> $body */
    private static function update(array $body): EventUpdateDto
    {
        return EventUpdateDto::fromArray($body);
    }

    public function testOnlyDraftAndPublishedEventsAreEditable(): void
    {
        EventDomainService::checkUpdate(self::event(EventStatus::Published), self::update(['title' => 'Ok']));

        foreach ([EventStatus::Cancelled, EventStatus::Archived] as $status) {
            $e = $this->assertThrows(EventException::class, fn () => EventDomainService::checkUpdate(self::event($status), self::update(['title' => 'x'])));
            $this->assertSame('EVENT_INVALID_STATUS', $e->errorCode);
        }
    }

    public function testFieldsLockedOncePublishedOrRegistered(): void
    {
        $published = $this->assertThrows(EventException::class,
            fn () => EventDomainService::checkUpdate(self::event(EventStatus::Published), self::update(['restrictedSchoolId' => Ids::of(1)])));
        $this->assertSame(['id' => Ids::of(5), 'fields' => ['restrictedSchoolId']], $published->details);

        $registered = $this->assertThrows(EventException::class,
            fn () => EventDomainService::checkUpdate(self::event(EventStatus::Published, 3), self::update(['price' => ['amount' => '5.00', 'currency' => 'EUR'],
                'startAt' => '2030-01-01T21:00:00Z'])));
        $this->assertSame(['startAt', 'price'], $registered->details['fields'], 'JSON field names, camelCase');
    }

    public function testNewValuesAreCheckedAgainstTheStoredOnes(): void
    {
        $dates = $this->assertThrows(ValidationException::class,
            fn () => EventDomainService::checkUpdate(self::event(), self::update(['endAt' => '2030-01-01T19:00:00Z'])));
        $this->assertSame(['endAt'], array_keys($dates->errors));

        EventDomainService::checkUpdate(self::event(), self::update(['price' => ['amount' => '5.00', 'currency' => 'EUR']]));
        $url = $this->assertThrows(ValidationException::class,
            fn () => EventDomainService::checkUpdate(self::event(), self::update(['externalTicketUrl' => 'https://b.example/x'])));
        $this->assertSame(['externalTicketUrl' => 'Must be empty for a free event'], $url->errors, 'stored price is free');

        $capacity = $this->assertThrows(ValidationException::class,
            fn () => EventDomainService::checkUpdate(self::event(EventStatus::Published, 4), self::update(['capacity' => 3])));
        $this->assertSame(['capacity' => 'Must be at least 4 (current registrations)'], $capacity->errors);
    }

    public function testAnEventMustEndInTheFutureToBePublished(): void
    {
        EventDomainService::checkPublishable(self::event(), new DateTimeImmutable('2029-12-31T00:00:00Z'));
        $this->assertThrows(ValidationException::class,
            fn () => EventDomainService::checkPublishable(self::event(), new DateTimeImmutable('2030-01-02T02:00:00Z')));
    }

    public function testTicketUrlFollowsThePrice(): void
    {
        EventDomainService::checkTicketUrl(true, 'https://billetterie.example/x', true);
        EventDomainService::checkTicketUrl(true, null, false); // brouillon : encore incomplet
        EventDomainService::checkTicketUrl(false, null, true);

        $free = $this->assertThrows(ValidationException::class, fn () => EventDomainService::checkTicketUrl(false, 'https://b.example', false));
        $this->assertSame(['externalTicketUrl' => 'Must be empty for a free event'], $free->errors);
        $paid = $this->assertThrows(ValidationException::class, fn () => EventDomainService::checkTicketUrl(true, null, true));
        $this->assertSame(['externalTicketUrl' => 'Required for a paid event'], $paid->errors);
    }

    public function testAPaidEventNeedsItsTicketUrlToBePublished(): void
    {
        $paid = new EventRecord(
            id: Ids::of(5), creatorId: Ids::of(2), status: EventStatus::Draft,
            startAt: '2030-01-01T20:00:00+00:00', endAt: '2030-01-02T02:00:00+00:00',
            isPaid: true, priceCents: 1000, registeredCount: 0,
        );
        $now = new DateTimeImmutable('2029-12-31T00:00:00Z');
        $e = $this->assertThrows(ValidationException::class, fn () => EventDomainService::checkPublishable($paid, $now));
        $this->assertSame(['externalTicketUrl'], array_keys($e->errors));

        $withUrl = new EventRecord(Ids::of(5), Ids::of(2), EventStatus::Draft, $paid->startAt, $paid->endAt, true, 1000, 0, 'https://b.example/x');
        EventDomainService::checkPublishable($withUrl, $now);

        $published = new EventRecord(Ids::of(5), Ids::of(2), EventStatus::Published, $paid->startAt, $paid->endAt, true, 1000, 0, 'https://b.example/x');
        $removed = $this->assertThrows(ValidationException::class,
            fn () => EventDomainService::checkUpdate($published, self::update(['externalTicketUrl' => null])));
        $this->assertSame(['externalTicketUrl'], array_keys($removed->errors), 'a published paid event keeps its ticket url');
        $toFree = $this->assertThrows(ValidationException::class,
            fn () => EventDomainService::checkUpdate($published, self::update(['price' => ['amount' => '0', 'currency' => 'EUR']])));
        $this->assertSame(['externalTicketUrl' => 'Must be empty for a free event'], $toFree->errors, 'derived isPaid = false');
        EventDomainService::checkUpdate($published, self::update(['title' => 'x']));
    }

    public function testFieldsLockedByRegistrationsRequireAnEmptyEventAtWriteTime(): void
    {
        $this->assertTrue(EventDomainService::needsNoRegistration(self::update(['endAt' => '2030-01-03T00:00:00Z'])));
        $this->assertTrue(EventDomainService::needsNoRegistration(self::update(['price' => ['amount' => '1.00', 'currency' => 'EUR']])));
        $this->assertFalse(EventDomainService::needsNoRegistration(self::update(['title' => 'x', 'capacity' => 10])));
    }
}
