<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Http;

use App\Core\Container;
use App\Core\Http\Authenticator;
use App\Core\Http\RequireAuth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;
use App\Model\User\Role;
use ReflectionMethod;
use Tests\Support\Ids;
use Tests\Support\RoleController;
use Tests\TestCase;

/** `#[RequireRole]` sur une action : le Router verifie la connexion puis le role, avant d'appeler le controleur. */
final class RoleDecoratorTest extends TestCase
{
    private static function router(?string $role): Router
    {
        $container = new Container();
        // Authentification simulee : $role fait office de session (null = visiteur).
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
        $router = new Router($container);
        foreach (['admin', 'creator', 'open'] as $action) {
            $router->get("/$action", [RoleController::class, $action]);
        }
        return $router;
    }

    private static function status(?string $role, string $path): int
    {
        try {
            return self::router($role)->dispatch(new Request('GET', $path))->status;
        } catch (HttpException $e) {
            return $e->status;
        }
    }

    public function testRolesAreCheckedBeforeTheAction(): void
    {
        $this->assertSame(401, self::status(null, '/admin'), 'a role implies being signed in');
        $this->assertSame(403, self::status('participant', '/admin'));
        $this->assertSame(403, self::status('creator', '/admin'));
        $this->assertSame(200, self::status('admin', '/admin'));

        $this->assertSame(403, self::status('participant', '/creator'));
        $this->assertSame(200, self::status('creator', '/creator'));
        $this->assertSame(200, self::status('admin', '/creator'), 'an admin passes everywhere');

        $this->assertSame(200, self::status(null, '/open'), 'no decorator, nothing checked');
    }

    public function testRefusalNamesTheExpectedRoles(): void
    {
        $error = $this->assertThrows(HttpException::class, fn () => self::router('participant')->dispatch(new Request('GET', '/admin')));
        $this->assertSame(['ROLE_REQUIRED', ['roles' => ['admin']]], [$error->errorCode, $error->details]);
    }

    /** Les ecritures existantes portent leur decorateur : FAQ pour les admins, evenements pour les createurs. */
    public function testWriteActionsAreDecorated(): void
    {
        foreach ([\App\Controller\FaqController::class => Role::Admin, \App\Controller\EventController::class => Role::Creator] as $class => $role) {
            foreach (['create', 'update', 'delete'] as $action) {
                $attributes = (new ReflectionMethod($class, $action))->getAttributes(\App\Core\Http\RequireRole::class);
                $this->assertCount(1, $attributes, "$class::$action");
                $this->assertSame([$role->value], $attributes[0]->newInstance()->roles, "$class::$action");
            }
        }
    }
}
