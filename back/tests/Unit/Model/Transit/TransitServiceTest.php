<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Transit;

use App\Controller\TransitController;
use App\Core\Cache\FileCache;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\Http\ExceptionRenderer;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Model\Event\EventException;
use App\Model\Transit\TransitException;
use App\Model\Transit\TransitService;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\PublicIds;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class FakeOverpass implements HttpClient
{
    /** @var list<string> */
    public array $queries = [];

    public ?string $body = null;

    public function postForm(string $url, array $fields, float $timeoutSeconds): string
    {
        $this->queries[] = $fields['data'];
        return $this->body ?? throw new HttpClientException('Connection refused');
    }

    public function get(string $url, array $headers, float $timeoutSeconds): string
    {
        throw new HttpClientException('Connection refused');
    }
}

final class TransitServiceTest extends TestCase
{
    private FakeOverpass $http;
    private FixedClock $clock;
    private TransitService $service;
    private TransitController $controller;

    public function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE events (
            id INTEGER PRIMARY KEY, creator_id INTEGER, title TEXT, slug TEXT, description TEXT, cover_image_url TEXT,
            start_at TEXT, end_at TEXT, venue_name TEXT, address_line TEXT, city TEXT, postal_code TEXT,
            latitude REAL, longitude REAL, capacity INTEGER, registered_count INTEGER DEFAULT 0,
            price_cents INTEGER DEFAULT 0, currency TEXT DEFAULT "EUR", is_paid INTEGER DEFAULT 0,
            external_ticket_url TEXT, school_restricted INTEGER DEFAULT 0, restricted_school_id INTEGER,
            status TEXT, published_at TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, school_id INTEGER,
            avatar_url TEXT, bio TEXT, banned INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE creator_profiles (user_id INTEGER PRIMARY KEY, display_name TEXT, description TEXT)');
        $pdo->exec('CREATE TABLE schools (id INTEGER PRIMARY KEY, name TEXT, short_name TEXT)');
        $pdo->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY, slug TEXT, label TEXT, active INTEGER)');
        $pdo->exec('CREATE TABLE event_categories (event_id INTEGER, category_id INTEGER, PRIMARY KEY(event_id, category_id))');
        $pdo->exec("INSERT INTO users VALUES (2, 'Camille', 'Martin', NULL, NULL, NULL, 0)");
        PublicIds::addTo($pdo);
        $pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status, latitude, longitude) VALUES
            (1, 2, 'Concert', 'concert', 'd', '2026-12-15 19:00:00', '2026-12-15 23:00:00', 'published', 48.853, 2.3499),
            (2, 2, 'Sans lieu', 'sans-lieu', 'd', '2026-12-15 19:00:00', '2026-12-15 23:00:00', 'published', NULL, NULL),
            (3, 2, 'Brouillon', 'brouillon', 'd', '2026-12-15 19:00:00', '2026-12-15 23:00:00', 'draft', 48.853, 2.3499)");

        $this->http = new FakeOverpass();
        $this->clock = new FixedClock();
        $cacheDir = getenv('TEST_TMP_DIR') . '/transit-' . bin2hex(random_bytes(4));
        $container = TestContainer::create(new Connection($pdo));
        $container->set(HttpClient::class, fn (): HttpClient => $this->http);
        $container->set(FileCache::class, fn (): FileCache => new FileCache($cacheDir, $this->clock));
        $this->service = $container->get(TransitService::class);
        $this->controller = $container->get(TransitController::class);
    }

    private function overpassFinds(array ...$elements): void
    {
        $this->http->body = json_encode(['elements' => $elements], JSON_THROW_ON_ERROR);
    }

    public function testAsksOverpassAroundTheEventAndReturnsTheNearestStops(): void
    {
        $this->overpassFinds(
            NearestStopsTest::node(48.8531, 2.3499, ['railway' => 'station', 'station' => 'subway', 'name' => 'Cite']),
            NearestStopsTest::node(48.8540, 2.3499, ['highway' => 'bus_stop', 'name' => 'Parvis', 'route_ref' => '47']),
        );

        $stops = $this->service->nearEvent(1);

        $this->assertSame(['Cite', 'Parvis'], array_map(static fn ($s): string => $s->name, $stops));
        $this->assertCount(1, $this->http->queries);
        $this->assertStringContains('(around:800,48.853000,2.349900)', $this->http->queries[0]);
        $this->assertStringContains('[out:json]', $this->http->queries[0]);
    }

    public function testServesTheSameStopsFromTheCacheForADay(): void
    {
        $this->overpassFinds(NearestStopsTest::node(48.8540, 2.3499, ['highway' => 'bus_stop', 'name' => 'Parvis', 'route_ref' => '47;21']));
        $first = $this->service->nearEvent(1);

        $this->http->body = null;
        $this->clock->advance('PT23H');
        $this->assertSame(json_encode($first), json_encode($this->service->nearEvent(1)), 'same answer, rebuilt from the cache');
        $this->assertCount(1, $this->http->queries);

        $this->clock->advance('PT1H');
        $this->assertThrows(TransitException::class, fn () => $this->service->nearEvent(1), 'expired, Overpass asked again');
        $this->assertCount(2, $this->http->queries);
    }

    public function testAnUnreachableOrBrokenOverpassIsA503WithoutDetail(): void
    {
        $this->assertThrows(TransitException::class, fn () => $this->service->nearEvent(1), 'unreachable');

        $this->http->body = '<html>Too busy</html>';
        $e = $this->assertThrows(TransitException::class, fn () => $this->service->nearEvent(1), 'not JSON');

        $problem = self::payload(ExceptionRenderer::render($e, '/v1/events/1/transit-stops'));
        $this->assertSame([503, 'TRANSIT_UNAVAILABLE'], [$problem['status'], $problem['code']]);
        $this->assertStringNotContains('Overpass', json_encode($problem, JSON_THROW_ON_ERROR), 'cause kept in the logs');
    }

    public function testAnEventWithoutCoordinatesHasNoStopsAndCallsNobody(): void
    {
        $this->assertSame([], $this->service->nearEvent(2));
        $this->assertSame([], $this->http->queries);
    }

    public function testOnlyPublishedEventsAreLookedUp(): void
    {
        $this->assertThrows(EventException::class, fn () => $this->service->nearEvent(3), 'draft');
        $this->assertThrows(EventException::class, fn () => $this->service->nearEvent(99), 'missing');
        $this->assertSame([], $this->http->queries);
    }

    public function testTheControllerAnswersCacheableJson(): void
    {
        $this->overpassFinds(NearestStopsTest::node(48.8540, 2.3499, ['highway' => 'bus_stop', 'name' => 'Parvis']));
        $request = (new Request('GET', '/v1/events/1/transit-stops'))->withParams(['id' => '1']);

        $response = $this->controller->findNearEvent($request);

        $this->assertSame(200, $response->status);
        $this->assertSame('public, max-age=3600', $response->header('Cache-Control'));
        $this->assertSame(
            ['name', 'mode', 'lines', 'latitude', 'longitude', 'walkingDistanceMeters', 'walkingMinutes'],
            array_keys(json_decode(json_encode(self::payload($response), JSON_THROW_ON_ERROR), true)['data'][0]),
        );
    }
}
