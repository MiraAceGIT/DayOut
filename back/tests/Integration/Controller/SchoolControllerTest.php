<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\SeedIds;

final class SchoolControllerTest extends HttpTestCase
{
    public function testListsTheSeededActiveSchoolsByName(): void
    {
        $response = $this->get('/v1/schools');
        $this->assertStatus(200, $response);
        $this->assertSame('public, max-age=3600', $response->header('Cache-Control'));
        $schools = $response->json()['data'];
        $this->assertCount(15, $schools);
        $names = array_column($schools, 'name');
        $sorted = $names;
        // Collation utf8mb4_unicode_ci : « École » se range avec les E.
        $fold = static fn (string $name): string => strtolower(strtr($name, ['É' => 'E', 'é' => 'e', 'è' => 'e']));
        usort($sorted, static fn (string $a, string $b): int => strcmp($fold($a), $fold($b)));
        $this->assertSame($sorted, $names);
        $isep = array_values(array_filter($schools, static fn (array $s): bool => $s['id'] === SeedIds::school(1)))[0];
        $this->assertSame(['id', 'name', 'shortName', 'emailDomain', 'city', 'latitude', 'longitude'], array_keys($isep));
        $this->assertSame('isep.fr', $isep['emailDomain']);
    }
}
