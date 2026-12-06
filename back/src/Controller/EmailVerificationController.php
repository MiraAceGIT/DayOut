<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\User\EmailConfirmation\EmailConfirmationService;

final class EmailVerificationController extends Controller
{
    public function __construct(private readonly EmailConfirmationService $confirmations)
    {
    }

    /** POST et jeton dans le corps : un apercu de lien ne confirme rien et le jeton reste hors des logs d'acces. */
    public function create(Request $request): Response
    {
        $token = $this->validate($request, ['token' => 'required|string|max:128'])['token'];

        return $this->ok($this->confirmations->confirm($token));
    }
}
