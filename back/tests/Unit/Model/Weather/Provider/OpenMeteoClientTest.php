<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Weather\Provider;

use App\Core\Config;
use App\Core\ErrorKind;
use App\Model\Weather\Provider\OpenMeteoClient;
use App\Model\Weather\WeatherException;
use Tests\TestCase;
use Tests\Unit\Model\Route\FakeHttp;

final class OpenMeteoClientTest extends TestCase
{
    private FakeHttp $http;

    private OpenMeteoClient $client;

    public function setUp(): void
    {
        $this->http = new FakeHttp();
        $this->client = new OpenMeteoClient($this->http, new Config(openMeteoUrl: 'https://meteo.test'));
    }

    /** Reponse Open-Meteo reduite : un jour, deux heures (la seconde sans probabilite de pluie). */
    public static function forecastJson(): array
    {
        return [
            'timezone' => 'Europe/Paris',
            'daily' => [
                'time' => ['2027-01-15'], 'weather_code' => [61], 'temperature_2m_min' => [3.2], 'temperature_2m_max' => [9.4],
                'precipitation_probability_max' => [70], 'wind_speed_10m_max' => [24.1],
            ],
            'hourly' => [
                'time' => ['2027-01-15T18:00', '2027-01-15T19:00'], 'weather_code' => [61, 3],
                'temperature_2m' => [6.1, 5.4], 'precipitation_probability' => [70, null],
            ],
        ];
    }

    public function testAsksForTheEventDaysInParisTime(): void
    {
        $this->http->answers(200, self::forecastJson());

        $this->client->forecast(48.853, 2.3499, '2027-01-15', '2027-01-17');

        $this->assertStringContains('https://meteo.test/v1/forecast?', $this->http->calls[0]['url']);
        $query = $this->http->lastQuery();
        $this->assertSame(['48.8530', '2.3499', 'Europe/Paris', '2027-01-15', '2027-01-17'],
            [$query['latitude'], $query['longitude'], $query['timezone'], $query['start_date'], $query['end_date']]);
        $this->assertStringContains('precipitation_probability_max', $query['daily']);
        $this->assertStringContains('precipitation_probability', $query['hourly']);
    }

    public function testTurnsColumnsIntoDaysAndHoursAndDropsAnHourWithAMissingValue(): void
    {
        $this->http->answers(200, self::forecastJson());

        $forecast = $this->client->forecast(48.853, 2.3499, '2027-01-15', '2027-01-15');

        $this->assertSame(['2027-01-15' => ['code' => 61, 'min' => 3.2, 'max' => 9.4, 'rain' => 70, 'wind' => 24.1]], $forecast['days']);
        $this->assertSame(['2027-01-15T18:00' => ['code' => 61, 'temperature' => 6.1, 'rain' => 70]], $forecast['hours']);
    }

    public function testAnErrorAnswerOrNoAnswerMeansUnavailable(): void
    {
        foreach (['HTTP 500' => fn () => $this->http->answers(500, ['error' => true, 'reason' => 'boom']),
            'no daily' => fn () => $this->http->answers(200, ['hourly' => []]),
            'network' => fn () => $this->http->fails()] as $case => $arrange) {
            $this->http = new FakeHttp();
            $this->client = new OpenMeteoClient($this->http, new Config(openMeteoUrl: 'https://meteo.test'));
            $arrange();

            $e = $this->assertThrows(WeatherException::class, fn () => $this->client->forecast(48.853, 2.3499, '2027-01-15', '2027-01-15'), $case);
            $this->assertSame([ErrorKind::Unavailable, 'WEATHER_UNAVAILABLE'], [$e->kind, $e->errorCode], $case);
        }
    }
}
