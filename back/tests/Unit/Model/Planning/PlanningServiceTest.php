<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Planning;

use App\Core\Cache\FileCache;
use App\Core\Clock;
use App\Core\Config;
use App\Core\HttpClient\HttpClient;
use App\Core\Orm\Connection;
use App\Model\Common\PageRequest;
use App\Model\Event\EventDto;
use App\Model\Event\EventException;
use App\Model\Planning\PlanningCreateDto;
use App\Model\Planning\PlanningDto;
use App\Model\Planning\PlanningException;
use App\Model\Planning\PlanningLegDto;
use App\Model\Planning\PlanningService;
use App\Model\Planning\PlanningUpdateDto;
use App\Model\Route\TravelTime\TravelSource;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;
use Tests\Unit\Model\Route\FakeHttp;

/**
 * Samedi 2027-01-16 (UTC+1) : 1 brunch Republique 9h-11h UTC, 2 tournoi Cite U 12h-14h30, 3 expo La Defense 14h45-17h
 * (trajet trop long depuis la Cite U), 4 concert 16h30-21h (chevauche l'expo), 5 annule a 11h30, 6 sans lieu,
 * 7 brouillon, 8 le lendemain, 9 la veille, 20 la veille a 23h15 UTC soit samedi 0h15 a Paris. Planning 1 a l'utilisateur 1, planning 2 a l'utilisateur 2.
 */
final class PlanningServiceTest extends TestCase
{
    private PlanningService $service;
    private PDO $pdo;
    private FakeHttp $http;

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
        $pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, first_name TEXT, last_name TEXT, school_id TEXT,
            avatar_url TEXT, bio TEXT, banned INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY, display_name TEXT, description TEXT)');
        $pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT)');
        $pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT, label TEXT, active INTEGER)');
        $pdo->exec('CREATE TABLE event_categories (event_id TEXT, category_id TEXT, PRIMARY KEY(event_id, category_id))');
        $pdo->exec('CREATE TABLE plannings (id TEXT PRIMARY KEY, user_id TEXT, name TEXT, day TEXT, travel_mode TEXT DEFAULT "transit",
            created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $pdo->exec('CREATE TABLE planning_events (planning_id TEXT, event_id TEXT, added_at TEXT DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (planning_id, event_id))');
        $pdo->exec("INSERT INTO users VALUES (uuid(1), 'Camille', 'Martin', NULL, NULL, NULL, 0), (uuid(2), 'Alex', 'Durand', NULL, NULL, NULL, 0)");
        $pdo->exec("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status, latitude, longitude) VALUES
            (uuid(1), uuid(1), 'Brunch', 'brunch', 'd', '2027-01-16 09:00:00', '2027-01-16 11:00:00', 'published', 48.8675, 2.3636),
            (uuid(2), uuid(1), 'Tournoi', 'tournoi', 'd', '2027-01-16 12:00:00', '2027-01-16 14:30:00', 'published', 48.8196, 2.3387),
            (uuid(3), uuid(1), 'Expo', 'expo', 'd', '2027-01-16 14:45:00', '2027-01-16 17:00:00', 'published', 48.8926, 2.2360),
            (uuid(4), uuid(1), 'Concert', 'concert', 'd', '2027-01-16 16:30:00', '2027-01-16 21:00:00', 'published', 48.8460, 2.3720),
            (uuid(5), uuid(1), 'Annule', 'annule', 'd', '2027-01-16 11:30:00', '2027-01-16 11:45:00', 'cancelled', 48.8500, 2.3500),
            (uuid(6), uuid(1), 'Sans lieu', 'sans-lieu', 'd', '2027-01-16 22:00:00', '2027-01-16 23:00:00', 'published', NULL, NULL),
            (uuid(7), uuid(1), 'Brouillon', 'brouillon', 'd', '2027-01-16 10:00:00', '2027-01-16 11:00:00', 'draft', 48.85, 2.35),
            (uuid(8), uuid(1), 'Dimanche', 'dimanche', 'd', '2027-01-17 09:00:00', '2027-01-17 11:00:00', 'published', 48.85, 2.35),
            (uuid(9), uuid(1), 'Vendredi', 'vendredi', 'd', '2027-01-15 21:00:00', '2027-01-15 22:30:00', 'published', 48.85, 2.35),
            (uuid(20), uuid(1), 'Apres minuit', 'apres-minuit', 'd', '2027-01-15 23:15:00', '2027-01-16 00:30:00', 'published', 48.85, 2.35)");
        $pdo->exec("INSERT INTO plannings (id, user_id, name, day) VALUES
            (uuid(1), uuid(1), 'Samedi', '2027-01-16'), (uuid(2), uuid(2), 'Autre', '2027-01-16')");

        $this->http = new FakeHttp();
        $clock = new FixedClock('2027-01-10 12:00:00');
        $container = TestContainer::create(new Connection($pdo));
        $container->set(Config::class, static fn (): Config => new Config(osrmUrl: 'https://osrm.test'));
        $container->set(Clock::class, static fn (): Clock => $clock);
        $container->set(HttpClient::class, fn (): HttpClient => $this->http);
        $cacheDir = getenv('TEST_TMP_DIR') . '/planning-' . bin2hex(random_bytes(4));
        $container->set(FileCache::class, static fn (): FileCache => new FileCache($cacheDir, $clock));
        $this->service = $container->get(PlanningService::class);
    }

    private function withEvents(int ...$numbers): PlanningDto
    {
        $planning = $this->service->findOne(Ids::of(1), Ids::of(1));
        foreach ($numbers as $number) {
            $planning = $this->service->addEvent(Ids::of(1), Ids::of($number), Ids::of(1));
        }
        return $planning;
    }

    /** @param list<EventDto> $events @return list<int> */
    private static function numbers(array $events): array
    {
        return array_map(static fn (EventDto $e): int => Ids::numberOf($e->id), $events);
    }

    /** @param list<PlanningLegDto> $legs @return list<string> */
    private static function statuses(array $legs): array
    {
        return array_map(static fn (PlanningLegDto $leg): string => $leg->status->value, $legs);
    }

    public function testEventsAreChronologicalWhateverTheOrderTheyWereAddedIn(): void
    {
        $planning = $this->withEvents(4, 1, 3, 2);

        $this->assertSame([1, 2, 3, 4], self::numbers($planning->events));
        $this->assertCount(3, $planning->legs);
        $this->assertSame([[1, 2], [2, 3], [3, 4]], array_map(
            static fn (PlanningLegDto $leg): array => [Ids::numberOf($leg->fromEventId), Ids::numberOf($leg->toEventId)], $planning->legs));
    }

    public function testFlagsALegTooLongToArriveOnTimeAndAnOverlap(): void
    {
        $legs = $this->withEvents(1, 2, 3, 4)->legs;

        $this->assertSame(['ok', 'late', 'overlap'], self::statuses($legs));
        $this->assertSame([3600, 900, -1800], array_map(static fn (PlanningLegDto $leg): int => $leg->gapSeconds, $legs));
        $this->assertSame(TravelSource::Estimate, $legs[0]->travel?->source);
        $this->assertTrue($legs[1]->travel !== null && $legs[1]->travel->durationSeconds > 900, 'Cite U -> La Defense > 15 min');
        $this->assertSame(null, $legs[2]->travel, 'no travel computed for an overlap');
        $this->assertSame([], $this->http->calls, 'detail never calls a routing service');
    }

    public function testCancelledEventStaysListedButIsSkippedByTheLegs(): void
    {
        $this->pdo->exec("UPDATE events SET status = 'published' WHERE id = uuid(5)");
        $this->withEvents(1, 5, 2);
        $this->pdo->exec("UPDATE events SET status = 'cancelled' WHERE id = uuid(5)");

        $planning = $this->service->findOne(Ids::of(1), Ids::of(1));

        $this->assertSame([1, 5, 2], self::numbers($planning->events));
        $this->assertSame('cancelled', $planning->events[1]->status);
        $this->assertCount(1, $planning->legs);
        $this->assertSame([1, 2], [Ids::numberOf($planning->legs[0]->fromEventId), Ids::numberOf($planning->legs[0]->toEventId)]);
    }

    public function testEventWithoutPlaceGivesAnUnknownTravel(): void
    {
        $legs = $this->withEvents(4, 6)->legs;

        $this->assertSame(['unknown'], self::statuses($legs));
        $this->assertSame(null, $legs[0]->travel);
    }

    public function testAddingTwiceIsIdempotent(): void
    {
        $this->withEvents(1);

        $again = $this->service->addEvent(Ids::of(1), Ids::of(1), Ids::of(1));

        $this->assertSame([1], self::numbers($again->events));
    }

    public function testOnlyPublishedEventsOfThePlanningDayCanBeAdded(): void
    {
        foreach ([5, 7, 99] as $number) {
            $this->assertThrows(EventException::class, fn () => $this->service->addEvent(Ids::of(1), Ids::of($number), Ids::of(1)), "event $number");
        }
        foreach ([8, 9] as $number) {
            $e = $this->assertThrows(PlanningException::class, fn () => $this->service->addEvent(Ids::of(1), Ids::of($number), Ids::of(1)));
            $this->assertSame('PLANNING_EVENT_OUTSIDE_DAY', $e->errorCode, "event $number is not on Saturday in Paris");
        }
        $this->assertSame([], self::numbers($this->service->findOne(Ids::of(1), Ids::of(1))->events));

        $this->assertSame([20], self::numbers($this->service->addEvent(Ids::of(1), Ids::of(20), Ids::of(1))->events), 'Paris midnight');
    }

    public function testAPlanningHoldsAtMostEightEvents(): void
    {
        $insert = $this->pdo->prepare("INSERT INTO events (id, creator_id, title, slug, description, start_at, end_at, status)
            VALUES (?, uuid(1), 'Atelier', ?, 'd', '2027-01-16 08:00:00', '2027-01-16 08:30:00', 'published')");
        foreach (range(10, 18) as $number) {
            $insert->execute([Ids::of($number), "atelier-$number"]);
        }
        $this->withEvents(...range(10, 17));

        $e = $this->assertThrows(PlanningException::class, fn () => $this->service->addEvent(Ids::of(1), Ids::of(18), Ids::of(1)));

        $this->assertSame(['PLANNING_FULL', ['max' => 8]], [$e->errorCode, $e->details]);
    }

    public function testRemovingAnEventRecomputesTheLegs(): void
    {
        $this->withEvents(1, 2, 3);

        $planning = $this->service->removeEvent(Ids::of(1), Ids::of(2), Ids::of(1));

        $this->assertSame([1, 3], self::numbers($planning->events));
        $this->assertSame(['ok'], self::statuses($planning->legs));
        $e = $this->assertThrows(PlanningException::class, fn () => $this->service->removeEvent(Ids::of(1), Ids::of(2), Ids::of(1)));
        $this->assertSame('PLANNING_EVENT_NOT_FOUND', $e->errorCode);
    }

    public function testSomeoneElsesPlanningDoesNotExist(): void
    {
        $calls = [
            'findOne'     => fn () => $this->service->findOne(Ids::of(2), Ids::of(1)),
            'findLegs'    => fn () => $this->service->findLegs(Ids::of(2), Ids::of(1)),
            'update'      => fn () => $this->service->update(Ids::of(2), PlanningUpdateDto::fromArray(['name' => 'Pirate']), Ids::of(1)),
            'delete'      => fn () => $this->service->delete(Ids::of(2), Ids::of(1)),
            'addEvent'    => fn () => $this->service->addEvent(Ids::of(2), Ids::of(1), Ids::of(1)),
            'removeEvent' => fn () => $this->service->removeEvent(Ids::of(2), Ids::of(1), Ids::of(1)),
        ];
        foreach ($calls as $name => $call) {
            $e = $this->assertThrows(PlanningException::class, $call, $name);
            $this->assertSame('PLANNING_NOT_FOUND', $e->errorCode, $name);
        }
        $this->assertSame('Autre', $this->service->findOne(Ids::of(2), Ids::of(2))->name, 'untouched');
    }

    public function testListsOnlyTheCallersPlanningsWithTheirEventCount(): void
    {
        $this->withEvents(1, 2);
        $this->service->create(PlanningCreateDto::fromArray(['name' => 'Dimanche', 'day' => '2027-01-17']), Ids::of(1));

        $page = $this->service->findMany(Ids::of(1), new PageRequest(sortBy: 'day'));

        $this->assertSame(2, $page->total);
        $this->assertSame([['Samedi', '2027-01-16', 2], ['Dimanche', '2027-01-17', 0]], array_map(
            static fn ($p): array => [$p->name, $p->day, $p->eventCount], $page->items));
    }

    public function testCreateAndUpdateKeepTheDayButChangeNameAndTravelMode(): void
    {
        $created = $this->service->create(PlanningCreateDto::fromArray(['name' => '  Ma journee ', 'day' => '2027-01-16']), Ids::of(1));
        $this->assertSame(['Ma journee', '2027-01-16', 'transit', []], [$created->name, $created->day, $created->travelMode->value, $created->events]);

        $updated = $this->service->update($created->id, PlanningUpdateDto::fromArray(['travelMode' => 'walking', 'day' => '2030-01-01']), Ids::of(1));

        $this->assertSame(['Ma journee', '2027-01-16', 'walking'], [$updated->name, $updated->day, $updated->travelMode->value]);
        $this->service->delete($created->id, Ids::of(1));
        $this->assertThrows(PlanningException::class, fn () => $this->service->findOne($created->id, Ids::of(1)));
    }

    public function testLegsUseTheRoutingServiceAndFallBackToTheEstimate(): void
    {
        $this->withEvents(1, 2, 4);
        $this->http->answers(200, ['code' => 'Ok', 'routes' => [['duration' => 1499.6, 'distance' => 6230.2,
            'geometry' => ['coordinates' => [[2.3636, 48.8675], [2.3387, 48.8196]]]]]])->fails();
        $this->service->update(Ids::of(1), PlanningUpdateDto::fromArray(['travelMode' => 'cycling']), Ids::of(1));

        $legs = $this->service->findLegs(Ids::of(1), Ids::of(1));

        $this->assertSame([TravelSource::Routing, 1500, 6230], [$legs[0]->travel?->source, $legs[0]->travel?->durationSeconds, $legs[0]->travel?->distanceMeters]);
        $this->assertSame([[48.8675, 2.3636], [48.8196, 2.3387]], $legs[0]->travel?->path);
        $this->assertSame(TravelSource::Estimate, $legs[1]->travel?->source, 'OSRM down: estimate');
        $this->assertStringContains('/routed-bike/', $this->http->calls[0]['url']);
    }
}
