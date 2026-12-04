<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Config;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\Log\Log;

/**
 * Client pour l'API IDFM (Île-de-France Mobilités) via Navitia.
 * Documentation : https://prim.iledefrance-mobilites.fr/
 */
final class IdfmClient implements TransitStopProvider
{
    public const RADIUS_METERS = 800;

    private const TIMEOUT_SECONDS = 5.0;

    private const BASE_URL = 'https://prim.iledefrance-mobilites.fr/marketplace/v2/navitia';

    private const COVERAGE = 'fr-idf';

    public function __construct(
        private readonly HttpClient $http,
        private readonly Config $config,
    ) {
    }

    /**
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     * @throws TransitException
     */
    public function stopsAround(float $lat, float $lng): array
    {
        $apiKey = $this->config->idfmApiKey;
        if ($apiKey === null || $apiKey === '') {
            throw TransitException::unavailable('IDFM API key not configured');
        }

        $url = sprintf(
            '%s/coverage/%s/coords/%.6F;%.6F/places_nearby?distance=%d&type[]=stop_point&count=20',
            self::BASE_URL,
            self::COVERAGE,
            $lng, // Navitia utilise lon;lat (pas lat;lon)
            $lat,
            self::RADIUS_METERS
        );

        try {
            $body = $this->http->get($url, ['apiKey' => $apiKey], self::TIMEOUT_SECONDS);
        } catch (HttpClientException $e) {
            Log::warning('IDFM API unreachable', ['reason' => $e->getMessage()]);
            throw TransitException::unavailable($e->getMessage(), $e);
        }

        $json = json_decode($body, true);
        if (!is_array($json)) {
            Log::warning('IDFM API invalid response', ['body' => mb_substr($body, 0, 200)]);
            throw TransitException::unavailable('Invalid IDFM response');
        }

        if (isset($json['error'])) {
            Log::warning('IDFM API error', ['error' => $json['error']]);
            throw TransitException::unavailable($json['error']['message'] ?? 'IDFM error');
        }

        $places = $json['places_nearby'] ?? [];
        if (!is_array($places)) {
            return [];
        }

        return $this->parsePlaces($places);
    }

    /**
     * @param list<mixed> $places
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     */
    private function parsePlaces(array $places): array
    {
        $stops = [];
        foreach ($places as $place) {
            if (!is_array($place) || ($place['embedded_type'] ?? '') !== 'stop_point') {
                continue;
            }
            $stopPoint = $place['stop_point'] ?? null;
            if (!is_array($stopPoint)) {
                continue;
            }

            $name = $stopPoint['name'] ?? '';
            $coord = $stopPoint['coord'] ?? [];
            $lat = (float) ($coord['lat'] ?? 0);
            $lng = (float) ($coord['lon'] ?? 0);

            if ($name === '' || $lat === 0.0 || $lng === 0.0) {
                continue;
            }

            $mode = $this->detectMode($stopPoint);
            $lines = $this->extractLines($stopPoint);

            $stops[] = [
                'name' => $name,
                'mode' => $mode,
                'lat' => $lat,
                'lng' => $lng,
                'lines' => $lines,
            ];
        }

        return $stops;
    }

    private function detectMode(array $stopPoint): string
    {
        $physicalModes = $stopPoint['physical_modes'] ?? [];
        foreach ($physicalModes as $mode) {
            $id = strtolower($mode['id'] ?? '');
            if (str_contains($id, 'metro')) {
                return 'metro';
            }
            if (str_contains($id, 'rer') || str_contains($id, 'train') || str_contains($id, 'transilien')) {
                return 'train';
            }
            if (str_contains($id, 'tramway') || str_contains($id, 'tram')) {
                return 'tram';
            }
        }
        return 'bus';
    }

    /** @return list<string> */
    private function extractLines(array $stopPoint): array
    {
        $lines = [];
        foreach ($stopPoint['lines'] ?? [] as $line) {
            if (is_array($line) && isset($line['code'])) {
                $lines[] = (string) $line['code'];
            }
        }
        return array_values(array_unique($lines));
    }
}
