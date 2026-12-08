<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Request;

interface Authenticator
{
    public function authenticate(Request $request): Request;
}
