<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use App\Model\Event\BoundingBox;
use Tests\HttpTestCase;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;

/**
 * Seed : events 1 a 7 published, 8 et 9 archived, 10 draft.
 * Event 6 : sans coordonnees, lie a une seule categorie inactive (doit sortir sans categorie), termine le 2026-10-30.
 * Le seed est date par rapport au 2026-10-19 : les listes passent `from` pour ne pas dependre du jour du test.
 */
final class EventControllerTest extends HttpTestCase
{
    private const SEED_NOW = '2026-10-19T00:00:00Z';

    private function list(string $query = ''): array
    {
        return $this->get('/v1/events?from=' . self::SEED_NOW . ($query === '' ? '' : "&$query"))->json()['data'];
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return list<int> numeros des evenements du seed
     */
    private static function ids(array $events): array
    {
        return array_map(SeedIds::numberOf(...), array_column($events, 'id'));
    }

    public function testListReturnsOnlyPublishedEventsSortedByStartDate(): void
    {
        $firstPage = $this->get('/v1/events?from=' . self::SEED_NOW)->json()['data'];
        $this->assertSame([20, 0, true, 50], [$firstPage['limit'], $firstPage['offset'], $firstPage['hasMore'], $firstPage['total']]);

        $response = $this->get('/v1/events?from=' . self::SEED_NOW . '&limit=100');
        $this->assertStatus(200, $response);
        $data = $response->json()['data'];
        $this->assertSame(false, $data['hasMore']);

        $ids = self::ids($data['items']);
        sort($ids);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35,
            36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 53, 54, 55], $ids, 'drafts (10, 51), cancelled (52) and archived (8, 9) left out');

        $starts = array_column($data['items'], 'startAt');
        $sorted = $starts;
        sort($sorted);
        $this->assertSame($sorted, $starts, 'items sorted by startAt');
    }

    public function testPagesDoNotOverlap(): void
    {
        $first  = $this->list('limit=3&offset=0');
        $second = $this->list('limit=3&offset=3');

        $this->assertSame(3, $first['limit']);
        $this->assertSame(3, $second['offset']);
        $this->assertCount(3, $first['items']);
        $this->assertCount(3, $second['items']);
        $this->assertSame(true, $first['hasMore']);
        $this->assertSame(true, $second['hasMore']);
        $this->assertSame([], array_intersect(self::ids($first['items']), self::ids($second['items'])));
    }

    public function testInvalidQueryParametersAre422(): void
    {
        $cases = [
            'limit=500'          => ['limit' => 'Must be at most 100'],
            'limit=0'            => ['limit' => 'Must be at least 1'],
            'limit=abc'          => ['limit' => 'Must be an integer'],
            'offset=-1'          => ['offset' => 'Must be at least 0'],
            'offset=20000'       => ['offset' => 'Must be at most 10000'],
            'from=2026-10-19'    => ['from' => 'Must be an ISO 8601 datetime with timezone'],
            'sortBy=start_at'    => ['sortBy' => 'Must be one of: startAt, createdAt, title, price'],
            'creatorId=2'        => ['creatorId' => 'Must be a UUID'],
            'limit=abc&offset=x' => ['limit' => 'Must be an integer', 'offset' => 'Must be an integer'],
        ];
        foreach ($cases as $query => $errors) {
            $error = $this->assertError(422, 'VALIDATION_ERROR', $this->get("/v1/events?$query"));
            $this->assertSame($errors, self::fieldErrors($error), $query);
            $this->assertSame(['Unprocessable Content', '/v1/events', 'Invalid input'], [$error['title'], $error['instance'], $error['detail']],
                'instance without the query string');
        }
    }

    public function testOldRoutesWithoutV1Answer404(): void
    {
        foreach (['/events', '/events/1', '/creators', '/categories', '/schools', '/faq'] as $path) {
            $error = $this->assertError(404, 'NOT_FOUND', $this->get($path));
            $this->assertSame([$path, $path], [$error['instance'], $error['path']], $path);
        }
        $this->assertError(404, 'NOT_FOUND', $this->post('/users', ['email' => 'x@isep.fr']));
        $this->assertStatus(200, $this->get('/health'));
        $this->assertError(404, 'NOT_FOUND', $this->get('/v1/health'));
    }

    public function testCamelCaseQueryParameters(): void
    {
        $this->assertSame([2, 4, 12, 30, 33, 14, 19, 17, 47], self::ids($this->list('creatorId=' . SeedIds::ORGA_EPITA)['items']), 'creatorId (UUID)');
        $this->assertSame([2, 4, 12, 30, 33, 14, 19, 17, 47], self::ids($this->list('creatorId=' . strtoupper(SeedIds::ORGA_EPITA))['items']), 'case-insensitive');
        $this->assertSame([], $this->list('creatorId=' . SeedIds::PENDING)['items'], 'creator without events');
        $this->assertSame([3, 4, 13, 11, 27, 29, 12, 30, 14, 39, 40, 15, 42, 16, 45, 46, 17, 49], self::ids($this->list('isFree=false')['items']));
        $this->assertSame([1], self::ids($this->list('startFrom=2026-11-07T00:00:00Z&startTo=2026-11-08T00:00:00Z')['items']));
        $titles = array_column($this->list('sortBy=title&sortDir=desc&limit=100')['items'], 'title');
        $sorted = $titles;
        // Collation utf8mb4_unicode_ci de la colonne : ni la casse ni les accents ne comptent.
        $fold = static fn (string $title): string => strtolower(strtr($title, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'E', 'à' => 'a', 'â' => 'a', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c', 'œ' => 'oe']));
        usort($sorted, fn (string $a, string $b): int => strcmp($fold($b), $fold($a)));
        $this->assertSame($sorted, $titles, 'sortBy=title&sortDir=desc');
        $byPrice = $this->list('sortBy=price&sortDir=desc&limit=1')['items'];
        $this->assertSame(SeedIds::event(46), $byPrice[0]['id'], 'sortBy=price: 289.00 before the cheaper and the free ones');
    }

    public function testPricesAreDecimalStrings(): void
    {
        $paid = $this->get('/v1/events/' . SeedIds::event(3))->json()['data'];
        $this->assertSame([true, ['amount' => '15.00', 'currency' => 'EUR']], [$paid['isPaid'], $paid['price']]);
        $free = $this->get('/v1/events/' . SeedIds::event(1))->json()['data'];
        $this->assertSame([false, ['amount' => '0.00', 'currency' => 'EUR']], [$free['isPaid'], $free['price']]);
        foreach (['price_cents', 'priceCents', 'currency', 'is_paid'] as $key) {
            $this->assertArrayNotHasKey($key, $paid, $key);
        }
        $this->assertStringContains('"price":{"amount":"15.00","currency":"EUR"}', $this->get('/v1/events/' . SeedIds::event(3))->body);
    }

    public function testOffsetPastTheEndGivesAnEmptyPage(): void
    {
        $page = $this->list('offset=10000');
        $this->assertSame([], $page['items'], 'never page 1 again (infinite scroll)');
        $this->assertSame(false, $page['hasMore']);
    }

    public function testLastFullPageDoesNotClaimAnotherPageExists(): void
    {
        $page = $this->list('limit=1&offset=49');
        $this->assertCount(1, $page['items']);
        $this->assertSame(false, $page['hasMore']);
    }

    public function testDefaultListHidesEventsThatAlreadyEnded(): void
    {
        $items = $this->get('/v1/events?limit=100')->json()['data']['items'];

        $now = time();
        foreach ($items as $event) {
            $this->assertTrue(strtotime($event['endAt']) > $now, "event {$event['id']} has ended");
        }
        $this->assertFalse(in_array(6, self::ids($items), true), 'event 6 ended on 2026-10-30');
    }

    public function testFromKeepsOngoingEventsAndDropsEndedOnes(): void
    {
        // Event 1 : 2026-11-07 20:00 -> 2026-11-08 02:00 UTC ; event 6 : termine le 2026-10-30 23:00 UTC.
        $ids = self::ids($this->get('/v1/events?from=2026-11-07T23:00:00Z')->json()['data']['items']);
        $this->assertTrue(in_array(1, $ids, true), 'ongoing event listed');
        $this->assertFalse(in_array(6, $ids, true), 'ended event hidden');

        // %2B = "+" : 03:00+01:00 = 02:00 UTC, pile la fin de l'event 1, qui n'est plus liste (fin exclue).
        $ids = self::ids($this->get('/v1/events?from=2026-11-08T03:00:00%2B01:00')->json()['data']['items']);
        $this->assertFalse(in_array(1, $ids, true), 'event 1 ended at 02:00 UTC');
        $this->assertTrue(in_array(3, $ids, true), 'later events still listed');
    }

    public function testShowReturnsEventWithCastTypes(): void
    {
        $response = $this->get('/v1/events/' . SeedIds::event(1));

        $this->assertStatus(200, $response);
        $event = $response->json()['data'];
        $this->assertSame(SeedIds::event(1), $event['id']);
        $this->assertSame('soiree-rentree-isep-2026', $event['slug']);
        $this->assertSame(250, $event['capacity']);
        $this->assertSame(false, $event['isPaid']);
        $this->assertSame(['id' => SeedIds::school(1), 'shortName' => 'ISEP'], $event['schoolRestricted']);
        $this->assertSame('2026-11-07T20:00:00+00:00', $event['startAt']);
        $this->assertArrayHasKey('creator', $event);
        $this->assertSame(['id', 'displayName', 'description', 'avatarUrl', 'schoolName'], array_keys($event['creator']));
        $this->assertSame(SeedIds::BDE_ISEP, $event['creator']['id'], 'never the internal user id');
        $this->assertTrue(is_string($event['creator']['displayName']));
    }

    public function testInternalColumnsAreNotExposed(): void
    {
        $events = [$this->get('/v1/events/' . SeedIds::event(1))->json()['data'], ...$this->list()['items']];

        foreach ($events as $event) {
            foreach (['creatorId', 'creator_id', 'restrictedSchoolId', 'publishedAt', 'createdAt', 'updatedAt', 'priceCents'] as $key) {
                $this->assertFalse(array_key_exists($key, $event), "event {$event['id']} exposes $key");
            }
        }
    }

    public function testListItemsCarryTheSameCreatorAsTheDetail(): void
    {
        foreach ($this->list()['items'] as $event) {
            $this->assertSame($this->get('/v1/events/' . $event['id'])->json()['data']['creator'], $event['creator'], "event {$event['id']}");
        }
    }

    public function testShowUnknownEventReturns404(): void
    {
        $unknown = SeedIds::event(99999);
        $error = $this->assertError(404, 'EVENT_NOT_FOUND', $this->get("/v1/events/$unknown"));
        $this->assertSame(['Event not found', 'Not Found', "/v1/events/$unknown", $unknown], [$error['detail'], $error['title'], $error['instance'], $error['id']]);
        $this->assertArrayNotHasKey('errors', $error);
    }

    public function testInvalidIdentifiersReturn404(): void
    {
        foreach (['abc', '0', '-1', '1.5', '1e2', '01', '9223372036854775808'] as $id) {
            $this->assertError(404, 'NOT_FOUND', $this->get('/v1/events/' . $id));
        }
    }

    public function testDraftAndArchivedEventsAreNotExposed(): void
    {
        foreach ([8, 9, 10] as $id) {
            $this->assertError(404, 'EVENT_NOT_FOUND', $this->get('/v1/events/' . SeedIds::event($id)));
        }
    }

    public function testListItemsExposeCoordinatesAndCategories(): void
    {
        $items = $this->list()['items'];

        foreach ($items as $event) {
            $this->assertMapFields($event);
        }
        $byId = array_column($items, null, 'id');
        $this->assertSame(48.8689, $byId[SeedIds::event(1)]['latitude']);
        $this->assertSame(2.341, $byId[SeedIds::event(1)]['longitude']);
        $this->assertSame(
            [['slug' => 'bde', 'label' => 'BDE / Association'], ['slug' => 'soiree', 'label' => 'Soirée']],
            $byId[SeedIds::event(1)]['categories'],
            'categories sorted by label'
        );
        $this->assertSame([['slug' => 'concert', 'label' => 'Concert'], ['slug' => 'culture', 'label' => 'Culture']], $byId[SeedIds::event(4)]['categories']);
    }

    public function testShowExposesCoordinatesAndCategories(): void
    {
        $event = $this->get('/v1/events/' . SeedIds::event(7))->json()['data'];

        $this->assertMapFields($event);
        $this->assertSame(48.8315, $event['latitude']);
        $this->assertSame(2.2729, $event['longitude']);
        $this->assertSame([['slug' => 'exterieur', 'label' => 'Extérieur'], ['slug' => 'sport', 'label' => 'Sport']], $event['categories']);
    }

    public function testEventWithoutCoordinatesNorActiveCategory(): void
    {
        $fromShow = $this->get('/v1/events/' . SeedIds::event(6))->json()['data'];
        $fromList = array_column($this->list()['items'], null, 'id')[SeedIds::event(6)];

        foreach ([$fromShow, $fromList] as $event) {
            $this->assertMapFields($event);
            $this->assertSame(null, $event['latitude']);
            $this->assertSame(null, $event['longitude']);
            $this->assertSame([], $event['categories'], 'inactive category is hidden');
        }
    }

    public function testCategoriesFollowPagination(): void
    {
        $page = $this->list('limit=2&offset=1')['items'];

        $this->assertCount(2, $page);
        foreach ($page as $event) {
            $this->assertSame($event['categories'], $this->get('/v1/events/' . $event['id'])->json()['data']['categories']);
        }
    }

    private function assertMapFields(array $event): void
    {
        $id = 'event ' . ($event['id'] ?? '?');
        foreach (['latitude', 'longitude', 'categories'] as $key) {
            $this->assertArrayHasKey($key, $event, $id);
        }
        $this->assertTrue($event['latitude'] === null || is_float($event['latitude']), "$id latitude float|null");
        $this->assertTrue($event['longitude'] === null || is_float($event['longitude']), "$id longitude float|null");
        $this->assertTrue(is_array($event['categories']) && array_is_list($event['categories']), "$id categories list");
        foreach ($event['categories'] as $category) {
            $this->assertSame(['slug', 'label'], array_keys($category), $id);
            $this->assertTrue(is_string($category['slug']) && is_string($category['label']), $id);
        }
    }

    public function testRadiusFilterKeepsOnlyEventsCloseToTheOrigin(): void
    {
        // Centre : event 1 (48.8689, 2.341). A 1 km, seul l'event 5 (48.8748, 2.3347) le rejoint.
        $ids = self::ids($this->list('lat=48.8689&lng=2.341&radius=1')['items']);
        sort($ids);
        $this->assertSame([1, 5], $ids);

        // Elargi a 20 km : les events a venir avec coordonnees (6 n'en a pas), sans Saclay, Fontainebleau, Lyon ni Les Arcs.
        $ids = self::ids($this->list('lat=48.8689&lng=2.341&radius=20&limit=100')['items']);
        sort($ids);
        $this->assertSame([1, 2, 3, 4, 5, 7, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 25, 26, 27, 28, 29, 30, 32, 33, 34, 35,
            36, 37, 38, 40, 41, 42, 43, 45, 47, 48, 50, 53, 54, 55], $ids);

        $this->assertSame([], $this->list('lat=48&lng=-30&radius=5')['items']);
    }

    public function testRadiusFilterRejectsInvalidAndIncompleteParameters(): void
    {
        $cases = [
            'lat=48.8689&lng=2.341'                => 'radius',
            'lat=48.8689&radius=3'                 => 'lng',
            'lng=2.341&radius=3'                   => 'lat',
            'lat=91&lng=2&radius=3'                => 'lat',
            'lat=48&lng=181&radius=3'              => 'lng',
            'lat=48&lng=2&radius=0'                => 'radius',
            'lat=48&lng=2&radius=21'               => 'radius',
            'lat=48&lng=2&radius=abc'              => 'radius',
        ];
        foreach ($cases as $query => $field) {
            $error = $this->assertError(422, 'VALIDATION_ERROR', $this->get("/v1/events?from=" . self::SEED_NOW . "&$query"));
            $this->assertSame([$field], array_keys(self::fieldErrors($error)), $query);
        }
    }

    public function testWritesAreRejectedWithoutAuthentication(): void
    {
        foreach ([['POST', '/v1/events'], ['PATCH', '/v1/events/' . SeedIds::event(1)], ['DELETE', '/v1/events/' . SeedIds::event(1)]] as [$method, $path]) {
            $response = $this->request($method, $path, ['title' => 'x']);
            $this->assertError(401, 'UNAUTHORIZED', $response);
        }
        $this->assertSame('Soirée de rentrée ISEP 2026', $this->get('/v1/events/' . SeedIds::event(1))->json()['data']['title'], 'nothing changed');
    }

    /** Origine a $distanceKm de l'event 1 (48.8689, 2.341), cap nord-est : hors des axes de la boite englobante. */
    private static function originAt(float $distanceKm, float $bearing): string
    {
        $d = $distanceKm / BoundingBox::EARTH_RADIUS_KM;
        [$phi, $lambda, $theta] = [deg2rad(48.8689), deg2rad(2.341), deg2rad($bearing)];
        $phi2 = asin(sin($phi) * cos($d) + cos($phi) * sin($d) * cos($theta));
        $lambda2 = $lambda + atan2(sin($theta) * sin($d) * cos($phi), cos($d) - sin($phi) * sin($phi2));
        return sprintf('lat=%.6F&lng=%.6F', rad2deg($phi2), rad2deg($lambda2));
    }

    public function testBoundingBoxKeepsAnEventOnTheEdgeOfTheRadius(): void
    {
        foreach ([45.0, 90.0, 180.0, 300.0] as $bearing) {
            $inside = self::ids($this->list(self::originAt(1.99, $bearing) . '&radius=2')['items']);
            $this->assertTrue(in_array(1, $inside, true), "1.99 km at $bearing deg, radius 2");
            $outside = self::ids($this->list(self::originAt(2.01, $bearing) . '&radius=2')['items']);
            $this->assertFalse(in_array(1, $outside, true), "2.01 km at $bearing deg, radius 2");
        }
    }

    public function testPublicSearchIsRateLimitedPerClient(): void
    {
        $pdo = TestDatabase::pdo();
        $config = TestDatabase::config();
        $key = hash_hmac('sha256', '203.0.113.50', $config->rateLimitSecret);
        $insert = $pdo->prepare("INSERT INTO rate_limit_hits (id, bucket, key_hash, hit_at) VALUES (UUID(), 'public_search', ?, UTC_TIMESTAMP())");
        try {
            for ($i = 0; $i < $config->rateLimitPublicSearch; $i++) {
                $insert->execute([$key]);
            }
            $limited = ['X-Forwarded-For' => '203.0.113.50'];
            $error = $this->get('/v1/events?from=' . self::SEED_NOW, $limited);
            $problem = $this->assertError(429, 'TOO_MANY_REQUESTS', $error);
            $this->assertTrue((int) $error->header('Retry-After') > 0, 'Retry-After');
            $this->assertSame((int) $error->header('Retry-After'), $problem['retryAfter'], 'retryAfter member = Retry-After header');
            $this->assertSame('Too Many Requests', $problem['title']);
            $this->assertError(429, 'TOO_MANY_REQUESTS', $this->get('/v1/creators', $limited));
            $this->assertStatus(200, $this->get('/v1/events/' . SeedIds::event(1), $limited)); // le detail n'est pas une recherche
            $this->assertStatus(200, $this->get('/v1/events?from=' . self::SEED_NOW, ['X-Forwarded-For' => '198.51.100.9']));
        } finally {
            $pdo->prepare("DELETE FROM rate_limit_hits WHERE bucket = 'public_search' AND key_hash = ?")->execute([$key]);
        }
    }
}
