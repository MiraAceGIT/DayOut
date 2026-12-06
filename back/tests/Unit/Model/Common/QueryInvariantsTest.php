<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Common;

use App\Model\Common\PageRequest;
use App\Model\Creator\CreatorFindQuery;
use App\Model\Creator\CreatorSearchParams;
use App\Model\Event\EventFindQuery;
use App\Model\Event\EventSearchParams;
use App\Model\Faq\FaqFindQuery;
use App\Model\Faq\FaqSearchParams;
use App\Model\Planning\PlanningFindQuery;
use App\Model\Route\GeoPoint;
use App\Model\Route\RouteQuery;
use App\Model\Route\TravelMode;
use DateTimeImmutable;
use LogicException;
use Tests\TestCase;

/** Requetes de recherche et parametres des DAO : jamais invalides, meme construits a la main (sans fromQuery). */
final class QueryInvariantsTest extends TestCase
{
    private const ID = '01a19467-0000-7000-8000-000000000001';

    /** @param array<string, callable(): mixed> $cases */
    private function assertAllRejected(array $cases): void
    {
        foreach ($cases as $name => $build) {
            $this->assertThrows(LogicException::class, $build, $name);
        }
    }

    public function testValidQueriesAreBuilt(): void
    {
        $from = new DateTimeImmutable('2027-01-16T00:00:00Z');
        $built = [
            new PageRequest(),
            new PageRequest('startAt', 'desc', PageRequest::MAX_LIMIT, PageRequest::MAX_OFFSET),
            new EventFindQuery(),
            EventFindQuery::fromQuery(['q' => ' concert ', 'ids' => strtoupper(self::ID), 'categories' => 'soiree,sport',
                'lat' => '48.85', 'lng' => '2.35', 'radius' => '3', 'sortBy' => 'price', 'available' => 'true']),
            new EventSearchParams(startFrom: $from, startTo: $from->modify('+1 day'), latitude: 48.85, longitude: 2.35, radiusKm: 1.0),
            new CreatorFindQuery(schoolId: self::ID, page: new PageRequest('displayName')),
            new CreatorSearchParams(text: 'garage', ids: [self::ID]),
            new FaqFindQuery(q: 'inscription'),
            new FaqSearchParams(page: new PageRequest('sortOrder')),
            new PlanningFindQuery(new PageRequest('day')),
            RouteQuery::fromQuery(['mode' => 'walking', 'fromLat' => '48.8566123', 'fromLng' => '2.3522456']),
        ];
        $this->assertSame(11, count($built));
    }

    public function testPaginationStaysWithinItsBounds(): void
    {
        $this->assertAllRejected([
            'limit 0'          => fn () => new PageRequest(limit: 0),
            'limit too large'  => fn () => new PageRequest(limit: PageRequest::MAX_LIMIT + 1),
            'negative offset'  => fn () => new PageRequest(offset: -1),
            'offset too large' => fn () => new PageRequest(offset: PageRequest::MAX_OFFSET + 1),
            'sort direction'   => fn () => new PageRequest(sortDir: 'up'),
            'blank sort key'   => fn () => new PageRequest(sortBy: ''),
            'event sort key'   => fn () => new EventFindQuery(page: new PageRequest('displayName')),
            'creator sort key' => fn () => new CreatorSearchParams(page: new PageRequest('price')),
            'faq sort key'     => fn () => new FaqFindQuery(page: new PageRequest('day')),
            'planning sort'    => fn () => new PlanningFindQuery(new PageRequest('price')),
        ]);
    }

    public function testFiltersAreCleanAndConsistent(): void
    {
        $from = new DateTimeImmutable('2027-01-16T00:00:00Z');
        $this->assertAllRejected([
            'blank text'          => fn () => new EventFindQuery(q: '  '),
            'text too long'       => fn () => new FaqSearchParams(text: str_repeat('a', 101)),
            'uppercase id'        => fn () => new EventFindQuery(ids: [strtoupper(self::ID)]),
            'id not a uuid'       => fn () => new FaqFindQuery(ids: ['42']),
            'duplicate ids'       => fn () => new CreatorSearchParams(ids: [self::ID, self::ID]),
            'empty id list'       => fn () => new EventSearchParams(ids: []),
            'too many ids'        => fn () => new CreatorFindQuery(ids: array_map(
                static fn (int $i): string => sprintf('01a19467-0000-7000-8000-%012d', $i), range(1, 51))),
            'category slug'       => fn () => new EventFindQuery(categories: ['Soiree']),
            'creator id'          => fn () => new EventSearchParams(creatorId: 'garage'),
            'school id'           => fn () => new CreatorFindQuery(schoolId: 'isep'),
            'period reversed'     => fn () => new EventFindQuery(startFrom: $from, startTo: $from),
            'centre without radius' => fn () => new EventFindQuery(lat: 48.85, lng: 2.35),
            'radius too large'    => fn () => new EventSearchParams(latitude: 48.85, longitude: 2.35, radiusKm: 50.0),
            'latitude out of range' => fn () => new EventFindQuery(lat: 95.0, lng: 2.35, radius: 3.0),
        ]);
    }

    public function testARouteNeverCarriesTheExactPosition(): void
    {
        $query = RouteQuery::fromQuery(['mode' => 'walking', 'fromLat' => '48.8566123', 'fromLng' => '2.3522456']);
        $this->assertSame([48.8566, 2.3522], [$query->from->lat, $query->from->lng]);

        $this->assertThrows(LogicException::class, fn () => new RouteQuery(TravelMode::Walking, new GeoPoint(48.8566123, 2.3522456)));
    }
}
