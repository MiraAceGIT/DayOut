<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\RequireRole;
use App\Core\Request;
use App\Core\Response;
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
