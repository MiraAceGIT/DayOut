<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Category\CategoryService;
use App\Model\Creator\CreatorService;

final class EventAssembler
{
    public function __construct(
        private readonly CategoryService $categories,
        private readonly CreatorService $creators,
    ) {
    }

    /** @param array<string, mixed> $row */
    public function toDto(array $row): EventDto
    {
        return $this->toDtos([$row])[0];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return list<EventDto>
     */
    public function toDtos(array $rows): array
    {
        return EventMapper::toDtos(
            $rows,
            $this->creators->findPublicByIds(array_column($rows, 'creator_id')),
            $this->categories->findActiveByEvent(array_column($rows, 'id')),
        );
    }
}
