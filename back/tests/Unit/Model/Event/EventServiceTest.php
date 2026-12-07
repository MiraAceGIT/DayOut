<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Core\ErrorKind;
use App\Core\Orm\Connection;
use App\Model\Common\PageDto;
use App\Model\Common\PageRequest;
use App\Model\Event\EventDto;
use App\Model\Event\EventException;
use App\Model\Event\EventFindQuery;
use App\Model\Event\EventSearchParams;
use App\Model\Event\EventService;
use DateTimeImmutable;
use PDO;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class EventServiceTest extends TestCase
{
    private EventService $service;
    private PDO $pdo;

    public function setUp(): void
    {
        $pdo = $this->pdo = Ids::sqlite();
        $pdo->exec('CREATE TABLE events (
            id TEXT PRIMARY KEY, creator_id TEXT, title TEXT, slug TEXT, description TEXT, cover_image_url TEXT,
            start_at TEXT, end_at TEXT, venue_name TEXT, address_line TEXT, city TEXT, postal_code TEXT,
            latitude REAL, longitude REAL, capacity INTEGER, registered_count INTEGER DEFAULT 0,
            price_cents INTEGER DEFAULT 0, currency TEXT DEFAULT "EUR", is_paid INTEGER DEFAULT 0,
            external_ticket_url TEXT, school_restricted INTEGER DEFAULT 0, restricted_school_id TEXT, is_outdoor INTEGER DEFAULT 0,
            status TEXT, published_at TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT, label TEXT, icon TEXT, active INTEGER DEFAULT 1)');
        $pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, first_name TEXT, last_name TEXT, school_id TEXT,
            avatar_url TEXT, bio TEXT, email TEXT, password_hash TEXT, banned INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY, display_name TEXT, description TEXT)');
        $pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT)');
        $pdo->exec("INSERT INTO schools VALUES (uuid(1), 'Institut superieur', 'ISEP')");
        $pdo->exec("INSERT INTO users VALUES (uuid(1), 'Camille', 'Martin', uuid(1), NULL, 'Bio', 'secret@example.test', 'secret-hash', 0),
            (uuid(2), 'Alex', 'Durand', NULL, NULL, NULL, 'secret2@example.test', 'secret-hash', 0)");
        $pdo->exec("INSERT INTO creator_profiles VALUES (uuid(1), 'Garage ISEP', 'Projets tech')");
        $pdo->exec('CREATE TABLE event_categories (event_id TEXT, category_id TEXT, PRIMARY KEY (event_id, category_id))');
        $pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status) VALUES
            (uuid(1), uuid(1), 'Soiree', 'soiree', 'd', '2026-11-07 20:00:00', '2026-11-08 02:00:00', 'published'),
            (uuid(2), uuid(2), 'Match', 'match', 'd', '2026-11-05 18:00:00', '2026-11-05 20:00:00', 'published'),
            (uuid(3), uuid(1), 'Brouillon', 'brouillon', 'd', '2026-11-01 10:00:00', '2026-11-01 12:00:00', 'draft'),
            (uuid(4), uuid(1), 'Passe', 'passe', 'd', '2026-10-01 10:00:00', '2026-10-01 12:00:00', 'published')");
        $pdo->exec("INSERT INTO categories (id, slug, label) VALUES (uuid(1), 'soiree', 'Soiree'), (uuid(2), 'sport', 'Sport')");
        $pdo->exec('INSERT INTO event_categories (event_id, category_id) VALUES (uuid(1), uuid(1)), (uuid(3), uuid(2))');

        $connection    = new Connection($pdo);
        $this->service = TestContainer::create($connection)->get(EventService::class);
    }

    /**
     * @param list<EventDto> $events
     * @return list<int>
     */
    private static function ids(array $events): array
    {
        return array_map(static fn (EventDto $e): int => Ids::numberOf($e->id), $events);
    }

    /** @return list<EventDto> */
    private function upcoming(string $from): array
    {
        return $this->page($from, 20, 0)->items;
    }

    /** @return PageDto<EventDto> */
    private function page(string $from, int $limit, int $offset): PageDto
    {
        return $this->service->findMany(new EventSearchParams(endingAfter: new DateTimeImmutable($from), page: new PageRequest(limit: $limit, offset: $offset)));
    }

    public function testListReturnsUpcomingPublishedEventsWithCategories(): void
    {
        $events = $this->upcoming('2026-10-19T00:00:00Z');

        $this->assertSame([2, 1], self::ids($events), 'published, not ended, sorted by start_at');
        $this->assertSame([], $events[0]->categories);
        $this->assertSame('soiree', $events[1]->categories[0]->slug);
    }

    public function testOngoingEventIsListedUntilItEnds(): void
    {
        $this->assertSame([1], self::ids($this->upcoming('2026-11-08T01:00:00Z')));
        $this->assertSame([], $this->upcoming('2026-11-08T02:00:00Z'));
    }

    public function testPageUsesLimitOffsetAndReportsTheLastPage(): void
    {
        $from = '2026-10-19T00:00:00Z';
        $first = $this->page($from, 1, 0);
        $last = $this->page($from, 1, 1);
        $empty = $this->page($from, 1, 2);

        $this->assertSame([2], self::ids($first->items));
        $this->assertSame(true, $first->hasMore);
        $this->assertSame(1, $first->limit);
        $this->assertSame(0, $first->offset);
        $this->assertSame([1], self::ids($last->items));
        $this->assertSame(false, $last->hasMore, 'exactly one item on the final page');
        $this->assertSame('soiree', $last->items[0]->categories[0]->slug);
        $this->assertSame([], $empty->items);
        $this->assertSame(false, $empty->hasMore);
    }

    public function testPageOrderIsStableWhenEventsStartAtTheSameTime(): void
    {
        $this->pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status) VALUES
            (uuid(5), uuid(1), 'Match bis', 'match-bis', 'd', '2026-11-05 18:00:00', '2026-11-05 20:00:00', 'published'),
            (uuid(6), uuid(1), 'Archive', 'archive', 'd', '2026-11-05 18:00:00', '2026-11-05 20:00:00', 'archived')");
        $ids = [];
        for ($offset = 0; $offset < 3; $offset++) {
            $page = $this->page('2026-10-19T00:00:00Z', 1, $offset);
            $ids = array_merge($ids, self::ids($page->items));
            $this->assertSame($offset < 2, $page->hasMore);
        }
        $this->assertSame([2, 5, 1], $ids, 'ties ordered by id; no draft, archive or ended event');
    }

    public function testFromIsComparedInUtc(): void
    {
        // 21:00 a Paris (+01:00) = 20:00 UTC : le match (fin 20:00 UTC) est termine.
        $this->assertSame([1], self::ids($this->upcoming('2026-11-05T21:00:00+01:00')));
    }

    /** @param array<string, mixed> $query */
    private function search(array $query): array
    {
        $params = EventFindQuery::fromQuery(['from' => '2026-10-19T00:00:00Z'] + $query)->toParams();
        return self::ids($this->service->findMany($params)->items);
    }

    public function testSearchWithoutFilterMatchesUpcomingList(): void
    {
        $this->assertSame([2, 1], $this->search([]));
    }

    public function testSearchFilters(): void
    {
        $this->pdo->exec("UPDATE events SET city = 'Paris', venue_name = 'Le 100% Club', is_paid = 1, price_cents = 500,
            capacity = 10, registered_count = 10 WHERE id = uuid(1)");

        $this->assertSame([1], $this->search(['q' => 'soir']), 'title');
        $this->assertSame([1], $this->search(['q' => 'par']), 'city');
        $this->assertSame([1], $this->search(['q' => '100%']), '% is literal');
        $this->assertSame([], $this->search(['q' => '1_0']), '_ is literal');
        $this->assertSame([1], $this->search(['city' => 'Paris']));
        $this->assertSame([1], $this->search(['categories' => 'soiree,sport']));
        $this->assertSame([], $this->search(['categories' => 'sport']), 'draft 3 is never exposed');
        $this->assertSame([2], $this->search(['isFree' => 'true']));
        $this->assertSame([1], $this->search(['isFree' => 'false']));
        $this->assertSame([2], $this->search(['available' => 'true']), 'event 1 is full');
        $this->assertSame([1], $this->search(['ids' => Ids::csv([1, 3, 4])]), 'draft and ended ids are dropped');
        $this->assertSame([1], $this->search(['startFrom' => '2026-11-07T00:00:00Z', 'startTo' => '2026-11-09T00:00:00Z']));
        $this->assertSame([1, 2], $this->search(['sortDir' => 'desc']));
        $this->assertSame([2, 1], $this->search(['sortBy' => 'title']));
        $this->assertSame([2, 1], $this->search(['sortBy' => 'price']), 'price sorts by amount (free first)');
        $this->assertSame([1], $this->search(['creatorId' => Ids::of(1)]), 'creator filter by UUID');
        $this->assertSame([], $this->search(['creatorId' => Ids::of(9)]), 'unknown creator');
    }

    public function testKeywordSearchCoversTitleDescriptionAndCategoryIgnoringCase(): void
    {
        $this->pdo->exec("UPDATE events SET title = 'Soiree JAZZ' WHERE id = uuid(1)");
        $this->pdo->exec("UPDATE events SET description = 'Un tournoi de jazz sportif' WHERE id = uuid(2)");
        $this->pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status) VALUES
            (uuid(7), uuid(1), 'Atelier', 'atelier', 'rien', '2026-11-06 10:00:00', '2026-11-06 12:00:00', 'published')");
        $this->pdo->exec("INSERT INTO categories (id, slug, label) VALUES (uuid(3), 'jazz-club', 'Jazz Club')");
        $this->pdo->exec('INSERT INTO event_categories (event_id, category_id) VALUES (uuid(7), uuid(3))');
        $this->pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status) VALUES
            (uuid(8), uuid(1), 'Jazz brouillon', 'jazz-brouillon', 'd', '2026-11-06 10:00:00', '2026-11-06 12:00:00', 'draft'),
            (uuid(9), uuid(1), 'Jazz passe', 'jazz-passe', 'd', '2026-10-01 10:00:00', '2026-10-01 12:00:00', 'published')");

        $this->assertSame([2, 7, 1], $this->search(['q' => 'jazz']), 'description, category, title: sorted by date');
        $this->assertSame([2, 7, 1], $this->search(['q' => 'JAZZ']));
        $this->assertSame([], $this->search(['q' => 'jazzzz']));
    }

    public function testKeywordSearchIsSafeWithSpecialCharacters(): void
    {
        $this->pdo->exec("UPDATE events SET title = 'L''Atelier <script>' WHERE id = uuid(1)");

        $this->assertSame([1], $this->search(['q' => "l'atelier"]));
        $this->assertSame([1], $this->search(['q' => '<script>']));
        $this->assertSame([], $this->search(['q' => '%']), '% is literal');
        $this->assertSame([], $this->search(['q' => "'; DROP TABLE events; --"]));
        $this->assertSame([2, 1], $this->search([]), 'events table is intact');
    }

    public function testEveryListItemCarriesItsPublicCreator(): void
    {
        $page = $this->service->findMany(EventFindQuery::fromQuery(['from' => '2026-10-19T00:00:00Z'])->toParams());

        [$match, $soiree] = $page->items;
        $this->assertSame(Ids::of(2), $match->creator->id);
        $this->assertSame('Alex D.', $match->creator->displayName, 'no creator profile: user name');
        $this->assertSame(null, $match->creator->schoolName);
        $this->assertSame('Garage ISEP', $soiree->creator->displayName);
        $this->assertSame('ISEP', $soiree->creator->schoolName);

        $json = json_encode($page, JSON_THROW_ON_ERROR);
        $this->assertStringContains('"creator":{"id":"' . Ids::of(1) . '","displayName":"Garage ISEP"', $json);
        $this->assertStringContains('"isPaid":false,"price":{"amount":"0.00","currency":"EUR"}', $json);
        $this->assertStringNotContains('secret', $json, 'no email nor password hash');
    }

    public function testSearchPageReportsHasMore(): void
    {
        $params = EventFindQuery::fromQuery(['from' => '2026-10-19T00:00:00Z', 'limit' => '1'])->toParams();
        $page = $this->service->findMany($params);

        $this->assertSame([2], self::ids($page->items));
        $this->assertSame(1, $page->limit);
        $this->assertSame(true, $page->hasMore);
        $this->assertSame(2, $page->total, 'total ignores limit/offset');

        $last = $this->service->findMany(EventFindQuery::fromQuery(['from' => '2026-10-19T00:00:00Z', 'limit' => '1', 'offset' => '1'])->toParams());
        $this->assertSame([1], self::ids($last->items));
        $this->assertSame(false, $last->hasMore);
        $this->assertSame(2, $last->total);
    }

    public function testGetPublishedReturnsDtoWithCategoriesAndCreator(): void
    {
        $event = $this->service->findOne(Ids::of(1));

        $this->assertSame(Ids::of(1), $event->id);
        $this->assertSame('Garage ISEP', $event->creator->displayName);
        $this->assertSame('{"slug":"soiree","label":"Soiree"}', json_encode($event->categories[0]));
    }

    public function testDraftOrUnknownEventThrowsNotFound(): void
    {
        foreach ([Ids::of(3), Ids::of(99)] as $id) {
            $e = $this->assertThrows(EventException::class, fn () => $this->service->findOne($id), "event $id");
            $this->assertSame(ErrorKind::NotFound, $e->kind);
            $this->assertSame('EVENT_NOT_FOUND', $e->errorCode);
            $this->assertSame(['id' => $id], $e->details);
        }
    }

    public function testEventsOfBannedCreatorsAreHidden(): void
    {
        $this->pdo->exec('UPDATE users SET banned = 1 WHERE id = uuid(2)');

        $this->assertSame([1], $this->search([]));
        $this->assertThrows(EventException::class, fn () => $this->service->findOne(Ids::of(2)));
    }
}
