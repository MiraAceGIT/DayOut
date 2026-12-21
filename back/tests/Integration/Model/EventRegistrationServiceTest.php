<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Clock;
use App\Core\Http\DbErrorMapper;
use App\Core\Mail\Mailer;
use App\Model\Event\EventException;
use App\Model\EventRegistration\EventRegistrationDto;
use App\Model\EventRegistration\EventRegistrationException;
use App\Model\EventRegistration\EventRegistrationService;
use App\Model\EventRegistration\Reliability\ReliabilityException;
use LogicException;
use PDO;
use PDOException;
use PDOStatement;
use Tests\Support\FakeMailer;
use Tests\Support\FixedClock;
use Tests\Support\RacingPdo;
use Tests\Support\SeedIds;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Inscriptions contre MariaDB (triggers, verrou, compteur) avec une heure figee en 2030 : independant de la date du
 * jour. Chaque test cree ses evenements et est annule par rollback.
 */
final class EventRegistrationServiceTest extends TestCase
{
    private const NOW = '2030-01-10 10:00:00';
    private const STUDENT = SeedIds::YOVANNE;
    private const STUDENT_EMAIL = 'yovanne@isep.fr';

    private RacingPdo $pdo;
    private FixedClock $clock;
    private FakeMailer $mailer;
    private EventRegistrationService $service;

    public function setUp(): void
    {
        $config = TestDatabase::config();
        // Meme connexion que Database::open, capable de jouer une requete concurrente (RacingPdo).
        $this->pdo = new RacingPdo(
            "mysql:host={$config->dbHost};port={$config->dbPort};dbname={$config->dbName};charset=utf8mb4",
            $config->dbUser,
            $config->dbPassword,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false],
        );
        $this->pdo->exec("SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO'");
        $this->pdo->beginTransaction();

        $this->clock = new FixedClock(self::NOW);
        $this->mailer = new FakeMailer();
        $container = TestContainer::create($this->pdo);
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $container->set(Mailer::class, fn (): Mailer => $this->mailer);
        $this->service = $container->get(EventRegistrationService::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    private static function eventId(int $number): string
    {
        return sprintf('d5300000-0000-0000-0000-%012d', $number);
    }

    /**
     * Evenement publie et gratuit, du 12/01/2030 18 h au 12/01/2030 22 h (UTC) : deux jours apres NOW.
     *
     * @param array<string, mixed> $columns
     */
    private function event(int $number, array $columns = []): string
    {
        $id = self::eventId($number);
        $row = ['id' => $id] + $columns + [
            'creator_id' => SeedIds::ORGA_EPITA, 'title' => "Test inscription $number", 'slug' => "test-inscription-$number",
            'description' => 'Test', 'venue_name' => 'ISEP', 'city' => 'Paris',
            'start_at' => '2030-01-12 18:00:00', 'end_at' => '2030-01-12 22:00:00', 'capacity' => 20,
            'is_paid' => 0, 'price_cents' => 0, 'external_ticket_url' => null,
            'school_restricted' => 0, 'restricted_school_id' => null, 'status' => 'published',
        ];
        $placeholders = implode(', ', array_fill(0, count($row), '?'));
        $this->statement('INSERT INTO events (' . implode(', ', array_keys($row)) . ") VALUES ($placeholders)")
            ->execute(array_values($row));
        return $id;
    }

    /** Inscription posee directement en base (les triggers s'appliquent, pas les regles du service). */
    private function insertRegistration(string $eventId, string $userId): void
    {
        $this->statement("INSERT INTO registrations (id, event_id, user_id, status, qr_code_hash) VALUES (UUID(), ?, ?, 'registered', ?)")
            ->execute([$eventId, $userId, bin2hex(random_bytes(32))]);
    }

    /** @param list<mixed> $params */
    private function scalar(string $sql, array $params = []): mixed
    {
        $statement = $this->statement($sql);
        $statement->execute($params);
        return $statement->fetchColumn();
    }

    private function statement(string $sql): PDOStatement
    {
        return $this->pdo->prepare($sql) ?: throw new LogicException("Cannot prepare: $sql");
    }

    private function registeredCount(string $eventId): int
    {
        return (int) $this->scalar('SELECT registered_count FROM events WHERE id = ?', [$eventId]);
    }

    private function qrCodeHash(string $registrationId): string
    {
        return (string) $this->scalar('SELECT qr_code_hash FROM registrations WHERE id = ?', [$registrationId]);
    }

    private function refusedWith(string $code, callable $write): void
    {
        $e = $this->assertThrows(EventRegistrationException::class, $write);
        $this->assertSame($code, $e->errorCode);
    }

    /** @return array{0: int, 1: string} statut HTTP et code d'une regle de la base */
    private function refusedByDatabase(callable $write): array
    {
        $e = $this->assertThrows(PDOException::class, $write);
        $http = DbErrorMapper::toHttpException($e) ?? throw $e;
        return [$http->status, $http->errorCode];
    }

    public function testRegisteringTakesASeatStoresAQrCodeHashAndSendsOneMail(): void
    {
        $event = $this->event(1);

        $registration = $this->service->register($event, self::STUDENT);

        $this->assertSame(['registered', '2030-01-10T10:00:00+00:00', 1],
            [$registration->status, $registration->registeredAt, $registration->event->registeredCount]);
        $this->assertSame(1, $this->registeredCount($event));
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/D', $this->qrCodeHash($registration->id)), 'QR code hash');
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame([self::STUDENT_EMAIL, 'Inscription confirmée : Test inscription 1'],
            [$this->mailer->sent[0]['to'], $this->mailer->sent[0]['subject']]);
    }

    public function testRegisteringTwiceKeepsOneSeatAndOneMail(): void
    {
        $event = $this->event(1);
        $this->service->register($event, self::STUDENT);

        $this->refusedWith('ALREADY_REGISTERED', fn () => $this->service->register($event, self::STUDENT));
        $this->assertSame(1, $this->registeredCount($event));
        $this->assertCount(1, $this->mailer->sent);
    }

    public function testUnregisteringFreesTheSeatWithoutRecordingAnAbsence(): void
    {
        $event = $this->event(1);
        $registration = $this->service->register($event, self::STUDENT);

        $this->service->unregister($event, self::STUDENT);

        $this->assertSame(0, $this->registeredCount($event));
        $this->assertSame(['cancelled', '2030-01-10 10:00:00'], array_values((array) ($this->pdo->query(
            "SELECT status, cancelled_at FROM registrations WHERE id = '{$registration->id}'"
        ) ?: throw new \LogicException())->fetch(PDO::FETCH_NUM)));
        $this->assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM attendance_events WHERE event_id = ?', [$event]));
        $this->assertCount(1, $this->mailer->sent, 'no mail when unregistering');
        $this->refusedWith('REGISTRATION_NOT_FOUND', fn () => $this->service->findMine($event, self::STUDENT));
    }

    public function testRegisteringAgainReactivatesTheSameRegistrationWithANewQrCode(): void
    {
        $event = $this->event(1);
        $first = $this->service->register($event, self::STUDENT);
        $firstHash = $this->qrCodeHash($first->id);
        $this->service->unregister($event, self::STUDENT);
        $this->clock->advance('PT1H');

        $again = $this->service->register($event, self::STUDENT);

        $this->assertSame([$first->id, '2030-01-10T11:00:00+00:00'], [$again->id, $again->registeredAt]);
        $this->assertNotSame($firstHash, $this->qrCodeHash($again->id));
        $this->assertSame(1, $this->registeredCount($event));
        $this->assertCount(2, $this->mailer->sent);
    }

    public function testTheLastSeatCanOnlyBeTakenOnce(): void
    {
        $event = $this->event(1, ['capacity' => 1]);
        $this->service->register($event, SeedIds::user(7));

        $this->assertSame([409, 'EVENT_FULL'], $this->refusedByDatabase(fn () => $this->service->register($event, self::STUDENT)));
        $this->assertSame(1, $this->registeredCount($event));
        $this->assertCount(1, $this->mailer->sent, 'no mail for the refused student');
    }

    public function testTheDatabaseRefusesPaidAndOtherSchoolEventsWithoutAMail(): void
    {
        $paid = $this->event(1, ['is_paid' => 1, 'price_cents' => 1200, 'external_ticket_url' => 'https://example.com/billets']);
        $epitaOnly = $this->event(2, ['school_restricted' => 1, 'restricted_school_id' => SeedIds::school(2)]);

        $this->assertSame([409, 'EVENT_EXTERNAL_TICKETING'], $this->refusedByDatabase(fn () => $this->service->register($paid, self::STUDENT)));
        $this->assertSame([403, 'EVENT_SCHOOL_RESTRICTED'], $this->refusedByDatabase(fn () => $this->service->register($epitaOnly, self::STUDENT)));
        $this->assertSame([], $this->mailer->sent);
    }

    public function testAnAdminModeratesAndCannotRegister(): void
    {
        $event = $this->event(1);

        $this->assertSame([403, 'ADMIN_CANNOT_REGISTER'], $this->refusedByDatabase(fn () => $this->service->register($event, SeedIds::ADMIN)));
        $this->assertSame(0, (int) $this->pdo->query("SELECT registered_count FROM events WHERE id = '{$event}'")->fetchColumn());
        $this->assertSame([], $this->mailer->sent);
    }

    public function testTheServiceRefusesBeforeWriting(): void
    {
        $own = $this->event(1, ['creator_id' => SeedIds::BDE_ISEP]);
        $started = $this->event(2, ['start_at' => '2030-01-10 09:00:00', 'end_at' => '2030-01-10 12:00:00']);
        $draft = $this->event(3, ['status' => 'draft']);
        $notRegistered = $this->event(4);

        $this->refusedWith('OWN_EVENT', fn () => $this->service->register($own, SeedIds::BDE_ISEP));
        $this->refusedWith('EVENT_STARTED', fn () => $this->service->register($started, self::STUDENT));
        $this->refusedWith('REGISTRATION_NOT_FOUND', fn () => $this->service->unregister($notRegistered, self::STUDENT));
        foreach ([$draft, self::eventId(99)] as $hidden) {
            $e = $this->assertThrows(EventException::class, fn () => $this->service->register($hidden, self::STUDENT));
            $this->assertSame('EVENT_NOT_FOUND', $e->errorCode);
        }
        $this->assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM registrations WHERE event_id LIKE 'd5300000-%'"));
        $this->assertSame([], $this->mailer->sent);
    }

    public function testUnregisteringIsRefusedOnceTheEventHasStarted(): void
    {
        $event = $this->event(1);
        $this->service->register($event, self::STUDENT);
        $this->clock->advance('P3D');

        $this->refusedWith('EVENT_STARTED', fn () => $this->service->unregister($event, self::STUDENT));
        $this->assertSame(1, $this->registeredCount($event));
    }

    public function testASecondTabThatReRegistersFirstMakesThisOneAlreadyRegistered(): void
    {
        $event = $this->event(1);
        $registration = $this->service->register($event, self::STUDENT);
        $this->service->unregister($event, self::STUDENT);
        // L'autre onglet reinscrit juste avant notre ecriture : notre UPDATE ... WHERE status = 'cancelled' ne trouve plus rien.
        $this->pdo->beforeNextSavepoint = "UPDATE registrations SET status = 'registered', cancelled_at = NULL WHERE id = '{$registration->id}'";

        $this->refusedWith('ALREADY_REGISTERED', fn () => $this->service->register($event, self::STUDENT));
        $this->assertSame(1, $this->registeredCount($event));
        $this->assertCount(1, $this->mailer->sent);
    }

    public function testAFailingMailDoesNotCancelTheRegistration(): void
    {
        $event = $this->event(1);
        $this->mailer->fail = true;

        $registration = $this->service->register($event, self::STUDENT);

        $this->assertSame('registered', $registration->status);
        $this->assertSame(1, $this->registeredCount($event));
    }

    public function testUpcomingListsActiveRegistrationsToUnfinishedEventsSoonestFirst(): void
    {
        $later = $this->event(1, ['start_at' => '2030-02-01 18:00:00', 'end_at' => '2030-02-01 22:00:00']);
        $ongoing = $this->event(2, ['start_at' => '2030-01-10 09:00:00', 'end_at' => '2030-01-10 12:00:00']);
        $soon = $this->event(3);
        $cancelled = $this->event(4);
        $finished = $this->event(5, ['start_at' => '2030-01-09 18:00:00', 'end_at' => '2030-01-09 22:00:00']);
        foreach ([$later, $soon, $cancelled] as $event) {
            $this->service->register($event, self::STUDENT);
        }
        $this->service->unregister($cancelled, self::STUDENT);
        // Deja commences ou finis : le service refuserait ces inscriptions, on les pose directement en base.
        $this->insertRegistration($ongoing, self::STUDENT);
        $this->insertRegistration($finished, self::STUDENT);
        $this->insertRegistration($soon, SeedIds::user(7));

        $upcoming = $this->service->findUpcoming(self::STUDENT);

        $this->assertSame([$ongoing, $soon, $later],
            array_map(static fn (EventRegistrationDto $registration): string => $registration->event->id, $upcoming));
        $this->assertSame([], $this->service->findUpcoming(SeedIds::user(8)));
    }

    public function testDuringAPauseTheServiceExplainsUntilWhenBeforeTheDatabaseRefuses(): void
    {
        $this->statement("UPDATE users SET reliability_score = 20, reliability_paused_until = '2030-01-15 10:00:00' WHERE id = ?")
            ->execute([self::STUDENT]);
        $event = $this->event(1);

        $error = $this->assertThrows(ReliabilityException::class, fn () => $this->service->register($event, self::STUDENT));

        $this->assertSame('RELIABILITY_PAUSED', $error->errorCode);
        $this->assertSame(['pausedUntil' => '2030-01-15T10:00:00+00:00'], $error->details);
    }

    public function testUnregisteringLessThanADayBeforeTheStartCostsFivePoints(): void
    {
        $tomorrow = ['start_at' => '2030-01-11 08:00:00', 'end_at' => '2030-01-11 12:00:00'];
        $first = $this->event(1, $tomorrow);
        $second = $this->event(2, $tomorrow);
        $later = $this->event(3);
        $score = (int) $this->scalar('SELECT reliability_score FROM users WHERE id = ?', [self::STUDENT]);
        foreach ([$first, $second, $later] as $event) {
            $this->service->register($event, self::STUDENT);
        }

        $this->service->unregister($later, self::STUDENT);  // plus de 24 h avant : gratuit
        $this->service->unregister($first, self::STUDENT);  // -5
        $this->service->unregister($second, self::STUDENT); // -5 (le joker ne couvre que les absences)

        $this->assertSame($score - 10, (int) $this->scalar('SELECT reliability_score FROM users WHERE id = ?', [self::STUDENT]));
        $this->assertSame(2, (int) $this->scalar("SELECT COUNT(*) FROM attendance_events WHERE user_id = ? AND kind = 'cancelled_late'", [self::STUDENT]));
    }
}
