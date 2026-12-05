<?php
declare(strict_types=1);

namespace App\Model\Route;

final readonly class GeoPoint
{
    public function __construct(public float $lat, public float $lng)
    {
    }

    public function rounded(int $decimals): self
    {
        return new self(round($this->lat, $decimals), round($this->lng, $decimals));
    }
}
