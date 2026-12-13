<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RequireAuth;
use App\Core\Request;

trait PerUserKey
{
    protected function key(Request $request): string
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        return is_string($userId) ? 'user:' . $userId : parent::key($request);
    }
}
