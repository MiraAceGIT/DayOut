<?php
declare(strict_types=1);

namespace App\Model\Dao\PaidEventClick;

use App\Model\Dao\Dao;

/** Clics vers la billetterie externe d'un event payant (table `paid_event_clicks`, un par etudiant et par event). */
final class PaidEventClick extends Dao
{
    protected const TABLE = 'paid_event_clicks';

    public function countForEvent(int $eventId): int
    {
        return $this->table()->where('event_id', $eventId)->count();
    }
}
