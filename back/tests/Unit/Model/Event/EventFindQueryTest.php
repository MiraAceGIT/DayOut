<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Core\Validation\ValidationException;
use App\Model\Event\EventFindQuery;
use DateTimeImmutable;
use Tests\Support\Ids;
use Tests\TestCase;

final class EventFindQueryTest extends TestCase
{
    public function testDefaults(): void
    {
        $now = new DateTimeImmutable('2026-11-01T00:00:00Z');
        $params = EventFindQuery::fromQuery([])->toParams($now);

        $this->assertSame($now, $params->endingAfter);
        $this->assertSame(null, $params->text);
        $this->assertSame(null, $params->ids);
        $this->assertSame(null, $params->categories);
        $this->assertSame(null, $params->isFree);
        $this->assertSame(false, $params->onlyAvailable);
        $this->assertSame('startAt', $params->page->sortBy);
        $this->assertSame('asc', $params->page->sortDir);
        $this->assertSame(20, $params->page->limit);
        $this->assertSame(0, $params->page->offset);
    }

    public function testParsesCsvListsAndCastsScalars(): void
    {
        $query = EventFindQuery::fromQuery([
            'ids' => Ids::of(3) . ', ' . strtoupper(Ids::of(1)) . ',,' . Ids::of(3), 'categories' => ['soiree', ' sport '], 'q' => '  jazz ', 'isFree' => 'true',
            'available' => '1', 'creatorId' => strtoupper(Ids::of(7)), 'sortBy' => 'title', 'sortDir' => 'desc', 'limit' => '5',
            'startFrom' => '2026-11-07T00:00:00Z',
        ]);

        $this->assertSame([Ids::of(3), Ids::of(1)], $query->ids, 'lowercased, without duplicates');
        $this->assertSame(['soiree', 'sport'], $query->categories);
        $this->assertSame('jazz', $query->q);
        $this->assertSame(true, $query->isFree);
        $this->assertSame(true, $query->available);
        $this->assertSame(Ids::of(7), $query->creatorId, 'lowercased');
        $this->assertSame('title', $query->page->sortBy);
        $this->assertSame('desc', $query->page->sortDir);
        $this->assertSame(5, $query->page->limit);
        $this->assertSame('2026-11-07', $query->startFrom?->format('Y-m-d'));

        $seeded = 'c0000000-0000-0000-0000-000000000002';
        $this->assertSame($seeded, EventFindQuery::fromQuery(['creatorId' => $seeded])->creatorId, 'any UUID, not only v7');
    }

    public function testBlankValuesAreInactive(): void
    {
        $query = EventFindQuery::fromQuery(['q' => '   ', 'ids' => ' , ', 'categories' => '']);
        $this->assertSame(null, $query->q);
        $this->assertSame(null, $query->ids);
        $this->assertSame(null, $query->categories);
    }

    public function testInvalidValuesAre422(): void
    {
        foreach ([
            [['ids' => Ids::of(1) . ',abc'], 'ids'],
            [['ids' => '1,3'], 'ids'],
            [['categories' => 'Soiree'], 'categories'],
            [['categories' => [['x']]], 'categories'],
            [['sortBy' => 'password'], 'sortBy'],
            [['sortBy' => 'start_at'], 'sortBy'],
            [['sortBy' => 'price_cents'], 'sortBy'],
            [['creatorId' => '7'], 'creatorId'],
            [['creatorId' => 'abc'], 'creatorId'],
            [['creatorId' => '3f2504e0-4f89-41d3-9a0c-0305e82c330'], 'creatorId'],
            [['creatorId' => '3f2504e0-4f89-41d3-9a0c-0305e82c330g'], 'creatorId'],
            [['creatorId' => [Ids::of(7)]], 'creatorId'],
            [['sortDir' => 'up'], 'sortDir'],
            [['isFree' => 'yes'], 'isFree'],
            [['startTo' => '2026-11-07'], 'startTo'],
            [['startFrom' => '2026-11-09T00:00:00Z', 'startTo' => '2026-11-07T00:00:00Z'], 'startTo'],
            [['ids' => Ids::csv(range(1, 51))], 'ids'],
            [['lat' => '91', 'lng' => '2', 'radius' => '3'], 'lat'],
            [['lat' => '48', 'lng' => '181', 'radius' => '3'], 'lng'],
            [['lat' => '48', 'lng' => '2', 'radius' => '0'], 'radius'],
            [['lat' => '48', 'lng' => '2', 'radius' => '21'], 'radius'],
            [['lat' => 'abc', 'lng' => '2', 'radius' => '3'], 'lat'],
        ] as [$input, $field]) {
            $e = $this->assertThrows(ValidationException::class, fn () => EventFindQuery::fromQuery($input), $field);
            $this->assertSame([$field], array_keys($e->errors));
        }
    }

    public function testGeoParamsGoTogether(): void
    {
        foreach ([
            [['lat' => '48.8689'], 'lng'],
            [['lng' => '2.341'], 'lat'],
            [['radius' => '3'], 'lat'],
            [['lat' => '48.8689', 'lng' => '2.341'], 'radius'],
            [['lat' => '48.8689', 'radius' => '3'], 'lng'],
        ] as [$input, $missingField]) {
            $e = $this->assertThrows(ValidationException::class, fn () => EventFindQuery::fromQuery($input), $missingField);
            $this->assertSame([$missingField], array_keys($e->errors));
            $this->assertStringContains('lat, lng and radius', $e->errors[$missingField]);
        }
    }

    public function testGeoParamsPropagateToSearchParams(): void
    {
        $params = EventFindQuery::fromQuery(['lat' => '48.8689', 'lng' => '2.341', 'radius' => '3.5'])->toParams();

        $this->assertSame(48.8689, $params->latitude);
        $this->assertSame(2.341, $params->longitude);
        $this->assertSame(3.5, $params->radiusKm);
    }
}
