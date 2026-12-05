<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Config;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\Log\Log;
use DateTimeImmutable;
use DateTimeZone;

/** Itinéraire en transports en commun via le calculateur PRIM (Navitia, même clé que les arrêts). */
final class IdfmJourneyClient
{
    private const TIMEOUT_SECONDS = 8.0;

    private const NAVITIA_TIMEZONE = 'Europe/Paris';

    public function __construct(
        private readonly HttpClient $http,
        private readonly Config $config,
    ) {
    }

    /** @throws TransitException clé absente, API injoignable ou aucun trajet trouvé */
    public function journey(float $fromLat, float $fromLng, float $toLat, float $toLng): JourneyDto
    {
        $apiKey = $this->config->idfmApiKey;
        if ($apiKey === null) {
            throw TransitException::unavailable('IDFM API key not configured');
        }

        $url = sprintf('%s/journeys?from=%.6F;%.6F&to=%.6F;%.6F&count=1', IdfmClient::BASE_URL, $fromLng, $fromLat, $toLng, $toLat);
        try {
            $json = json_decode($this->http->get($url, ['apiKey' => $apiKey], self::TIMEOUT_SECONDS), true);
        } catch (HttpClientException $e) {
            Log::warning('IDFM journey API unreachable', ['reason' => $e->getMessage()]);
            throw TransitException::unavailable($e->getMessage(), $e);
        }

        $journey = is_array($json) && is_array($json['journeys'][0] ?? null) ? $json['journeys'][0] : null;
        if ($journey === null) {
            $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : ['message' => 'Invalid response'];
            Log::warning('IDFM journey not found', ['error' => $error]);
            throw TransitException::unavailable((string) ($error['message'] ?? 'No journey'));
        }

        return self::toJourney($journey);
    }

    /** @param array<mixed> $journey */
    public static function toJourney(array $journey): JourneyDto
    {
        $sections = [];
        foreach (is_array($journey['sections'] ?? null) ? $journey['sections'] : [] as $section) {
            $dto = is_array($section) ? self::toSection($section) : null;
            if ($dto !== null) {
                $sections[] = $dto;
            }
        }

        return new JourneyDto(
            (int) ($journey['duration'] ?? 0),
            self::dateTime($journey['departure_date_time'] ?? null),
            self::dateTime($journey['arrival_date_time'] ?? null),
            (int) ($journey['nb_transfers'] ?? 0),
            $sections,
        );
    }

    /** @param array<mixed> $section */
    private static function toSection(array $section): ?JourneySectionDto
    {
        $duration = (int) ($section['duration'] ?? 0);
        $type = match ($section['type'] ?? null) {
            'street_network', 'crow_fly' => JourneySectionDto::WALK,
            'public_transport', 'on_demand_transport' => JourneySectionDto::TRANSIT,
            'transfer' => JourneySectionDto::TRANSFER,
            'waiting' => JourneySectionDto::WAIT,
            default => null,
        };
        if ($type === null || $duration <= 0) {
            return null;
        }

        $from = self::placeName($section['from'] ?? null);
        $to = self::placeName($section['to'] ?? null);
        $path = self::path($section['geojson'] ?? null);
        if ($type !== JourneySectionDto::TRANSIT) {
            return new JourneySectionDto($type, $duration, from: $from, to: $to, path: $path);
        }

        $info = is_array($section['display_informations'] ?? null) ? $section['display_informations'] : [];
        $stops = is_array($section['stop_date_times'] ?? null) ? count($section['stop_date_times']) : 0;

        return new JourneySectionDto(
            $type,
            $duration,
            TransitMode::fromNavitia((string) ($info['physical_mode'] ?? $info['commercial_mode'] ?? '')),
            self::text($info['code'] ?? null),
            self::color($info['color'] ?? null),
            self::color($info['text_color'] ?? null),
            self::text($info['direction'] ?? null),
            $from,
            $to,
            max(0, $stops - 1),
            $path,
        );
    }

    private static function placeName(mixed $place): ?string
    {
        if (!is_array($place)) {
            return null;
        }
        $embedded = $place[$place['embedded_type'] ?? ''] ?? null;
        return self::text(is_array($embedded) ? ($embedded['name'] ?? null) : null) ?? self::text($place['name'] ?? null);
    }

    /** @return list<array{float, float}> */
    private static function path(mixed $geojson): array
    {
        $points = [];
        foreach (is_array($geojson) && is_array($geojson['coordinates'] ?? null) ? $geojson['coordinates'] : [] as $point) {
            if (is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                $points[] = [round((float) $point[1], 6), round((float) $point[0], 6)];
            }
        }
        return $points;
    }

    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9A-Fa-f]{6}$/', $value) === 1 ? '#' . strtoupper($value) : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function dateTime(mixed $value): DateTimeImmutable
    {
        $zone = new DateTimeZone(self::NAVITIA_TIMEZONE);
        $parsed = is_string($value) ? DateTimeImmutable::createFromFormat('Ymd\THis', $value, $zone) : false;
        return $parsed ?: new DateTimeImmutable('now', $zone);
    }
}
