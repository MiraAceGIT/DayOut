<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Config;
use App\Core\Request;

final class ClientIp
{
    public function __construct(private readonly Config $config)
    {
    }

    public function keyOf(Request $request): string
    {
        return self::rateLimitKey(self::resolve(
            (string) $request->attribute(Request::REMOTE_ADDR, ''),
            $request->header('x-forwarded-for'),
            $this->config->trustedProxies,
        ));
    }

    /**
     * X-Forwarded-For lu de droite a gauche tant que l'adresse est un proxy de confiance : la partie ecrite
     * par le client (a gauche) n'est jamais lue.
     *
     * @param list<string> $trustedProxies
     */
    public static function resolve(string $remoteAddr, ?string $forwardedFor, array $trustedProxies): string
    {
        $client = self::normalize($remoteAddr);
        $hops = $forwardedFor === null ? [] : explode(',', $forwardedFor);
        while ($client !== '' && $hops !== [] && self::isTrusted($client, $trustedProxies)) {
            $previous = self::normalize(trim((string) array_pop($hops)));
            if ($previous === '') {
                break;
            }
            $client = $previous;
        }
        return $client;
    }

    /** IPv6 : le /64 entier, qu'un abonne recoit et dans lequel il change d'adresse a volonte. */
    public static function rateLimitKey(string $ip): string
    {
        $binary = IpRange::binary($ip);
        if ($binary === null || strlen($binary) === 4) {
            return $ip;
        }
        return inet_ntop(IpRange::prefix($binary, 64)) . '/64';
    }

    /** @param list<string> $trustedProxies */
    private static function isTrusted(string $ip, array $trustedProxies): bool
    {
        foreach ($trustedProxies as $range) {
            if (IpRange::contains($range, $ip)) {
                return true;
            }
        }
        return false;
    }

    private static function normalize(string $ip): string
    {
        $binary = IpRange::binary($ip);
        if ($binary === null) {
            return '';
        }
        if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10) . "\xFF\xFF")) {
            $binary = substr($binary, 12);
        }
        return (string) inet_ntop($binary);
    }
}
