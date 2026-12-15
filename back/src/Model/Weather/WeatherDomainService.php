<?php
declare(strict_types=1);

namespace App\Model\Weather;

use App\Shared\DateFormatter;
use DateTimeImmutable;
use DateTimeZone;

/** Regles de la meteo d'un evenement, sans reseau : quels jours, quelles heures, jusqu'ou on prevoit, l'alerte pluie. */
final class WeatherDomainService
{
    /** Open-Meteo prevoit aujourd'hui et les 15 jours suivants. */
    public const HORIZON_DAYS = 16;

    public const MAX_DAYS = 7;

    public const MAX_HOURS = 5;

    /** Les jours qui ne sont pas celui du debut commencent a 8 h : la nuit n'interesse personne. */
    public const DAY_START_HOUR = 8;

    /** Une fin avant 6 h du matin appartient a la veille : une soiree jusqu'a 2 h reste un evenement d'un jour. */
    public const NIGHT_END_HOUR = 6;

    public const RAIN_ALERT_PERCENT = 60;

    /**
     * Jours a afficher (minuit, heure de Paris) : du debut, ou d'aujourd'hui s'il a commence, a la fin ; 7 au plus.
     * @return list<DateTimeImmutable>
     */
    public static function days(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $now): array
    {
        $startDay = self::midnight($start);
        $last = max($startDay, self::midnight($end->modify('-' . self::NIGHT_END_HOUR . ' hours')));
        $day = min(max($startDay, self::midnight($now)), $last);

        $days = [];
        while ($day <= $last && count($days) < self::MAX_DAYS) {
            $days[] = $day;
            $day = $day->modify('+1 day');
        }
        return $days;
    }

    /**
     * Heures a montrer ce jour-la, pendant l'evenement : toutes s'il y en a 5 ou moins, sinon 5 bien reparties.
     * @return list<string> 'Y-m-d\TH:i', heure de Paris (format des heures Open-Meteo)
     */
    public static function hours(DateTimeImmutable $day, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $day = self::midnight($day);
        $from = $day == self::midnight($start) ? self::local($start) : $day->setTime(self::DAY_START_HOUR, 0);
        $to = min(self::local($end), $day->modify('+1 day'));

        $all = [];
        for ($hour = $from->setTime((int) $from->format('H'), 0); $hour < $to; $hour = $hour->modify('+1 hour')) {
            $all[] = $hour->format('Y-m-d\TH:i');
        }
        if ($all === []) {
            $all[] = $from->setTime((int) $from->format('H'), 0)->format('Y-m-d\TH:i');
        }
        if (count($all) <= self::MAX_HOURS) {
            return $all;
        }
        $last = count($all) - 1;
        return array_map(
            static fn (int $i): string => $all[(int) round($i * $last / (self::MAX_HOURS - 1))],
            range(0, self::MAX_HOURS - 1),
        );
    }

    /** Dernier jour que l'API sait prevoir aujourd'hui. */
    public static function lastForecastDay(DateTimeImmutable $now): DateTimeImmutable
    {
        return self::midnight($now)->modify('+' . (self::HORIZON_DAYS - 1) . ' days');
    }

    /** Date a partir de laquelle la prevision de ce jour sera disponible. */
    public static function availableFrom(DateTimeImmutable $day): DateTimeImmutable
    {
        return self::midnight($day)->modify('-' . (self::HORIZON_DAYS - 1) . ' days');
    }

    /** @param list<int> $probabilities probabilites de pluie (%) pendant l'evenement */
    public static function rainLikely(array $probabilities): bool
    {
        return $probabilities !== [] && max($probabilities) >= self::RAIN_ALERT_PERCENT;
    }

    private static function local(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->setTimezone(new DateTimeZone(DateFormatter::TIMEZONE));
    }

    private static function midnight(DateTimeImmutable $at): DateTimeImmutable
    {
        return self::local($at)->setTime(0, 0);
    }
}
