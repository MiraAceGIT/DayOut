<?php
declare(strict_types=1);

namespace App\Model\DomainServices;

use App\Core\ValidationException;
use App\Model\Dao\Event\EventRecord;
use App\Model\Dto\Event\EventUpdateDto;
use App\Model\Enums\EventStatus;
use App\Model\Exceptions\EventException;
use DateTimeImmutable;

final class EventDomainService
{
    private const LOCKED_WITH_REGISTRATIONS = ['startAt', 'endAt', 'price'];

    public static function checkDates(string $startAt, string $endAt): void
    {
        if ((new DateTimeImmutable($endAt))->getTimestamp() <= (new DateTimeImmutable($startAt))->getTimestamp()) {
            throw ValidationException::field('endAt', 'Must be after startAt');
        }
    }

    public static function checkTicketUrl(bool $isPaid, ?string $url, bool $requireForPaid): void
    {
        if (!$isPaid && $url !== null) {
            throw ValidationException::field('externalTicketUrl', 'Must be empty for a free event');
        }
        if ($isPaid && $url === null && $requireForPaid) {
            throw ValidationException::field('externalTicketUrl', 'Required for a paid event');
        }
    }

    public static function needsNoRegistration(EventUpdateDto $dto): bool
    {
        return array_intersect(self::LOCKED_WITH_REGISTRATIONS, $dto->provided) !== [];
    }

    public static function checkUpdate(EventRecord $event, EventUpdateDto $dto): void
    {
        if (!$event->status->isEditable()) {
            throw EventException::invalidStatus($event->id, $event->status->value, 'update');
        }
        self::checkUnlockedFields($event, $dto);

        if ($dto->has('startAt') || $dto->has('endAt')) {
            self::checkDates($dto->startAt ?? $event->startAt, $dto->endAt ?? $event->endAt);
        }
        if ($dto->has('price') || $dto->has('externalTicketUrl')) {
            self::checkTicketUrl(
                $dto->isPaid() ?? $event->isPaid,
                $dto->has('externalTicketUrl') ? $dto->externalTicketUrl : $event->externalTicketUrl,
                $event->status === EventStatus::Published,
            );
        }
        if ($dto->capacity !== null && $dto->capacity < $event->registeredCount) {
            throw ValidationException::field('capacity', "Must be at least {$event->registeredCount} (current registrations)");
        }
    }

    public static function checkPublishable(EventRecord $event, DateTimeImmutable $now): void
    {
        if (new DateTimeImmutable($event->endAt) <= $now) {
            throw ValidationException::field('endAt', 'Must be in the future to publish');
        }
        self::checkTicketUrl($event->isPaid, $event->externalTicketUrl, true);
    }

    private static function checkUnlockedFields(EventRecord $event, EventUpdateDto $dto): void
    {
        if ($event->status !== EventStatus::Draft && $dto->has('restrictedSchoolId')) {
            throw EventException::fieldsLocked($event->id, ['restrictedSchoolId'], 'the event is published');

        }
        if ($event->registeredCount > 0) {
            $locked = array_values(array_intersect(self::LOCKED_WITH_REGISTRATIONS, $dto->provided));
            if ($locked !== []) {
                throw EventException::fieldsLocked($event->id, $locked, 'the event has registrations');
            }
        }
    }
}
