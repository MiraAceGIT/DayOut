<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\User\Registration\RegistrationService;
use App\Model\User\Registration\UserCreateDto;

final class UserController extends Controller
{
    public function __construct(private readonly RegistrationService $registration)
    {
    }

    /** Sans session, donc sans CSRF : le corps JSON obligatoire impose un preflight CORS aux autres sites. */
    public function create(Request $request): Response
    {
        $dto = UserCreateDto::fromArray($request->json());

        return $this->ok($this->registration->register($dto), 201);
    }
}
