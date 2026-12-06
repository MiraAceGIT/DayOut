<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Model\Route\TravelMode;

final class PlanningMapper
{
    public static function toSummaryDto(array $row): PlanningSummaryDto
    {
        return new PlanningSummaryDto($row['id'], $row['name'], $row['day'], TravelMode::from($row['travel_mode']), $row['event_count'] ?? 0);
    }

    /** @return list<PlanningSummaryDto> */
    public static function toSummaryDtos(array $rows): array
    {
        return array_map(self::toSummaryDto(...), array_values($rows));
    }

    /** @return array<string, mixed> */
    public static function toRow(PlanningCreateDto $dto): array
    {
        return ['name' => $dto->name, 'day' => $dto->day, 'travel_mode' => $dto->travelMode->value];
    }

    /** @return array<string, mixed> */
    public static function toUpdateRow(PlanningUpdateDto $dto): array
    {
        $row = [];
        if (in_array('name', $dto->provided, true)) {
            $row['name'] = $dto->name;
        }
        if (in_array('travelMode', $dto->provided, true)) {
            $row['travel_mode'] = $dto->travelMode?->value;
        }
        return $row;
    }
}
