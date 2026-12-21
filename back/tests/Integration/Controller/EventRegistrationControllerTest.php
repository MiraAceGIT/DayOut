<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use PDO;
use Tests\HttpTestCase;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;

/** Le serveur de test tourne a l'heure reelle : les evenements de test sont dates par rapport a maintenant, puis supprimes. */
final class EventRegistrationControllerTest extends HttpTestCase
{
    private const STUDENT = 'yovanne@isep.fr';

    private PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        // Tous les tests viennent de 127.0.0.1 : sans remise a zero, la limite de connexions les bloquerait.
        $this->pdo->exec('DELETE FROM rate_limit_hits');
        $this->deleteTestEvents();
    }

    public function tearDown(): void
    {
        $this->deleteTestEvents();
    }

    private function deleteTestEvents(): void
    {
        // Leurs inscriptions partent en cascade.
        $this->pdo->exec("DELETE FROM events WHERE id LIKE 'd5400000-%'");
    }

    private static function eventId(int $number): string
    {
        return sprintf('d5400000-0000-0000-0000-%012d', $number);
    }

    /** Evenement publie et gratuit qui commence dans 2 jours. */
    private function event(int $number, int $capacity = 20, ?string $restrictedSchoolId = null): string
    {
        $id = self::eventId($number);
        $this->pdo->prepare(
            'INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, capacity,'
            . ' school_restricted, restricted_school_id, status, published_at) VALUES (?, ?, ?, ?, ?,'
            . ' UTC_TIMESTAMP() + INTERVAL 2 DAY, UTC_TIMESTAMP() + INTERVAL 2 DAY + INTERVAL 2 HOUR,'
            . " ?, ?, ?, 'published', UTC_TIMESTAMP())"
        )->execute([$id, SeedIds::ORGA_EPITA, "Test HTTP $number", "test-http-inscription-$number", 'Test',
            $capacity, $restrictedSchoolId === null ? 0 : 1, $restrictedSchoolId]);
        return $id;
    }

    private static function path(string $eventId): string
    {
        return "/v1/events/$eventId/registration";
    }

    public function testEveryRouteRequiresAuthentication(): void
    {
        $event = $this->event(1);
        foreach ([['GET', self::path($event)], ['POST', self::path($event)], ['DELETE', self::path($event)],
            ['GET', '/v1/me/registrations'], ['GET', '/v1/me/reliability']] as [$method, $path]) {
            $this->assertError(401, 'UNAUTHORIZED', $this->request($method, $path));
        }
    }

    public function testAMemberSeesHisReliabilityLevelAndScore(): void
    {
        $response = $this->get('/v1/me/reliability', $this->signInAs(self::STUDENT));

        $this->assertStatus(200, $response);
        $this->assertSame('no-store', $response->header('Cache-Control'));
        $reliability = $response->json()['data'];
        $this->assertSame(['level', 'score', 'pausedUntil'], array_keys($reliability));
        $this->assertTrue(in_array($reliability['level'], ['exemplary', 'reliable', 'newcomer', 'irregular', 'paused'], true));
        $this->assertTrue($reliability['score'] >= 0 && $reliability['score'] <= 100);
    }

    public function testRegisterReadListAndUnregister(): void
    {
        $event = $this->event(1);
        $auth = $this->signInAs(self::STUDENT);
        $this->assertError(404, 'REGISTRATION_NOT_FOUND', $this->get(self::path($event), $auth));

        $created = $this->post(self::path($event), null, $auth);
        $this->assertStatus(201, $created);
        $data = $created->json()['data'];
        $this->assertSame(['id', 'status', 'registeredAt', 'event'], array_keys($data));
        $this->assertSame(['registered', $event, 1], [$data['status'], $data['event']['id'], $data['event']['registeredCount']]);

        $mine = $this->get(self::path($event), $auth);
        $this->assertStatus(200, $mine);
        $this->assertSame(['no-store', $data['id']], [$mine->header('Cache-Control'), $mine->json()['data']['id']]);

        $upcoming = $this->get('/v1/me/registrations', $auth);
        $this->assertStatus(200, $upcoming);
        $this->assertSame('no-store', $upcoming->header('Cache-Control'));
        $this->assertTrue(in_array($event, array_column(array_column($upcoming->json()['data']['items'], 'event'), 'id'), true), 'listed');

        $this->assertStatus(204, $this->request('DELETE', self::path($event), null, $auth));
        $this->assertError(404, 'REGISTRATION_NOT_FOUND', $this->get(self::path($event), $auth));
        $this->assertError(404, 'REGISTRATION_NOT_FOUND', $this->request('DELETE', self::path($event), null, $auth));
    }

    public function testRefusalsCarryTheirErrorCode(): void
    {
        $full = $this->event(1, capacity: 1);
        $epitaOnly = $this->event(2, restrictedSchoolId: SeedIds::school(2));
        $open = $this->event(3);
        $this->assertStatus(201, $this->post(self::path($full), null, $this->signInAs('leo.martin@isep.fr')));
        $auth = $this->signInAs(self::STUDENT);

        $this->assertError(409, 'EVENT_FULL', $this->post(self::path($full), null, $auth));
        $this->assertError(403, 'EVENT_SCHOOL_RESTRICTED', $this->post(self::path($epitaOnly), null, $auth));
        $this->assertStatus(201, $this->post(self::path($open), null, $auth));
        $this->assertError(409, 'ALREADY_REGISTERED', $this->post(self::path($open), null, $auth));
    }

    public function testUnknownOrMalformedEventsAre404(): void
    {
        $auth = $this->signInAs(self::STUDENT);

        $this->assertError(404, 'EVENT_NOT_FOUND', $this->post(self::path(self::eventId(99)), null, $auth));
        $this->assertError(404, 'NOT_FOUND', $this->post(self::path(str_repeat('a', 36)), null, $auth));
    }

    public function testARegistrationSendsAConfirmationMail(): void
    {
        $event = $this->event(9);

        $this->assertStatus(201, $this->post(self::path($event), null, $this->signInAs(self::STUDENT)));

        $mails = array_values(array_filter($this->readLog('mail'),
            static fn (array $mail): bool => $mail['to'] === self::STUDENT && $mail['subject'] === 'Inscription confirmée : Test HTTP 9'));
        $this->assertCount(1, $mails);
        $this->assertStringContains("/event?id=$event", (string) $mails[0]['body']);
    }
}
