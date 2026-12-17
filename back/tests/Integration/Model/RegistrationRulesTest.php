<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Http\DbErrorMapper;
use App\Shared\Uuid7;
use PDO;
use PDOException;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/** Seed : event 1 reserve a l'ISEP (ecole 1), 3 payant, 7 gratuit et ouvert ; user 6 ISEP, 9 EPITA, 14 non confirme, 1 admin sans ecole. */
final class RegistrationRulesTest extends TestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    private function register(int $event, int $user): void
    {
        $this->pdo->prepare("INSERT INTO registrations (id, event_id, user_id, status, qr_code_hash) VALUES (?, ?, ?, 'registered', ?)")
            ->execute([Uuid7::generate(), SeedIds::event($event), SeedIds::user($user), bin2hex(random_bytes(32))]);
    }

    public function testRegistrationsHaveAMandatoryUniqueId(): void
    {
        $ids = ($this->pdo->query('SELECT id FROM registrations') ?: throw new \LogicException())->fetchAll(PDO::FETCH_COLUMN);
        $this->assertTrue($ids !== [], 'seeded registrations');
        $uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';
        $this->assertSame([], array_values(array_filter($ids, static fn (mixed $id): bool => preg_match($uuid, (string) $id) !== 1)), 'UUIDs');
        $this->assertCount(count($ids), array_unique($ids));

        [$event, $user] = [SeedIds::event(7), SeedIds::user(9)];
        $withoutId = fn () => $this->pdo->prepare("INSERT INTO registrations (event_id, user_id, status, qr_code_hash) VALUES (?, ?, 'registered', ?)")
            ->execute([$event, $user, bin2hex(random_bytes(32))]);
        $this->assertThrows(PDOException::class, $withoutId, 'no default id');
        $duplicate = fn () => $this->pdo->prepare("INSERT INTO registrations (id, event_id, user_id, status, qr_code_hash) VALUES (?, ?, ?, 'registered', ?)")
            ->execute([$ids[0], $event, $user, bin2hex(random_bytes(32))]);
        $this->assertThrows(PDOException::class, $duplicate, 'unique');
    }

    /** @return array{0: int, 1: string} statut HTTP et code de l'erreur traduite */
    private function refused(callable $write): array
    {
        $e = $this->assertThrows(PDOException::class, $write);
        $http = DbErrorMapper::toHttpException($e) ?? throw $e;
        return [$http->status, $http->errorCode];
    }

    private function registeredCount(int $event): int
    {
        $statement = $this->pdo->prepare('SELECT registered_count FROM events WHERE id = ?');
        $statement->execute([SeedIds::event($event)]);
        return (int) $statement->fetchColumn();
    }

    public function testAVerifiedStudentRegistersToAFreeOpenEvent(): void
    {
        $before = $this->registeredCount(7);
        $this->register(7, 9);
        $this->assertSame($before + 1, $this->registeredCount(7));
    }

    public function testAnUnverifiedEmailCannotRegister(): void
    {
        $this->assertSame([403, 'EMAIL_NOT_VERIFIED'], $this->refused(fn () => $this->register(7, 14)));
    }

    public function testAnAdminCannotRegisterEvenToAnOpenEvent(): void
    {
        $this->assertSame([403, 'ADMIN_CANNOT_REGISTER'], $this->refused(fn () => $this->register(7, 1)));
        $this->assertSame([403, 'ADMIN_CANNOT_REGISTER'], $this->refused(fn () => $this->register(1, 1)));
    }

    public function testASchoolRestrictedEventOnlyAcceptsItsStudents(): void
    {
        $this->assertSame([403, 'EVENT_SCHOOL_RESTRICTED'], $this->refused(fn () => $this->register(1, 9)), 'EPITA student');
        $this->pdo->exec("UPDATE registrations SET status = 'cancelled' WHERE event_id = '" . SeedIds::event(1) . "' AND user_id = '" . SeedIds::user(6) . "'");
        $this->pdo->exec("UPDATE registrations SET status = 'registered' WHERE event_id = '" . SeedIds::event(1) . "' AND user_id = '" . SeedIds::user(6) . "'");
        $this->assertSame(4, $this->registeredCount(1));
    }

    public function testAPaidEventIsBookedThroughItsTicketingOnly(): void
    {
        $this->assertSame([409, 'EVENT_EXTERNAL_TICKETING'], $this->refused(fn () => $this->register(3, 6)));
        $this->assertSame(0, $this->registeredCount(3));
    }

    public function testReRegistrationIsCheckedAgain(): void
    {
        $this->pdo->exec("UPDATE registrations SET status = 'cancelled' WHERE event_id = '" . SeedIds::event(5) . "' AND user_id = '" . SeedIds::user(9) . "'");
        $this->pdo->exec("UPDATE users SET email_verified = 0 WHERE id = '" . SeedIds::user(9) . "'");
        $this->assertSame([403, 'EMAIL_NOT_VERIFIED'],
            $this->refused(fn () => $this->pdo->exec("UPDATE registrations SET status = 'registered' WHERE event_id = '" . SeedIds::event(5) . "' AND user_id = '" . SeedIds::user(9) . "'")));
    }
}
