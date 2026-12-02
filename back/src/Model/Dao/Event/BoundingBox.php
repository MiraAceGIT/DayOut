<?php
declare(strict_types=1);

namespace App\Model\Dao\Event;

/**
 * Boite latitude / longitude qui contient tout le cercle de rayon $radiusKm (docs/adr/0001) : pre-filtre indexable
 * (BETWEEN) avant le calcul Haversine, qui reste seul juge. La boite peut etre plus large que le cercle, jamais plus
 * etroite : un event au bord du rayon n'est pas perdu.
 */
final readonly class BoundingBox
{
    /** Rayon terrestre de la formule Haversine (Event::HAVERSINE_KM_SQL). */
    public const EARTH_RADIUS_KM = 6371.0;

    /** Marge en degres (~1 cm) : arrondis flottants et DECIMAL(9,6) ne doivent rien exclure au bord. */
    private const MARGIN_DEG = 1e-6;

    /** @param bool $allLongitudes pole ou antimeridien dans le cercle : pas de filtre sur la longitude */
    private function __construct(
        public float $minLat,
        public float $maxLat,
        public float $minLng,
        public float $maxLng,
        public bool $allLongitudes,
    ) {
    }

    public static function around(float $lat, float $lng, float $radiusKm): self
    {
        $angular = $radiusKm / self::EARTH_RADIUS_KM; // distance en radians sur le grand cercle
        $deltaLat = rad2deg($angular) + self::MARGIN_DEG;
        $minLat = $lat - $deltaLat;
        $maxLat = $lat + $deltaLat;

        // Ecart de longitude maximal d'un point du cercle : asin(sin(d) / cos(lat)), plus large que d / cos(lat).
        $sinRatio = sin($angular) / cos(deg2rad($lat));
        if ($minLat <= -90.0 || $maxLat >= 90.0 || $sinRatio >= 1.0) {
            return new self(max($minLat, -90.0), min($maxLat, 90.0), -180.0, 180.0, true);
        }
        $deltaLng = rad2deg(asin($sinRatio)) + self::MARGIN_DEG;
        $minLng = $lng - $deltaLng;
        $maxLng = $lng + $deltaLng;
        if ($minLng < -180.0 || $maxLng > 180.0) {
            // Le cercle traverse l'antimeridien : un seul BETWEEN ne suffit pas, on garde la seule latitude.
            return new self($minLat, $maxLat, -180.0, 180.0, true);
        }
        return new self($minLat, $maxLat, $minLng, $maxLng, false);
    }

    public function contains(float $lat, float $lng): bool
    {
        return $lat >= $this->minLat && $lat <= $this->maxLat
            && ($this->allLongitudes || ($lng >= $this->minLng && $lng <= $this->maxLng));
    }
}
