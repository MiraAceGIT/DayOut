<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Category\CategoryDao;
use App\Model\Creator\CreatorDao;
use App\Model\School\SchoolDao;
use LogicException;

final class EventAssembler
{
    public function __construct(
        private readonly CategoryDao $categories,
        private readonly CreatorDao $creators,
        private readonly SchoolDao $schools,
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
        return EventMapper::toDtos($this->withRestrictedSchools($this->withCreators($this->withCategories($rows))));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withCategories(array $rows): array
    {
        $byEvent = $this->categories->listActiveByEvent(array_column($rows, 'id'));
        return array_map(
            static fn (array $row): array => $row + ['categories' => $byEvent[$row['id']] ?? []],
            array_values($rows)
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withCreators(array $rows): array
    {
        $byId = $this->creators->listPublicByIds(array_column($rows, 'creator_id'));
        return array_map(
            static fn (array $row): array => $row + ($byId[$row['creator_id']]
                ?? throw new LogicException("Creator {$row['creator_id']} of event {$row['id']} not found")),
            $rows
        );
    }

    private function withRestrictedSchools(array $rows): array
    {
        $byId = $this->schools->listNamesByIds(array_values(array_filter(array_column($rows, 'restricted_school_id'))));
        return array_map(static function (array $row) use ($byId): array {
            $id = $row['restricted_school_id'] ?? null;
            if ($id === null) {
                return $row;
            }
            $school = $byId[$id] ?? throw new LogicException("School {$id} of event {$row['id']} not found");
            return $row + ['restricted_school_name' => $school['name'], 'restricted_school_short_name' => $school['short_name']];
        }, $rows);
    }
}
