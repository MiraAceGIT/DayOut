<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use PDO;
use Tests\HttpTestCase;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;

/** Le serveur de test tourne a l'heure reelle : l'evenement de test est en cours, puis supprime. */
final class CheckInControllerTest extends HttpTestCase
{
    private const CREATOR = 'orga.epita@epita.fr';
    private const EVENT = 'd5600000-0000-0000-0000-000000000001';

    private PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->exec('DELETE FROM rate_limit_hits');
        $this->deleteTestEvents();
        $this->pdo->prepare(
            'INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status, published_at)'
            . " VALUES (?, ?, 'Test check-in', 'test-http-check-in', 'Test', UTC_TIMESTAMP() - INTERVAL 1 HOUR,"
            . " UTC_TIMESTAMP() + INTERVAL 2 HOUR, 'published', UTC_TIMESTAMP())"
        )->execute([self::EVENT, SeedIds::ORGA_EPITA]);
    }

    public function tearDown(): void
    {
        $this->deleteTestEvents();
    }

    private function deleteTestEvents(): void
    {
        $this->pdo->exec("DELETE FROM events WHERE id LIKE 'd5600000-%'");
    }

    private function registeredToken(): string
    {
        $token = bin2hex(random_bytes(16));
        $this->pdo->prepare("INSERT INTO registrations (id, event_id, user_id, status, check_in_token) VALUES (UUID(), ?, ?, 'registered', ?)")
            ->execute([self::EVENT, SeedIds::YOVANNE, $token]);
        return $token;
    }

    private static function path(string $eventId = self::EVENT): string
    {
        return "/v1/events/$eventId/check-ins";
    }

    public function testCheckingInRequiresASignedInCreator(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->post(self::path(), ['token' => $this->registeredToken()]));
        $this->assertError(403, 'ROLE_REQUIRED', $this->post(self::path(), ['token' => str_repeat('a', 32)], $this->signInAs('yovanne@isep.fr')));
        $this->assertError(403, 'CHECK_IN_FORBIDDEN', $this->post(self::path(), ['token' => str_repeat('a', 32)], $this->signInAs('bde.isep@isep.fr')));
    }

    public function testTheCreatorChecksInOnceThenGetsWhoAlreadyEntered(): void
    {
        $token = $this->registeredToken();
        $auth = $this->signInAs(self::CREATOR);

        $created = $this->post(self::path(), ['token' => strtoupper(implode(' ', str_split($token, 4)))], $auth);
        $this->assertStatus(201, $created);
        $data = $created->json()['data'];
        $this->assertSame(['registrationId', 'checkedInAt', 'participant'], array_keys($data));
        $this->assertSame(['firstName' => 'Yovanne', 'lastName' => $data['participant']['lastName'], 'school' => 'ISEP'], $data['participant']);

        $problem = $this->assertError(409, 'ALREADY_CHECKED_IN', $this->post(self::path(), ['token' => $token], $auth));
        $this->assertSame($data, $problem['checkIn']);
    }

    public function testAMalformedOrUnknownCodeIsA422(): void
    {
        $auth = $this->signInAs(self::CREATOR);

        $problem = $this->assertError(422, 'VALIDATION_ERROR', $this->post(self::path(), ['token' => 'pas-un-code'], $auth));
        $this->assertSame(['token'], array_keys(self::fieldErrors($problem)));
        $this->assertError(422, 'CHECK_IN_TOKEN_INVALID', $this->post(self::path(), ['token' => str_repeat('0', 32)], $auth));
        $this->assertError(404, 'EVENT_NOT_FOUND', $this->post(self::path('d5600000-0000-0000-0000-000000000099'), ['token' => str_repeat('0', 32)], $auth));
    }

    public function testOnlyRefusedScansCountTowardsThePerCreatorLimit(): void
    {
        $auth = $this->signInAs(self::CREATOR);
        $this->assertStatus(201, $this->post(self::path(), ['token' => $this->registeredToken()], $auth));
        for ($i = 0; $i < 60; $i++) {
            $this->assertError(422, 'CHECK_IN_TOKEN_INVALID', $this->post(self::path(), ['token' => str_repeat('0', 32)], $auth));
        }

        $blocked = $this->post(self::path(), ['token' => str_repeat('0', 32)], $auth);
        $this->assertError(429, 'TOO_MANY_REQUESTS', $blocked);
        $this->assertTrue((int) $blocked->header('Retry-After') > 800, 'about 15 minutes');
    }
}
