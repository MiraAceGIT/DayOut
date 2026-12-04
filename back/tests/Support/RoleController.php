<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Core\Request;
use App\Core\Response;

/** Actions de test des decorateurs de role. */
final class RoleController
{
    #[RequireRole('admin')]
    public function admin(Request $request): Response
    {
        return Response::json(['user' => $request->attribute(RequireAuth::USER_ID)]);
    }

    #[RequireRole('creator')]
    public function creator(Request $request): Response
    {
        return Response::json(['user' => $request->attribute(RequireAuth::USER_ID)]);
    }

    public function open(Request $request): Response
    {
        return Response::json(['user' => $request->attribute(RequireAuth::USER_ID)]);
    }
}
