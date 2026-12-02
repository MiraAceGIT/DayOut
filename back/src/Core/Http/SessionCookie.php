<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Request;
use App\Shared\SecureToken;

/**
 * Cookie de session `dayout_session` : HttpOnly (illisible par le JavaScript, donc pas volable par une faille XSS),
 * SameSite=Lax, Secure en production. Lu dans l'en-tete Cookie, pose par Set-Cookie : rien ne touche $_COOKIE.
 */
final class SessionCookie
{
    public const NAME = 'dayout_session';

    public static function read(Request $request): ?string
    {
        foreach (explode(';', $request->header('cookie') ?? '') as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === self::NAME) {
                return SecureToken::isWellFormed($value) ? $value : null;
            }
        }
        return null;
    }

    public static function set(string $token, int $maxAgeSeconds, bool $secure): string
    {
        return self::NAME . '=' . $token . '; Max-Age=' . $maxAgeSeconds . self::attributes($secure);
    }

    public static function clear(bool $secure): string
    {
        return self::NAME . '=; Max-Age=0' . self::attributes($secure);
    }

    private static function attributes(bool $secure): string
    {
        return '; Path=/; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : '');
    }
}
