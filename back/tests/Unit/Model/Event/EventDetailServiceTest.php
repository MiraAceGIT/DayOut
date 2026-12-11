<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Controller\EventController;
use App\Core\Http\ExceptionRenderer;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Model\Event\EventException;
use App\Model\Event\EventService;
use PDO;
use PDOStatement;
use Tests\Support\FixturePdo;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class DetailCountingPdo extends FixturePdo
{
    public int $queries = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries++;
        return parent::prepare($query, $options);
    }
}

final class EventDetailServiceTest extends TestCase
{
    private DetailCountingPdo $pdo;
    private EventService $service;
    private EventController $controller;

    public function setUp(): void
    {
        $this->pdo = new DetailCountingPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE events (
            id TEXT PRIMARY KEY, creator_id TEXT, title TEXT, slug TEXT, description TEXT, cover_image_url TEXT,
            start_at TEXT, end_at TEXT, venue_name TEXT, address_line TEXT, city TEXT, postal_code TEXT,
            latitude REAL, longitude REAL, capacity INTEGER, registered_count INTEGER DEFAULT 0,
            price_cents INTEGER DEFAULT 0, currency TEXT DEFAULT "EUR", is_paid INTEGER DEFAULT 0,
            external_ticket_url TEXT, school_restricted INTEGER DEFAULT 0, restricted_school_id TEXT, is_outdoor INTEGER DEFAULT 0,
            status TEXT, published_at TEXT, created_at TEXT)');
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, first_name TEXT, last_name TEXT, school_id TEXT,
            avatar_url TEXT, bio TEXT, email TEXT, password_hash TEXT, phone TEXT, reliability_score INTEGER, banned INTEGER DEFAULT 0)');
        $this->pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY, display_name TEXT, description TEXT, review_notes TEXT)');
        $this->pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT)');
        $this->pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT, label TEXT, active INTEGER)');
        $this->pdo->exec('CREATE TABLE event_categories (event_id TEXT, category_id TEXT, PRIMARY KEY(event_id, category_id))');
        $this->pdo->exec('CREATE TABLE registrations (id TEXT PRIMARY KEY, event_id TEXT, status TEXT)');
        $this->pdo->exec("INSERT INTO schools VALUES (uuid(1), 'Institut superieur', 'ISEP')");
        $this->pdo->exec("INSERT INTO users VALUES
            (uuid(2), 'Camille', 'Martin', uuid(1), 'https://example.test/avatar.jpg', 'Bio publique', 'private@example.test', 'secret-hash', 'secret-phone', 80, 0),
            (uuid(3), 'Alex', 'Durand', NULL, NULL, 'Un autre organisateur', 'private2@example.test', 'secret-hash', 'secret-phone', 50, 0)");
        $this->pdo->exec("INSERT INTO creator_profiles VALUES (uuid(2), 'Garage ISEP', 'Des projets tech entre etudiants.', 'secret-review')");
        $this->pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status, capacity, registered_count) VALUES
            (uuid(1), uuid(2), 'Hackathon', 'hackathon', 'Description', '2026-11-15 09:00:00', '2026-11-15 21:00:00', 'published', 100, 3),
            (uuid(2), uuid(3), 'Rencontre', 'rencontre', 'Description', '2026-11-16 09:00:00', '2026-11-16 21:00:00', 'published', NULL, 0),
            (uuid(3), uuid(2), 'Draft', 'draft', 'd', '2026-11-16 09:00:00', '2026-11-16 21:00:00', 'draft', NULL, 0),
            (uuid(4), uuid(2), 'Archive', 'archive', 'd', '2026-11-16 09:00:00', '2026-11-16 21:00:00', 'archived', NULL, 0),
            (uuid(5), uuid(2), 'Annule', 'annule', 'd', '2026-11-16 09:00:00', '2026-11-16 21:00:00', 'cancelled', NULL, 0)");
        $this->pdo->exec("INSERT INTO categories VALUES (uuid(1), 'tech', 'Tech', 1), (uuid(2), 'bde', 'BDE', 1), (uuid(3), 'old', 'Ancienne', 0)");
        $this->pdo->exec('INSERT INTO event_categories VALUES (uuid(1), uuid(1)), (uuid(1), uuid(2)), (uuid(1), uuid(3)), (uuid(2), uuid(3))');
        $this->pdo->exec("INSERT INTO registrations VALUES (uuid(1), uuid(1), 'registered'), (uuid(2), uuid(1), 'attended'),
            (uuid(3), uuid(1), 'no_show'), (uuid(4), uuid(1), 'cancelled'), (uuid(5), uuid(2), 'cancelled')");
        $connection = new Connection($this->pdo);
        $container = TestContainer::create($connection);
        $this->service = $container->get(EventService::class);
        $this->controller = $container->get(EventController::class);
    }

    public function testLoadsEventCategoriesAndCreatorLikeAListItem(): void
    {
        $detail = $this->service->findOne(Ids::of(1));
        $this->assertSame(3, $this->pdo->queries, 'event, categories, creator');
        $this->assertSame(Ids::of(1), $detail->id);
        $this->assertSame(['bde', 'tech'], array_map(static fn ($c): string => $c->slug, $detail->categories));
        $this->assertSame(3, $detail->registeredCount, 'denormalized column (kept by triggers), not multiplied by categories');
        $this->assertSame('Garage ISEP', $detail->creator->displayName);
        $this->assertSame('Des projets tech entre etudiants.', $detail->creator->description);
        $this->assertSame('ISEP', $detail->creator->schoolName);
        $this->assertSame('https://example.test/avatar.jpg', $detail->creator->avatarUrl);
    }

    public function testRestrictedEventGetsItsSchoolInOneMoreQuery(): void
    {
        $this->pdo->exec('UPDATE events SET school_restricted = 1, restricted_school_id = uuid(1) WHERE id = uuid(2)');

        $detail = $this->service->findOne(Ids::of(2));
        $this->assertSame(4, $this->pdo->queries, 'event, categories, creator, school');
        $this->assertSame(Ids::of(1), $detail->schoolRestricted?->id);
        $this->assertSame('ISEP', $detail->schoolRestricted?->shortName);
        $this->assertSame(null, $this->service->findOne(Ids::of(1))->schoolRestricted, 'open to every school');

        $this->pdo->exec("INSERT INTO schools VALUES (uuid(9), 'Ecole sans sigle', NULL)");
        $this->pdo->exec('UPDATE events SET restricted_school_id = uuid(9) WHERE id = uuid(2)');
        $this->assertSame('Ecole sans sigle', $this->service->findOne(Ids::of(2))->schoolRestricted?->shortName, 'full name when no short name');
    }

    public function testMissingProfileSchoolAndActiveCategoryDoNotHideTheEvent(): void
    {
        $detail = $this->service->findOne(Ids::of(2));
        $this->assertSame('Alex D.', $detail->creator->displayName);
        $this->assertSame('Un autre organisateur', $detail->creator->description);
        $this->assertSame(null, $detail->creator->schoolName);
        $this->assertSame(null, $detail->creator->avatarUrl);
        $this->assertSame([], $detail->categories);
        $this->assertSame(0, $detail->registeredCount);
        $this->assertSame(null, $detail->capacity);
        $this->pdo->exec('DELETE FROM event_categories WHERE event_id = uuid(2)');
        $this->assertSame([], $this->service->findOne(Ids::of(2))->categories, 'no category link at all');
    }

    public function testUnknownAndNonPublishedEventsAreNotReturned(): void
    {
        foreach ([Ids::of(3), Ids::of(4), Ids::of(5), Ids::of(9999)] as $id) {
            $e = $this->assertThrows(EventException::class, fn () => $this->service->findOne($id));
            $this->assertSame('EVENT_NOT_FOUND', $e->errorCode);
            $this->assertSame(404, ExceptionRenderer::render($e)->status);
        }
    }

    public function testControllerSerializesOnlyPublicData(): void
    {
        $response = $this->controller->findOne(new Request('GET', '/events/' . Ids::of(1), params: ['id' => Ids::of(1)]));
        $this->assertSame(200, $response->status);
        $json = (string) json_encode($response->payload());
        $data = json_decode($json, true)['data'];
        $this->assertSame(Ids::of(1), $data['id']);
        $this->assertSame(3, $data['registeredCount']);
        $this->assertSame(['id', 'displayName', 'description', 'avatarUrl', 'schoolName'], array_keys($data['creator']));
        $this->assertSame(Ids::of(2), $data['creator']['id']);
        foreach (['creatorId', 'creator_id', 'detail_creator_id', 'detail_creator_public_id', 'detail_category_id', 'price_cents'] as $internal) {
            $this->assertArrayNotHasKey($internal, $data);
        }
        foreach (['email', 'password_hash', 'phone', 'reliability_score', 'review_notes', 'secret-'] as $private) {
            $this->assertStringNotContains($private, $json);
        }
    }
}
