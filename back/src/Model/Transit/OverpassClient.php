<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Config;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\Log\Log;

final class OverpassClient implements TransitStopProvider
{
    public const RADIUS_METERS = 800;

    private const TIMEOUT_SECONDS = 8.0;

    public function __construct(private readonly HttpClient $http, private readonly Config $config)
    {
    }

    /**
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     * @throws TransitException
     */
    public function stopsAround(float $lat, float $lng): array
    {
        try {
            $body = $this->http->postForm($this->config->overpassUrl, ['data' => self::query($lat, $lng)], self::TIMEOUT_SECONDS);
        } catch (HttpClientException $e) {
            Log::warning('Overpass unreachable', ['reason' => $e->getMessage()]);
            throw TransitException::unavailable($e->getMessage(), $e);
        }
        $json = json_decode($body, true);
        if (!is_array($json) || !is_array($json['elements'] ?? null)) {
            Log::warning('Overpass answered without elements', ['body' => mb_substr($body, 0, 200)]);
            throw TransitException::unavailable('Invalid Overpass response');
        }
        return $this->parseElements($json['elements']);
    }

    /**
     * @param list<mixed> $elements
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     */
    private function parseElements(array $elements): array
    {
        $stops = [];
        foreach ($elements as $element) {
            if (!is_array($element) || !is_array($element['tags'] ?? null)) {
                continue;
            }
            $tags = array_filter($element['tags'], 'is_string');
            $name = trim($tags['name'] ?? '');
            $mode = $this->detectMode($tags);
            $position = is_array($element['center'] ?? null) ? $element['center'] : $element;
            $lat = $position['lat'] ?? null;
            $lng = $position['lon'] ?? null;

            if ($name === '' || $mode === null || !is_numeric($lat) || !is_numeric($lng)) {
                continue;
            }

            $stops[] = [
                'name' => $name,
                'mode' => $mode,
                'lat' => (float) $lat,
                'lng' => (float) $lng,
                'lines' => $this->extractLines($tags['route_ref'] ?? ''),
            ];
        }
        return $stops;
    }

    /** @param array<string, string> $tags */
    private function detectMode(array $tags): ?string
    {
        $railway = $tags['railway'] ?? null;
        $station = $tags['station'] ?? null;
        return match (true) {
            $station === 'subway' || ($tags['subway'] ?? null) === 'yes' => 'metro',
            $station === 'light_rail' || $railway === 'tram_stop' || ($tags['tram'] ?? null) === 'yes' => 'tram',
            $railway === 'station' || $railway === 'halt' => 'train',
            ($tags['highway'] ?? null) === 'bus_stop' || ($tags['bus'] ?? null) === 'yes' => 'bus',
            default => null,
        };
    }

    /** @return list<string> */
    private function extractLines(string $routeRef): array
    {
        return array_values(array_filter(array_map('trim', explode(';', $routeRef)), static fn (string $l): bool => $l !== ''));
    }

    private static function query(float $lat, float $lng): string
    {
        $around = sprintf('(around:%d,%.6F,%.6F)', self::RADIUS_METERS, $lat, $lng);

        return '[out:json][timeout:' . (int) self::TIMEOUT_SECONDS . '];('
            . "nwr[\"railway\"~\"^(station|halt)$\"]$around;"
            . "node[\"railway\"=\"tram_stop\"]$around;"
            . "node[\"highway\"=\"bus_stop\"]$around;"
            . ');out center tags;';
    }
}
