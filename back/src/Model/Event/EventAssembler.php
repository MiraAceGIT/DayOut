<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Category\CategoryService;
use App\Model\Creator\CreatorService;
use App\Model\School\SchoolService;

final class EventAssembler
{
    public function __construct(
        private readonly CategoryService $categories,
        private readonly CreatorService $creators,
        private readonly SchoolService $schools,
    ) {
    }

    /** @param array<string, mixed> $row */
    public function toDto(array $row): EventDto
    {
        return $this->toDtos([$row])[0];
    }

    /**
     * Createurs, categories et ecoles des evenements reserves : une requete chacun pour toute la page
     * (aucune pour les ecoles si aucun evenement n'est reserve).
     * @param array<int, array<string, mixed>> $rows
     * @return list<EventDto>
     */
    public function toDtos(array $rows): array
    {
        return EventMapper::toDtos(
            $rows,
            $this->creators->findPublicByIds(array_column($rows, 'creator_id')),
            $this->categories->findActiveByEvent(array_column($rows, 'id')),
            $this->schools->findShortNamesByIds(array_values(array_filter(array_column($rows, 'restricted_school_id')))),
        );
    }
}
