<?php
declare(strict_types=1);

namespace App\Shared;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class DateFormatter
{
    public const TIMEZONE = 'Europe/Paris';

    public const DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

    public const MONTHS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** ex : "samedi 12 décembre 2026 à 9 h 30" */
    public static function longDateTime(DateTimeInterface|string $at): string
    {
        return self::longDate($at) . ' à ' . self::time($at);
    }

    /** ex : "samedi 12 décembre 2026", "jeudi 1er juillet 2027" */
    public static function longDate(DateTimeInterface|string $at): string
    {
        $local = self::local($at);
        $day = (int) $local->format('j');

        return self::DAYS[(int) $local->format('w')] . ' ' . ($day === 1 ? '1er' : $day) . ' '
            . self::MONTHS[(int) $local->format('n')] . ' ' . $local->format('Y');
    }

    /** ex : "9 h 30" */
    public static function time(DateTimeInterface|string $at): string
    {
        return self::local($at)->format('G \h i');
    }

    private static function local(DateTimeInterface|string $at): DateTimeImmutable
    {
        $date = is_string($at) ? new DateTimeImmutable($at) : DateTimeImmutable::createFromInterface($at);

        return $date->setTimezone(new DateTimeZone(self::TIMEZONE));
    }
}
