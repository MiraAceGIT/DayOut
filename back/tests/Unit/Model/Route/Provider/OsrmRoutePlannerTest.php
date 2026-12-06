<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route\Provider;

use App\Core\Config;
use App\Core\ErrorKind;
use App\Model\Route\GeoPoint;
use App\Model\Route\Provider\OsrmRoutePlanner;
use App\Model\Route\RouteException;
use App\Model\Route\SectionType;
use App\Model\Route\TravelMode;
use Tests\Support\FixedClock;
use Tests\TestCase;
use Tests\Unit\Model\Route\FakeHttp;

final class OsrmRoutePlannerTest extends TestCase
{
    private FakeHttp $http;

    public function setUp(): void
    {
        $this->http = new FakeHttp();
    }

    private function plan(TravelMode $mode): \App\Model\Route\RouteDto
    {
        $planner = new OsrmRoutePlanner($this->http, new Config(osrmUrl: 'https://osrm.test'), new FixedClock('2026-12-05 12:00:00'));
        return $planner->plan($mode, new GeoPoint(48.8606, 2.3364), new GeoPoint(48.8483, 2.3959), null);
    }

    public function testUsesOneServerPerProfileAndReturnsASingleSection(): void
    {
        $this->http->answers(200, ['code' => 'Ok', 'routes' => [['duration' => 1499.6, 'distance' => 5230.2,
            'geometry' => ['coordinates' => [[2.3364, 48.8606], [2.3959, 48.8483]]]]]]);

        $route = $this->plan(TravelMode::Cycling);

        $this->assertStringContains('https://osrm.test/routed-bike/route/v1/driving/2.336400,48.860600;2.395900,48.848300?', $this->http->calls[0]['url']);
        $this->assertSame([TravelMode::Cycling, 1500, 5230, 0], [$route->mode, $route->durationSeconds, $route->distanceMeters, $route->transfers]);
        $this->assertSame('2026-12-05T12:25:00+00:00', $route->arrivalAt->format(DATE_ATOM));
        $this->assertCount(1, $route->sections);
        $this->assertSame([SectionType::Cycle, [[48.8606, 2.3364], [48.8483, 2.3959]]], [$route->sections[0]->type, $route->sections[0]->path]);

        $this->plan(TravelMode::Walking);
        $this->plan(TravelMode::Driving);
        $this->assertStringContains('/routed-foot/', $this->http->calls[1]['url']);
        $this->assertStringContains('/routed-car/', $this->http->calls[2]['url']);
    }

    public function testNoRouteIsANotFoundAndAnOutageIsUnavailable(): void
    {
        $this->http->answers(400, ['code' => 'NoRoute']);
        $e = $this->assertThrows(RouteException::class, fn () => $this->plan(TravelMode::Driving));
        $this->assertSame(ErrorKind::NotFound, $e->kind);

        $this->http = (new FakeHttp())->fails();
        $e = $this->assertThrows(RouteException::class, fn () => $this->plan(TravelMode::Driving));
        $this->assertSame(ErrorKind::Unavailable, $e->kind);
    }
}
