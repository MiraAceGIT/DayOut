<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RequireAuth;
use App\Core\Request;

final class PasswordCheckRateLimit extends LoginFailureRateLimit
{
    protected const BUCKET = 'password_check_failure';

    protected function maxHits(): int
    {
        return $this->config->rateLimitLoginFailuresPerAccount;
    }

    protected function key(Request $request): string
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        return is_string($userId) ? 'user:' . $userId : parent::key($request);
    }
}
