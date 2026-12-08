<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route\Provider;

use App\Core\Config;
use App\Core\ErrorKind;
use App\Model\Route\GeoPoint;
use App\Model\Route\Provider\PrimClient;
use App\Model\Route\Provider\PrimRoutePlanner;
use App\Model\Route\RouteException;
use App\Model\Route\SectionType;
use App\Model\Route\TransitMode;
use App\Model\Route\TravelMode;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;
use Tests\Unit\Model\Route\FakeHttp;

final class PrimRoutePlannerTest extends TestCase
{
    private FakeHttp $http;

    public function setUp(): void
    {
        $this->http = new FakeHttp();
    }

    private function planner(?string $apiKey = 'secret'): PrimRoutePlanner
    {
        return new PrimRoutePlanner(new PrimClient($this->http, new Config(idfmApiKey: $apiKey, primUrl: 'https://prim.test/navitia')));
    }

    private function plan(?DateTimeImmutable $arriveBy = null, ?string $apiKey = 'secret'): \App\Model\Route\RouteDto
    {
        return $this->planner($apiKey)->plan(TravelMode::Transit, new GeoPoint(48.8606, 2.3364), new GeoPoint(48.8483, 2.3959), $arriveBy);
    }

    /** @return array<string, mixed> */
    public static function navitiaJourney(): array
    {
        return ['journeys' => [[
            'duration' => 1401,
            'nb_transfers' => 0,
            'departure_date_time' => '20261205T130809',
            'arrival_date_time' => '20261205T133130',
            'sections' => [
                ['type' => 'crow_fly', 'duration' => 0],
                ['type' => 'street_network', 'mode' => 'walking', 'duration' => 455,
                    'from' => ['embedded_type' => 'address', 'address' => ['name' => 'Place du Carrousel']],
                    'to' => ['embedded_type' => 'stop_point', 'stop_point' => ['name' => 'Palais Royal - Musée du Louvre']],
                    'geojson' => ['coordinates' => [[2.3364, 48.8606], [2.3367, 48.8622]], 'properties' => [['length' => 310]]]],
                ['type' => 'public_transport', 'duration' => 749,
                    'display_informations' => ['physical_mode' => 'Métro', 'code' => '1', 'color' => 'FFBE00', 'text_color' => '000000',
                        'direction' => 'Château de Vincennes (Paris)'],
                    'stop_date_times' => array_fill(0, 9, []),
                    'from' => ['embedded_type' => 'stop_point', 'stop_point' => ['name' => 'Palais Royal - Musée du Louvre']],
                    'to' => ['embedded_type' => 'stop_point', 'stop_point' => ['name' => 'Nation']],
                    'geojson' => ['coordinates' => [[2.3367, 48.8622], [2.3959, 48.8483]]]],
                ['type' => 'waiting', 'duration' => 120],
                ['type' => 'teleport', 'duration' => 30],
            ],
        ]]];
    }

    public function testTranslatesTheNavitiaJourneyIntoDayOutSections(): void
    {
        $this->http->answers(200, self::navitiaJourney());

        $route = $this->plan();

        $this->assertSame([TravelMode::Transit, 1401, 0], [$route->mode, $route->durationSeconds, $route->transfers]);
        $this->assertSame('2026-12-05T13:08:09+01:00', $route->departureAt->format(DATE_ATOM));
        $this->assertSame([SectionType::Walk, SectionType::Transit, SectionType::Wait], array_map(static fn ($s) => $s->type, $route->sections));
        [$walk, $metro] = $route->sections;
        $this->assertSame([310, 'Palais Royal - Musée du Louvre', [[48.8606, 2.3364], [48.8622, 2.3367]]], [$walk->distanceMeters, $walk->to, $walk->path]);
        $this->assertSame([TransitMode::Metro, '1', '#FFBE00', '#000000', 8, 'Nation'],
            [$metro->mode, $metro->line, $metro->color, $metro->textColor, $metro->stopCount, $metro->to]);
    }

    public function testSendsTheKeyAndLongitudeFirstCoordinates(): void
    {
        $this->http->answers(200, self::navitiaJourney());
        $this->plan();

        $this->assertSame(['apiKey' => 'secret'], $this->http->calls[0]['headers']);
        $this->assertStringContains('https://prim.test/navitia/journeys?', $this->http->calls[0]['url']);
        $this->assertSame(['from' => '2.336400;48.860600', 'to' => '2.395900;48.848300', 'count' => '1'], $this->http->lastQuery());
    }

    public function testAsksToArriveForTheGivenParisTime(): void
    {
        $this->http->answers(200, self::navitiaJourney());
        $this->plan(new DateTimeImmutable('2026-12-15 18:00:00', new DateTimeZone('UTC')));

        $query = $this->http->lastQuery();
        $this->assertSame(['20261215T190000', 'arrival'], [$query['datetime'], $query['datetime_represents']]);
    }

    public function testNoSolutionIsANotFoundAndAnOutageIsUnavailable(): void
    {
        $this->http->answers(404, ['error' => ['id' => 'no_solution', 'message' => 'no solution found']]);
        $this->assertSame(ErrorKind::NotFound, $this->assertThrowsRoute(fn () => $this->plan())->kind);

        $this->http = (new FakeHttp())->answers(200, ['journeys' => []]);
        $this->assertSame('ROUTE_NOT_FOUND', $this->assertThrowsRoute(fn () => $this->plan())->errorCode);

        foreach ([(new FakeHttp())->answers(500, ['message' => 'boom']), (new FakeHttp())->answers(401, ['message' => 'bad key']), (new FakeHttp())->fails()] as $http) {
            $this->http = $http;
            $this->assertSame(ErrorKind::Unavailable, $this->assertThrowsRoute(fn () => $this->plan())->kind);
        }
    }

    public function testWithoutAKeyPrimIsNeverCalled(): void
    {
        $e = $this->assertThrowsRoute(fn () => $this->plan(null, null));
        $this->assertSame(['ROUTE_UNAVAILABLE', []], [$e->errorCode, $this->http->calls]);
    }

    private function assertThrowsRoute(callable $fn): RouteException
    {
        return $this->assertThrows(RouteException::class, $fn);
    }
}
