<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use App\Model\EventRegistration\Reliability\ReliabilityLevel;
use PDO;
use Tests\HttpTestCase;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;

/** Suivi des inscrits (SCRUM-77) avec de vraies sessions : createur de l'evenement, admin, autre createur, participant. */
final class EventRegistrantsControllerTest extends HttpTestCase
{
    private const OWNER = 'orga.epita@epita.fr';
    private const OTHER_CREATOR = 'bde.isep@isep.fr';
    private const ADMIN = 'admin@dayout.local';
    private const STUDENT = 'yovanne@isep.fr';

    private PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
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
        $this->pdo->exec("DELETE FROM events WHERE id LIKE 'd5770000-%'");
    }

    /** Evenement d'ORGA_EPITA qui commence dans 2 jours. */
    private function event(int $number, string $status = 'published'): string
    {
        $id = sprintf('d5770000-0000-0000-0000-%012d', $number);
        $this->pdo->prepare(
            'INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, capacity, status, published_at)'
            . ' VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL 2 DAY, UTC_TIMESTAMP() + INTERVAL 2 DAY + INTERVAL 2 HOUR,'
            . " 30, 'published', UTC_TIMESTAMP())"
        )->execute([$id, SeedIds::ORGA_EPITA, "Suivi $number", "test-suivi-inscrits-$number", 'Test']);
        if ($status !== 'published') {
            $this->pdo->prepare('UPDATE events SET status = ?, published_at = NULL WHERE id = ?')->execute([$status, $id]);
        }
        return $id;
    }

    private function register(string $eventId, string $userId, int $number, string $registeredAt, string $status = 'registered'): string
    {
        $id = sprintf('d5770000-0000-0000-0001-%012d', $number);
        $this->pdo->prepare(
            "INSERT INTO registrations (id, event_id, user_id, status, qr_code_hash, registered_at) VALUES (?, ?, ?, 'registered', ?, ?)"
        )->execute([$id, $eventId, $userId, hash('sha256', $id), $registeredAt]);
        if ($status !== 'registered') {
            $this->pdo->prepare("UPDATE registrations SET status = ?, cancelled_at = IF(? = 'cancelled', UTC_TIMESTAMP(), NULL) WHERE id = ?")
                ->execute([$status, $status, $id]);
        }
        return $id;
    }

    private static function path(string $eventId): string
    {
        return "/v1/events/$eventId/registrations";
    }

    public function testTheOwnerSeesActiveRegistrantsOldestFirstWithoutTheirEmail(): void
    {
        $event = $this->event(1);
        $late = $this->register($event, SeedIds::YOVANNE, 1, '2026-12-10 10:00:00');
        $early = $this->register($event, SeedIds::BDE_ISEP, 2, '2026-12-09 09:00:00');
        $this->register($event, SeedIds::PENDING, 3, '2026-12-08 08:00:00', 'cancelled');

        $response = $this->get(self::path($event), $this->signInAs(self::OWNER));
        $this->assertStatus(200, $response);
        $this->assertSame('no-store', $response->header('Cache-Control'));
        $data = $response->json()['data'];
        $this->assertSame(['event', 'presenceRecorded', 'items'], array_keys($data));
        $this->assertFalse($data['presenceRecorded'], 'not ended yet');
        $this->assertSame([$event, 2, 30], [$data['event']['id'], $data['event']['registeredCount'], $data['event']['capacity']]);

        $this->assertSame([$early, $late], array_column($data['items'], 'id'), 'active only, oldest first');
        $first = $data['items'][0];
        $this->assertSame(['id', 'firstName', 'lastName', 'school', 'registeredAt', 'presence', 'reliabilityLevel', 'reliabilityScore'],
            array_keys($first));
        $this->assertSame(null, $first['presence'], 'no presence before the end');
        $this->assertSame('2026-12-09T09:00:00', substr($first['registeredAt'], 0, 19));
        $this->assertTrue($data['items'][1]['school'] !== null, 'school of the registrant');
        $statement = $this->pdo->prepare('SELECT reliability_score FROM users WHERE id = ?');
        $statement->execute([SeedIds::YOVANNE]);
        $score = (int) $statement->fetchColumn();
        $this->assertSame($score, $data['items'][1]['reliabilityScore'], 'stored reliability score of the registrant');
        $this->assertTrue(ReliabilityLevel::tryFrom((string) $data['items'][1]['reliabilityLevel']) !== null, 'known reliability level');
        $this->assertStringNotContains('@', (string) json_encode($data['items']), 'never an e-mail');
        $this->assertStringNotContains(SeedIds::YOVANNE, (string) json_encode($data['items']), 'never the account id');

        $audit = array_values(array_filter($this->readLog('audit'), static fn (array $e): bool => $e['message'] === 'registration.list'));
        $this->assertTrue($audit !== [], 'registration.list audited');
        $last = $audit[count($audit) - 1]['context'];
        $this->assertSame([['type' => 'event', 'id' => $event], SeedIds::ORGA_EPITA, 2], [$last['resource'], $last['user_id'], $last['count']]);
    }

    public function testAfterTheEventEachRegistrantIsPresentOrAbsent(): void
    {
        $event = $this->event(1);
        $scanned = $this->register($event, SeedIds::YOVANNE, 1, '2026-12-01 10:00:00');
        $missed = $this->register($event, SeedIds::BDE_ISEP, 2, '2026-12-02 10:00:00');
        $noShow = $this->register($event, SeedIds::PENDING, 3, '2026-12-03 10:00:00');
        $this->pdo->prepare("UPDATE registrations SET status = 'attended' WHERE id = ?")->execute([$scanned]);
        $this->pdo->prepare("UPDATE registrations SET status = 'no_show' WHERE id = ?")->execute([$noShow]);
        // Termine depuis hier.
        $this->pdo->prepare('UPDATE events SET start_at = UTC_TIMESTAMP() - INTERVAL 2 DAY, end_at = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE id = ?')
            ->execute([$event]);

        $data = $this->get(self::path($event), $this->signInAs(self::OWNER))->json()['data'];
        $this->assertTrue($data['presenceRecorded']);
        $this->assertSame([[$scanned, 'present'], [$missed, 'absent'], [$noShow, 'absent']],
            array_map(static fn (array $r): array => [$r['id'], $r['presence']], $data['items']));
    }

    public function testAPaidEventHasNoPresenceButItsTicketingDetails(): void
    {
        $event = $this->event(1);
        $this->pdo->prepare("UPDATE events SET is_paid = 1, price_cents = 1500, external_ticket_url = 'https://billetterie.example/x',"
            . ' start_at = UTC_TIMESTAMP() - INTERVAL 2 DAY, end_at = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE id = ?')->execute([$event]);

        $data = $this->get(self::path($event), $this->signInAs(self::OWNER))->json()['data'];
        $this->assertSame([true, false, []], [$data['event']['isPaid'], $data['presenceRecorded'], $data['items']]);
    }

    public function testAnAdminSeesAnyEventRegistrantsEvenADraft(): void
    {
        $event = $this->event(1);
        $this->register($event, SeedIds::YOVANNE, 1, '2026-12-10 10:00:00');
        $draft = $this->event(2, 'draft');
        $auth = $this->signInAs(self::ADMIN);

        $this->assertCount(1, $this->get(self::path($event), $auth)->json()['data']['items']);
        $response = $this->get(self::path($draft), $auth);
        $this->assertStatus(200, $response);
        $this->assertSame([], $response->json()['data']['items']);
    }

    public function testTheOwnerSeesAnEmptyListForADraft(): void
    {
        $draft = $this->event(1, 'draft');
        $response = $this->get(self::path($draft), $this->signInAs(self::OWNER));
        $this->assertStatus(200, $response);
        $this->assertSame(['draft', []], [$response->json()['data']['event']['status'], $response->json()['data']['items']]);
    }

    public function testAnotherCreatorGets403EvenOnceTheEventIsOverAnd404ForADraft(): void
    {
        $event = $this->event(1);
        $this->register($event, SeedIds::YOVANNE, 1, '2026-12-10 10:00:00');
        $archived = $this->event(3, 'archived');
        $cancelled = $this->event(4, 'cancelled');
        $draft = $this->event(2, 'draft');
        $auth = $this->signInAs(self::OTHER_CREATOR);

        foreach ([$event, $archived, $cancelled] as $forbidden) {
            $this->assertError(403, 'EVENT_FORBIDDEN', $this->get(self::path($forbidden), $auth));
        }
        $this->assertError(404, 'EVENT_NOT_FOUND', $this->get(self::path($draft), $auth));
    }

    public function testAParticipantGetsRoleRequired(): void
    {
        $event = $this->event(1);
        $this->assertError(403, 'ROLE_REQUIRED', $this->get(self::path($event), $this->signInAs(self::STUDENT)));
    }

    public function testWithoutSessionUnknownEventAndInvalidId(): void
    {
        $event = $this->event(1);
        $this->assertError(401, 'UNAUTHORIZED', $this->get(self::path($event)));

        $auth = $this->signInAs(self::OWNER);
        $this->assertError(404, 'EVENT_NOT_FOUND', $this->get(self::path('d5770000-0000-0000-0000-000000000999'), $auth));
        $this->assertError(404, 'NOT_FOUND', $this->get('/v1/events/not-a-uuid/registrations', $auth));
    }
}
