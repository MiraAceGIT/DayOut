<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use App\Controller\HealthController;
use Tests\HttpTestCase;

/** Le serveur de test a HEALTH_TOKEN = self::TOKEN (tests/run.php). */
final class HealthControllerTest extends HttpTestCase
{
    public const TOKEN = 'health-token-of-the-test-server';

    public function testPublicHealthSaysNothingAboutTheDatabase(): void
    {
        foreach ([[], [HealthController::TOKEN_HEADER => 'mauvais-jeton'], [HealthController::TOKEN_HEADER => '']] as $headers) {
            $response = $this->get('/health', $headers);
            $this->assertStatus(200, $response);
            $data = $response->json()['data'];
            $this->assertSame(['api', 'time'], array_keys($data), json_encode($headers) ?: '');
            $this->assertSame('up', $data['api']);
        }
    }

    public function testMonitoringWithTheTokenAlsoSeesTheDatabase(): void
    {
        $response = $this->get('/health', [HealthController::TOKEN_HEADER => self::TOKEN]);
        $this->assertStatus(200, $response);
        $data = $response->json()['data'];
        $this->assertSame(['api', 'db', 'time'], array_keys($data));
        $this->assertSame(['up', 'up'], [$data['api'], $data['db']]);
    }
}
