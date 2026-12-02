<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Request;
use App\Core\Response;

/** Authentification facultative : la route sert aussi les visiteurs (GET /v1/sessions/current). */
final class Authenticate implements Middleware
{
    public function __construct(private readonly Authenticator $authenticator)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        return $next($this->authenticator->authenticate($request));
    }
}
