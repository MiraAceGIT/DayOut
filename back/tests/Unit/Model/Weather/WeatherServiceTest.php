<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Weather;

use App\Core\Cache\FileCache;
use App\Core\Clock;
use App\Core\Config;
use App\Core\HttpClient\HttpClient;
use App\Core\Orm\Connection;
use App\Model\Weather\WeatherDto;
use App\Model\Weather\WeatherException;
use App\Model\Weather\WeatherService;
use App\Model\Weather\WeatherStatus;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\TestCase;
use Tests\Unit\Model\Route\FakeHttp;

final class WeatherServiceTest extends TestCase
{
    private const CREATOR = '01a19467-0000-7000-8000-0000000000c1';

    /** Vendredi 15 janvier 10 h → dimanche 17 janvier 18 h (heure de Paris), en extérieur. */
    private const FESTIVAL = '01a19467-0000-7000-8000-000000000001';

    private const NO_PLACE = '01a19467-0000-7000-8000-000000000002';

    private const PAST = '01a19467-0000-7000-8000-000000000003';

    private const FAR = '01a19467-0000-7000-8000-000000000004';

    /** Du 24 au 28 janvier : la prévision s'arrête le 25 (aujourd'hui, 10 janvier, + 15 jours). */
    private const ACROSS_HORIZON = '01a19467-0000-7000-8000-000000000005';

    private FakeHttp $http;

    private FixedClock $clock;

    private WeatherService $service;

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
        $insert = $pdo->prepare("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status,
            latitude, longitude, is_outdoor) VALUES (?, '" . self::CREATOR . "', ?, ?, 'd', ?, ?, 'published', ?, ?, ?)");
        foreach ([
            [self::FESTIVAL, 'festival', '2027-01-15 09:00:00', '2027-01-17 17:00:00', 48.853, 2.3499, 1],
            [self::NO_PLACE, 'sans-lieu', '2027-01-15 17:00:00', '2027-01-15 22:00:00', null, null, 0],
            [self::PAST, 'passe', '2027-01-05 17:00:00', '2027-01-05 22:00:00', 48.853, 2.3499, 0],
            [self::FAR, 'loin', '2027-02-20 17:00:00', '2027-02-20 22:00:00', 48.853, 2.3499, 0],
            [self::ACROSS_HORIZON, 'expo', '2027-01-24 09:00:00', '2027-01-28 17:00:00', 48.853, 2.3499, 0],
        ] as [$id, $slug, $start, $end, $lat, $lng, $outdoor]) {
            $insert->execute([$id, ucfirst($slug), $slug, $start, $end, $lat, $lng, $outdoor]);
        }

        $this->http = new FakeHttp();
        $this->clock = new FixedClock('2027-01-10 11:00:00');
        $cacheDir = getenv('TEST_TMP_DIR') . '/weather-' . bin2hex(random_bytes(4));
        $container = TestContainer::create(new Connection($pdo));
        $container->set(Config::class, static fn (): Config => new Config(openMeteoUrl: 'https://meteo.test'));
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $container->set(HttpClient::class, fn (): HttpClient => $this->http);
        $container->set(FileCache::class, fn (): FileCache => new FileCache($cacheDir, $this->clock));
        $this->service = $container->get(WeatherService::class);
    }

    /**
     * Réponse Open-Meteo pour ces jours, toutes les heures : pluie à 70 % le 16, 10 % sinon.
     * @param list<string> $dates
     */
    private static function openMeteo(array $dates): array
    {
        $hourly = ['time' => [], 'weather_code' => [], 'temperature_2m' => [], 'precipitation_probability' => []];
        foreach ($dates as $date) {
            for ($h = 0; $h < 24; $h++) {
                $hourly['time'][] = sprintf('%sT%02d:00', $date, $h);
                $hourly['weather_code'][] = $date === '2027-01-16' ? 61 : 3;
                $hourly['temperature_2m'][] = 5.4;
                $hourly['precipitation_probability'][] = $date === '2027-01-16' ? 70 : 10;
            }
        }
        $count = count($dates);
        return ['daily' => [
            'time' => $dates, 'weather_code' => array_fill(0, $count, 3), 'temperature_2m_min' => array_fill(0, $count, 3.2),
            'temperature_2m_max' => array_fill(0, $count, 9.6), 'precipitation_probability_max' => array_fill(0, $count, 40),
            'wind_speed_10m_max' => array_fill(0, $count, 24.4),
        ], 'hourly' => $hourly];
    }

    private static function json(WeatherDto $dto): array
    {
        return json_decode(json_encode($dto, JSON_THROW_ON_ERROR), true);
    }

    public function testGivesEachDayOfAFestivalFromOneCallThenFromTheCache(): void
    {
        $this->http->answers(200, self::openMeteo(['2027-01-15', '2027-01-16', '2027-01-17']));

        $weather = self::json($this->service->forEvent(self::FESTIVAL));
        $again = self::json($this->service->forEvent(self::FESTIVAL));

        $this->assertCount(1, $this->http->calls, 'second visit served from the cache');
        $this->assertSame(['2027-01-15', '2027-01-17'], [$this->http->lastQuery()['start_date'], $this->http->lastQuery()['end_date']]);
        $this->assertSame($weather, $again);
        $this->assertSame(['forecast', true, null], [$weather['status'], $weather['isOutdoor'], $weather['availableFrom']]);
        $this->assertSame(['2027-01-15', '2027-01-16', '2027-01-17'], array_column($weather['days'], 'date'));

        $friday = $weather['days'][0];
        $this->assertSame([true, 3, 3, 10, 40, 24, false], [$friday['available'], $friday['weatherCode'], $friday['temperatureMin'],
            $friday['temperatureMax'], $friday['precipitationProbability'], $friday['windSpeedMax'], $friday['rainLikely']]);
        $this->assertSame(['2027-01-15T09:00:00+00:00', '2027-01-15T12:00:00+00:00', '2027-01-15T16:00:00+00:00',
            '2027-01-15T19:00:00+00:00', '2027-01-15T22:00:00+00:00'], array_column($friday['hours'], 'time'), '10 h à 23 h à Paris');
        $this->assertSame(['weatherCode' => 3, 'temperature' => 5, 'precipitationProbability' => 10],
            array_diff_key($friday['hours'][0], ['time' => true]));
        $this->assertTrue($weather['days'][1]['rainLikely'], 'samedi : 70 % pendant le festival');
        $this->assertSame(['name' => 'Open-Meteo', 'url' => 'https://open-meteo.com/'], $weather['source']);
    }

    public function testDaysBeyondTheHorizonSayWhenTheirForecastArrives(): void
    {
        $this->http->answers(200, self::openMeteo(['2027-01-24', '2027-01-25']));

        $days = self::json($this->service->forEvent(self::ACROSS_HORIZON))['days'];

        $this->assertSame('2027-01-25', $this->http->lastQuery()['end_date'], 'never asks past the horizon');
        $this->assertSame([true, true, false, false, false], array_column($days, 'available'));
        $this->assertSame([null, null, '2027-01-11', '2027-01-12', '2027-01-13'], array_column($days, 'availableFrom'));
    }

    public function testNeedsNoCallWithoutPlaceOnceOverOrTooFar(): void
    {
        $this->assertSame(['no_location', []], array_values(array_intersect_key(self::json($this->service->forEvent(self::NO_PLACE)), ['status' => 1, 'days' => 1])));
        $this->assertSame(WeatherStatus::Past, $this->service->forEvent(self::PAST)->status);

        $far = $this->service->forEvent(self::FAR);
        $this->assertSame([WeatherStatus::TooFar, '2027-02-05', []], [$far->status, $far->availableFrom, $far->days]);
        $this->assertCount(0, $this->http->calls);
    }

    public function testAnOutageIsRememberedForFiveMinutes(): void
    {
        $this->http->fails();

        foreach (['first visit', 'second visit'] as $case) {
            $e = $this->assertThrows(WeatherException::class, fn () => $this->service->forEvent(self::FESTIVAL), $case);
            $this->assertSame('WEATHER_UNAVAILABLE', $e->errorCode);
        }
        $this->assertCount(1, $this->http->calls, 'the second visit does not wait for Open-Meteo');

        $this->clock->advance('PT6M');
        $this->assertThrows(WeatherException::class, fn () => $this->service->forEvent(self::FESTIVAL));
        $this->assertCount(2, $this->http->calls, 'tried again after 5 minutes');
    }
}
