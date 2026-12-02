<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Http\DbErrorMapper;
use App\Core\Orm\Connection;
use App\Core\ValidationException;
use App\Model\Dto\Event\EventCreateDto;
use App\Model\Dto\Event\EventUpdateDto;
use App\Model\Exceptions\EventException;
use App\Model\Services\EventService;
use PDO;
use PDOException;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/** Ecritures contre MariaDB (triggers, CHECK, cles etrangeres) ; chaque test est annule par rollback. */
final class EventWriteServiceTest extends TestCase
{
    private const CREATOR = 2;

    private PDO $pdo;
    private EventService $service;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $connection = new Connection($this->pdo);
        $this->service = TestContainer::create($connection)->get(EventService::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    /** @param array<string, mixed> $overrides */
    private static function body(array $overrides = []): EventCreateDto
    {
        return EventCreateDto::fromArray($overrides + [
            'title' => 'Test integration', 'slug' => 'test-integration', 'description' => 'd',
            'startAt' => '2030-05-01T18:00:00Z', 'endAt' => '2030-05-01T23:00:00Z',
        ]);
    }

    private function dbError(callable $write): int
    {
        $e = $this->assertThrows(PDOException::class, $write);
        return (DbErrorMapper::toHttpException($e) ?? throw $e)->status;
    }

    private function scalar(string $sql): mixed
    {
        return ($this->pdo->query($sql) ?: throw new \LogicException($sql))->fetchColumn();
    }

    public function testSessionIsStrictAndTheFeedIndexExists(): void
    {
        $this->assertStringContains('STRICT_ALL_TABLES', (string) $this->scalar('SELECT @@SESSION.sql_mode'));
        $this->assertSame('1', (string) $this->scalar(
            "SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'events' AND index_name = 'idx_events_status_end'"
        ));
    }

    /** ADR 0002 §4 : "15.50" -> 1550 centimes en base, is_paid derive (accepte par chk_events_price), relu "15.50". */
    public function testPriceIsStoredInCentsAndReadBackAsADecimalString(): void
    {
        $event = $this->service->create(self::body(['price' => ['amount' => '15.5', 'currency' => 'EUR']]), self::CREATOR);

        $this->assertSame(['1550', 'EUR', '1'], array_map('strval', (array) ($this->pdo->query(
            "SELECT price_cents, currency, is_paid FROM events WHERE id = {$event->id}") ?: throw new \LogicException())->fetch(PDO::FETCH_NUM)));
        $this->assertSame([true, ['amount' => '15.50', 'currency' => 'EUR']], [$event->isPaid(), $event->price->jsonSerialize()]);

        $free = $this->service->update($event->id, EventUpdateDto::fromArray(['price' => ['amount' => '0', 'currency' => 'EUR']]), self::CREATOR);
        $this->assertSame([false, '0.00'], [$free->isPaid(), $free->price->jsonSerialize()['amount']]);
        $this->assertSame('0', (string) $this->scalar("SELECT is_paid FROM events WHERE id = {$event->id}"));
    }

    public function testDatabaseConstraintsMapToClientErrors(): void
    {
        $taken = (string) $this->scalar('SELECT slug FROM events WHERE id = 1');
        $this->assertSame(409, $this->dbError(fn () => $this->service->create(self::body(['slug' => $taken]), self::CREATOR)));
        $this->assertSame(422, $this->dbError(fn () => $this->service->create(self::body(['restrictedSchoolId' => 999999]), self::CREATOR)));
    }

    public function testDraftLifecycle(): void
    {
        $draft = $this->service->create(self::body(['restrictedSchoolId' => 1]), self::CREATOR);
        $this->assertSame('draft', $draft->status);
        $this->assertSame(true, $draft->schoolRestricted, 'trg_events_bi keeps school_restricted consistent');

        $this->assertSame(false, $this->service->update($draft->id, EventUpdateDto::fromArray(['restrictedSchoolId' => null]), self::CREATOR)->schoolRestricted);
        $this->assertSame('published', $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'published']), self::CREATOR)->status);
        $this->assertSame($draft->id, $this->service->findOne($draft->id)->id);

        $this->assertSame('EVENT_INVALID_STATUS', $this->assertThrows(EventException::class, fn () => $this->service->delete($draft->id, self::CREATOR))->errorCode);
        $this->assertSame('cancelled', $this->service->update($draft->id, EventUpdateDto::fromArray(['status' => 'cancelled']), self::CREATOR)->status);

        $other = $this->service->create(self::body(['slug' => 'a-supprimer']), self::CREATOR);
        $this->service->delete($other->id, self::CREATOR);
        $this->assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM events WHERE id = {$other->id}"));
    }

    public function testRegisteredEventKeepsItsRegistrationsSafe(): void
    {
        $event = (int) $this->scalar('SELECT id FROM events WHERE creator_id = ' . self::CREATOR . " AND status = 'published' AND registered_count > 0 ORDER BY id LIMIT 1");
        $count = (int) $this->scalar("SELECT registered_count FROM events WHERE id = $event");

        $capacity = $this->assertThrows(ValidationException::class,
            fn () => $this->service->update($event, EventUpdateDto::fromArray(['capacity' => $count - 1]), self::CREATOR));
        $this->assertSame(['capacity'], array_keys($capacity->errors));

        $locked = $this->assertThrows(EventException::class,
            fn () => $this->service->update($event, EventUpdateDto::fromArray(['endAt' => '2030-01-01T00:00:00Z']), self::CREATOR));
        $this->assertSame('EVENT_FIELDS_LOCKED', $locked->errorCode);

        $registrations = (int) $this->scalar("SELECT COUNT(*) FROM registrations WHERE event_id = $event");
        $this->assertThrows(EventException::class, fn () => $this->service->delete($event, self::CREATOR));
        $this->assertSame($registrations, (int) $this->scalar("SELECT COUNT(*) FROM registrations WHERE event_id = $event"));
    }

    /** Dernier filet en base (migration events_capacity_guard) : meme une ecriture qui contourne le service. */
    public function testDatabaseRefusesACapacityBelowTheRegistrations(): void
    {
        $event = (int) $this->scalar("SELECT id FROM events WHERE status = 'published' AND registered_count > 1 ORDER BY id LIMIT 1");
        $e = $this->assertThrows(PDOException::class, fn () => $this->pdo->exec("UPDATE events SET capacity = registered_count - 1 WHERE id = $event"));
        $this->assertSame(50203, (int) ($e->errorInfo[1] ?? 0));
        $http = DbErrorMapper::toHttpException($e) ?? throw $e;
        $this->assertSame([422, 'CAPACITY_BELOW_REGISTRATIONS'], [$http->status, $http->errorCode]);

        $this->pdo->exec("UPDATE events SET capacity = registered_count WHERE id = $event"); // pile le nombre d'inscrits : accepte
        $this->pdo->exec("UPDATE events SET title = 'Autre titre' WHERE id = $event"); // le reste n'est pas concerne
    }

    /** MariaDB compte 0 ligne modifiee si rien ne change : ce n'est pas un conflit. */
    public function testAnUpdateWithIdenticalValuesSucceeds(): void
    {
        $event = (int) $this->scalar('SELECT id FROM events WHERE creator_id = ' . self::CREATOR . " AND status = 'published' ORDER BY id LIMIT 1");
        $title = (string) $this->scalar("SELECT title FROM events WHERE id = $event");
        $this->assertSame($title, $this->service->update($event, EventUpdateDto::fromArray(['title' => $title]), self::CREATOR)->title);

        $count = (int) $this->scalar("SELECT registered_count FROM events WHERE id = $event");
        $this->assertSame($count, $this->service->update($event, EventUpdateDto::fromArray(['capacity' => $count]), self::CREATOR)->capacity);
    }

    public function testCreatorWithAnUnverifiedEmailCannotPublish(): void
    {
        $this->pdo->exec('UPDATE users SET email_verified = 0 WHERE id = ' . self::CREATOR);
        $e = $this->assertThrows(EventException::class, fn () => $this->service->create(self::body(), self::CREATOR));
        $this->assertSame('CREATOR_REQUIRED', $e->errorCode);
    }
}
