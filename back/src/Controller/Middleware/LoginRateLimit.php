<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Request;
use App\Model\Session\LoginDto;

final class LoginRateLimit extends LoginFailureRateLimit
{
    protected const BUCKET = 'login_failure';

    protected function maxHits(): int
    {
        return $this->config->rateLimitLoginFailuresPerAccount;
    }

    protected function key(Request $request): string
    {
        $email = $request->json()['email'] ?? null;
        $normalized = is_string($email) ? LoginDto::normalizeEmail($email) : '';
        return $normalized !== '' ? 'email:' . $normalized : parent::key($request);
    }
}
