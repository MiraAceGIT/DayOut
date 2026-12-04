<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Session\LoginDto;
use App\Model\Session\VerificationLinkService;

final class VerificationLinkController extends Controller
{
    public function __construct(private readonly VerificationLinkService $links)
    {
    }

    /** 201 : un nouveau lien est cree et envoye par mail (dans la reponse seulement en mode demo). */
    public function create(Request $request): Response
    {
        return $this->ok($this->links->resend(LoginDto::fromArray($request->json())), 201)
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
