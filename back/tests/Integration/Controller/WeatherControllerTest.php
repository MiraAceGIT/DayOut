<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use PDO;
use Tests\HttpTestCase;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;

/** Le serveur de test n'a pas d'Open-Meteo joignable (tests/run.php) : les prévisions sont couvertes en unitaire. */
final class WeatherControllerTest extends HttpTestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->deleteTestEvents();
    }

    public function tearDown(): void
    {
        $this->deleteTestEvents();
    }

    private function deleteTestEvents(): void
    {
        $this->pdo->exec("DELETE FROM events WHERE id LIKE 'd5800000-%'");
    }

    /** Evenement publie de 2 h qui commence dans $days jours (negatif : passe), au lieu donne. */
    private function event(int $number, int $days, ?float $lat = 48.853, ?float $lng = 2.3499): string
    {
        $id = sprintf('d5800000-0000-0000-0000-%012d', $number);
        $this->pdo->prepare(
            'INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, latitude, longitude,'
            . ' is_outdoor, status, published_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? DAY,'
            . " UTC_TIMESTAMP() + INTERVAL ? DAY + INTERVAL 2 HOUR, ?, ?, 1, 'published', UTC_TIMESTAMP())"
        )->execute([$id, SeedIds::ORGA_EPITA, "Test meteo $number", "test-meteo-$number", 'Test', $days, $days, $lat, $lng]);
        return $id;
    }

    private function weather(string $eventId): \Tests\TestResponse
    {
        return $this->get("/v1/events/$eventId/weather");
    }

    public function testUnknownEventIs404(): void
    {
        $this->assertError(404, 'EVENT_NOT_FOUND', $this->weather('d5800000-0000-0000-0000-0000000000ff'));
    }

    public function testAnEventWithoutForecastStillAnswersWithItsReason(): void
    {
        $cases = [
            'no_location' => $this->event(1, 2, null, null),
            'past'        => $this->event(2, -3),
            'too_far'     => $this->event(3, 40),
        ];
        foreach ($cases as $status => $id) {
            $response = $this->weather($id);

            $this->assertStatus(200, $response);
            $data = $response->json()['data'];
            $this->assertSame([$status, true, []], [$data['status'], $data['isOutdoor'], $data['days']], $status);
            $this->assertSame('Open-Meteo', $data['source']['name']);
            $this->assertSame('no-store', $response->header('Cache-Control'));
        }
        $this->assertSame(1, preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->weather($cases['too_far'])->json()['data']['availableFrom']));
    }

    public function testUnreachableOpenMeteoIs503WithRetryAfter(): void
    {
        $response = $this->weather($this->event(4, 2));

        $problem = $this->assertError(503, 'WEATHER_UNAVAILABLE', $response);
        $this->assertSame('300', $response->header('Retry-After'));
        $this->assertSame(300, $problem['retryAfter'] ?? null);
    }
}
