<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route;

use App\Core\Validation\ValidationException;
use App\Model\Route\RouteQuery;
use App\Model\Route\TravelMode;
use Tests\TestCase;

final class RouteQueryTest extends TestCase
{
    public function testRoundsTheOriginToAboutTenMetres(): void
    {
        $query = RouteQuery::fromQuery(['mode' => 'cycling', 'fromLat' => '48.860612345', 'fromLng' => '2.336487654']);

        $this->assertSame([TravelMode::Cycling, 48.8606, 2.3365], [$query->mode, $query->from->lat, $query->from->lng]);
    }

    public function testRejectsAnUnknownModeOrAMissingOrOutOfRangeOrigin(): void
    {
        foreach ([
            ['mode' => 'plane', 'fromLat' => '48.8', 'fromLng' => '2.3'],
            ['mode' => 'transit', 'fromLng' => '2.3'],
            ['mode' => 'transit', 'fromLat' => '91', 'fromLng' => '2.3'],
            ['fromLat' => '48.8', 'fromLng' => '2.3'],
        ] as $input) {
            $this->assertThrows(ValidationException::class, fn () => RouteQuery::fromQuery($input), json_encode($input, JSON_THROW_ON_ERROR));
        }
    }
}
