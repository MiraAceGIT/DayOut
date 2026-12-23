<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Clock;
use App\Core\Mail\Mailer;
use App\Model\EventRegistration\Reliability\ReliabilityException;
use App\Model\EventRegistration\Reliability\ReliabilityLevel;
use App\Model\EventRegistration\Reliability\ReliabilityService;
use LogicException;
use PDO;
use PDOStatement;
use Tests\Support\FakeMailer;
use Tests\Support\FixedClock;
use Tests\Support\SeedIds;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Score de fiabilite (D14) contre MariaDB, heure figee en 2030. Chaque test cree ses membres et ses evenements ;
 * les presences et absences sont posees en base, comme le fera le QR code (G4B-74). Annule par rollback.
 */
final class ReliabilityServiceTest extends TestCase
{
    private const NOW = '2030-01-10 10:00:00';

    private PDO $pdo;
    private FixedClock $clock;
    private FakeMailer $mailer;
    private ReliabilityService $service;
    private int $users = 0;
    private int $events = 0;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $this->clock = new FixedClock(self::NOW);
        $this->mailer = new FakeMailer();
        $container = TestContainer::create($this->pdo);
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $container->set(Mailer::class, fn (): Mailer => $this->mailer);
        $this->service = $container->get(ReliabilityService::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    /** Nouveau membre : score par defaut de la base (60). */
    private function member(): string
    {
        $number = ++$this->users;
        $id = sprintf('c7500000-0000-0000-0000-%012d', $number);
        $this->execute("INSERT INTO users (id, email, email_domain, password_hash, first_name, last_name, school_id, role,
            email_verified, email_verified_at) VALUES (?, ?, 'isep.fr', 'x', 'Membre', ?, ?, 'participant', 1, NOW())",
            [$id, "fiabilite$number@isep.fr", "Test $number", SeedIds::school(1)]);
        return $id;
    }

    /** Evenement gratuit publie ; par defaut termine (il y a $daysAgo jours), sinon a venir dans $inDays jours. */
    private function event(int $daysAgo = 3, ?int $inDays = null): string
    {
        $number = ++$this->events;
        $id = sprintf('d7500000-0000-0000-0000-%012d', $number);
        $start = $inDays === null ? "-$daysAgo days" : "+$inDays days";
        $startAt = $this->clock->now()->modify($start);
        $this->execute("INSERT INTO events (id, creator_id, title, slug, description, venue_name, city, start_at, end_at, capacity,
            is_paid, price_cents, school_restricted, status) VALUES (?, ?, ?, ?, 'Test', 'ISEP', 'Paris', ?, ?, 20, 0, 0, 0, 'published')",
            [$id, SeedIds::ORGA_EPITA, "Fiabilite $number", "fiabilite-$number", $startAt->format('Y-m-d H:i:s'),
                $startAt->modify('+3 hours')->format('Y-m-d H:i:s')]);
        return $id;
    }

    /**
     * Inscription posee en base, avec son etat de presence (registered, attended, no_show).
     * Le code d'entree change avec G4B-74 (qr_code_hash puis check_in_token) : on prend la colonne presente.
     */
    private function registration(string $eventId, string $userId, string $status = 'registered'): string
    {
        $token = $this->scalar("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
            AND table_name = 'registrations' AND column_name = 'check_in_token'") ? 'check_in_token' : 'qr_code_hash';
        $value = bin2hex(random_bytes($token === 'check_in_token' ? 16 : 32));
        $id = (string) $this->scalar('SELECT UUID()');
        $this->execute("INSERT INTO registrations (id, event_id, user_id, status, $token) VALUES (?, ?, ?, 'registered', ?)",
            [$id, $eventId, $userId, $value]);
        if ($status !== 'registered') {
            $this->execute('UPDATE registrations SET status = ? WHERE id = ?', [$status, $id]);
        }
        return $id;
    }

    /** @return list<string> */
    private function absences(string $userId, int $count): array
    {
        $ids = [];
        for ($i = $count; $i >= 1; $i--) {
            $ids[] = $this->registration($this->event($i + 1), $userId, 'no_show');
        }
        return $ids;
    }

    private function score(string $userId): int
    {
        return (int) $this->scalar('SELECT reliability_score FROM users WHERE id = ?', [$userId]);
    }

    /** @return list<array{kind: string, score_delta: string|int, note: ?string}> */
    private function journal(string $userId): array
    {
        $statement = $this->statement('SELECT kind, score_delta, note FROM attendance_events WHERE user_id = ? ORDER BY created_at, kind');
        $statement->execute([$userId]);
        /** @var list<array{kind: string, score_delta: string|int, note: ?string}> */
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<mixed> $params */
    private function execute(string $sql, array $params = []): void
    {
        $this->statement($sql)->execute($params);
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

    public function testANewMemberStartsAtSixtyAsANewcomer(): void
    {
        $member = $this->member();

        $reliability = $this->service->refresh($member)->jsonSerialize();

        $this->assertSame(['level' => 'newcomer', 'score' => 60, 'pausedUntil' => null], $reliability);
        $this->assertSame(60, $this->score($member));
        $this->assertSame([], $this->journal($member));
    }

    public function testEachPresenceAndAbsenceCountsOnceAndTheFirstAbsenceIsAJoker(): void
    {
        $member = $this->member();
        $this->registration($this->event(5), $member, 'attended');
        $this->registration($this->event(4), $member, 'no_show');
        $this->registration($this->event(3), $member, 'no_show');
        $this->registration($this->event(inDays: 2), $member);

        $first = $this->service->refresh($member)->jsonSerialize();
        $again = $this->service->refresh($member)->jsonSerialize();

        $this->assertSame(['level' => 'reliable', 'score' => 50, 'pausedUntil' => null], $first);
        $this->assertSame($first, $again, 'replaying the calculation changes nothing');
        $this->assertSame(50, $this->score($member), '60 + 5 + 0 (joker, even after a presence) - 15');
        $this->assertSame([[5, 'attended'], [0, 'no_show'], [-15, 'no_show']], array_map(
            static fn (array $line): array => [(int) $line['score_delta'], $line['kind']],
            $this->journalInEventOrder($member),
        ));
    }

    public function testTheJokerComesBackEverySchoolYear(): void
    {
        $member = $this->member();
        foreach ([220, 200, 5, 4] as $daysAgo) { // juin 2029 (annee 2028-2029), puis janvier 2030 (annee 2029-2030)
            $this->registration($this->event($daysAgo), $member, 'no_show');
        }

        $this->service->refresh($member);

        $this->assertSame(30, $this->score($member), '60 + 0 (joker 2028-2029) - 15 + 0 (joker 2029-2030) - 15');
        $this->assertSame(2, (int) $this->scalar('SELECT COUNT(*) FROM attendance_events WHERE user_id = ? AND is_joker = 1', [$member]));
    }

    public function testAnEventCancelledByItsOrganizerDoesNotCount(): void
    {
        $member = $this->member();
        $cancelled = $this->event(3);
        $this->registration($cancelled, $member, 'no_show');
        $this->execute("UPDATE events SET status = 'cancelled' WHERE id = ?", [$cancelled]);

        $this->service->refresh($member);

        $this->assertSame(60, $this->score($member));
        $this->assertSame([], $this->journal($member));
    }

    public function testFallingUnderThirtyPausesFreeRegistrationsForSevenDaysAndReleasesTheUpcomingOnes(): void
    {
        $member = $this->member();
        $upcoming = $this->event(inDays: 2);
        $this->registration($upcoming, $member);
        $this->absences($member, 4); // 60, joker, 45, 30, 15

        $reliability = $this->service->refresh($member)->jsonSerialize();

        $this->assertSame(['level' => 'paused', 'score' => 15, 'pausedUntil' => '2030-01-17T10:00:00+00:00'], $reliability);
        $this->assertSame(15, $this->score($member));
        $this->assertSame('cancelled', $this->scalar('SELECT status FROM registrations WHERE event_id = ? AND user_id = ?', [$upcoming, $member]));
        $this->assertSame(0, (int) $this->scalar('SELECT registered_count FROM events WHERE id = ?', [$upcoming]), 'seat given back');
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('Tes inscriptions gratuites sont suspendues', $this->mailer->sent[0]['subject']);
        $this->assertStringContains('jeudi 17 janvier 2030', $this->mailer->sent[0]['body']);
        $this->assertStringContains('- Fiabilite 1', $this->mailer->sent[0]['body']);

        $this->service->refresh($member);
        $this->assertCount(1, $this->mailer->sent, 'one mail per pause');
    }

    public function testAtTheEndOfThePauseTheScoreGoesBackToFortyFive(): void
    {
        $member = $this->member();
        $this->execute("UPDATE users SET reliability_score = 15, reliability_paused_until = '2030-01-10 09:59:59' WHERE id = ?", [$member]);

        $reliability = $this->service->refresh($member)->jsonSerialize();

        $this->assertSame(['level' => 'irregular', 'score' => 45, 'pausedUntil' => null], $reliability);
        $this->assertSame(45, $this->score($member));
        $this->assertSame([['kind' => 'pause_ended', 'score_delta' => 30, 'note' => 'Fin de pause']], array_map(
            static fn (array $line): array => ['kind' => $line['kind'], 'score_delta' => (int) $line['score_delta'], 'note' => $line['note']],
            $this->journal($member),
        ));
    }

    public function testDuringAPauseNoFreeRegistrationIsAllowedButThereIsNoLimitOtherwise(): void
    {
        $paused = $this->member();
        $this->execute("UPDATE users SET reliability_score = 15, reliability_paused_until = '2030-01-15 10:00:00' WHERE id = ?", [$paused]);
        $error = $this->assertThrows(ReliabilityException::class, fn () => $this->service->assertCanRegister($paused));
        $this->assertSame('RELIABILITY_PAUSED', $error->errorCode);
        $this->assertSame(['pausedUntil' => '2030-01-15T10:00:00+00:00'], $error->details);

        $newcomer = $this->member();
        foreach (range(1, 12) as $days) {
            $this->registration($this->event(inDays: $days), $newcomer);
        }
        $this->service->assertCanRegister($newcomer); // 12 inscriptions a venir : toujours autorise
        $this->assertSame(12, (int) $this->scalar("SELECT COUNT(*) FROM registrations WHERE user_id = ? AND status = 'registered'", [$newcomer]));
    }

    public function testALateCancellationAlwaysCostsFivePointsOnce(): void
    {
        $member = $this->member();
        $first = $this->event(inDays: 1);
        $second = $this->event(inDays: 1);

        $this->service->recordLateCancellation($member, $first);
        $this->assertSame(55, $this->score($member), 'the joker only covers absences');
        $this->service->recordLateCancellation($member, $second);
        $this->service->recordLateCancellation($member, $second);

        $this->assertSame(50, $this->score($member), 'a second late cancellation of the same event costs nothing more');
        $this->assertCount(2, $this->journal($member));
    }

    public function testAnAdminCorrectionGivesBackTwentyPointsOnceAndLiftsThePause(): void
    {
        $member = $this->member();
        $absences = $this->absences($member, 4);
        $this->service->refresh($member);
        $this->assertSame(15, $this->score($member));

        $reliability = $this->service->correctAbsence($member, $absences[3], 'Certificat montre a l admin', SeedIds::ADMIN)->jsonSerialize();

        $this->assertSame(35, $reliability['score'], '-15 given back, +5 of a presence');
        $this->assertSame('irregular', $reliability['level']);
        $this->assertSame(null, $reliability['pausedUntil'], 'back to 30 or more: the pause is lifted');
        $this->assertSame('attended', $this->scalar('SELECT status FROM registrations WHERE id = ?', [$absences[3]]));
        $this->assertSame(SeedIds::ADMIN, $this->scalar("SELECT reviewed_by FROM absence_corrections WHERE registration_id = ? AND status = 'accepted'", [$absences[3]]));
        $corrected = array_values(array_filter($reliability['absences'], static fn ($absence): bool => $absence->registrationId === $absences[3]));
        $this->assertSame('Certificat montre a l admin', $corrected[0]->correctionReason);
        $this->assertCount(4, $reliability['absences']);

        $error = $this->assertThrows(ReliabilityException::class,
            fn () => $this->service->correctAbsence($member, $absences[3], 'Encore', SeedIds::ADMIN));
        $this->assertSame('ABSENCE_ALREADY_CORRECTED', $error->errorCode);
        $this->service->refresh($member);
        $this->assertSame(35, $this->score($member), 'the corrected absence is not counted again as a presence');

        $joker = $this->service->correctAbsence($member, $absences[0], 'Joker', SeedIds::ADMIN)->jsonSerialize();
        $this->assertSame(40, $joker['score'], 'an absence covered by the joker gives only the presence');

        $this->registration($this->event(1), $member, 'no_show');
        $this->service->refresh($member);
        $this->assertSame(40, $this->score($member), 'the corrected absence gave its joker back');
    }

    public function testCorrectingSomethingThatIsNotAnAbsenceIsRefused(): void
    {
        $member = $this->member();
        $present = $this->registration($this->event(3), $member, 'attended');

        $error = $this->assertThrows(ReliabilityException::class,
            fn () => $this->service->correctAbsence($member, $present, 'Erreur', SeedIds::ADMIN));
        $this->assertSame('ABSENCE_NOT_FOUND', $error->errorCode);
    }

    public function testLevelsAndScoresOfSeveralMembersAreReadWithoutRecalculating(): void
    {
        $newcomer = $this->member();
        $exemplary = $this->member();
        $this->execute('UPDATE users SET reliability_score = 80 WHERE id = ?', [$exemplary]);
        foreach ([5, 4, 3] as $daysAgo) {
            $this->registration($this->event($daysAgo), $exemplary, 'attended');
        }
        $this->service->refresh($exemplary); // 80 + 5 + 5 + 5

        $this->registration($this->event(2), $newcomer, 'no_show'); // pas encore recalcule : ignore

        $this->assertSame([
            $newcomer  => ['level' => ReliabilityLevel::Newcomer, 'score' => 60],
            $exemplary => ['level' => ReliabilityLevel::Exemplary, 'score' => 95],
        ], $this->service->levelsAndScoresOf([$newcomer, $exemplary]));
    }

    /** @return list<array{kind: string, score_delta: string|int, note: ?string}> */
    private function journalInEventOrder(string $userId): array
    {
        $statement = $this->statement('SELECT a.kind, a.score_delta, a.note FROM attendance_events a JOIN events e ON e.id = a.event_id
            WHERE a.user_id = ? ORDER BY e.end_at');
        $statement->execute([$userId]);
        /** @var list<array{kind: string, score_delta: string|int, note: ?string}> */
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
