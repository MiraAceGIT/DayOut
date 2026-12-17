<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Http;

use App\Core\Container;
use App\Core\Http\Authenticator;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use Tests\Support\AppRouter;
use Tests\Support\EchoController;
use Tests\Support\Ids;
use Tests\TestCase;

final class RequireRoleTest extends TestCase
{
    private static function container(?string $role): Container
    {
        $container = new Container();
        $container->set(Authenticator::class, static fn (): Authenticator => new class ($role) implements Authenticator {
            public function __construct(private readonly ?string $role)
            {
            }

            public function authenticate(Request $request): Request
            {
                return $this->role === null ? $request
                    : $request->withAttribute(RequireAuth::USER_ID, Ids::of(7))->withAttribute(RequireAuth::USER_ROLE, $this->role);
            }
        });
        return $container;
    }

    private static function status(Router $router, string $method, string $path): int
    {
        try {
            return $router->dispatch(new Request($method, $path))->status;
        } catch (HttpException $e) {
            return $e->status;
        }
    }

    private static function protectedRouter(?string $role): Router
    {
        $router = new Router(self::container($role));
        $router->get('/admin/{id}', [EchoController::class, 'show'], [RequireAuth::class, new RequireRole('admin')]);
        $router->get('/creator/{id}', [EchoController::class, 'show'], [RequireAuth::class, new RequireRole('creator')]);
        $router->get('/member/{id}', [EchoController::class, 'show'], [RequireAuth::class, RequireRole::only('participant', 'creator')]);
        return $router;
    }

    public function testRolesAreCheckedBeforeTheAction(): void
    {
        $this->assertSame(401, self::status(self::protectedRouter(null), 'GET', '/admin/1'), 'a role implies being signed in');
        $this->assertSame(403, self::status(self::protectedRouter('participant'), 'GET', '/admin/1'));
        $this->assertSame(403, self::status(self::protectedRouter('creator'), 'GET', '/admin/1'));
        $this->assertSame(200, self::status(self::protectedRouter('admin'), 'GET', '/admin/1'));

        $this->assertSame(403, self::status(self::protectedRouter('participant'), 'GET', '/creator/1'));
        $this->assertSame(200, self::status(self::protectedRouter('creator'), 'GET', '/creator/1'));
        $this->assertSame(200, self::status(self::protectedRouter('admin'), 'GET', '/creator/1'), 'an admin passes a plain role check');
    }

    public function testOnlyKeepsTheAdminOutOfParticipantFeatures(): void
    {
        $this->assertSame(200, self::status(self::protectedRouter('participant'), 'GET', '/member/1'));
        $this->assertSame(200, self::status(self::protectedRouter('creator'), 'GET', '/member/1'));
        $this->assertSame(403, self::status(self::protectedRouter('admin'), 'GET', '/member/1'));
    }

    public function testTheAdminHasNoParticipantOrPublishingRoutes(): void
    {
        $id = Ids::of(1);
        $router = AppRouter::load(self::container('admin'));
        $routes = ['GET /v1/plannings', 'POST /v1/plannings', "GET /v1/plannings/$id", "PUT /v1/plannings/$id/events/$id",
            "POST /v1/events/$id/registration", "GET /v1/events/$id/registration", 'GET /v1/me/registrations',
            'POST /v1/events', 'GET /v1/events/mine'];
        foreach ($routes as $route) {
            [$method, $path] = explode(' ', $route);
            $error = $this->assertThrows(HttpException::class, fn (): Response => $router->dispatch(new Request($method, $path)), $route);
            $this->assertSame([403, 'ROLE_REQUIRED'], [$error->status, $error->errorCode], $route);
        }
    }

    public function testRefusalNamesTheExpectedRoles(): void
    {
        $error = $this->assertThrows(HttpException::class, fn (): Response => self::protectedRouter('participant')->dispatch(new Request('GET', '/admin/1')));
        $this->assertSame(['ROLE_REQUIRED', ['roles' => ['admin']]], [$error->errorCode, $error->details]);
    }

    public function testApplicationWritesDeclareTheirRole(): void
    {
        $id = Ids::of(1);
        $cases = [
            'participant' => ['POST /v1/faq', "PATCH /v1/faq/$id", "DELETE /v1/faq/$id", 'POST /v1/events', "PATCH /v1/events/$id", "DELETE /v1/events/$id"],
            'creator'     => ['POST /v1/faq', "PATCH /v1/faq/$id", "DELETE /v1/faq/$id"],
        ];
        foreach ($cases as $role => $routes) {
            $router = AppRouter::load(self::container($role));
            foreach ($routes as $route) {
                [$method, $path] = explode(' ', $route);
                $error = $this->assertThrows(HttpException::class, fn (): Response => $router->dispatch(new Request($method, $path)), "$role $route");
                $this->assertSame([403, 'ROLE_REQUIRED'], [$error->status, $error->errorCode], "$role $route");
            }
        }
    }
}
