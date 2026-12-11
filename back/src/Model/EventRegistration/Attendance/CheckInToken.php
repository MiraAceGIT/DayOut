<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

/**
 * Code d'entree d'une inscription, seul contenu du QR code. Stocke en clair pour etre reaffiche : il ne donne
 * aucun acces au compte et seul le createur de l'evenement peut le valider, le jour J, une seule fois (ADR 0007).
 */
final class CheckInToken
{
    public const LENGTH = 32;

    public const PATTERN = '/^[0-9a-f]{32}$/D';

    public static function generate(): string
    {
        return bin2hex(random_bytes(self::LENGTH / 2));
    }

    /** Saisie manuelle : le code est affiche en groupes (« 3f9a 1c0b … ») et peut etre tape en majuscules. */
    public static function normalize(string $input): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', $input));
    }

    /** ex : "3f9a 1c0b 77de 0a41 9b2e c5f0 4d18 e6a3", lisible et facile a dicter. */
    public static function format(string $token): string
    {
        return implode(' ', str_split($token, 4));
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::PATTERN, $token) === 1;
    }
}
