<?php
declare(strict_types=1);

namespace App\Shared;

use DateTimeInterface;

final class Uuid7
{
    public const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    private static int $lastMs = -1;
    private static int $sequence = 0;

    public static function generate(?DateTimeInterface $at = null): string
    {
        $ms = $at === null ? (int) floor(microtime(true) * 1000) : (int) $at->format('Uv');
        $random = random_bytes(10);

        // rand_a = compteur dans la milliseconde (RFC 9562 §6.2), tire au hasard a chaque nouvelle milliseconde.
        $initial = (ord($random[0]) << 4 | ord($random[1]) >> 4) & 0x7FF; // moitie basse : marge pour incrementer
        if ($at !== null) {
            $sequence = $initial;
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
