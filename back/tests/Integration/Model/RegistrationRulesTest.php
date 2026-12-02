<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Http\DbErrorMapper;
use App\Shared\Uuid7;
use PDO;
use PDOException;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Regles d'inscription a un event portees par la base (sp_assert_user_can_register, migration registration_rules),
 * contre MariaDB ; chaque test est annule par rollback. Seed : event 1 reserve a l'ISEP (ecole 1), 3 payant,
 * 7 gratuit et ouvert ; user 6 ISEP, 9 EPITA, 14 non confirme, 1 admin sans ecole.
 */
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

    private function register(int $eventId, int $userId): void
    {
        $this->pdo->prepare("INSERT INTO registrations (public_id, event_id, user_id, status, qr_code_hash) VALUES (?, ?, ?, 'registered', ?)")
            ->execute([Uuid7::generate(), $eventId, $userId, bin2hex(random_bytes(32))]);
    }

    /** ADR 0002 §5 : chaque inscription a un identifiant public UUID v7, unique, obligatoire (pas de valeur par defaut). */
    public function testRegistrationsHaveAMandatoryUniquePublicId(): void
    {
        $ids = ($this->pdo->query('SELECT public_id FROM registrations') ?: throw new \LogicException())->fetchAll(PDO::FETCH_COLUMN);
        $this->assertTrue($ids !== [], 'seeded registrations');
        $this->assertSame([], array_values(array_filter($ids, static fn (mixed $id): bool => !Uuid7::isValid($id))), 'valid UUID v7');
        $this->assertCount(count($ids), array_unique($ids));

        $withoutId = fn () => $this->pdo->prepare("INSERT INTO registrations (event_id, user_id, status, qr_code_hash) VALUES (7, 9, 'registered', ?)")
            ->execute([bin2hex(random_bytes(32))]);
        $this->assertThrows(PDOException::class, $withoutId, 'no default public_id');
        $duplicate = fn () => $this->pdo->prepare("INSERT INTO registrations (public_id, event_id, user_id, status, qr_code_hash) VALUES (?, 7, 9, 'registered', ?)")
            ->execute([$ids[0], bin2hex(random_bytes(32))]);
        $this->assertThrows(PDOException::class, $duplicate, 'unique');
    }

    /** @return array{0: int, 1: string} statut HTTP et code de l'erreur traduite */
    private function refused(callable $write): array
    {
        $e = $this->assertThrows(PDOException::class, $write);
        $http = DbErrorMapper::toHttpException($e) ?? throw $e;
        return [$http->status, $http->errorCode];
    }

    private function registeredCount(int $eventId): int
    {
        return (int) ($this->pdo->query("SELECT registered_count FROM events WHERE id = $eventId") ?: throw new \LogicException())->fetchColumn();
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

    public function testASchoolRestrictedEventOnlyAcceptsItsStudents(): void
    {
        $this->assertSame([403, 'EVENT_SCHOOL_RESTRICTED'], $this->refused(fn () => $this->register(1, 9)), 'EPITA student');
        $this->assertSame([403, 'EVENT_SCHOOL_RESTRICTED'], $this->refused(fn () => $this->register(1, 1)), 'account without school');
        $this->pdo->exec("UPDATE registrations SET status = 'cancelled' WHERE event_id = 1 AND user_id = 6");
        $this->pdo->exec("UPDATE registrations SET status = 'registered' WHERE event_id = 1 AND user_id = 6"); // ISEP : accepte
        $this->assertSame(4, $this->registeredCount(1));
    }

    public function testAPaidEventIsBookedThroughItsTicketingOnly(): void
    {
        $this->assertSame([409, 'EVENT_EXTERNAL_TICKETING'], $this->refused(fn () => $this->register(3, 6)));
        $this->assertSame(0, $this->registeredCount(3));
    }

    /** Reinscription (cancelled -> registered) : memes controles qu'une premiere inscription. */
    public function testReRegistrationIsCheckedAgain(): void
    {
        $this->pdo->exec("UPDATE registrations SET status = 'cancelled' WHERE event_id = 5 AND user_id = 9");
        $this->pdo->exec('UPDATE users SET email_verified = 0 WHERE id = 9');
        $this->assertSame([403, 'EMAIL_NOT_VERIFIED'],
            $this->refused(fn () => $this->pdo->exec("UPDATE registrations SET status = 'registered' WHERE event_id = 5 AND user_id = 9")));
    }
}
