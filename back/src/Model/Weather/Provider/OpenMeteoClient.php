<?php
declare(strict_types=1);

namespace App\Model\Weather\Provider;

use App\Core\Config;
use App\Core\HttpClient\HttpClient;
use App\Core\HttpClient\HttpClientException;
use App\Model\Weather\WeatherException;
use App\Shared\DateFormatter;

/**
 * Previsions Open-Meteo (gratuit, sans cle ; licence CC BY 4.0 : le front affiche le credit).
 * Heures et jours en heure de Paris, temperatures en degres C, vent en km/h, pluie en probabilite (%).
 *
 * @phpstan-type Day array{code: int, min: float, max: float, rain: int, wind: float}
 * @phpstan-type Hour array{code: int, temperature: float, rain: int}
 * @phpstan-type Forecast array{days: array<string, Day>, hours: array<string, Hour>}
 */
final class OpenMeteoClient
{
    private const TIMEOUT_SECONDS = 4.0;

    public function __construct(
        private readonly HttpClient $http,
        private readonly Config $config,
    ) {
    }

    /**
     * @param string $from premier jour (Y-m-d, heure de Paris)
     * @param string $to   dernier jour, inclus
     * @return Forecast jours indexes par 'Y-m-d', heures par 'Y-m-d\TH:i' ; une valeur manquante retire le jour ou l'heure
     * @throws WeatherException
     */
    public function forecast(float $lat, float $lng, string $from, string $to): array
    {
        $url = $this->config->openMeteoUrl . '/v1/forecast?' . http_build_query([
            'latitude'   => sprintf('%.4F', $lat),
            'longitude'  => sprintf('%.4F', $lng),
            'timezone'   => DateFormatter::TIMEZONE,
            'start_date' => $from,
            'end_date'   => $to,
            'daily'      => 'weather_code,temperature_2m_min,temperature_2m_max,precipitation_probability_max,wind_speed_10m_max',
            'hourly'     => 'weather_code,temperature_2m,precipitation_probability',
        ]);
        try {
            $response = $this->http->get($url, [], self::TIMEOUT_SECONDS);
        } catch (HttpClientException $e) {
            throw WeatherException::unavailable($e->getMessage(), $e);
        }
        $json = $response->json();
        if (!$response->isSuccess() || !is_array($json) || !is_array($json['daily'] ?? null) || !is_array($json['hourly'] ?? null)) {
            throw WeatherException::unavailable("Open-Meteo answered HTTP {$response->status}");
        }

        $days = [];
        foreach (self::rows($json['daily'], ['weather_code', 'temperature_2m_min', 'temperature_2m_max',
            'precipitation_probability_max', 'wind_speed_10m_max']) as $time => [$code, $min, $max, $rain, $wind]) {
            $days[$time] = ['code' => (int) $code, 'min' => $min, 'max' => $max, 'rain' => (int) $rain, 'wind' => $wind];
        }
        $hours = [];
        foreach (self::rows($json['hourly'], ['weather_code', 'temperature_2m', 'precipitation_probability'])
            as $time => [$code, $temperature, $rain]) {
            $hours[$time] = ['code' => (int) $code, 'temperature' => $temperature, 'rain' => (int) $rain];
        }
        return ['days' => $days, 'hours' => $hours];
    }

    /**
     * Open-Meteo rend une colonne par variable : on les remet en lignes, une par date.
     * @param array<mixed> $block
     * @param list<string> $columns
     * @return array<string, list<float>>
     */
    private static function rows(array $block, array $columns): array
    {
        $rows = [];
        foreach (is_array($block['time'] ?? null) ? $block['time'] : [] as $i => $time) {
            $values = [];
            foreach ($columns as $column) {
                $value = $block[$column][$i] ?? null;
                if (!is_numeric($value)) {
                    continue 2;
                }
                $values[] = (float) $value;
            }
            if (is_string($time)) {
                $rows[$time] = $values;
            }
        }
        return $rows;
    }
}
