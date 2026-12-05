<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Authentifie la requete (Authenticator) si rien ne l'a fait avant, puis 401 sans utilisateur. */
final class RequireAuth implements Middleware
{
    public const USER_ID = 'user_id';

    public const USER_ROLE = 'user_role';

    public function __construct(private readonly Authenticator $authenticator)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        if (!is_string($request->attribute(self::USER_ID))) {
            $request = $this->authenticator->authenticate($request);
        }
        if (!is_string($request->attribute(self::USER_ID))) {
            throw HttpException::unauthorized();
        }
        return $next($request);
    }
}
