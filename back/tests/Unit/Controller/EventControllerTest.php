<?php
declare(strict_types=1);

namespace Tests\Unit\Controller;

use App\Controller\EventController;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Http\Kernel;
use App\Core\Request;
use Tests\Support\AppRouter;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class EventControllerTest extends TestCase
{
    public function testInvalidIdIs404BeforeConnectingToDatabase(): void
    {
        $controller = TestContainer::create(TestContainer::noDatabase())->get(EventController::class);
        foreach (['', 'abc', '0', '-1', '1.5', '1e2', '01', '+1', ' 1', "1\n", '9223372036854775808', str_repeat('9', 100)] as $id) {
            $error = $this->assertThrows(HttpException::class,
                fn () => $controller->findOne(new Request('GET', '/events/' . $id, params: ['id' => $id])));
            $this->assertSame(404, $error->status);
        }
    }

    public function testInvalidRoutesReturnRealHttp404(): void
    {
        $kernel = new Kernel(AppRouter::load(TestContainer::create(TestContainer::noDatabase())), new Config());
        foreach (['abc', '0', '-1', '1.5', '1e2', '01', '9223372036854775808'] as $id) {
            $response = $kernel->handle(new Request('GET', '/v1/events/' . $id));
            $this->assertSame(404, $response->status, $id);
            $this->assertSame('NOT_FOUND', self::payload($response)['code']);
        }
    }

    public function testWriteRoutesRequireAuthentication(): void
    {
        $kernel = new Kernel(AppRouter::load(TestContainer::create(TestContainer::noDatabase())), new Config());
        foreach ([['POST', '/v1/events'], ['PATCH', '/v1/events/1'], ['DELETE', '/v1/events/1']] as [$method, $path]) {
            $response = $kernel->handle(new Request($method, $path, rawBody: '{"title":"x"}'));
            $this->assertSame(401, $response->status, "$method $path");
            $this->assertSame('UNAUTHORIZED', self::payload($response)['code']);
            $this->assertSame('Bearer', $response->header('WWW-Authenticate'));
        }
    }

    public function testClientCannotForgeTheUserIdThroughTheQueryOrHeaders(): void
    {
        $kernel = new Kernel(AppRouter::load(TestContainer::create(TestContainer::noDatabase())), new Config());
        $response = $kernel->handle(new Request('DELETE', '/v1/events/1', query: ['user_id' => 1], headers: ['user-id' => '1']));
        $this->assertSame(401, $response->status);
    }

    /** ADR 0002 : contrat sous /v1 seulement ; l'ancienne route ne repond plus (pas de double contrat). */
    public function testBusinessRoutesLiveUnderV1Only(): void
    {
        $kernel = new Kernel(AppRouter::load(TestContainer::create(TestContainer::noDatabase())), new Config());
        foreach (['/events', '/events/1', '/creators', '/categories', '/schools', '/faq', '/faq/1'] as $path) {
            $response = $kernel->handle(new Request('GET', $path));
            $this->assertSame(404, $response->status, $path);
            $this->assertSame(['NOT_FOUND', $path], [self::payload($response)['code'], self::payload($response)['instance']], $path);
        }
        foreach ([['POST', '/users'], ['POST', '/email-verifications'], ['POST', '/events']] as [$method, $path]) {
            $this->assertSame(404, $kernel->handle(new Request($method, $path, rawBody: '{}'))->status, "$method $path");
        }
        $this->assertSame(401, $kernel->handle(new Request('POST', '/v1/events', rawBody: '{}'))->status, 'routed under /v1');
        $this->assertSame(404, $kernel->handle(new Request('GET', '/v1/health'))->status, '/health stays at the root');
    }
}
