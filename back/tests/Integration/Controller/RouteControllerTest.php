<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;

/** Le serveur de test n'a ni clé PRIM ni OSRM joignable (tests/run.php) : les cas nominaux sont couverts en unitaire. */
final class RouteControllerTest extends HttpTestCase
{
    private const EVENT = 'd0000000-0000-0000-0000-000000000005';

    private const EVENT_WITHOUT_LOCATION = 'd0000000-0000-0000-0000-000000000006';

    private const ORIGIN = 'fromLat=48.8606&fromLng=2.3364';

    public function testInvalidParametersAre422(): void
    {
        $problem = $this->assertError(422, 'VALIDATION_ERROR', $this->get('/v1/events/' . self::EVENT . '/routes?mode=plane&fromLat=91'));

        $this->assertSame(['mode', 'fromLat', 'fromLng'], array_keys(self::fieldErrors($problem)));
    }

    public function testUnknownEventIs404AndEventWithoutLocationIs422(): void
    {
        $this->assertError(404, 'EVENT_NOT_FOUND', $this->get('/v1/events/d0000000-0000-0000-0000-0000000000ff/routes?mode=walking&' . self::ORIGIN));
        $this->assertError(422, 'EVENT_LOCATION_MISSING', $this->get('/v1/events/' . self::EVENT_WITHOUT_LOCATION . '/routes?mode=walking&' . self::ORIGIN));
    }

    public function testUnreachableProviderIs503WithRetryAfter(): void
    {
        foreach (['transit', 'driving'] as $mode) {
            $response = $this->get('/v1/events/' . self::EVENT . "/routes?mode=$mode&" . self::ORIGIN);

            $problem = $this->assertError(503, 'ROUTE_UNAVAILABLE', $response);
            $this->assertSame('60', $response->header('Retry-After'), $mode);
            $this->assertSame(60, $problem['retryAfter'] ?? null);
            $this->assertStringNotContains('48.86', $response->body, 'the origin never comes back in an error');
        }
    }
}
