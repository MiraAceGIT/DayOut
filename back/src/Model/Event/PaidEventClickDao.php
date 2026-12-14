<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Common\Dao;
use DateTimeImmutable;
use PDOException;

final class PaidEventClickDao extends Dao
{
    private const MYSQL_DUPLICATE_ENTRY = 1062;

    protected const TABLE = 'paid_event_clicks';

    protected const COLUMNS = ['id', 'event_id', 'user_id', 'clicked_at'];

    protected const FILLABLE = ['event_id', 'user_id', 'clicked_at'];

    protected const CASTS = [
        'id'         => 'string',
        'event_id'   => 'string',
        'user_id'    => 'string',
        'clicked_at' => 'datetime',
    ];

    /**
     * Enregistre un clic unique pour (event_id, user_id).
     * Retourne true si le clic vient d'etre cree, false s'il existait deja.
     */
    public function recordUniqueClick(string $eventId, string $userId, DateTimeImmutable $clickedAt): bool
    {
        try {
            $this->create([
                'event_id'   => $eventId,
                'user_id'    => $userId,
                'clicked_at' => $clickedAt,
            ]);

            return true;
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::MYSQL_DUPLICATE_ENTRY) {
                return false;
            }

            throw $e;
        }
    }

    public function countUniqueByEventId(string $eventId): int
    {
        return $this->countUniqueByEventIds([$eventId])[$eventId] ?? 0;
    }

    /**
     * @param list<string> $eventIds
     * @return array<string, int> map event_id => nb clics uniques
     */
    public function countUniqueByEventIds(array $eventIds): array
    {
        $ids = array_values(array_unique(array_filter($eventIds, static fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return [];
        }

        $rows = $this->query()
            ->selectRaw('event_id, COUNT(DISTINCT user_id) AS click_count')
            ->whereIn('event_id', $ids)
            ->groupBy('event_id')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['event_id']] = (int) $row['click_count'];
        }

        return $counts;
    }
}
