<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Planning;

use App\Core\Validation\ValidationException;
use App\Model\Planning\PlanningCreateDto;
use App\Model\Planning\PlanningUpdateDto;
use App\Model\Route\TravelMode;
use Tests\TestCase;

final class PlanningInputTest extends TestCase
{
    public function testCreateNeedsANameAndARealDay(): void
    {
        $dto = PlanningCreateDto::fromArray(['name' => 'Samedi', 'day' => '2027-01-16', 'travelMode' => 'cycling']);
        $this->assertSame(['Samedi', '2027-01-16', TravelMode::Cycling], [$dto->name, $dto->day, $dto->travelMode]);

        foreach ([
            [['day' => '2027-01-16'], 'name'],
            [['name' => '   ', 'day' => '2027-01-16'], 'name'],
            [['name' => str_repeat('a', 121), 'day' => '2027-01-16'], 'name'],
            [['name' => 'x', 'day' => '2027-02-30'], 'day'],
            [['name' => 'x', 'day' => '2027-01-16T10:00:00Z'], 'day'],
            [['name' => 'x', 'day' => '2027-01-16', 'travelMode' => 'plane'], 'travelMode'],
        ] as [$body, $field]) {
            $e = $this->assertThrows(ValidationException::class, fn () => PlanningCreateDto::fromArray($body), $field);
            $this->assertSame([$field], array_keys($e->errors), $field);
        }
    }

    public function testUpdateChangesOnlyNameAndTravelMode(): void
    {
        $dto = PlanningUpdateDto::fromArray(['travelMode' => 'walking', 'day' => '2030-01-01']);
        $this->assertSame([['travelMode'], TravelMode::Walking, null], [$dto->provided, $dto->travelMode, $dto->name]);

        $this->assertThrows(ValidationException::class, fn () => PlanningUpdateDto::fromArray(['day' => '2030-01-01']), 'day only');
        $this->assertThrows(ValidationException::class, fn () => PlanningUpdateDto::fromArray(['name' => '']), 'empty name');
    }
}
