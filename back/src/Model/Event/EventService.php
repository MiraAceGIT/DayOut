<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Log\Log;
use App\Model\Common\PageDto;
use DateTimeImmutable;

final class EventService
{
    private const UPDATE_ATTEMPTS = 2;

    public function __construct(
        private readonly EventDao $events,
        private readonly EventPolicy $policy,
        private readonly EventAssembler $assembler,
    ) {
    }

    /** @return PageDto<EventDto> */
    public function findMany(EventSearchParams $params): PageDto
    {
        [$rows, $total] = $this->events->findManyPublished($params);

        return PageDto::of($this->assembler->toDtos($rows), $params->page, $total);
    }

    public function findOne(string $id): EventDto
    {
        return $this->assembler->toDto($this->events->findPublishedById($id) ?? throw EventException::notFound($id));
    }

    /**
     * @param list<string> $ids
     * @return list<EventDto> evenements visibles hors brouillons, dans un ordre quelconque
     */
    public function findManyListed(array $ids): array
    {
        return $this->assembler->toDtos($this->events->findManyListedByIds($ids));
    }

    public function create(EventCreateDto $dto, string $userId): EventDto
    {
        $this->policy->assertCanManage($userId);
        $id = $this->events->create(EventMapper::toRow($dto), ['creator_id' => $userId, 'status' => EventStatus::Draft->value]);
        Log::audit('event.create', 'event', $id, 'success', ['user_id' => $userId]);

        return $this->findForWrite($id);
    }

    public function update(string $id, EventUpdateDto $dto, string $userId): EventDto
    {
        $event = $this->ownedEvent($id, $userId);
        if ($dto->status !== null) {
            return $this->changeStatus($event, EventStatus::from($dto->status), $userId);
        }

        // Si l'event a change entre la lecture et l'ecriture, on relit pour renvoyer l'erreur precise.
        for ($attempt = 1; ; $attempt++) {
            EventDomainService::checkUpdate($event, $dto);
            $noRegistration = EventDomainService::needsNoRegistration($dto);
            if ($this->events->updateIfUnchanged($event, EventMapper::toUpdateRow($dto), $noRegistration, $dto->capacity)) {
                break;
            }
            if ($attempt === self::UPDATE_ATTEMPTS) {
                throw EventException::invalidStatus($id, $event->status->value, 'update');
            }
            $event = $this->ownedEvent($id, $userId);
        }
        Log::audit('event.update', 'event', $id, 'success', ['user_id' => $userId, 'fields' => $dto->provided]);

        return $this->findForWrite($id);
    }

    public function delete(string $id, string $userId): void
    {
        $event = $this->ownedEvent($id, $userId);
        if (!$event->status->isDeletable() || $this->events->deleteDraft($id) === 0) {
            throw EventException::invalidStatus($id, $event->status->value, 'delete');
        }
        Log::audit('event.delete', 'event', $id, 'success', ['user_id' => $userId]);
    }

    private function changeStatus(EventRecord $event, EventStatus $to, string $userId): EventDto
    {
        $action = $to === EventStatus::Published ? 'publish' : 'cancel';
        $server = [];
        if ($to === EventStatus::Published) {
            $now = new DateTimeImmutable();
            EventDomainService::checkPublishable($event, $now);
            $server = ['published_at' => $now];
        }

        $from = $to->requiredFrom();
        if ($from === null || $event->status !== $from || $this->events->changeStatus($event->id, $from, $to, $server) === 0) {
            throw EventException::invalidStatus($event->id, $event->status->value, $action);
        }
        Log::audit("event.$action", 'event', $event->id, 'success', ['user_id' => $userId]);

        return $this->findForWrite($event->id);
    }

    private function ownedEvent(string $id, string $userId): EventRecord
    {
        $this->policy->assertCanManage($userId);
        $event = EventRecord::fromRow($this->events->findForWriteById($id) ?? throw EventException::notFound($id));
        $this->policy->assertOwner($event, $userId);

        return $event;
    }

    private function findForWrite(string $id): EventDto
    {
        return $this->assembler->toDto($this->events->findForWriteById($id) ?? throw EventException::notFound($id));
    }
}
