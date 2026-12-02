<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Response;

final class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options'  => 'nosniff',
        'X-Frame-Options'         => 'DENY',
        'Referrer-Policy'         => 'strict-origin-when-cross-origin',
        'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=()',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
    ];

    public const HSTS = 'max-age=31536000; includeSubDomains';

    public static function apply(Response $response, bool $production = false): Response
    {
        $headers = self::HEADERS + ($production ? ['Strict-Transport-Security' => self::HSTS] : []);
        foreach ($headers as $name => $value) {
            if ($response->header($name) === null) {
                $response = $response->withHeader($name, $value);
            }
        }
        return $response;
    }
}
