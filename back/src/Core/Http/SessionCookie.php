<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Config;
use App\Core\Request;
use App\Shared\SecureToken;

/**
 * Cookie de session : HttpOnly (illisible par le JavaScript, donc pas volable par une faille XSS), SameSite=Lax.
 * En production, Secure et prefixe `__Host-` : le navigateur refuse alors un cookie du meme nom pose sans HTTPS,
 * avec un Domain ou un autre Path (un sous-domaine ne peut pas imposer sa session). Lu dans l'en-tete Cookie,
 * pose par Set-Cookie : rien ne touche $_COOKIE.
 */
final class SessionCookie
{
    public const NAME = 'dayout_session';
    private const SECURE_PREFIX = '__Host-';

    private readonly bool $secure;

    public function __construct(Config $config)
    {
        $this->secure = $config->isProduction();
    }

    public function name(): string
    {
        return $this->secure ? self::SECURE_PREFIX . self::NAME : self::NAME;
    }

    public function read(Request $request): ?string
    {
        foreach (explode(';', $request->header('cookie') ?? '') as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === $this->name()) {
                return SecureToken::isWellFormed($value) ? $value : null;
            }
        }
        return null;
    }

    public function set(string $token, int $maxAgeSeconds): string
    {
        return $this->name() . '=' . $token . '; Max-Age=' . $maxAgeSeconds . $this->attributes();
    }

    public function clear(): string
    {
        return $this->name() . '=; Max-Age=0' . $this->attributes();
    }

    private function attributes(): string
    {
        return '; Path=/; HttpOnly; SameSite=Lax' . ($this->secure ? '; Secure' : '');
    }
}
