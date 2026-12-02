<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Services;

use App\Controller\EventRegistrationController;
use App\Core\Clock;
use App\Core\ErrorKind;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Model\Exceptions\EventException;
use App\Model\Services\EventRegistrationService;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class EventRegistrationServiceTest extends TestCase
{
    private const ADMIN = 1;
    private const OWNER = 2;
    private const OTHER_CREATOR = 3;
    private const PARTICIPANT = 7;
    private const BANNED_OWNER = 8;

    private const UPCOMING = 10;
    private const PAST = 11;
    private const PAID_PAST = 12;
    private const OTHER_PUBLISHED = 13;
    private const OTHER_DRAFT = 14;
    private const OTHER_CANCELLED = 15;
    private const BANNED_OWNERS = 16;
    private const EMPTY_PAID = 17;

    private PDO $pdo;
    private EventRegistrationService $service;

    public function setUp(): void
    {
        $pdo = $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE events (
            id INTEGER PRIMARY KEY, creator_id INTEGER, title TEXT, slug TEXT, description TEXT, cover_image_url TEXT,
            start_at TEXT, end_at TEXT, venue_name TEXT, address_line TEXT, city TEXT, postal_code TEXT,
            latitude REAL, longitude REAL, capacity INTEGER, registered_count INTEGER DEFAULT 0,
            price_cents INTEGER DEFAULT 0, currency TEXT DEFAULT "EUR", is_paid INTEGER DEFAULT 0,
            external_ticket_url TEXT, school_restricted INTEGER DEFAULT 0, restricted_school_id INTEGER,
            status TEXT, published_at TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, first_name TEXT, last_name TEXT, school_id INTEGER,
            role TEXT, creator_status TEXT, banned INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE schools (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec('CREATE TABLE registrations (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, status TEXT,
            registered_at TEXT, checked_in_at TEXT)');
        $pdo->exec('CREATE TABLE paid_event_clicks (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, clicked_at TEXT)');

        $pdo->exec("INSERT INTO schools VALUES (1, 'ISEP'), (2, 'EPITA')");
        $pdo->exec("INSERT INTO users (id, email, first_name, last_name, school_id, role, creator_status, banned) VALUES
            (1, 'admin@dayout.fr', 'Alice', 'Admin', NULL, 'admin', 'none', 0),
            (2, 'bde@isep.fr', 'BDE', 'ISEP', 1, 'creator', 'approved', 0),
            (3, 'orga@epita.fr', 'Orga', 'Epita', 2, 'creator', 'approved', 0),
            (7, 'yo@isep.fr', 'Yo', 'User', 1, 'participant', 'none', 0),
            (8, 'bob@isep.fr', 'Bob', 'Banni', 1, 'creator', 'approved', 1),
            (20, 'lea@isep.fr', 'Lea', 'Martin', 1, 'participant', 'none', 0),
            (21, 'ines@epita.fr', 'Ines', 'Rousseau', 2, 'participant', 'none', 0),
            (22, 'zoe@x.fr', 'Zoe', 'Martin', NULL, 'participant', 'none', 0),
            (23, 'paul@isep.fr', 'Paul', 'Annule', 1, 'participant', 'none', 0)");
        $pdo->exec("INSERT INTO events (id, creator_id, title, start_at, end_at, status, is_paid, price_cents, capacity) VALUES
            (10, 2, 'Soiree', '2026-12-10 20:00:00', '2026-12-11 02:00:00', 'published', 0, 0, 80),
            (11, 2, 'Afterwork', '2026-11-01 18:00:00', '2026-11-01 23:00:00', 'archived', 0, 0, NULL),
            (12, 2, 'Gala', '2026-11-05 20:00:00', '2026-11-06 02:00:00', 'published', 1, 1500, 300),
            (13, 3, 'Conference', '2026-12-10 18:00:00', '2026-12-10 20:00:00', 'published', 0, 0, 100),
            (14, 3, 'Brouillon', '2027-01-10 18:00:00', '2027-01-10 20:00:00', 'draft', 0, 0, 100),
            (15, 3, 'Annule', '2026-11-10 18:00:00', '2026-11-10 20:00:00', 'cancelled', 0, 0, 100),
            (16, 8, 'Banni', '2026-12-10 18:00:00', '2026-12-10 20:00:00', 'published', 0, 0, 100),
            (17, 2, 'Payant vide', '2026-12-20 18:00:00', '2026-12-20 20:00:00', 'published', 1, 1000, 50)");
        $pdo->exec("INSERT INTO registrations (id, event_id, user_id, status, registered_at, checked_in_at) VALUES
            (1, 10, 21, 'registered', '2026-11-20 09:00:00', NULL),
            (2, 10, 20, 'registered', '2026-11-21 09:00:00', NULL),
            (3, 10, 22, 'registered', '2026-11-19 09:00:00', NULL),
            (4, 10, 23, 'cancelled', '2026-11-18 09:00:00', NULL),
            (5, 11, 20, 'attended', '2026-10-20 09:00:00', '2026-11-01 18:30:00'),
            (6, 11, 21, 'no_show', '2026-10-21 09:00:00', NULL),
            (7, 11, 22, 'registered', '2026-10-22 09:00:00', NULL),
            (8, 12, 20, 'attended', '2026-10-25 09:00:00', '2026-11-05 20:30:00'),
            (9, 13, 21, 'registered', '2026-11-25 09:00:00', NULL)");
        $pdo->exec("INSERT INTO paid_event_clicks (event_id, user_id, clicked_at) VALUES
            (12, 20, '2026-10-25 09:05:00'), (12, 21, '2026-10-26 09:00:00'), (12, 22, '2026-10-27 09:00:00'),
            (17, 20, '2026-11-30 09:00:00'), (10, 21, '2026-11-20 09:05:00')");

        $this->service = $this->serviceAt('2026-12-02 12:00:00');
    }

    private function serviceAt(string $now): EventRegistrationService
    {
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, static fn (): Clock => new FixedClock($now));
        return $container->get(EventRegistrationService::class);
    }

    /** @return array<string, mixed> */
    private function read(int $eventId, int $userId = self::OWNER): array
    {
        return json_decode((string) json_encode($this->service->findForEvent($eventId, $userId)), true);
    }

    /** @return list<array<string, mixed>> */
    private function audits(): array
    {
        $lines = [];
        foreach (glob(getenv('TEST_TMP_DIR') . '/logs/audit-*.log') ?: [] as $file) {
            $lines = [...$lines, ...(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])];
        }
        $entries = array_map(static fn (string $line): array => json_decode($line, true), $lines);
        return array_values(array_filter($entries, static fn (array $e): bool => $e['message'] === 'event.registrations.read'));
    }

    public function testTheCreatorSeesActiveRegistrantsWithTheirSchoolSortedByName(): void
    {
        $data = $this->read(self::UPCOMING);

        $this->assertSame(['event_id', 'title', 'status', 'start_at', 'end_at', 'ended', 'is_paid', 'registered_count', 'capacity',
            'ticket_clicks', 'estimated_participants', 'registrations'], array_keys($data));
        $this->assertSame([self::UPCOMING, 'Soiree', 'published', false, false, 3, 80, null, null],
            [$data['event_id'], $data['title'], $data['status'], $data['ended'], $data['is_paid'], $data['registered_count'], $data['capacity'],
                $data['ticket_clicks'], $data['estimated_participants']]);
        $this->assertSame([
            ['last_name' => 'Martin', 'first_name' => 'Lea', 'school' => 'ISEP', 'registered_at' => '2026-11-21T09:00:00+00:00', 'presence' => null],
            ['last_name' => 'Martin', 'first_name' => 'Zoe', 'school' => null, 'registered_at' => '2026-11-19T09:00:00+00:00', 'presence' => null],
            ['last_name' => 'Rousseau', 'first_name' => 'Ines', 'school' => 'EPITA', 'registered_at' => '2026-11-20T09:00:00+00:00', 'presence' => null],
        ], $data['registrations'], 'sorted by name then first name, cancelled registration left out');
        $this->assertStringNotContains('@', (string) json_encode($data), 'no e-mail address');
    }

    public function testAfterTheEventEachRegistrantIsPresentOrAbsent(): void
    {
        $data = $this->read(self::PAST);

        $this->assertTrue($data['ended']);
        $this->assertSame(null, $data['capacity'], 'unlimited places');
        $this->assertSame(['Martin Lea' => 'present', 'Martin Zoe' => 'absent', 'Rousseau Ines' => 'absent'],
            array_column(array_map(static fn (array $r): array => ['k' => "{$r['last_name']} {$r['first_name']}", 'p' => $r['presence']], $data['registrations']), 'p', 'k'),
            'attended = present ; no_show or never scanned = absent');
    }

    public function testPresenceAppearsOnlyOnceTheEventIsOver(): void
    {
        $this->service = $this->serviceAt('2026-11-01 22:59:59');
        $this->assertSame([null, null, null], array_column($this->read(self::PAST)['registrations'], 'presence'));
        $this->assertFalse($this->read(self::PAST)['ended']);

        $this->service = $this->serviceAt('2026-11-01 23:00:00');
        $this->assertTrue($this->read(self::PAST)['ended'], 'over at its end time exactly');
        $this->assertSame(['present', 'absent', 'absent'], array_column($this->read(self::PAST)['registrations'], 'presence'));
    }

    public function testAPaidEventShowsTicketClicksAndEstimatedParticipantsInsteadOfPresence(): void
    {
        $data = $this->read(self::PAID_PAST);

        $this->assertTrue($data['ended']);
        $this->assertTrue($data['is_paid']);
        $this->assertSame(3, $data['ticket_clicks'], 'only the clicks of this event');
        $this->assertSame(2, $data['estimated_participants'], '3 clicks x 0.5 = 1.5, rounded to 2');
        $this->assertSame([null], array_column($data['registrations'], 'presence'), 'no QR scan for an external ticket');

        $empty = $this->read(self::EMPTY_PAID);
        $this->assertSame([0, 1, 1, 50], [$empty['registered_count'], $empty['ticket_clicks'], $empty['estimated_participants'], $empty['capacity']],
            'one click still counts as one estimated participant');
        $this->assertSame([], $empty['registrations']);
    }

    public function testAnAdministratorSeesAnyEventIncludingAnotherCreatorsDraft(): void
    {
        $this->assertSame(1, $this->read(self::OTHER_PUBLISHED, self::ADMIN)['registered_count']);
        $this->assertSame(0, $this->read(self::OTHER_DRAFT, self::ADMIN)['registered_count']);
        $this->assertSame(1, $this->read(self::OTHER_PUBLISHED, self::OTHER_CREATOR)['registered_count'], 'each creator sees its own event');
        $this->assertSame(0, $this->read(self::OTHER_DRAFT, self::OTHER_CREATOR)['registered_count'], 'including its own draft');
    }

    public function testAnotherCreatorIsForbiddenEvenOnAFinishedOrCancelledEventButADraftStaysHidden(): void
    {
        foreach ([self::OTHER_PUBLISHED, self::OTHER_CANCELLED] as $eventId) {
            $error = $this->assertThrows(EventException::class, fn () => $this->service->findForEvent($eventId, self::OWNER));
            $this->assertSame('EVENT_FORBIDDEN', $error->errorCode, "event $eventId");
            $this->assertSame(ErrorKind::Forbidden, $error->kind, "event $eventId");
        }
        $error = $this->assertThrows(EventException::class, fn () => $this->service->findForEvent(self::OTHER_DRAFT, self::OWNER));
        $this->assertSame('EVENT_NOT_FOUND', $error->errorCode);
        $this->assertSame(ErrorKind::NotFound, $error->kind);
    }

    public function testACancelledFreeEventShowsNoPresenceOnceItsDateHasPassed(): void
    {
        $this->pdo->exec("UPDATE events SET status = 'cancelled' WHERE id = " . self::PAST);
        $data = $this->read(self::PAST);

        $this->assertSame(['cancelled', true], [$data['status'], $data['ended']]);
        $this->assertSame([null, null, null], array_column($data['registrations'], 'presence'), 'nobody could attend : no « absent »');
    }

    public function testParticipantsBannedCreatorsAndUnknownAccountsAreForbiddenWhetherTheEventExistsOrNot(): void
    {
        foreach ([[self::UPCOMING, self::PARTICIPANT], [self::BANNED_OWNERS, self::BANNED_OWNER], [self::UPCOMING, 999],
            [self::OTHER_DRAFT, self::PARTICIPANT], [999, self::PARTICIPANT]] as [$eventId, $userId]) {
            $error = $this->assertThrows(EventException::class, fn () => $this->service->findForEvent($eventId, $userId));
            $this->assertSame('CREATOR_REQUIRED', $error->errorCode, "user $userId");
            $this->assertSame(ErrorKind::Forbidden, $error->kind, "user $userId");
        }
    }

    public function testAnUnknownEventIsNotFound(): void
    {
        $error = $this->assertThrows(EventException::class, fn () => $this->service->findForEvent(999, self::ADMIN));
        $this->assertSame('EVENT_NOT_FOUND', $error->errorCode);
    }

    public function testEachSuccessfulReadIsAuditedAndRefusalsAreNot(): void
    {
        $before = count($this->audits());
        $this->read(self::UPCOMING);
        $this->assertThrows(EventException::class, fn () => $this->service->findForEvent(self::OTHER_PUBLISHED, self::OWNER));

        $audits = array_slice($this->audits(), $before);
        $this->assertSame(1, count($audits));
        $this->assertSame(['type' => 'event', 'id' => self::UPCOMING], $audits[0]['context']['resource']);
        $this->assertSame(self::OWNER, $audits[0]['context']['user_id']);
    }

    public function testTheControllerReadsTheRouteIdAndTheAuthenticatedUser(): void
    {
        $controller = new EventRegistrationController($this->service);
        $response = $controller->findMany(new Request('GET', '/events/10/registrations', params: ['id' => '10'],
            attributes: [RequireAuth::USER_ID => self::OWNER]));

        $this->assertSame(200, $response->status);
        $this->assertSame(3, self::payload($response)['data']->registeredCount);
        $this->assertSame('private, no-store', $response->header('Cache-Control'), 'personal data never cached');
    }
}
