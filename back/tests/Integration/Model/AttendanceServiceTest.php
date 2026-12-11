<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Controller\EventController;
use App\Core\Clock;
use App\Core\Http\RequireAuth;
use App\Core\Request;
use App\Model\Event\EventException;
use App\Model\EventRegistration\Attendance\AttendanceClosureService;
use App\Model\EventRegistration\Attendance\CheckInCreateDto;
use App\Model\EventRegistration\Attendance\CheckInException;
use App\Model\EventRegistration\Attendance\CheckInService;
use App\Model\EventRegistration\EventRegistrationService;
use LogicException;
use PDO;
use PDOStatement;
use Tests\Support\FixedClock;
use Tests\Support\RacingPdo;
use Tests\Support\SeedIds;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Controle des entrees et cloture des presences contre MariaDB, heure figee le jour d'un evenement de 2030.
 * Chaque test cree ses evenements et inscriptions, puis est annule par rollback.
 */
final class AttendanceServiceTest extends TestCase
{
    /** Le 12/01/2030 a 18 h 30 UTC : l'evenement de test (18 h - 22 h UTC) a commence. */
    private const NOW = '2030-01-12 18:30:00';
    private const CREATOR = SeedIds::ORGA_EPITA;
    private const STUDENT = SeedIds::YOVANNE;
    /** Evenement deja termine a NOW. */
    private const MORNING = ['start_at' => '2030-01-12 08:00:00', 'end_at' => '2030-01-12 12:00:00'];

    private RacingPdo $pdo;
    private FixedClock $clock;
    private CheckInService $checkIns;
    private AttendanceClosureService $closure;
    private EventRegistrationService $registrations;
    private EventController $events;

    public function setUp(): void
    {
        $config = TestDatabase::config();
        $this->pdo = new RacingPdo(
            "mysql:host={$config->dbHost};port={$config->dbPort};dbname={$config->dbName};charset=utf8mb4",
            $config->dbUser,
            $config->dbPassword,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false],
        );
        $this->pdo->exec("SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO'");
        $this->pdo->beginTransaction();

        $this->clock = new FixedClock(self::NOW);
        $container = TestContainer::create($this->pdo);
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $this->checkIns = $container->get(CheckInService::class);
        $this->closure = $container->get(AttendanceClosureService::class);
        $this->registrations = $container->get(EventRegistrationService::class);
        $this->events = $container->get(EventController::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    private static function eventId(int $number): string
    {
        return sprintf('d5500000-0000-0000-0000-%012d', $number);
    }

    /** @param array<string, mixed> $columns */
    private function event(int $number, array $columns = []): string
    {
        $id = self::eventId($number);
        $row = ['id' => $id] + $columns + [
            'creator_id' => self::CREATOR, 'title' => "Test presence $number", 'slug' => "test-presence-$number",
            'description' => 'Test', 'start_at' => '2030-01-12 18:00:00', 'end_at' => '2030-01-12 22:00:00',
            'capacity' => 20, 'status' => 'published',
        ];
        $placeholders = implode(', ', array_fill(0, count($row), '?'));
        $this->statement('INSERT INTO events (' . implode(', ', array_keys($row)) . ") VALUES ($placeholders)")
            ->execute(array_values($row));
        return $id;
    }

    /** Pose directement en base : l'evenement a deja commence, le service d'inscription refuserait. */
    private function register(string $eventId, string $userId, string $status = 'registered'): string
    {
        $token = bin2hex(random_bytes(16));
        $this->statement('INSERT INTO registrations (id, event_id, user_id, status, check_in_token) VALUES (UUID(), ?, ?, ?, ?)')
            ->execute([$eventId, $userId, $status, $token]);
        return $token;
    }

    private function statusOf(string $eventId, string $userId): string
    {
        $statement = $this->statement('SELECT status FROM registrations WHERE event_id = ? AND user_id = ?');
        $statement->execute([$eventId, $userId]);
        return (string) $statement->fetchColumn();
    }

    private function registeredCount(string $eventId): int
    {
        $statement = $this->statement('SELECT registered_count FROM events WHERE id = ?');
        $statement->execute([$eventId]);
        return (int) $statement->fetchColumn();
    }

    private function statement(string $sql): PDOStatement
    {
        return $this->pdo->prepare($sql) ?: throw new LogicException("Cannot prepare: $sql");
    }

    private function checkIn(string $eventId, string $token, string $userId = self::CREATOR): mixed
    {
        return $this->checkIns->checkIn($eventId, CheckInCreateDto::fromArray(['token' => $token]), $userId);
    }

    private function refusedWith(string $code, callable $checkIn): CheckInException
    {
        $e = $this->assertThrows(CheckInException::class, $checkIn);
        $this->assertSame($code, $e->errorCode);
        return $e;
    }

    public function testAValidCodeChecksTheParticipantInWithNameAndSchool(): void
    {
        $event = $this->event(1);
        $token = $this->register($event, self::STUDENT);

        $checkIn = $this->checkIn($event, $token);

        $this->assertSame(['2030-01-12T18:30:00+00:00', 'Yovanne', 'ISEP'],
            [$checkIn->checkedInAt, $checkIn->participant->firstName, $checkIn->participant->school]);
        $this->assertSame('attended', $this->statusOf($event, self::STUDENT));
        $statement = $this->statement('SELECT checked_in_at FROM registrations WHERE id = ?');
        $statement->execute([$checkIn->registrationId]);
        $this->assertSame('2030-01-12 18:30:00', $statement->fetchColumn());
    }

    public function testACodeIsValidatedOnlyOnceAndTheSecondScanSaysWhoAndWhen(): void
    {
        $event = $this->event(1);
        $token = $this->register($event, self::STUDENT);
        $this->checkIn($event, $token);
        $this->clock->advance('PT10M');

        $e = $this->refusedWith('ALREADY_CHECKED_IN', fn () => $this->checkIn($event, $token));

        $this->assertSame(['2030-01-12T18:30:00+00:00', 'Yovanne'],
            [$e->details['checkIn']->checkedInAt, $e->details['checkIn']->participant->firstName]);
    }

    public function testTwoSimultaneousScansOfTheSameCodeValidateItOnce(): void
    {
        $event = $this->event(1);
        $token = $this->register($event, self::STUDENT);
        // L'autre telephone valide le code entre notre lecture et notre ecriture.
        $this->pdo->beforeNextUpdate = "UPDATE registrations SET status = 'attended', checked_in_at = '2030-01-12 18:29:59'"
            . " WHERE check_in_token = '$token'";

        $e = $this->refusedWith('ALREADY_CHECKED_IN', fn () => $this->checkIn($event, $token));

        $this->assertSame('2030-01-12T18:29:59+00:00', $e->details['checkIn']->checkedInAt);
    }

    public function testATamperedUnknownOrOtherEventCodeIsRefusedTheSameWay(): void
    {
        $event = $this->event(1);
        $other = $this->event(2);
        $token = $this->register($event, self::STUDENT);
        $otherToken = $this->register($other, SeedIds::user(7));
        $cancelledToken = $this->register($event, SeedIds::user(8), 'cancelled');
        $tampered = substr($token, 0, -1) . ($token[-1] === '0' ? '1' : '0');

        foreach ([$tampered, str_repeat('0', 32), $otherToken, $cancelledToken] as $code) {
            $this->refusedWith('CHECK_IN_TOKEN_INVALID', fn () => $this->checkIn($event, $code));
        }
        $this->assertSame(['registered', 'registered'], [$this->statusOf($event, self::STUDENT), $this->statusOf($other, SeedIds::user(7))]);
    }

    public function testOnlyTheCreatorCanCheckInNotAnotherCreatorNorAnAdmin(): void
    {
        $event = $this->event(1);
        $token = $this->register($event, self::STUDENT);

        foreach ([SeedIds::BDE_ISEP, SeedIds::ADMIN, self::STUDENT] as $user) {
            $this->refusedWith('CHECK_IN_FORBIDDEN', fn () => $this->checkIn($event, $token, $user));
        }
        $this->assertSame('registered', $this->statusOf($event, self::STUDENT));
    }

    public function testCheckInIsOnlyOpenOnTheDayOfTheEventUntilItEnds(): void
    {
        $tomorrow = $this->event(1, ['start_at' => '2030-01-13 18:00:00', 'end_at' => '2030-01-13 22:00:00']);
        $ended = $this->event(2, ['end_at' => '2030-01-12 18:00:00'] + self::MORNING);
        $laterToday = $this->event(3, ['start_at' => '2030-01-12 21:00:00', 'end_at' => '2030-01-12 23:00:00']);

        $this->refusedWith('CHECK_IN_NOT_OPEN', fn () => $this->checkIn($tomorrow, $this->register($tomorrow, self::STUDENT)));
        $this->refusedWith('CHECK_IN_NOT_OPEN', fn () => $this->checkIn($ended, $this->register($ended, self::STUDENT)));
        $this->checkIn($laterToday, $this->register($laterToday, self::STUDENT));
        $this->assertSame('attended', $this->statusOf($laterToday, self::STUDENT));
    }

    public function testACancelledOrUnpublishedEventCannotBeCheckedIn(): void
    {
        $cancelled = $this->event(1);
        $token = $this->register($cancelled, self::STUDENT);
        $this->statement("UPDATE events SET status = 'cancelled' WHERE id = ?")->execute([$cancelled]);

        $e = $this->assertThrows(EventException::class, fn () => $this->checkIn($cancelled, $token));
        $this->assertSame('EVENT_NOT_FOUND', $e->errorCode);
    }

    public function testClosingMarksUnscannedRegistrantsOfEndedEventsAbsentOnly(): void
    {
        $ended = $this->event(1, self::MORNING);
        $ongoing = $this->event(2);
        $cancelledEvent = $this->event(3, self::MORNING);
        $this->register($ended, self::STUDENT);
        $this->register($ended, SeedIds::user(7), 'attended');
        $this->register($ended, SeedIds::user(8), 'cancelled');
        $this->register($ongoing, self::STUDENT);
        $this->register($cancelledEvent, self::STUDENT);
        $this->statement("UPDATE events SET status = 'cancelled' WHERE id = ?")->execute([$cancelledEvent]);
        $countBefore = $this->registeredCount($ended);

        $this->assertTrue($this->closure->closeEndedEvents() >= 1, 'at least the test registration');

        $this->assertSame(['no_show', 'attended', 'cancelled'], [
            $this->statusOf($ended, self::STUDENT), $this->statusOf($ended, SeedIds::user(7)), $this->statusOf($ended, SeedIds::user(8)),
        ]);
        $this->assertSame(['registered', 'registered'], [$this->statusOf($ongoing, self::STUDENT), $this->statusOf($cancelledEvent, self::STUDENT)]);
        $this->assertSame($countBefore, $this->registeredCount($ended), 'an absence still holds its seat');
        $this->assertSame(0, $this->closure->closeEndedEvents(), 'idempotent');
    }

    public function testAfterClosingAnAbsentCodeCannotBeCheckedIn(): void
    {
        $event = $this->event(1);
        $token = $this->register($event, self::STUDENT);
        $this->clock->advance('PT4H');
        $this->closure->closeEndedEvents();

        $this->refusedWith('CHECK_IN_NOT_OPEN', fn () => $this->checkIn($event, $token));
        $this->assertSame('no_show', $this->statusOf($event, self::STUDENT));
    }

    public function testRegisteringClosesEndedEventsFirst(): void
    {
        $ended = $this->event(1, self::MORNING);
        $upcoming = $this->event(2, ['start_at' => '2030-01-20 18:00:00', 'end_at' => '2030-01-20 22:00:00']);
        $this->register($ended, self::STUDENT);

        $this->registrations->register($upcoming, self::STUDENT);

        $this->assertSame(['no_show', 'registered'], [$this->statusOf($ended, self::STUDENT), $this->statusOf($upcoming, self::STUDENT)]);
    }

    public function testOpeningMyRegistrationsOrMyEventsClosesEndedEventsFirst(): void
    {
        $seenByStudent = $this->event(1, self::MORNING);
        $this->register($seenByStudent, self::STUDENT);
        $this->registrations->findUpcoming(self::STUDENT);
        $this->assertSame('no_show', $this->statusOf($seenByStudent, self::STUDENT), 'GET /me/registrations');

        $seenByCreator = $this->event(2, self::MORNING);
        $this->register($seenByCreator, self::STUDENT);
        $this->events->findMine(new Request('GET', '/events/mine', attributes: [RequireAuth::USER_ID => self::CREATOR]));
        $this->assertSame('no_show', $this->statusOf($seenByCreator, self::STUDENT), 'GET /events/mine');
    }
}
