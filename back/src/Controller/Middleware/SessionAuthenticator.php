<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\Authenticator;
use App\Core\Http\ClientIp;
use App\Core\Http\RequireAuth;
use App\Core\Http\SessionCookie;
use App\Core\HttpException;
use App\Core\Log\Log;
use App\Core\Request;
use App\Model\Session\SessionService;
use App\Shared\SecureToken;

/**
 * Authentification par session (choisie dans config/container.php). Jeton du cookie de session, ou
 * `Authorization: Bearer <jeton>` (Swagger, outils). CSRF : une ecriture authentifiee par le cookie doit porter
 * `X-CSRF-Token` egal au jeton CSRF de la session, car le navigateur envoie le cookie tout seul ; inutile en Bearer.
 */
final class SessionAuthenticator implements Authenticator
{
    public const SESSION = 'session';

    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private readonly SessionService $sessions,
        private readonly ClientIp $clientIp,
        private readonly SessionCookie $cookie,
    ) {
    }

    public function authenticate(Request $request): Request
    {
        $bearer = self::bearerToken($request);
        $found = $this->sessions->find($bearer ?? $this->cookie->read($request));
        if ($found === null) {
            return $request;
        }
        if ($bearer === null && !in_array($request->method, self::SAFE_METHODS, true)
            && !hash_equals($found->session->csrfToken, (string) $request->header('x-csrf-token'))) {
            Log::audit('auth.csrf_failure', 'user', $found->userId, 'blocked', [
                'method' => $request->method,
                'path' => $request->path,
                'client' => $this->clientIp->keyOf($request),
            ]);
            throw new HttpException(403, 'CSRF_TOKEN_INVALID', 'Missing or invalid X-CSRF-Token header');
        }

        Log::setUserId($found->userId);
        return $request
            ->withAttribute(RequireAuth::USER_ID, $found->userId)
            ->withAttribute(RequireAuth::USER_ROLE, $found->session->user->role->value)
            ->withAttribute(self::SESSION, $found->session);
    }

    /** Jeton presente par la requete (Bearer, sinon cookie), qu'il soit encore valable ou non. */
    public function tokenOf(Request $request): ?string
    {
        return self::bearerToken($request) ?? $this->cookie->read($request);
    }

    private static function bearerToken(Request $request): ?string
    {
        $header = $request->header('authorization');
        if ($header === null || preg_match('/^Bearer\s+(\S+)$/Di', trim($header), $match) !== 1) {
            return null;
        }
        $token = strtolower($match[1]);
        return SecureToken::isWellFormed($token) ? $token : null;
    }
}
