<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Dao;

use App\Model\Dao\Event\BoundingBox;
use Tests\TestCase;

/** Pre-filtre de la recherche par rayon : la boite ne doit jamais exclure un point que Haversine garderait. */
final class BoundingBoxTest extends TestCase
{
    /** Point a $distanceKm de ($lat, $lng) dans la direction $bearing (degres), sur la sphere de Haversine. */
    private static function destination(float $lat, float $lng, float $bearing, float $distanceKm): array
    {
        $d = $distanceKm / BoundingBox::EARTH_RADIUS_KM;
        [$phi, $lambda, $theta] = [deg2rad($lat), deg2rad($lng), deg2rad($bearing)];
        $phi2 = asin(sin($phi) * cos($d) + cos($phi) * sin($d) * cos($theta));
        $lambda2 = $lambda + atan2(sin($theta) * sin($d) * cos($phi), cos($d) - sin($phi) * sin($phi2));
        return [rad2deg($phi2), rad2deg($lambda2)];
    }

    public function testEveryPointOnTheEdgeOfTheRadiusIsInsideTheBox(): void
    {
        foreach ([[48.8689, 2.341], [0.0, 0.0], [-33.9, 151.2], [70.0, 25.0]] as [$lat, $lng]) {
            foreach ([1.0, 3.0, 20.0] as $radius) {
                $box = BoundingBox::around($lat, $lng, $radius);
                // Pas de 1 degre : couvre le point de longitude maximale, hors des axes nord-sud / est-ouest.
                for ($bearing = 0; $bearing < 360; $bearing++) {
                    [$edgeLat, $edgeLng] = self::destination($lat, $lng, $bearing, $radius);
                    $this->assertTrue($box->contains($edgeLat, $edgeLng), "($lat, $lng) r=$radius bearing=$bearing");
                }
            }
        }
    }

    public function testTheBoxStaysCloseToTheCircle(): void
    {
        $box = BoundingBox::around(48.8689, 2.341, 3.0);
        $this->assertFalse($box->allLongitudes);
        [$north] = self::destination(48.8689, 2.341, 0, 3.1);
        [, $east] = self::destination(48.8689, 2.341, 90, 3.1);
        $this->assertFalse($box->contains($north, 2.341), 'a bit further north is outside');
        $this->assertFalse($box->contains(48.8689, $east), 'a bit further east is outside');
    }

    public function testNearThePolesOrTheAntimeridianOnlyTheLatitudeIsFiltered(): void
    {
        $pole = BoundingBox::around(89.99, 0.0, 20.0);
        $this->assertTrue($pole->allLongitudes);
        $this->assertTrue($pole->contains(89.9, 179.0));

        $antimeridian = BoundingBox::around(-17.7, 179.99, 20.0);
        $this->assertTrue($antimeridian->allLongitudes);
        [$lat, $lng] = self::destination(-17.7, 179.99, 90, 10.0);
        $this->assertTrue($antimeridian->contains($lat, $lng - 360.0), 'a point beyond the antimeridian (-179.x) is kept');
    }
}
