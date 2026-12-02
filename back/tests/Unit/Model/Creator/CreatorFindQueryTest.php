<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Creator;

use App\Core\ValidationException;
use App\Model\Creator\CreatorFindQuery;
use DateTimeImmutable;
use Tests\Support\PublicIds;
use Tests\TestCase;

final class CreatorFindQueryTest extends TestCase
{
    public function testDefaults(): void
    {
        $params = CreatorFindQuery::fromQuery([])->toParams();

        $this->assertSame(null, $params->text);
        $this->assertSame(null, $params->schoolId);
        $this->assertSame(null, $params->ids);
        $this->assertSame(null, $params->withEventsEndingAfter, 'no event filter unless has_upcoming_events');
        $this->assertSame('displayName', $params->page->sortBy);
        $this->assertSame('asc', $params->page->sortDir);
        $this->assertSame(20, $params->page->limit);
        $this->assertSame(0, $params->page->offset);
    }

    public function testParsesAndCastsValues(): void
    {
        $query = CreatorFindQuery::fromQuery([
            'q' => '  isep ', 'schoolId' => '1', 'hasUpcomingEvents' => 'true',
            'ids' => PublicIds::of(3) . ', ' . strtoupper(PublicIds::of(2)) . ',,' . PublicIds::of(3),
            'sortBy' => 'createdAt', 'sortDir' => 'desc', 'limit' => '5', 'offset' => '10',
        ]);

        $this->assertSame('isep', $query->q);
        $this->assertSame(1, $query->schoolId);
        $this->assertSame([PublicIds::of(3), PublicIds::of(2)], $query->ids, 'public UUIDs, lowercased, without duplicates');
        $this->assertSame(true, $query->hasUpcomingEvents);
        $this->assertSame('createdAt', $query->page->sortBy);
        $this->assertSame('desc', $query->page->sortDir);
        $this->assertSame(5, $query->page->limit);
        $this->assertSame(10, $query->page->offset);
    }

    public function testUpcomingEventsUseFromOrNow(): void
    {
        $now = new DateTimeImmutable('2026-11-01T00:00:00Z');
        $this->assertSame($now, CreatorFindQuery::fromQuery(['hasUpcomingEvents' => '1'])->toParams($now)->withEventsEndingAfter);

        $from = CreatorFindQuery::fromQuery(['hasUpcomingEvents' => '1', 'from' => '2026-10-19T00:00:00Z'])->toParams($now);
        $this->assertSame('2026-10-19', $from->withEventsEndingAfter?->format('Y-m-d'));
    }

    public function testInvalidValuesAre422(): void
    {
        foreach ([
            [['ids' => PublicIds::of(2) . ',abc'], 'ids'],
            [['ids' => '2,3'], 'ids'],
            [['ids' => '3f2504e0-4f89-41d3-9a0c-0305e82c3301'], 'ids'],
            [['sortBy' => 'display_name'], 'sortBy'],
            [['schoolId' => '0'], 'schoolId'],
            [['sortBy' => 'email'], 'sortBy'],
            [['sortDir' => 'up'], 'sortDir'],
            [['hasUpcomingEvents' => 'yes'], 'hasUpcomingEvents'],
            [['from' => '2026-11-07'], 'from'],
            [['limit' => '101'], 'limit'],
        ] as [$input, $field]) {
            $e = $this->assertThrows(ValidationException::class, fn () => CreatorFindQuery::fromQuery($input), $field);
            $this->assertSame([$field], array_keys($e->errors));
        }
    }
}
