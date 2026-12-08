<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Orm\Connection;
use App\Core\Validation\ValidationException;
use App\Model\Common\PageRequest;
use App\Model\Event\EventCover;
use App\Model\Event\EventCreateDto;
use App\Model\Event\EventException;
use App\Model\Event\EventService;
use App\Model\Event\EventSlug;
use App\Model\Event\EventUpdateDto;
use PDO;
use Tests\Support\SeedIds;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;
use Tests\Unit\Model\Event\EventCoverTest;

/** SCRUM-49 contre MariaDB : categories, interieur/exterieur, ecole imposee, mes evenements, droits admin. */
final class EventCreatorFeaturesTest extends TestCase
{
    private PDO $pdo;
    private EventService $service;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $this->service = TestContainer::create(new Connection($this->pdo))->get(EventService::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    /** @param array<string, mixed> $overrides */
    private function create(array $overrides = [], string $creator = SeedIds::BDE_ISEP): string
    {
        return $this->service->create(EventCreateDto::fromArray($overrides + [
            'title' => 'Test 49', 'slug' => 'test-49-' . bin2hex(random_bytes(4)), 'description' => 'd',
            'startAt' => '2030-05-01T18:00:00Z', 'endAt' => '2030-05-01T23:00:00Z',
        ]), $creator)->id;
    }

    private function schoolOf(string $userId): string
    {
        $statement = $this->pdo->prepare('SELECT school_id FROM users WHERE id = ?');
        $statement->execute([$userId]);
        return (string) $statement->fetchColumn();
    }

    public function testCategoriesAndOutdoorAreSavedAndReplaced(): void
    {
        $id = $this->create(['categories' => ['soiree', 'sport'], 'isOutdoor' => true]);
        $event = $this->service->findMine(SeedIds::BDE_ISEP, new PageRequest(limit: 100))->items;
        $created = array_values(array_filter($event, static fn ($e): bool => $e->id === $id))[0];
        $this->assertSame(['soiree', 'sport'], array_column(array_map(static fn ($c): array => $c->jsonSerialize(), $created->categories), 'slug'));
        $this->assertTrue($created->isOutdoor);

        $updated = $this->service->update($id, EventUpdateDto::fromArray(['categories' => ['concert']]), SeedIds::BDE_ISEP);
        $this->assertSame(['concert'], array_column(array_map(static fn ($c): array => $c->jsonSerialize(), $updated->categories), 'slug'));
        $this->assertThrows(ValidationException::class, fn () => $this->create(['categories' => ['inconnue']]));
        $this->assertThrows(ValidationException::class, fn () => EventCreateDto::fromArray(['categories' => ['<script>']]));
    }

    public function testASchoolOnlyEventTargetsTheCreatorsSchool(): void
    {
        $own = $this->schoolOf(SeedIds::BDE_ISEP);
        $other = $this->schoolOf(SeedIds::ORGA_EPITA);
        $this->assertNotSame($own, $other);

        $id = $this->create(['restrictedSchoolId' => $own]);
        $this->assertSame($own, $this->service->update($id, EventUpdateDto::fromArray(['title' => 'Ok']), SeedIds::BDE_ISEP)->schoolRestricted?->id);
        $error = $this->assertThrows(ValidationException::class, fn () => $this->create(['restrictedSchoolId' => $other]));
        $this->assertSame(['restrictedSchoolId'], array_keys($error->errors));
        $this->assertThrows(ValidationException::class,
            fn () => $this->service->update($id, EventUpdateDto::fromArray(['restrictedSchoolId' => $other]), SeedIds::BDE_ISEP));
        $this->create(['restrictedSchoolId' => $other], SeedIds::ADMIN); // l'admin choisit librement
    }

    public function testCoverUploadReplacesThePreviousImage(): void
    {
        $dir = sys_get_temp_dir() . '/dayout-cover-' . bin2hex(random_bytes(4));
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(EventCover::class, static fn (): EventCover => new EventCover($dir));
        $service = $container->get(EventService::class);
        $png = (string) base64_decode(EventCoverTest::PNG);
        try {
            $id = $this->create();
            $first = (string) $service->setCover($id, $png, SeedIds::BDE_ISEP)->coverImageUrl;
            $second = (string) $service->setCover($id, $png, SeedIds::BDE_ISEP)->coverImageUrl;
            $this->assertNotSame($first, $second);
            $this->assertSame([basename($second)], array_map('basename', glob("$dir/*") ?: []), 'previous image removed');
            $this->assertThrows(EventException::class, fn () => $service->setCover($id, $png, SeedIds::ORGA_EPITA));

            $service->delete($id, SeedIds::BDE_ISEP);
            $this->assertSame([], glob("$dir/*") ?: [], 'a deleted draft leaves no image behind');
        } finally {
            array_map('unlink', glob("$dir/*") ?: []);
            @rmdir($dir);
        }
    }

    public function testMyEventsListsOnlyMineWithDraftsAndTheAdminManagesAnyEvent(): void
    {
        $draft = $this->create();
        $mine = array_column(array_map(static fn ($e): array => ['id' => $e->id, 'status' => $e->status],
            $this->service->findMine(SeedIds::BDE_ISEP, new PageRequest(limit: 100))->items), 'status', 'id');
        $this->assertSame('draft', $mine[$draft]);
        $this->assertArrayNotHasKey($draft, array_column(array_map(static fn ($e): array => ['id' => $e->id],
            $this->service->findMine(SeedIds::ORGA_EPITA, new PageRequest(limit: 100))->items), 'id', 'id'));

        $this->assertSame('Par admin', $this->service->update($draft, EventUpdateDto::fromArray(['title' => 'Par admin']), SeedIds::ADMIN)->title);
        $this->assertSame($draft, $this->service->findMineById($draft, SeedIds::ADMIN)->id, 'the edit form reads any event for an admin');
        $this->assertThrows(EventException::class, fn () => $this->service->findMineById($draft, SeedIds::ORGA_EPITA));
        $this->service->delete($draft, SeedIds::ADMIN);
        $this->assertThrows(EventException::class, fn () => $this->service->delete($draft, SeedIds::ADMIN));
    }

    public function testPublishingNeedsACategory(): void
    {
        $publish = EventUpdateDto::fromArray(['status' => 'published']);
        $bare = $this->create();
        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update($bare, $publish, SeedIds::BDE_ISEP));
        $this->assertSame(['categories'], array_keys($error->errors));
        $this->assertSame('published', $this->service->update($this->create(['categories' => ['sport']]), $publish, SeedIds::BDE_ISEP)->status);
    }

    public function testTheServerGeneratesAFreeSlugFromTheTitle(): void
    {
        $title = 'Soirée test slug ' . bin2hex(random_bytes(3));
        $body = ['title' => $title, 'description' => 'd', 'startAt' => '2030-05-01T18:00:00Z', 'endAt' => '2030-05-01T23:00:00Z'];
        $first = $this->service->create(EventCreateDto::fromArray($body), SeedIds::BDE_ISEP)->slug;
        $second = $this->service->create(EventCreateDto::fromArray($body), SeedIds::BDE_ISEP)->slug;
        $this->assertSame(EventSlug::base($title), $first);
        $this->assertSame("$first-2", $second);
    }
}
