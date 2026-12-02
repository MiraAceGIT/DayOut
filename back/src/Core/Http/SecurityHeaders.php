<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Response;

/**
 * Seule source des en-tetes de securite : ne pas les dupliquer dans .htaccess.
 * Un en-tete deja pose par la reponse est garde : seule la page de doc (DocsController) assouplit sa CSP.
 */
final class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options'  => 'nosniff',
        'X-Frame-Options'         => 'DENY',
        'Referrer-Policy'         => 'strict-origin-when-cross-origin',
        'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=()',
        // L'API ne sert que du JSON (hors /docs) : CSP tres restrictive.
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
    ];

    /**
     * HTTPS impose au navigateur pour un an, sous-domaines compris. Production seulement : en dev (http://localhost),
     * l'en-tete est ignore par le navigateur, et le garder hors dev evite de figer https sur un domaine de test.
     */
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
