<?php
declare(strict_types=1);

namespace App\Shared;

/**
 * Jeton secret envoye au client (lien de confirmation, cookie de session) : 32 octets aleatoires en hexadecimal.
 * Seul son SHA-256 est stocke : une fuite de la base ne donne aucun jeton utilisable.
 */
final class SecureToken
{
    public const PATTERN = '/^[0-9a-f]{64}$/D';

    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Verifie avant la base : un jeton tronque ou modifie ne coute aucune requete. */
    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::PATTERN, $token) === 1;
    }
}
