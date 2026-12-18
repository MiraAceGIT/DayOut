<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Controller\EventController;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validation\ValidationException;
use App\Model\Event\EventCreateDto;
use App\Model\Event\EventException;
use App\Model\Event\EventService;
use App\Model\Event\EventUpdateDto;
use LogicException;
use PDO;
use Tests\Support\Ids;
use Tests\Support\RacingPdo;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class EventWriteServiceTest extends TestCase
{
    private const OWNER = '00000000-0000-7000-8000-000000000002';
    private const OTHER_CREATOR = '00000000-0000-7000-8000-000000000003';
    private const PARTICIPANT = '00000000-0000-7000-8000-000000000007';
    private const BANNED_CREATOR = '00000000-0000-7000-8000-000000000008';
    private const ADMIN = '00000000-0000-7000-8000-000000000001';
    private const UNVERIFIED_CREATOR = '00000000-0000-7000-8000-000000000004';

    private RacingPdo $pdo;
    private EventService $service;

    public function setUp(): void
    {
        $pdo = $this->pdo = new RacingPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE events (
            id TEXT PRIMARY KEY, creator_id TEXT, title TEXT, slug TEXT UNIQUE, description TEXT, cover_image_url TEXT,
            start_at TEXT, end_at TEXT, venue_name TEXT, address_line TEXT, city TEXT, postal_code TEXT,
            latitude REAL, longitude REAL, capacity INTEGER, registered_count INTEGER DEFAULT 0,
            price_cents INTEGER DEFAULT 0, currency TEXT DEFAULT "EUR", is_paid INTEGER DEFAULT 0,
            external_ticket_url TEXT, school_restricted INTEGER DEFAULT 0, restricted_school_id TEXT, is_outdoor INTEGER DEFAULT 0,
            status TEXT DEFAULT "draft", published_at TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, first_name TEXT, last_name TEXT, school_id TEXT,
            avatar_url TEXT, bio TEXT, role TEXT, creator_status TEXT, banned INTEGER DEFAULT 0, email_verified INTEGER DEFAULT 1)');
        $pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY, display_name TEXT, description TEXT)');
        $pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT)');
        $pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT, label TEXT, icon TEXT, active INTEGER DEFAULT 1)');
        $pdo->exec('CREATE TABLE event_categories (event_id TEXT, category_id TEXT, PRIMARY KEY (event_id, category_id))');
        $pdo->exec("INSERT INTO users (id, first_name, last_name, role, creator_status, banned) VALUES
            (uuid(1), 'Alice', 'Admin', 'admin', 'none', 0),
            (uuid(2), 'BDE', 'ISEP', 'creator', 'approved', 0),
            (uuid(3), 'Orga', 'Epita', 'creator', 'approved', 0),
            (uuid(4), 'Nora', 'Unverified', 'creator', 'approved', 0),
            (uuid(7), 'Yo', 'User', 'participant', 'none', 0),
            (uuid(8), 'Bob', 'Banni', 'creator', 'approved', 1),
            (uuid(9), 'Enzo', 'Pending', 'participant', 'pending', 0)");
        $pdo->exec("UPDATE users SET email_verified = 0 WHERE id = '" . self::UNVERIFIED_CREATOR . "'");
        $pdo->exec("INSERT INTO creator_profiles VALUES (uuid(2), 'BDE ISEP', NULL)");
        $pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status, is_paid, price_cents, registered_count) VALUES
            (uuid(10), uuid(2), 'Soiree', 'soiree', 'd', '2026-11-07 20:00:00', '2026-11-08 02:00:00', 'published', 1, 1500, 0),
            (uuid(11), uuid(2), 'Gala', 'gala', 'd', '2026-12-01 20:00:00', '2026-12-02 02:00:00', 'published', 0, 0, 4),
            (uuid(12), uuid(3), 'Brouillon Epita', 'brouillon-epita', 'd', '2030-01-01 20:00:00', '2030-01-02 02:00:00', 'draft', 0, 0, 0),
            (uuid(13), uuid(2), 'Annule', 'annule', 'd', '2030-01-01 20:00:00', '2030-01-02 02:00:00', 'cancelled', 0, 0, 0)");

        $connection = new Connection($pdo);
        $this->service = TestContainer::create($connection)->get(EventService::class);
    }

    /** @return array<int, mixed> */
    private function column(string $sql): array
    {
        return ($this->pdo->query($sql) ?: throw new LogicException($sql))->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function json(Response $response): array
    {
        return json_decode((string) json_encode(self::payload($response)), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $overrides */
    private static function body(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Afterwork', 'slug' => 'afterwork', 'description' => 'Desc',
            'startAt' => '2026-11-20T18:00:00+01:00', 'endAt' => '2026-11-20T23:00:00+01:00',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private static function upcoming(array $overrides = []): array
    {
        return self::body($overrides + ['startAt' => '2099-11-20T18:00:00+01:00', 'endAt' => '2099-11-20T23:00:00+01:00']);
    }

    public function testApprovedCreatorOrAdminCreatesADraftAndGetsItBack(): void
    {
        $event = $this->service->create(EventCreateDto::fromArray(self::body(['id' => Ids::of(99), 'status' => 'published'])), self::OWNER);

        $this->assertSame('Afterwork', $event->title);
        $this->assertSame('2026-11-20T17:00:00+00:00', $event->startAt, 'stored in UTC');
        $this->assertSame(self::OWNER, $event->creator->id);
        $this->assertSame('BDE ISEP', $event->creator->displayName);
        $this->assertNotSame(Ids::of(99), $event->id, 'client id ignored');
        $this->assertSame(['draft'], $this->column("SELECT status FROM events WHERE id = '{$event->id}'"), 'status set by the server');
        $this->assertSame([self::OWNER], $this->column("SELECT creator_id FROM events WHERE id = '{$event->id}'"));

        $byAdmin = $this->service->create(EventCreateDto::fromArray(self::body(['slug' => 'admin-event'])), self::ADMIN);
        $this->assertSame(self::ADMIN, $byAdmin->creator->id);
    }

    public function testOnlyActiveApprovedCreatorsCanCreate(): void
    {
        foreach ([self::PARTICIPANT, self::BANNED_CREATOR, self::UNVERIFIED_CREATOR, Ids::of(9), Ids::of(404)] as $userId) {
            $e = $this->assertThrows(EventException::class,
                fn () => $this->service->create(EventCreateDto::fromArray(self::body()), $userId), "user $userId");
            $this->assertSame('CREATOR_REQUIRED', $e->errorCode);
        }
        $this->assertSame(['4'], array_map('strval', $this->column('SELECT COUNT(*) FROM events')), 'nothing written');
    }

    public function testOwnerUpdatesOnlyTheSentFields(): void
    {
        $event = $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['title' => 'Soiree XXL', 'venueName' => null]), self::OWNER);

        $this->assertSame('Soiree XXL', $event->title);
        $this->assertSame(null, $event->venueName);
        $this->assertSame(['amount' => '15.00', 'currency' => 'EUR'], $event->price->jsonSerialize(), 'untouched');
        $this->assertSame(true, $event->isPaid());
        $this->assertSame('2026-11-07T20:00:00+00:00', $event->startAt, 'untouched');
    }

    public function testCrossFieldRulesUseCurrentValuesForFieldsNotSent(): void
    {
        $cases = [
            'endAt'             => [Ids::of(10), ['endAt' => '2026-11-07T19:00:00Z'], 'Must be after startAt'],
            // Event 11 is free (stored price): a ticket url alone is refused, isPaid being derived from the stored amount.
            'externalTicketUrl' => [Ids::of(11), ['externalTicketUrl' => 'https://billetterie.example/x'], 'Must be empty for a free event'],
        ];
        foreach ($cases as $field => [$id, $body, $message]) {
            $e = $this->assertThrows(ValidationException::class,
                fn () => $this->service->update($id, EventUpdateDto::fromArray($body), self::OWNER), $field);
            $this->assertSame([$field => $message], $e->errors);
        }

        $free = $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['price' => ['amount' => '0', 'currency' => 'EUR'], 'externalTicketUrl' => null]), self::OWNER);
        $this->assertSame([false, '0.00'], [$free->isPaid(), $free->price->jsonSerialize()['amount']]);
        $this->assertSame(['0'], array_map('strval', $this->column('SELECT is_paid FROM events WHERE id = uuid(10)')), 'is_paid derived in the database too');
    }

    public function testOnlyTheOwnerCanUpdateOrDelete(): void
    {
        $update = $this->assertThrows(EventException::class,
            fn () => $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['title' => 'Pirate']), self::OTHER_CREATOR));
        $delete = $this->assertThrows(EventException::class, fn () => $this->service->delete(Ids::of(10), self::OTHER_CREATOR));
        $missing = $this->assertThrows(EventException::class, fn () => $this->service->delete(Ids::of(999), self::OWNER));

        $this->assertSame('EVENT_FORBIDDEN', $update->errorCode);
        $this->assertSame('EVENT_FORBIDDEN', $delete->errorCode);
        $this->assertSame('EVENT_NOT_FOUND', $missing->errorCode);
        $this->assertSame(['Soiree'], $this->column('SELECT title FROM events WHERE id = uuid(10)'));
    }

    public function testOnlyUpcomingDraftsCanBeDeleted(): void
    {
        $this->pdo->exec("UPDATE events SET start_at = '2099-11-07 20:00:00', end_at = '2099-11-08 02:00:00' WHERE id = uuid(10)");
        $e = $this->assertThrows(EventException::class, fn () => $this->service->delete(Ids::of(10), self::OWNER));
        $this->assertSame('EVENT_INVALID_STATUS', $e->errorCode);
        $this->assertSame(['id' => Ids::of(10), 'currentStatus' => 'published', 'action' => 'delete'], $e->details);

        $ended = $this->service->create(EventCreateDto::fromArray(self::body()), self::OWNER);
        $e = $this->assertThrows(EventException::class, fn () => $this->service->delete($ended->id, self::OWNER));
        $this->assertSame('EVENT_ENDED', $e->errorCode);

        $draft = $this->service->create(EventCreateDto::fromArray(self::upcoming(['slug' => 'brouillon'])), self::OWNER);
        $this->service->delete($draft->id, self::OWNER);
        $this->assertSame([], $this->column("SELECT id FROM events WHERE id = '{$draft->id}'"));
    }

    public function testAnEndedEventCannotBeCancelled(): void
    {
        $e = $this->assertThrows(EventException::class,
            fn () => $this->service->update(Ids::of(11), EventUpdateDto::fromArray(['status' => 'cancelled']), self::OWNER));

        $this->assertSame('EVENT_ENDED', $e->errorCode);
        $this->assertSame(['published'], $this->column('SELECT status FROM events WHERE id = uuid(11)'));
    }

    public function testControllerReturns201And204WithTheAuthenticatedUser(): void
    {
        $controller = new EventController($this->service);
        $auth = [RequireAuth::USER_ID => self::OWNER];

        $json = ['content-type' => 'application/json'];
        $created = $controller->create(new Request('POST', '/events', headers: $json, rawBody: (string) json_encode(self::upcoming()), attributes: $auth));
        $this->assertSame(201, $created->status);
        $id = self::json($created)['data']['id'];

        $updated = $controller->update(new Request('PATCH', "/events/$id", headers: $json, rawBody: '{"city":"Paris"}', params: ['id' => (string) $id], attributes: $auth));
        $this->assertSame('Paris', self::json($updated)['data']['city']);

        $deleted = $controller->delete(new Request('DELETE', "/events/$id", params: ['id' => (string) $id], attributes: $auth));
        $this->assertSame(204, $deleted->status);
    }

    public function testBannedCreatorLosesControlOverHisEvents(): void
    {
        $this->pdo->exec("UPDATE users SET banned = 1 WHERE id = '" . self::OWNER . "'");

        foreach ([
            fn () => $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['externalTicketUrl' => 'https://phishing.example']), self::OWNER),
            fn () => $this->service->delete(Ids::of(10), self::OWNER),
            fn () => $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['status' => 'cancelled']), self::OWNER),
        ] as $call) {
            $this->assertSame('CREATOR_REQUIRED', $this->assertThrows(EventException::class, $call)->errorCode);
        }
    }

    public function testDraftOfAnotherCreatorLooksMissing(): void
    {
        $draft = $this->assertThrows(EventException::class, fn () => $this->service->delete(Ids::of(12), self::OWNER));
        $published = $this->assertThrows(EventException::class, fn () => $this->service->delete(Ids::of(10), self::OTHER_CREATOR));

        $this->assertSame('EVENT_NOT_FOUND', $draft->errorCode);
        $this->assertSame('EVENT_FORBIDDEN', $published->errorCode);
    }

    public function testCancelledEventsCannotBeUpdated(): void
    {
        $e = $this->assertThrows(EventException::class, fn () => $this->service->update(Ids::of(13), EventUpdateDto::fromArray(['title' => 'Retour']), self::OWNER));
        $this->assertSame('EVENT_INVALID_STATUS', $e->errorCode);
    }

    public function testStatusMustBeSentAlone(): void
    {
        $e = $this->assertThrows(ValidationException::class, fn () => EventUpdateDto::fromArray(['status' => 'published', 'title' => 'x']));
        $this->assertSame(['status' => 'Must be sent alone'], $e->errors);

        foreach (['draft', 'archived', null] as $status) {
            $this->assertThrows(ValidationException::class, fn () => EventUpdateDto::fromArray(['status' => $status]), var_export($status, true));
        }
    }

    public function testEmptyTitleIsRejectedOnUpdate(): void
    {
        foreach (['', '   '] as $title) {
            $e = $this->assertThrows(ValidationException::class, fn () => EventUpdateDto::fromArray(['title' => $title]));
            $this->assertSame(['title' => 'This field cannot be empty'], $e->errors);
        }
    }

    public function testFieldsAreLockedOnceRegistrationsOrPublicationExist(): void
    {
        $dates = $this->assertThrows(EventException::class,
            fn () => $this->service->update(Ids::of(11), EventUpdateDto::fromArray(['startAt' => '2026-12-01T21:00:00Z', 'title' => 'Gala 2']), self::OWNER));
        $this->assertSame('EVENT_FIELDS_LOCKED', $dates->errorCode);
        $this->assertSame(['startAt'], $dates->details['fields']);

        $school = $this->assertThrows(EventException::class,
            fn () => $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['restrictedSchoolId' => null]), self::OWNER));
        $this->assertSame(['restrictedSchoolId'], $school->details['fields']);

        $this->assertSame('Gala 2', $this->service->update(Ids::of(11), EventUpdateDto::fromArray(['title' => 'Gala 2']), self::OWNER)->title);
        $this->assertSame('2026-11-07T21:00:00+00:00', $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['startAt' => '2026-11-07T21:00:00Z']), self::OWNER)->startAt,
            'no registration: dates still editable');
    }

    public function testCapacityCannotDropBelowRegistrations(): void
    {
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->update(Ids::of(11), EventUpdateDto::fromArray(['capacity' => 3]), self::OWNER));
        $this->assertSame(['capacity' => 'Must be at least 4 (current registrations)'], $e->errors);
        $this->assertSame(4, $this->service->update(Ids::of(11), EventUpdateDto::fromArray(['capacity' => 4]), self::OWNER)->capacity);
    }

    public function testPublishThenCancel(): void
    {
        $draft = $this->service->create(EventCreateDto::fromArray(self::body([
            'startAt' => '2030-05-01T18:00:00Z', 'endAt' => '2030-05-01T23:00:00Z',
        ])), self::OWNER);
        $this->assertSame('draft', $draft->status);
        $this->assertThrows(EventException::class, fn () => $this->service->findOne($draft->id), 'draft hidden');
        $this->pdo->exec("INSERT INTO event_categories VALUES ('{$draft->id}', uuid(80))"); // publier exige une categorie

        $published = $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'published']), self::OWNER);
        $this->assertSame('published', $published->status);
        $this->assertSame($draft->id, $this->service->findOne($draft->id)->id);
        $this->assertSame(1, count($this->column("SELECT published_at FROM events WHERE id = '{$draft->id}' AND published_at IS NOT NULL")));
        $again = $this->assertThrows(EventException::class, fn () => $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'published']), self::OWNER));
        $this->assertSame(['id' => $draft->id, 'currentStatus' => 'published', 'action' => 'publish'], $again->details);

        $this->assertSame('cancelled', $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'cancelled']), self::OWNER)->status);
        $this->assertThrows(EventException::class, fn () => $this->service->findOne($draft->id), 'cancelled hidden');
        $this->assertSame('EVENT_INVALID_STATUS', $this->assertThrows(EventException::class, fn () => $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'cancelled']), self::OWNER))->errorCode);
    }

    public function testEndedDraftCannotBePublished(): void
    {
        $draft = $this->service->create(EventCreateDto::fromArray(self::body([
            'startAt' => '2020-01-01T18:00:00Z', 'endAt' => '2020-01-01T23:00:00Z',
        ])), self::OWNER);
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'published']), self::OWNER));
        $this->assertSame(['endAt' => 'Must be in the future to publish'], $e->errors);
    }

    public function testSubSecondDatesAreComparedLikeTheDatabase(): void
    {
        $e = $this->assertThrows(ValidationException::class, fn () => EventCreateDto::fromArray(self::body([
            'startAt' => '2026-11-20T20:00:00.100Z', 'endAt' => '2026-11-20T20:00:00.900Z',
        ])));
        $this->assertSame(['endAt' => 'Must be after startAt'], $e->errors);
    }

    public function testPaidEventsNeedATicketUrlAndFreeOnesMustNotHaveOne(): void
    {
        $free = $this->assertThrows(ValidationException::class,
            fn () => EventCreateDto::fromArray(self::body(['externalTicketUrl' => 'https://billetterie.example/x'])));
        $this->assertSame(['externalTicketUrl' => 'Must be empty for a free event'], $free->errors);
        $insecure = $this->assertThrows(ValidationException::class, fn () => EventCreateDto::fromArray(self::body([
            'price' => ['amount' => '10.00', 'currency' => 'EUR'], 'externalTicketUrl' => 'http://billetterie.example/x',
        ])));
        $this->assertSame(['externalTicketUrl'], array_keys($insecure->errors), 'https only');

        $draft = $this->service->create(EventCreateDto::fromArray(self::body([
            'price' => ['amount' => '10.00', 'currency' => 'EUR'], 'startAt' => '2030-05-01T18:00:00Z', 'endAt' => '2030-05-01T23:00:00Z',
        ])), self::OWNER);
        $this->pdo->exec("INSERT INTO event_categories VALUES ('{$draft->id}', uuid(80))"); // publier exige une categorie
        $publish = fn () => $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'published']), self::OWNER);
        $this->assertSame(['externalTicketUrl' => 'Required for a paid event'], $this->assertThrows(ValidationException::class, $publish)->errors);

        $this->service->update($draft->id, EventUpdateDto::fromArray(['externalTicketUrl' => 'https://billetterie.example/x']), self::OWNER);
        $this->assertSame('published', $publish()->status);

        $removed = $this->assertThrows(ValidationException::class,
            fn () => $this->service->update($draft->id, EventUpdateDto::fromArray(['externalTicketUrl' => null]), self::OWNER));
        $this->assertSame(['externalTicketUrl' => 'Required for a paid event'], $removed->errors);
        $stillLinked = $this->assertThrows(ValidationException::class,
            fn () => $this->service->update($draft->id, EventUpdateDto::fromArray(['price' => ['amount' => '0.00', 'currency' => 'EUR']]), self::OWNER));
        $this->assertSame(['externalTicketUrl' => 'Must be empty for a free event'], $stillLinked->errors);
        $nowFree = $this->service->update($draft->id, EventUpdateDto::fromArray(['price' => ['amount' => '0.00', 'currency' => 'EUR'],
            'externalTicketUrl' => null]), self::OWNER);
        $this->assertSame([false, null], [$nowFree->isPaid(), $nowFree->externalTicketUrl]);
    }

    public function testAnEventCancelledDuringTheUpdateIsNotModified(): void
    {
        $this->pdo->beforeNextUpdate = "UPDATE events SET status = 'cancelled' WHERE id = uuid(10)";
        $e = $this->assertThrows(EventException::class,
            fn () => $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['title' => 'Trop tard']), self::OWNER));
        $this->assertSame(['EVENT_INVALID_STATUS', ['id' => Ids::of(10), 'currentStatus' => 'cancelled', 'action' => 'update']], [$e->errorCode, $e->details]);
        $this->assertSame(['Soiree'], $this->column('SELECT title FROM events WHERE id = uuid(10)'));
    }

    public function testARegistrationDuringTheUpdateKeepsTheCapacityAboveTheCount(): void
    {
        $this->pdo->beforeNextUpdate = 'UPDATE events SET registered_count = 5 WHERE id = uuid(11)';
        $e = $this->assertThrows(ValidationException::class,
            fn () => $this->service->update(Ids::of(11), EventUpdateDto::fromArray(['capacity' => 4]), self::OWNER));
        $this->assertSame(['capacity' => 'Must be at least 5 (current registrations)'], $e->errors);
        $this->assertSame([null], $this->column('SELECT capacity FROM events WHERE id = uuid(11)'));

        $this->pdo->beforeNextUpdate = 'UPDATE events SET registered_count = 1 WHERE id = uuid(10)';
        $locked = $this->assertThrows(EventException::class,
            fn () => $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['startAt' => '2026-11-07T21:00:00Z']), self::OWNER));
        $this->assertSame(['EVENT_FIELDS_LOCKED', ['startAt']], [$locked->errorCode, $locked->details['fields']]);
        $this->assertSame(['2026-11-07 20:00:00'], $this->column('SELECT start_at FROM events WHERE id = uuid(10)'));
    }

    public function testAnUpdateThatChangesNothingStillSucceeds(): void
    {
        $this->assertSame('Soiree', $this->service->update(Ids::of(10), EventUpdateDto::fromArray(['title' => 'Soiree']), self::OWNER)->title);
    }
}
