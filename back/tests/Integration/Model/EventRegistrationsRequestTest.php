<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Http\Kernel;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Response;
use PDO;
use Tests\Support\AppRouter;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Suivi des inscrits sur la base de demo (seed) : requete deja authentifiee (attribut user_id, que seul le futur
 * middleware de token posera), routage, RequireAuth, service et MariaDB, dans une transaction annulee a la fin.
 */
final class EventRegistrationsRequestTest extends TestCase
{
    private const ADMIN = 1;
    private const BDE_ISEP = 2;      // createur des events 1 et 6
    private const EPITA = 3;         // createur des events 2, 4 et 8
    private const EPITECH = 4;       // createur des events 3 et 5
    private const PARTICIPANT = 6;

    private PDO $pdo;
    private Kernel $kernel;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, static fn (): Clock => new FixedClock('2026-12-02 12:00:00'));
        $this->kernel = new Kernel(AppRouter::load($container), new Config());
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    private function get(int $eventId, ?int $userId): Response
    {
        $attributes = $userId === null ? [] : [RequireAuth::USER_ID => $userId];
        return $this->kernel->handle(new Request('GET', "/events/$eventId/registrations", attributes: $attributes));
    }

    /** @return array<string, mixed> */
    private function data(int $eventId, int $userId): array
    {
        $response = $this->get($eventId, $userId);
        $this->assertSame(200, $response->status, (string) $response->body());
        $this->assertSame('private, no-store', $response->header('Cache-Control'));
        return json_decode((string) json_encode(self::payload($response)['data']), true);
    }

    public function testTheCreatorSeesTheUpToDateListWithSchoolsAndTheCounter(): void
    {
        $data = $this->data(1, self::BDE_ISEP);

        $this->assertSame([4, 250], [$data['registered_count'], $data['capacity']]);
        $this->assertSame($data['registered_count'], (int) ($this->pdo->query('SELECT registered_count FROM events WHERE id = 1') ?: throw new \LogicException())->fetchColumn(),
            'same count as events.registered_count');
        $this->assertSame(['Dupont Maya', 'ISEP BDE', 'Martin Leo', 'Ponnou Yovanne'],
            array_map(static fn (array $r): string => "{$r['last_name']} {$r['first_name']}", $data['registrations']), 'sorted by last name');
        $isep = ($this->pdo->query('SELECT name FROM schools WHERE id = 1') ?: throw new \LogicException())->fetchColumn();
        $this->assertSame([$isep, $isep, $isep, $isep], array_column($data['registrations'], 'school'), 'each registrant with the name of its school');

        // Une nouvelle inscription apparait aussitot, une annulation disparait (liste « a jour »).
        $this->pdo->exec("UPDATE registrations SET status = 'cancelled', cancelled_at = NOW() WHERE id = 1");
        $this->pdo->exec("INSERT INTO registrations (event_id, user_id, status, qr_code_hash) VALUES (1, 11, 'registered', REPEAT('f', 64))");
        $after = $this->data(1, self::BDE_ISEP);
        $this->assertSame(4, $after['registered_count']);
        $this->assertSame(['Dupont Maya', 'ISEP BDE', 'Lopez Sofia', 'Martin Leo'],
            array_map(static fn (array $r): string => "{$r['last_name']} {$r['first_name']}", $after['registrations']));
    }

    public function testAfterTheEventThePresenceOfEachRegistrantIsShown(): void
    {
        $data = $this->data(8, self::EPITA);

        $this->assertTrue($data['ended']);
        $presence = array_column(array_map(static fn (array $r): array => ['k' => $r['last_name'], 'p' => $r['presence']], $data['registrations']), 'p', 'k');
        $this->assertSame(['Martin' => 'absent', 'Rousseau' => 'present'], $presence);
    }

    public function testAPaidEventGivesTicketClicksAndEstimatedParticipants(): void
    {
        $data = $this->data(3, self::EPITECH);

        $this->assertSame([true, 3, 2], [$data['is_paid'], $data['ticket_clicks'], $data['estimated_participants']]);
        $this->assertSame([null, null], array_column($data['registrations'], 'presence'));
    }

    public function testAnotherCreatorForcingTheUrlGets403(): void
    {
        foreach ([[1, self::EPITA], [8, self::BDE_ISEP], [3, self::BDE_ISEP]] as [$eventId, $userId]) {
            $response = $this->get($eventId, $userId);
            $this->assertSame(403, $response->status, "event $eventId, user $userId");
            $this->assertSame('EVENT_FORBIDDEN', self::payload($response)['error']['code']);
            $this->assertStringNotContains('Rousseau', (string) $response->body(), 'no registrant leaks in the error');
        }
        foreach ([1, 10, 99999] as $eventId) {
            $response = $this->get($eventId, self::PARTICIPANT);
            $this->assertSame(403, $response->status, "participant, event $eventId (published, draft, unknown : same answer)");
            $this->assertSame('CREATOR_REQUIRED', self::payload($response)['error']['code']);
        }
    }

    public function testAnAdministratorSeesEveryEvent(): void
    {
        foreach ([1, 3, 8, 10] as $eventId) {
            $this->assertSame($eventId, $this->data($eventId, self::ADMIN)['event_id']);
        }
    }

    public function testAnotherCreatorsDraftAndUnknownEventsAreNotFound(): void
    {
        $this->assertSame(404, $this->get(10, self::EPITA)->status, 'draft of BDE ISEP stays hidden');
        $this->assertSame(404, $this->get(99999, self::ADMIN)->status);
    }

    public function testWithoutAuthenticationTheListIsRefused(): void
    {
        $response = $this->get(1, null);
        $this->assertSame(401, $response->status);
        $this->assertStringNotContains('Dupont', (string) $response->body());
    }
}
