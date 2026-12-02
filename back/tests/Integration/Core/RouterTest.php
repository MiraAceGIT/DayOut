<?php
declare(strict_types=1);

namespace Tests\Integration\Core;

use Tests\HttpTestCase;

final class RouterTest extends HttpTestCase
{
    public function testUnknownRouteReturns404WithPath(): void
    {
        $error = $this->assertError(404, 'NOT_FOUND', $this->get('/nope?token=secret'));
        $this->assertSame(['/nope', '/nope', 'Not Found'], [$error['path'], $error['instance'], $error['title']]);
    }

    public function testNonNumericIdDoesNotMatchTheRoute(): void
    {
        $error = $this->assertError(404, 'NOT_FOUND', $this->get('/v1/events/abc'));
        $this->assertSame('Route not found', $error['detail']);
    }

    public function testTrailingSlashIsIgnored(): void
    {
        $this->assertStatus(200, $this->get('/v1/events/'));
    }

    public function testWrongMethodReturns405WithAllowHeader(): void
    {
        $response = $this->request('PUT', '/v1/events', ['title' => 'x']);

        $this->assertError(405, 'METHOD_NOT_ALLOWED', $response);
        $this->assertSame('GET, POST', $response->header('Allow'));
    }
}
