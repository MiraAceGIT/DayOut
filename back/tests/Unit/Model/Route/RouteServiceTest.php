<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route;

use App\Core\Cache\FileCache;
use App\Core\Clock;
use App\Core\Config;
use App\Core\HttpClient\HttpClient;
use App\Core\Orm\Connection;
use App\Model\Route\RouteException;
use App\Model\Route\RouteQuery;
use App\Model\Route\RouteService;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\TestCase;
use Tests\Unit\Model\Route\Provider\PrimRoutePlannerTest;

final class RouteServiceTest extends TestCase
{
    private const CONCERT = '01a19467-0000-7000-8000-000000000001';

    private const NO_PLACE = '01a19467-0000-7000-8000-000000000002';
    private const CREATOR = '01a19467-0000-7000-8000-0000000000c1';

    private FakeHttp $http;

    private FixedClock $clock;

    private RouteService $service;

    public function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE events (
            id TEXT PRIMARY KEY, creator_id TEXT, title TEXT, slug TEXT, description TEXT, cover_image_url TEXT,
            start_at TEXT, end_at TEXT, venue_name TEXT, address_line TEXT, city TEXT, postal_code TEXT,
            latitude REAL, longitude REAL, capacity INTEGER, registered_count INTEGER DEFAULT 0,
            price_cents INTEGER DEFAULT 0, currency TEXT DEFAULT "EUR", is_paid INTEGER DEFAULT 0,
            external_ticket_url TEXT, school_restricted INTEGER DEFAULT 0, restricted_school_id TEXT, is_outdoor INTEGER DEFAULT 0,
            status TEXT, published_at TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, first_name TEXT, last_name TEXT, school_id TEXT,
            avatar_url TEXT, bio TEXT, banned INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY, display_name TEXT, description TEXT)');
        $pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT)');
        $pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT, label TEXT, active INTEGER)');
        $pdo->exec('CREATE TABLE event_categories (event_id TEXT, category_id TEXT, PRIMARY KEY(event_id, category_id))');
        $pdo->exec("INSERT INTO users VALUES ('" . self::CREATOR . "', 'Camille', 'Martin', NULL, NULL, NULL, 0)");
        $pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status, latitude, longitude) VALUES
            ('" . self::CONCERT . "', '" . self::CREATOR . "', 'Concert', 'concert', 'd', '2026-12-15 18:00:00', '2026-12-15 23:00:00', 'published', 48.853, 2.3499),
            ('" . self::NO_PLACE . "', '" . self::CREATOR . "', 'Sans lieu', 'sans-lieu', 'd', '2026-12-15 18:00:00', '2026-12-15 23:00:00', 'published', NULL, NULL)");

        $this->http = new FakeHttp();
        $this->clock = new FixedClock('2026-12-05 12:00:00');
        $cacheDir = getenv('TEST_TMP_DIR') . '/routes-' . bin2hex(random_bytes(4));
        $container = TestContainer::create(new Connection($pdo));
        $container->set(Config::class, static fn (): Config => new Config(idfmApiKey: 'secret'));
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $container->set(HttpClient::class, fn (): HttpClient => $this->http);
        $container->set(FileCache::class, fn (): FileCache => new FileCache($cacheDir, $this->clock));
        $this->service = $container->get(RouteService::class);
    }

    private static function query(string $mode): RouteQuery
    {
        return RouteQuery::fromQuery(['mode' => $mode, 'fromLat' => '48.8606', 'fromLng' => '2.3364']);
    }

    public function testAimsToArriveForTheStartAndServesARepeatFromTheCache(): void
    {
        $this->http->answers(200, PrimRoutePlannerTest::navitiaJourney());

        $first = $this->service->toEvent(self::CONCERT, self::query('transit'));
        $again = $this->service->toEvent(self::CONCERT, self::query('transit'));

        $this->assertCount(1, $this->http->calls);
        $this->assertSame(['20261215T190000', 'arrival'], [$this->http->lastQuery()['datetime'], $this->http->lastQuery()['datetime_represents']]);
        $this->assertSame(json_encode($first), json_encode($again));
    }

    public function testLeavesNowWhenPrimHasNoTimetableYetOrTheEventIsImminent(): void
    {
        $this->http->answers(404, ['error' => ['id' => 'date_out_of_bounds']])->answers(200, PrimRoutePlannerTest::navitiaJourney());
        $this->service->toEvent(self::CONCERT, self::query('transit'));
        $this->assertCount(2, $this->http->calls);
        $this->assertArrayNotHasKey('datetime', $this->http->lastQuery());

        $this->clock->advance('P10DT5H30M');
        $this->service->toEvent(self::CONCERT, self::query('transit'));
        $this->assertArrayNotHasKey('datetime', $this->http->lastQuery(), 'starts in 30 min: leave now');
    }

    public function testCachesPerModeAndRefusesAnEventWithoutCoordinates(): void
    {
        $this->http->answers(200, ['code' => 'Ok', 'routes' => [['duration' => 600, 'distance' => 2000, 'geometry' => ['coordinates' => []]]]]);
        $this->service->toEvent(self::CONCERT, self::query('walking'));
        $this->service->toEvent(self::CONCERT, self::query('driving'));
        $this->assertCount(2, $this->http->calls);

        $e = $this->assertThrows(RouteException::class, fn () => $this->service->toEvent(self::NO_PLACE, self::query('walking')));
        $this->assertSame('EVENT_LOCATION_MISSING', $e->errorCode);
        $this->assertCount(2, $this->http->calls);
    }
}
