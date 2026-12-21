<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Log\Log;
use App\Core\Orm\Connection;
use App\Core\Validation\ValidationException;
use App\Model\Category\CategoryService;
use App\Model\Common\PageDto;
use App\Model\Common\PageRequest;
use DateTimeImmutable;

final class EventService
{
    private const UPDATE_ATTEMPTS = 2;

    public function __construct(
        private readonly EventDao $events,
        private readonly EventPolicy $policy,
        private readonly EventAssembler $assembler,
        private readonly CategoryService $categories,
        private readonly EventCategoryDao $eventCategories,
        private readonly EventCover $cover,
        private readonly Connection $connection,
    ) {
    }

    /** Un event, brouillon compris, pour son createur ou un admin (formulaire de modification). */
    public function findMineById(string $id, string $userId): EventDto
    {
        return $this->findForWrite($this->ownedEvent($id, $userId)->id);
    }

    /** Un event, tous statuts, pour qui peut voir ses inscrits (SCRUM-77) : son createur valide ou un admin. */
    public function findForRegistrants(string $id, string $userId): EventDto
    {
        $this->policy->assertCanManage($userId);
        $row = $this->events->findForWriteById($id) ?? throw EventException::notFound($id);
        $this->policy->assertCanSeeRegistrants(EventRecord::fromRow($row), $userId);

        return $this->assembler->toDto($row);
    }

    /**
     * Events du createur, tous statuts (brouillons et annules compris).
     *
     * @return PageDto<EventDto>
     */
    public function findMine(string $userId, PageRequest $page): PageDto
    {
        $this->policy->assertCanManage($userId);
        [$rows, $total] = $this->events->findManyByCreator($userId, $page);

        return PageDto::of($this->assembler->toDtos($rows), $page, $total);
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

    /** Evenement publie avec ses compteurs et ses regles (places, debut, ecole), pour l'inscription. */
    public function findPublishedRecord(string $id): EventRecord
    {
        return EventRecord::fromRow($this->events->findPublishedById($id) ?? throw EventException::notFound($id));
    }

    /**
     * Parmi ces evenements, ceux publies et pas encore termines, du plus proche au plus lointain.
     * @param list<string> $ids
     * @return list<EventDto>
     */
    public function findUnfinishedPublished(array $ids, DateTimeImmutable $now): array
    {
        return $this->assembler->toDtos($this->events->findUnfinishedPublishedByIds($ids, $now));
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
        $this->policy->assertOwnSchool($dto->restrictedSchoolId, $userId);
        $categoryIds = $this->categoryIds($dto->categories);
        $id = $this->connection->transaction(function () use ($dto, $userId, $categoryIds): string {
            $row = EventMapper::toRow($dto);
            if ($row['slug'] === null) { // genere ici : deux creations simultanees du meme titre -> 409 par la cle unique
                $base = EventSlug::base($dto->title);
                $row['slug'] = EventSlug::firstFree($base, $this->events->slugsLike($base));
            }
            $id = $this->events->create($row, ['creator_id' => $userId, 'status' => EventStatus::Draft->value]);
            $this->eventCategories->replaceFor($id, $categoryIds);
            return $id;
        });
        Log::audit('event.create', 'event', $id, 'success', ['user_id' => $userId]);

        return $this->findForWrite($id);
    }

    public function update(string $id, EventUpdateDto $dto, string $userId): EventDto
    {
        $event = $this->ownedEvent($id, $userId);
        if ($dto->status !== null) {
            return $this->changeStatus($event, EventStatus::from($dto->status), $userId);
        }

        if ($dto->has('restrictedSchoolId')) {
            $this->policy->assertOwnSchool($dto->restrictedSchoolId, $userId);
        }
        $categoryIds = $dto->categories === null ? null : $this->categoryIds($dto->categories);
        $row = EventMapper::toUpdateRow($dto);
        $previousCover = $dto->has('coverImageUrl') ? $this->coverOf($id) : null;

        $this->connection->transaction(function () use ($event, $id, $dto, $row, $categoryIds, $userId): void {
            // Si l'event a change entre la lecture et l'ecriture, on relit pour renvoyer l'erreur precise.
            for ($attempt = 1; ; $attempt++) {
                EventDomainService::checkUpdate($event, $dto);
                $noRegistration = EventDomainService::needsNoRegistration($dto);
                if ($row === [] || $this->events->updateIfUnchanged($event, $row, $noRegistration, $dto->capacity)) {
                    break;
                }
                if ($attempt === self::UPDATE_ATTEMPTS) {
                    throw EventException::invalidStatus($id, $event->status->value, 'update');
                }
                $event = $this->ownedEvent($id, $userId);
            }
            if ($categoryIds !== null) {
                $this->eventCategories->replaceFor($id, $categoryIds);
            }
        });
        if ($previousCover !== $dto->coverImageUrl) {
            $this->cover->delete($previousCover);
        }
        Log::audit('event.update', 'event', $id, 'success', ['user_id' => $userId, 'fields' => $dto->provided]);

        return $this->findForWrite($id);
    }

    /** Remplace l'image de couverture par celle envoyee ; l'ancienne, si elle venait d'ici, est supprimee. */
    public function setCover(string $id, string $bytes, string $userId): EventDto
    {
        $event = $this->ownedEvent($id, $userId);
        if (!$event->status->isEditable()) {
            throw EventException::invalidStatus($id, $event->status->value, 'update');
        }
        $previous = $this->coverOf($id);
        $this->events->updateById($id, ['cover_image_url' => $this->cover->store($bytes)]);
        $this->cover->delete($previous);
        Log::audit('event.cover', 'event', $id, 'success', ['user_id' => $userId]);

        return $this->findForWrite($id);
    }

    public function delete(string $id, string $userId): void
    {
        $event = $this->ownedEvent($id, $userId);
        if (new DateTimeImmutable($event->endAt) <= new DateTimeImmutable()) {
            throw EventException::ended($id, 'delete');
        }
        $cover = $this->coverOf($id);
        if (!$event->status->isDeletable() || $this->events->deleteDraft($id) === 0) {
            throw EventException::invalidStatus($id, $event->status->value, 'delete');
        }
        $this->cover->delete($cover);
        Log::audit('event.delete', 'event', $id, 'success', ['user_id' => $userId]);
    }

    private function changeStatus(EventRecord $event, EventStatus $to, string $userId): EventDto
    {
        $action = $to === EventStatus::Published ? 'publish' : 'cancel';
        if ($to === EventStatus::Cancelled && new DateTimeImmutable($event->endAt) <= new DateTimeImmutable()) {
            throw EventException::ended($event->id, $action);
        }
        $server = [];
        if ($to === EventStatus::Published) {
            $now = new DateTimeImmutable();
            EventDomainService::checkPublishable($event, $now);
            if (!$this->eventCategories->hasAny($event->id)) {
                throw ValidationException::field('categories', 'At least one category is required to publish');
            }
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

    /** @param list<string> $slugs @return list<string> */
    private function categoryIds(array $slugs): array
    {
        $ids = $this->categories->idsByActiveSlugs($slugs);
        if (count($ids) !== count($slugs)) {
            throw ValidationException::field('categories', 'Unknown category');
        }
        return array_values($ids);
    }

    private function coverOf(string $id): ?string
    {
        return $this->events->findForWriteById($id)['cover_image_url'] ?? null;
    }

    private function findForWrite(string $id): EventDto
    {
        return $this->assembler->toDto($this->events->findForWriteById($id) ?? throw EventException::notFound($id));
    }
}
