<?php
declare(strict_types=1);

namespace App\Controller;

use App\Controller\Middleware\SessionAuthenticator;
use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Http\RequireAuth;
use App\Core\Http\SessionCookie;
use App\Core\Request;
use App\Core\Response;
use App\Model\Session\LoginDto;
use App\Model\Session\SessionService;

final class SessionController extends Controller
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly SessionAuthenticator $authenticator,
        private readonly SessionCookie $cookie,
    ) {
    }

    public function create(Request $request): Response
    {
        $opened = $this->sessions->login(LoginDto::fromArray($request->json()), $this->authenticator->tokenOf($request));

        return $this->ok($opened->session, 201)
            ->withHeader('Set-Cookie', $this->cookie->set($opened->token, $opened->ttlSeconds))
            ->withHeader('Location', '/v1/sessions/current')
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    public function findCurrent(Request $request): Response
    {
        $session = $request->attribute(SessionAuthenticator::SESSION);
        $response = $this->ok($session)->withHeader('Cache-Control', CacheControl::NO_STORE);
        return $session === null && $this->cookie->read($request) !== null
            ? $response->withHeader('Set-Cookie', $this->cookie->clear())
            : $response;
    }

    public function deleteCurrent(Request $request): Response
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        $this->sessions->logout($this->authenticator->tokenOf($request), is_string($userId) ? $userId : null);

        return $this->noContent()
            ->withHeader('Set-Cookie', $this->cookie->clear())
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
