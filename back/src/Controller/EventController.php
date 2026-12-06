<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\RequireRole;
use App\Core\Request;
use App\Core\Response;
use App\Model\Common\PageRequest;
use App\Model\Event\EventCover;
use App\Model\Event\EventCreateDto;
use App\Model\Event\EventFindQuery;
use App\Model\Event\EventService;
use App\Model\Event\EventUpdateDto;
use App\Model\User\Role;

final class EventController extends Controller
{
    public function __construct(private readonly EventService $events)
    {
    }

    public function findMany(Request $request): Response
    {
        $query = EventFindQuery::fromQuery($request->query());

        return $this->ok($this->events->findMany($query->toParams()));
    }

    public function findOne(Request $request): Response
    {
        $id = $this->eventId($request);

        return $this->ok($this->events->findOne($id));
    }

    /** Formulaire de modification : un event, brouillon compris, pour son createur ou un admin. */
    #[RequireRole(Role::Creator->value)]
    public function findMineById(Request $request): Response
    {
        return $this->ok($this->events->findMineById($this->eventId($request), $this->userId($request)));
    }

    /** Page « Mes evenements » : les plus recents d'abord. */
    #[RequireRole(Role::Creator->value)]
    public function findMine(Request $request): Response
    {
        $query = $this->validateQuery($request, [
            'limit'  => 'int|min:1|max:' . PageRequest::MAX_LIMIT,
            'offset' => 'int|min:0|max:' . PageRequest::MAX_OFFSET,
        ]);
        $page = new PageRequest('startAt', 'desc', $query['limit'] ?? PageRequest::DEFAULT_LIMIT, $query['offset'] ?? 0);

        return $this->ok($this->events->findMine($this->userId($request), $page));
    }

    #[RequireRole(Role::Creator->value)]
    public function create(Request $request): Response
    {
        $userId = $this->userId($request);
        $dto = EventCreateDto::fromArray($request->json());

        return $this->ok($this->events->create($dto, $userId), 201);
    }

    #[RequireRole(Role::Creator->value)]
    public function update(Request $request): Response
    {
        $userId = $this->userId($request);
        $id = $this->eventId($request);
        $dto = EventUpdateDto::fromArray($request->json());

        return $this->ok($this->events->update($id, $dto, $userId));
    }

    /** Corps = l'image elle-meme (JPEG, PNG ou WebP). */
    #[RequireRole(Role::Creator->value)]
    public function updateCover(Request $request): Response
    {
        return $this->ok($this->events->setCover($this->eventId($request), $request->body(EventCover::MEDIA_TYPES), $this->userId($request)));
    }

    #[RequireRole(Role::Creator->value)]
    public function delete(Request $request): Response
    {
        $userId = $this->userId($request);
        $this->events->delete($this->eventId($request), $userId);

        return $this->noContent();
    }

    private function eventId(Request $request): string
    {
        return $this->idParam($request, 'Event not found');
    }
}
