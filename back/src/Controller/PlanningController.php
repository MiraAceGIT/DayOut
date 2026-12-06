<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Planning\PlanningCreateDto;
use App\Model\Planning\PlanningFindQuery;
use App\Model\Planning\PlanningService;
use App\Model\Planning\PlanningUpdateDto;

/** Plannings de l'utilisateur connecte : celui d'un autre repond 404, comme s'il n'existait pas. */
final class PlanningController extends Controller
{
    public function __construct(private readonly PlanningService $plannings)
    {
    }

    public function findMany(Request $request): Response
    {
        $query = PlanningFindQuery::fromQuery($request->query());

        return $this->private($this->plannings->findMany($this->userId($request), $query->page));
    }

    public function findOne(Request $request): Response
    {
        return $this->private($this->plannings->findOne($this->planningId($request), $this->userId($request)));
    }

    public function findLegs(Request $request): Response
    {
        return $this->private($this->plannings->findLegs($this->planningId($request), $this->userId($request)));
    }

    public function create(Request $request): Response
    {
        $dto = PlanningCreateDto::fromArray($request->json());

        return $this->private($this->plannings->create($dto, $this->userId($request)), 201);
    }

    public function update(Request $request): Response
    {
        $id = $this->planningId($request);
        $dto = PlanningUpdateDto::fromArray($request->json());

        return $this->private($this->plannings->update($id, $dto, $this->userId($request)));
    }

    public function delete(Request $request): Response
    {
        $this->plannings->delete($this->planningId($request), $this->userId($request));

        return $this->noContent();
    }

    public function addEvent(Request $request): Response
    {
        $eventId = $this->idParam($request, 'Event not found', 'eventId');

        return $this->private($this->plannings->addEvent($this->planningId($request), $eventId, $this->userId($request)));
    }

    public function removeEvent(Request $request): Response
    {
        $eventId = $this->idParam($request, 'Event not found', 'eventId');

        return $this->private($this->plannings->removeEvent($this->planningId($request), $eventId, $this->userId($request)));
    }

    private function private(mixed $data, int $status = 200): Response
    {
        return $this->ok($data, $status)->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    private function planningId(Request $request): string
    {
        return $this->idParam($request, 'Planning not found');
    }
}
