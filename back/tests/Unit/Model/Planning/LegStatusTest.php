<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Planning;

use App\Model\Planning\LegStatus;
use Tests\TestCase;

final class LegStatusTest extends TestCase
{
    public function testComparesTheTravelWithTheFreeTimeBetweenTwoEvents(): void
    {
        $cases = [
            [-60, 300, LegStatus::Overlap],
            [-60, null, LegStatus::Overlap],
            [1800, null, LegStatus::Unknown],
            [1800, 1801, LegStatus::Late],
            [1800, 1800, LegStatus::Tight],
            [1800, 1201, LegStatus::Tight],
            [1800, 1200, LegStatus::Ok],
            [0, 0, LegStatus::Ok],
        ];
        foreach ($cases as [$gap, $travel, $expected]) {
            $this->assertSame($expected, LegStatus::of($gap, $travel), "gap $gap, travel " . var_export($travel, true));
        }
    }

    public function testOnlyOverlapAndLateAreConflicts(): void
    {
        $conflicts = array_filter(LegStatus::cases(), static fn (LegStatus $s): bool => $s->isConflict());

        $this->assertSame([LegStatus::Late, LegStatus::Overlap], array_values($conflicts));
    }
}
