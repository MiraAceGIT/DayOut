<?php
declare(strict_types=1);

namespace App\Controller;

use App\Controller\Middleware\SessionAuthenticator;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Http\RequireAuth;
use App\Core\Http\SessionCookie;
use App\Core\Request;
use App\Core\Response;
use App\Model\Session\LoginDto;
use App\Model\Session\SessionService;

/** La session est une ressource : on la cree (connexion), on la lit, on la supprime (deconnexion). */
final class SessionController extends Controller
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly Config $config,
    ) {
    }

    /** 201 : la session dans le corps, le jeton dans le cookie httpOnly. */
    public function create(Request $request): Response
    {
        $opened = $this->sessions->login(LoginDto::fromArray($request->json()), SessionAuthenticator::tokenOf($request));

        return $this->ok($opened->session, 201)
            ->withHeader('Set-Cookie', SessionCookie::set($opened->token, $opened->ttlSeconds, $this->config->isProduction()))
            ->withHeader('Location', '/v1/sessions/current')
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    /** `data: null` pour un visiteur, jamais 401 : le front l'appelle sur chaque page, publique comprise. */
    public function findCurrent(Request $request): Response
    {
        $session = $request->attribute(SessionAuthenticator::SESSION);
        $response = $this->ok($session)->withHeader('Cache-Control', CacheControl::NO_STORE);
        // Cookie presente mais session finie (expiree, deconnectee ailleurs, compte suspendu) : le navigateur l'oublie.
        return $session === null && SessionCookie::read($request) !== null
            ? $response->withHeader('Set-Cookie', SessionCookie::clear($this->config->isProduction()))
            : $response;
    }

    /** Idempotent : 204 et cookie efface, qu'une session ait existe ou non. */
    public function deleteCurrent(Request $request): Response
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        $this->sessions->logout(SessionAuthenticator::tokenOf($request), is_string($userId) ? $userId : null);

        return $this->noContent()
            ->withHeader('Set-Cookie', SessionCookie::clear($this->config->isProduction()))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
