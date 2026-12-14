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
        private readonly ?PaidEventClickService $ticketClicks = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public function toDto(array $row): EventDto
    {
        return $this->toDtos([$row])[0];
    }

    /**
     * Createurs, categories, ecoles des evenements reserves et statistiques de clics payants :
     * une requete chacun pour toute la page.
     * @param array<int, array<string, mixed>> $rows
     * @return list<EventDto>
     */
    public function toDtos(array $rows): array
    {
        $paidEventIds = array_values(array_map(
            static fn (array $row): string => (string) $row['id'],
            array_filter($rows, static fn (array $row): bool => !empty($row['is_paid'])),
        ));
        $clickStats = $this->ticketClicks?->statsByEventIds($paidEventIds) ?? [];

        $enrichedRows = array_map(
            static function (array $row) use ($clickStats): array {
                $id = (string) $row['id'];
                $isPaid = !empty($row['is_paid']);
                $row['ticket_clicks_count'] = $isPaid ? ($clickStats[$id]['clicks'] ?? 0) : 0;
                $row['participations_estimees'] = $isPaid ? ($clickStats[$id]['participationsEstimees'] ?? 0.0) : 0.0;

                return $row;
            },
            array_values($rows),
        );

        return EventMapper::toDtos(
            $enrichedRows,
            $this->creators->findPublicByIds(array_column($enrichedRows, 'creator_id')),
            $this->categories->findActiveByEvent(array_column($enrichedRows, 'id')),
            $this->schools->findShortNamesByIds(array_values(array_filter(array_column($enrichedRows, 'restricted_school_id')))),
        );
    }
}
