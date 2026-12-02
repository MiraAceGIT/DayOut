<?php
declare(strict_types=1);

namespace Tests\Unit\Controller;

use App\Core\Config;
use App\Core\Http\Kernel;
use App\Core\Http\RequireAuth;
use App\Core\Request;
use Tests\Support\AppRouter;
use Tests\Support\TestContainer;
use Tests\TestCase;

/** Route du suivi des inscrits sans base : tout refus ici a lieu avant la moindre requete SQL. */
final class EventRegistrationControllerTest extends TestCase
{
    private function kernel(): Kernel
    {
        return new Kernel(AppRouter::load(TestContainer::create(TestContainer::noDatabase())), new Config());
    }

    public function testTheListRequiresAuthenticationAndIgnoresForgedUserIds(): void
    {
        $response = $this->kernel()->handle(new Request('GET', '/events/1/registrations', query: ['user_id' => 1], headers: ['user-id' => '1']));

        $this->assertSame(401, $response->status);
        $this->assertSame('UNAUTHORIZED', self::payload($response)['error']['code']);
        $this->assertSame('Bearer', $response->header('WWW-Authenticate'));
    }

    public function testInvalidIdsAreNotFoundBeforeConnectingToDatabase(): void
    {
        foreach (['abc', '0', '01', '-1', '99999999999999999999', '1.5'] as $id) {
            $response = $this->kernel()->handle(new Request('GET', "/events/$id/registrations", attributes: [RequireAuth::USER_ID => 1]));
            $this->assertSame(404, $response->status, $id);
        }
    }

    public function testTheListIsReadOnly(): void
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->assertSame(405, $this->kernel()->handle(new Request($method, '/events/1/registrations'))->status, $method);
        }
    }
}
