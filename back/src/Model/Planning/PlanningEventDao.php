<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Model\Common\Dao;

/** Table de liaison (cle primaire composee) : seules les methodes ci-dessous servent, pas create() ni updateById(). */
final class PlanningEventDao extends Dao
{
    protected const TABLE = 'planning_events';

    /** @return list<string> */
    public function eventIds(string $planningId): array
    {
        return array_values(array_map('strval', $this->table()->where('planning_id', $planningId)->pluck('event_id')));
    }

    public function add(string $planningId, string $eventId): void
    {
        $this->table()->insert(['planning_id' => $planningId, 'event_id' => $eventId]);
    }

    public function remove(string $planningId, string $eventId): int
    {
        return $this->table()->where('planning_id', $planningId)->where('event_id', $eventId)->delete();
    }
}
