<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Transit;

use App\Model\Transit\NearestStops;
use App\Model\Transit\TransitMode;
use App\Model\Transit\TransitStopDto;
use Tests\TestCase;

final class NearestStopsTest extends TestCase
{
    private const LAT = 48.8530;
    private const LNG = 2.3499;

    /** @param array<string, string> $tags */
    public static function node(float $lat, float $lng, array $tags): array
    {
        return ['type' => 'node', 'id' => random_int(1, PHP_INT_MAX), 'lat' => $lat, 'lon' => $lng, 'tags' => $tags];
    }

    /** @param list<TransitStopDto> $stops @return list<string> */
    private static function names(array $stops): array
    {
        return array_map(static fn (TransitStopDto $s): string => "{$s->mode->value}:{$s->name}", $stops);
    }

    public function testKeepsTheThreeNearestStopsFromTheNearest(): void
    {
        $stops = NearestStops::from([
            self::node(48.8560, 2.3499, ['highway' => 'bus_stop', 'name' => 'Loin']),
            self::node(48.8531, 2.3499, ['railway' => 'station', 'station' => 'subway', 'name' => 'Cite']),
            self::node(48.8540, 2.3499, ['railway' => 'station', 'network' => 'RER', 'name' => 'Saint-Michel']),
            self::node(48.8535, 2.3499, ['highway' => 'bus_stop', 'name' => 'Parvis', 'route_ref' => '47;21']),
        ], self::LAT, self::LNG);

        $this->assertSame(['metro:Cite', 'bus:Parvis', 'train:Saint-Michel'], self::names($stops));
        $this->assertSame(['21', '47'], $stops[1]->lines, 'sorted naturally');
    }

    public function testClassifiesModesFromOpenStreetMapTags(): void
    {
        $cases = [
            'metro' => ['railway' => 'station', 'station' => 'subway'],
            'tram'  => ['railway' => 'tram_stop'],
            'train' => ['railway' => 'halt'],
            'bus'   => ['highway' => 'bus_stop'],
        ];
        foreach ($cases as $mode => $tags) {
            $this->assertSame(TransitMode::from($mode), TransitMode::fromTags($tags), $mode);
        }
        $this->assertSame(null, TransitMode::fromTags(['amenity' => 'cafe']));
    }

    public function testMergesTheStopsOfBothDirectionsAndKeepsTheNearest(): void
    {
        $stops = NearestStops::from([
            self::node(48.8540, 2.3499, ['highway' => 'bus_stop', 'name' => 'Notre-Dame', 'route_ref' => '24;96']),
            self::node(48.8535, 2.3499, ['highway' => 'bus_stop', 'name' => 'notre-dame', 'route_ref' => '24;27']),
            self::node(48.8536, 2.3499, ['railway' => 'tram_stop', 'name' => 'Notre-Dame']),
        ], self::LAT, self::LNG);

        $this->assertSame(['bus:notre-dame', 'tram:Notre-Dame'], self::names($stops), 'same name, other mode = other stop');
        $this->assertSame(['24', '27', '96'], $stops[0]->lines);
        $this->assertSame(48.8535, $stops[0]->latitude, 'position of the nearest one');
    }

    public function testEstimatesTheWalkFromTheStraightLine(): void
    {
        // 0,0045 deg de latitude ~ 500 m -> 650 m a pied (x 1,3) -> 9 min a 75 m/min.
        [$stop] = NearestStops::from([self::node(self::LAT + 0.0045, self::LNG, ['highway' => 'bus_stop', 'name' => 'A'])], self::LAT, self::LNG);
        $this->assertSame([650, 9], [$stop->walkingDistanceMeters, $stop->walkingMinutes]);

        [$here] = NearestStops::from([self::node(self::LAT, self::LNG, ['highway' => 'bus_stop', 'name' => 'Ici'])], self::LAT, self::LNG);
        $this->assertSame([0, 1], [$here->walkingDistanceMeters, $here->walkingMinutes], 'never 0 min');
    }

    public function testUsesTheCenterOfWaysAndSkipsUnusableElements(): void
    {
        $stops = NearestStops::from([
            ['type' => 'way', 'center' => ['lat' => 48.8532, 'lon' => 2.3499], 'tags' => ['railway' => 'station', 'name' => 'Gare']],
            self::node(48.8531, 2.3499, ['highway' => 'bus_stop']),
            self::node(48.8531, 2.3499, ['highway' => 'bus_stop', 'name' => '  ']),
            self::node(48.8531, 2.3499, ['amenity' => 'bench', 'name' => 'Banc']),
            ['type' => 'node', 'tags' => ['highway' => 'bus_stop', 'name' => 'Sans position']],
            ['type' => 'node', 'lat' => 48.8531, 'lon' => 2.3499],
            'not an element',
        ], self::LAT, self::LNG);

        $this->assertSame(['train:Gare'], self::names($stops));
    }
}
