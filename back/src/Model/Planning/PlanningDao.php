<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;
use App\Model\Common\PageRequest;

/** Toutes les lectures filtrent sur le proprietaire : le planning d'un autre n'existe pas pour l'appelant. */
final class PlanningDao extends Dao
{
    protected const TABLE = 'plannings';
    protected const COLUMNS = ['id', 'user_id', 'name', 'day', 'travel_mode'];
    protected const FILLABLE = ['name', 'day', 'travel_mode'];
    protected const CASTS = ['id' => 'string', 'user_id' => 'string', 'day' => 'string', 'event_count' => 'int'];

    public const SORT_MAP = [
        'day'       => 'day',
        'name'      => 'name',
        'createdAt' => 'created_at',
    ];

    private const EVENT_COUNT_SQL =
        '(SELECT COUNT(*) FROM planning_events WHERE planning_events.planning_id = plannings.id) AS event_count';

    /** @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function findManyOwned(string $userId, PageRequest $page): array
    {
        return $this->paginate($this->owned($userId)->selectRaw(self::EVENT_COUNT_SQL), $page, self::SORT_MAP);
    }

    public function findOwned(string $id, string $userId): ?array
    {
        return $this->owned($userId)->where('id', $id)->first();
    }

    public function deleteOwned(string $id, string $userId): int
    {
        return $this->table()->where('id', $id)->where('user_id', $userId)->delete();
    }

    private function owned(string $userId): QueryBuilder
    {
        return $this->query()->where('user_id', $userId);
    }
}
