<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\Validation\Invariant;
use App\Shared\Geo;

final readonly class GeoPoint
{
    public function __construct(public float $lat, public float $lng)
    {
        Invariant::check($this, ['lat' => Geo::LATITUDE_RULE, 'lng' => Geo::LONGITUDE_RULE]);
    }

    public function rounded(int $decimals): self
    {
        return new self(round($this->lat, $decimals), round($this->lng, $decimals));
    }
}
