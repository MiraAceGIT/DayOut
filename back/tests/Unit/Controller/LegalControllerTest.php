<?php
declare(strict_types=1);

namespace Tests\Unit\Controller;

use App\Core\Config;
use App\Core\Http\Kernel;
use App\Core\Request;
use Tests\Support\AppRouter;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class LegalControllerTest extends TestCase
{
    private function kernel(): Kernel
    {
        return new Kernel(AppRouter::load(TestContainer::create(TestContainer::noDatabase())), new Config());
    }

    public function testUnknownTypesAreNotFoundBeforeConnectingToDatabase(): void
    {
        foreach (['privacy', 'CGU', 'mentions-legales', 'cgu/', 'cgu.html', ''] as $type) {
            $this->assertSame(404, $this->kernel()->handle(new Request('GET', '/legal/' . $type))->status, $type);
        }
    }

    public function testEditRequiresAuthenticationAndIgnoresForgedUserIds(): void
    {
        foreach (['cgu', 'mentions'] as $type) {
            $response = $this->kernel()->handle(new Request('PATCH', '/legal/' . $type, query: ['user_id' => 1], headers: ['user-id' => '1',
                'content-type' => 'application/json'], rawBody: '{"body_md":"Pirate"}'));
            $this->assertSame(401, $response->status, $type);
            $this->assertSame('UNAUTHORIZED', self::payload($response)['error']['code']);
            $this->assertSame('Bearer', $response->header('WWW-Authenticate'));
        }
    }

    public function testOnlyReadAndPartialEditAreRouted(): void
    {
        foreach (['PUT', 'POST', 'DELETE'] as $method) {
            $this->assertSame(405, $this->kernel()->handle(new Request($method, '/legal/mentions'))->status, $method);
        }
    }
}
