<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class RequireRole implements Middleware
{
    // Le Core n'importe pas le Model : valeur de Role::Admin.
    public const ADMIN = 'admin';

    /** @var list<string> */
    public readonly array $roles;

    private bool $adminPasses = true;

    public function __construct(string ...$roles)
    {
        $this->roles = array_values($roles);
    }

    /** Ces roles seulement, admin exclu : l'admin administre, il n'a pas les fonctions du participant ni du createur. */
    public static function only(string ...$roles): self
    {
        $middleware = new self(...$roles);
        $middleware->adminPasses = false;
        return $middleware;
    }

    public function process(Request $request, callable $next): Response
    {
        if (!is_string($request->attribute(RequireAuth::USER_ID))) {
            throw HttpException::unauthorized();
        }
        $role = $request->attribute(RequireAuth::USER_ROLE);
        $passesAsAdmin = $this->adminPasses && $role === self::ADMIN;
        if (!$passesAsAdmin && !in_array($role, $this->roles, true)) {
            throw new HttpException(403, 'ROLE_REQUIRED', 'Your role does not allow this action', ['roles' => $this->roles]);
        }
        return $next($request);
    }
}
