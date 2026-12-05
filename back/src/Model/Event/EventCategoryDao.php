<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Common\Dao;

final class EventCategoryDao extends Dao
{
    protected const TABLE = 'event_categories';

    /** Remplace les categories de l'event. @param list<string> $categoryIds */
    public function replaceFor(string $eventId, array $categoryIds): void
    {
        $this->table()->where('event_id', $eventId)->delete();
        foreach ($categoryIds as $categoryId) {
            $this->table()->insert(['event_id' => $eventId, 'category_id' => $categoryId]);
        }
    }
}
