<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Config;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\Log\Log;

final class OverpassClient
{
    public const RADIUS_METERS = 800;

    private const TIMEOUT_SECONDS = 8.0;

    public function __construct(private readonly HttpClient $http, private readonly Config $config)
    {
    }

    /**
     * @return list<mixed> elements OpenStreetMap (noeuds, ou voies et relations avec leur centre)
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
        return array_values($json['elements']);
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
