<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Attribute;

/**
 * Decorateur de role sur l'action d'un controleur : `#[RequireRole(Role::Admin->value)]`. Le Router le lit avant
 * l'action et le fait preceder de RequireAuth : le role est verifie au prealable, avant controleur et service.
 * Un admin passe partout ; autre role : `403 ROLE_REQUIRED` (membre `roles`).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class RequireRole implements Middleware
{
    // Le Core n'importe pas le Model : valeur de Role::Admin.
    public const ADMIN = 'admin';

    /** @var list<string> */
    public readonly array $roles;

    public function __construct(string ...$roles)
    {
        $this->roles = array_values($roles);
    }

    public function process(Request $request, callable $next): Response
    {
        if (!is_string($request->attribute(RequireAuth::USER_ID))) {
            throw HttpException::unauthorized();
        }
        $role = $request->attribute(RequireAuth::USER_ROLE);
        if ($role !== self::ADMIN && !in_array($role, $this->roles, true)) {
            throw new HttpException(403, 'ROLE_REQUIRED', 'Your role does not allow this action', ['roles' => $this->roles]);
        }
        return $next($request);
    }
}
