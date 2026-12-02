<?php
declare(strict_types=1);

namespace App\Shared;

use DateTimeInterface;

/**
 * UUID version 7 (RFC 9562) : 48 bits de timestamp Unix en millisecondes, puis 74 bits aleatoires (random_bytes).
 * Triable par date de creation, non devinable : identifiant public des utilisateurs et des inscriptions (ADR 0002).
 * Format canonique en minuscules, 36 caracteres : xxxxxxxx-xxxx-7xxx-[89ab]xxx-xxxxxxxxxxxx.
 */
final class Uuid7
{
    public const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    /** Dernier timestamp et compteur du processus : deux UUID generes dans la meme milliseconde restent croissants. */
    private static int $lastMs = -1;
    private static int $sequence = 0;

    public static function generate(?DateTimeInterface $at = null): string
    {
        $ms = $at === null ? (int) floor(microtime(true) * 1000) : (int) $at->format('Uv');
        $random = random_bytes(10);

        // rand_a (12 bits) = compteur dans la milliseconde (RFC 9562 §6.2, methode 1), tire au hasard a chaque
        // nouvelle milliseconde : l'ordre croissant tient dans un meme processus, meme pour des appels tres rapproches.
        $initial = (ord($random[0]) << 4 | ord($random[1]) >> 4) & 0x7FF; // moitie basse : marge pour incrementer
        if ($at !== null) {
            $sequence = $initial; // date imposee (reprise de donnees) : hors de la sequence du processus
        } else {
            if ($ms <= self::$lastMs) {
                $ms = self::$lastMs;
                self::$sequence++;
                if (self::$sequence > 0xFFF) {
                    $ms++;
                    self::$sequence = 0;
                }
            } else {
                self::$sequence = $initial;
            }
            self::$lastMs = $ms;
            $sequence = self::$sequence;
        }

        $hex = str_pad(dechex($ms), 12, '0', STR_PAD_LEFT)
            . sprintf('%04x', 0x7000 | $sequence)
            . sprintf('%04x', 0x8000 | (ord($random[2]) << 8 | ord($random[3])) & 0x3FFF) // variante RFC 4122 : 10xx
            . bin2hex(substr($random, 4, 6));

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }
}
