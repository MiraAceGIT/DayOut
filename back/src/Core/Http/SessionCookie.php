<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Config;
use App\Core\Request;
use App\Shared\SecureToken;

/** Prefixe __Host- en production : le navigateur refuse un cookie du meme nom pose sans HTTPS, avec un Domain ou un autre Path. */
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
