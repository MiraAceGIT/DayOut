<?php
declare(strict_types=1);

namespace App\Model\Weather;

use App\Core\Cache\FileCache;
use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\Event\EventService;
use App\Model\Weather\Provider\OpenMeteoClient;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Meteo de la page d'un evenement. Un appel Open-Meteo pour tous les jours, garde 1 h en cache fichier ;
 * une panne est retenue 5 min pour que chaque visite n'attende pas le delai de l'API.
 *
 * @phpstan-import-type Forecast from OpenMeteoClient
 */
final class WeatherService
{
    private const CACHE_TTL_SECONDS = 3600;

    private const DOWN_KEY = 'weather:open-meteo:down';

    public function __construct(
        private readonly EventService $events,
        private readonly OpenMeteoClient $client,
        private readonly FileCache $cache,
        private readonly Clock $clock,
    ) {
    }

    /** @throws WeatherException si Open-Meteo ne repond pas */
    public function forEvent(string $eventId): WeatherDto
    {
        $event = $this->events->findOne($eventId);
        $now = $this->clock->now();
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($event->startAt, $utc);
        $end = new DateTimeImmutable($event->endAt, $utc);

        if ($event->latitude === null || $event->longitude === null) {
            return new WeatherDto(WeatherStatus::NoLocation, $event->isOutdoor);
        }
        if ($end <= $now) {
            return new WeatherDto(WeatherStatus::Past, $event->isOutdoor);
        }
        $days = WeatherDomainService::days($start, $end, $now);
        $lastForecastDay = WeatherDomainService::lastForecastDay($now);
        if ($days[0] > $lastForecastDay) {
            return new WeatherDto(WeatherStatus::TooFar, $event->isOutdoor,
                WeatherDomainService::availableFrom($days[0])->format('Y-m-d'));
        }

        $forecastable = array_values(array_filter($days, static fn (DateTimeImmutable $day): bool => $day <= $lastForecastDay));
        $forecast = $this->forecast($event->latitude, $event->longitude, $forecastable[0], $forecastable[count($forecastable) - 1]);

        return new WeatherDto(WeatherStatus::Forecast, $event->isOutdoor, null, array_map(
            fn (DateTimeImmutable $day): WeatherDayDto => $day > $lastForecastDay
                ? new WeatherDayDto($day->format('Y-m-d'), false, WeatherDomainService::availableFrom($day)->format('Y-m-d'))
                : self::day($day, $start, $end, $forecast),
            $days,
        ));
    }

    /** @param Forecast $forecast */
    private static function day(DateTimeImmutable $day, DateTimeImmutable $start, DateTimeImmutable $end, array $forecast): WeatherDayDto
    {
        $date = $day->format('Y-m-d');
        $summary = $forecast['days'][$date] ?? null;
        if ($summary === null) {
            return new WeatherDayDto($date, false);
        }

        $hours = [];
        foreach (WeatherDomainService::hours($day, $start, $end) as $time) {
            $hour = $forecast['hours'][$time] ?? null;
            if ($hour !== null) {
                $at = (new DateTimeImmutable($time, $day->getTimezone()))->setTimezone(new DateTimeZone('UTC'));
                $hours[] = new WeatherHourDto($at, $hour['code'], (int) round($hour['temperature']), $hour['rain']);
            }
        }
        return new WeatherDayDto(
            date: $date,
            available: true,
            weatherCode: $summary['code'],
            temperatureMin: (int) round($summary['min']),
            temperatureMax: (int) round($summary['max']),
            precipitationProbability: $summary['rain'],
            windSpeedMax: (int) round($summary['wind']),
            rainLikely: WeatherDomainService::rainLikely(array_map(static fn (WeatherHourDto $h): int => $h->precipitationProbability, $hours)),
            hours: $hours,
        );
    }

    /**
     * Coordonnees arrondies a 0,01 degre (environ 1 km) : deux evenements voisins aux memes dates partagent l'appel.
     * @return Forecast
     * @throws WeatherException
     */
    private function forecast(float $lat, float $lng, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $lat = round($lat, 2);
        $lng = round($lng, 2);
        $key = sprintf('weather:v1:%.2F,%.2F:%s:%s', $lat, $lng, $from->format('Y-m-d'), $to->format('Y-m-d'));
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            /** @var Forecast $cached ecrit par set() ci-dessous */
            return $cached;
        }
        if ($this->cache->get(self::DOWN_KEY) !== null) {
            throw WeatherException::unavailable('Open-Meteo failed less than 5 minutes ago');
        }

        try {
            $forecast = $this->client->forecast($lat, $lng, $from->format('Y-m-d'), $to->format('Y-m-d'));
        } catch (WeatherException $e) {
            $this->cache->set(self::DOWN_KEY, true, WeatherException::RETRY_AFTER_SECONDS);
            Log::warning('Weather provider unavailable', ['seconds' => WeatherException::RETRY_AFTER_SECONDS]);
            throw $e;
        }
        Log::info('Weather forecast fetched', ['days' => count($forecast['days'])]);

        $this->cache->set($key, $forecast, self::CACHE_TTL_SECONDS);
        return $forecast;
    }
}
