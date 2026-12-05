<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Transit;

use App\Core\Config;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\ValidationException;
use App\Model\Transit\IdfmJourneyClient;
use App\Model\Transit\JourneyQuery;
use App\Model\Transit\TransitException;
use Tests\TestCase;

final class FakePrim implements HttpClient
{
    /** @var list<array{url: string, headers: array<string, string>}> */
    public array $calls = [];

    public ?string $body = null;

    public function postForm(string $url, array $fields, float $timeoutSeconds): string
    {
        throw new HttpClientException('Unexpected POST');
    }

    public function get(string $url, array $headers, float $timeoutSeconds): string
    {
        $this->calls[] = ['url' => $url, 'headers' => $headers];
        return $this->body ?? throw new HttpClientException('Connection refused');
    }
}

final class IdfmJourneyClientTest extends TestCase
{
    private FakePrim $http;

    public function setUp(): void
    {
        $this->http = new FakePrim();
    }

    private function client(?string $apiKey = 'secret'): IdfmJourneyClient
    {
        return new IdfmJourneyClient($this->http, new Config(idfmApiKey: $apiKey));
    }

    /** @return array<string, mixed> */
    private static function navitiaJourney(): array
    {
        return ['journeys' => [[
            'duration' => 1401,
            'nb_transfers' => 0,
            'departure_date_time' => '20261205T130809',
            'arrival_date_time' => '20261205T133130',
            'sections' => [
                ['type' => 'crow_fly', 'duration' => 0],
                ['type' => 'street_network', 'mode' => 'walking', 'duration' => 455,
                    'from' => ['embedded_type' => 'address', 'address' => ['name' => 'Place du Carrousel']],
                    'to' => ['embedded_type' => 'stop_point', 'stop_point' => ['name' => 'Palais Royal - Musée du Louvre']],
                    'geojson' => ['coordinates' => [[2.3364, 48.8606], [2.3367, 48.8622]]]],
                ['type' => 'public_transport', 'duration' => 172,
                    'display_informations' => ['physical_mode' => 'Métro', 'code' => '7', 'color' => 'FF82B4',
                        'text_color' => '000000', 'direction' => "Mairie d'Ivry (Ivry-sur-Seine)"],
                    'from' => ['embedded_type' => 'stop_point', 'stop_point' => ['name' => 'Palais Royal - Musée du Louvre']],
                    'to' => ['embedded_type' => 'stop_point', 'stop_point' => ['name' => 'Châtelet']],
                    'stop_date_times' => [[], [], []],
                    'geojson' => ['coordinates' => [[2.3367, 48.8622], [2.3470, 48.8584]]]],
                ['type' => 'waiting', 'duration' => 60],
            ],
        ]]];
    }

    public function testAsksPrimWithTheKeyAndMapsEachSection(): void
    {
        $this->http->body = json_encode(self::navitiaJourney(), JSON_THROW_ON_ERROR);

        $journey = $this->client()->journey(48.8606, 2.3364, 48.853, 2.3499)->jsonSerialize();

        $this->assertSame(['apiKey' => 'secret'], $this->http->calls[0]['headers']);
        $this->assertStringContains('/journeys?from=2.336400;48.860600&to=2.349900;48.853000', $this->http->calls[0]['url']);
        $this->assertSame([1401, '2026-12-05T13:08:09+01:00', 0], [$journey['durationSeconds'], $journey['departureAt'], $journey['transfers']]);
        $this->assertSame(['walk', 'transit', 'wait'], array_map(static fn ($s): string => $s->type, $journey['sections']), 'empty crow_fly dropped');

        $metro = $journey['sections'][1]->jsonSerialize();
        $this->assertSame(
            ['metro', '7', '#FF82B4', '#000000', 'Palais Royal - Musée du Louvre', 'Châtelet', 2, [[48.8622, 2.3367], [48.8584, 2.347]]],
            [$metro['mode'], $metro['line'], $metro['color'], $metro['textColor'], $metro['from'], $metro['to'], $metro['stopCount'], $metro['path']],
        );
        $this->assertSame('Place du Carrousel', $journey['sections'][0]->from);
    }

    public function testWithoutKeyNothingIsCalled(): void
    {
        $this->assertThrows(TransitException::class, fn () => $this->client(null)->journey(48.86, 2.33, 48.85, 2.35));
        $this->assertSame([], $this->http->calls);
    }

    public function testAnUnreachableApiOrNoSolutionIsUnavailable(): void
    {
        $this->assertThrows(TransitException::class, fn () => $this->client()->journey(48.86, 2.33, 48.85, 2.35), 'unreachable');

        $this->http->body = '{"error":{"id":"no_solution","message":"no solution found for this journey"}}';
        $this->assertThrows(TransitException::class, fn () => $this->client()->journey(48.86, 2.33, 48.85, 2.35), 'no solution');
    }

    public function testTheOriginIsRequiredAndRoundedToAboutTenMeters(): void
    {
        $query = JourneyQuery::fromQuery(['fromLat' => '48.860649', 'fromLng' => '2.336432']);
        $this->assertSame([48.8606, 2.3364], [$query->fromLat, $query->fromLng]);

        $this->assertThrows(ValidationException::class, fn () => JourneyQuery::fromQuery(['fromLat' => '48.86']), 'missing fromLng');
        $this->assertThrows(ValidationException::class, fn () => JourneyQuery::fromQuery(['fromLat' => '91', 'fromLng' => '2']), 'out of range');
    }
}
