<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use App\Core\Orm\Connection;
use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;
use App\Shared\Uuid7;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;

/**
 * Journal du score (attendance_events) et donnees qu'il croise : score de users, inscriptions, corrections.
 * Tout passe par le QueryBuilder, sauf le verrou SELECT ... FOR UPDATE qu'il ne sait pas ecrire.
 */
final class ReliabilityDao extends Dao
{
    protected const TABLE = 'attendance_events';

    protected const COLUMNS = ['id', 'user_id', 'event_id', 'kind', 'score_delta', 'is_joker', 'note', 'created_at'];

    protected const FILLABLE = ['user_id', 'event_id', 'kind', 'score_delta', 'is_joker', 'note', 'created_at'];

    private const DUPLICATE_KEY = 1062;

    /** Evenements passes (niveau Nouveau) : une seule ligne presence ou absence par evenement. */
    private const PAST_KINDS = ['attended', 'no_show'];

    public function __construct(private readonly Connection $db)
    {
        parent::__construct($db);
    }

    /** Verrouille la ligne du membre jusqu'a la fin de la transaction : un seul calcul ou une seule inscription a la fois. */
    public function lockAccount(string $userId): ?ReliabilityAccount
    {
        return self::account($this->db->select(
            'SELECT reliability_score, reliability_paused_until FROM users WHERE id = ? FOR UPDATE',
            [$userId],
        )[0] ?? null);
    }

    public function findAccount(string $userId): ?ReliabilityAccount
    {
        return self::account($this->db->table('users')
            ->select('reliability_score', 'reliability_paused_until')
            ->where('id', $userId)
            ->first());
    }

    public function saveAccount(string $userId, int $score, ?DateTimeImmutable $pausedUntil): void
    {
        $this->db->table('users')
            ->where('id', $userId)
            ->update(['reliability_score' => $score, 'reliability_paused_until' => $pausedUntil]);
    }

    /** Le membre a-t-il deja utilise son joker sur une absence a un evenement fini dans cette periode ? */
    public function hasJokerBetween(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        return $this->db->table('attendance_events AS a')
            ->join('events AS e', 'e.id', '=', 'a.event_id')
            ->where('a.user_id', $userId)
            ->where('a.is_joker', 1)
            ->where('e.end_at', '>=', $from)
            ->where('e.end_at', '<', $to)
            ->exists();
    }

    /** Une absence corrigee rend son joker : il reste disponible pour une autre absence de la meme annee. */
    public function returnJoker(string $userId, string $eventId): void
    {
        $this->table()
            ->where('user_id', $userId)
            ->where('event_id', $eventId)
            ->where('kind', AttendanceEventKind::NoShow->value)
            ->update(['is_joker' => 0]);
    }

    public function countPastEvents(string $userId): int
    {
        return $this->query()->where('user_id', $userId)->whereIn('kind', self::PAST_KINDS)->count();
    }

    /**
     * Presences et absences relevees sur des evenements gratuits et pas annules, pas encore dans le journal, de la
     * plus ancienne a la plus recente. Une absence corrigee (passee en attended) a deja ses lignes : elle n'y est pas.
     *
     * @return list<array{event_id: string, status: string, end_at: string}>
     */
    public function findUncountedAttendances(string $userId): array
    {
        /** @var list<array{event_id: string, status: string, end_at: string}> */
        return $this->db->table('registrations AS r')
            ->select('r.event_id', 'r.status', 'e.end_at')
            ->join('events AS e', 'e.id', '=', 'r.event_id')
            ->where('r.user_id', $userId)
            ->whereIn('r.status', ['attended', 'no_show'])
            ->where('e.is_paid', 0)
            ->where('e.status', '<>', 'cancelled')
            ->whereRaw("NOT EXISTS (SELECT 1 FROM attendance_events a WHERE a.user_id = r.user_id AND a.event_id = r.event_id
                AND a.kind IN ('attended', 'no_show', 'corrected'))")
            ->orderBy('e.end_at')
            ->orderBy('e.id')
            ->get();
    }

    /** @return bool false si la ligne existait deja (cle unique user, evenement, type) : rien n'est compte deux fois */
    public function add(string $userId, ?string $eventId, AttendanceEventKind $kind, int $delta, ?string $note,
        DateTimeImmutable $at, bool $joker = false): bool
    {
        try {
            $this->create([
                'user_id' => $userId, 'event_id' => $eventId, 'kind' => $kind->value,
                'score_delta' => $delta, 'is_joker' => $joker ? 1 : 0, 'note' => $note, 'created_at' => $at,
            ]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE_KEY) {
                return false;
            }
            throw $e;
        }
        return true;
    }

    /**
     * Debut de pause : les inscriptions gratuites a venir sont annulees (places rendues par les triggers).
     * Ce n'est pas une desinscription du membre : rien dans le journal.
     *
     * @return list<string> titres des evenements liberes, pour le mail
     */
    public function releaseUpcomingFree(string $userId, DateTimeImmutable $now): array
    {
        $rows = $this->db->table('registrations AS r')
            ->select('r.id', 'e.title')
            ->join('events AS e', 'e.id', '=', 'r.event_id')
            ->where('r.user_id', $userId)
            ->where('r.status', 'registered')
            ->where('e.is_paid', 0)
            ->where('e.start_at', '>', $now)
            ->orderBy('e.start_at')
            ->orderBy('e.id')
            ->get();
        foreach ($rows as $row) {
            $this->db->table('registrations')
                ->where('id', $row['id'])
                ->where('status', 'registered')
                ->update(['status' => 'cancelled', 'cancelled_at' => $now]);
        }
        return array_values(array_map(static fn (array $row): string => (string) $row['title'], $rows));
    }

    /**
     * Absences du membre, la plus recente d'abord, avec leur correction eventuelle.
     *
     * @return list<array<string, mixed>>
     */
    public function findAbsences(string $userId): array
    {
        return array_values($this->absences($userId)->orderByDesc('e.start_at')->orderBy('e.id')->get());
    }

    /** @return array<string, mixed>|null */
    public function findAbsence(string $userId, string $registrationId): ?array
    {
        return $this->absences($userId)->where('r.id', $registrationId)->first();
    }

    /** Correction acceptee d'emblee (aucun justificatif stocke) ; false si l'inscription en a deja une. */
    public function addCorrection(string $registrationId, string $reason, string $adminId, DateTimeImmutable $at): bool
    {
        try {
            $this->db->table('absence_corrections')->insert([
                'id' => Uuid7::generate(), 'registration_id' => $registrationId, 'reason' => $reason, 'status' => 'accepted',
                'reviewed_by' => $adminId, 'reviewed_at' => $at, 'created_at' => $at,
            ]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE_KEY) {
                return false;
            }
            throw $e;
        }
        $this->db->table('registrations')
            ->where('id', $registrationId)
            ->where('status', 'no_show')
            ->update(['status' => 'attended']);
        return true;
    }

    /**
     * Score et nombre d'evenements passes de plusieurs membres, sans recalcul.
     *
     * @param list<string> $userIds
     * @return array<string, array{score: int, pastEvents: int}>
     */
    public function findScores(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $scores = [];
        $rows = $this->db->table('users AS u')
            ->select('u.id', 'u.reliability_score')
            ->selectRaw("(SELECT COUNT(*) FROM attendance_events a WHERE a.user_id = u.id AND a.kind IN ('attended', 'no_show'))
                AS past_events")
            ->whereIn('u.id', $userIds)
            ->get();
        foreach ($rows as $row) {
            $scores[(string) $row['id']] = ['score' => (int) $row['reliability_score'], 'pastEvents' => (int) $row['past_events']];
        }
        return $scores;
    }

    /**
     * Absences du membre (lignes no_show du journal) avec leur inscription, leur evenement et leur correction acceptee.
     * La correction n'est lue que si elle est acceptee : les CASE gardent l'absence meme avec une autre correction.
     */
    private function absences(string $userId): QueryBuilder
    {
        return $this->db->table('attendance_events AS a')
            ->select('r.id AS registration_id', 'e.id AS event_id', 'e.title AS event_title', 'e.start_at AS event_start_at',
                'a.score_delta')
            ->selectRaw("CASE WHEN c.status = 'accepted' THEN c.id END AS correction_id")
            ->selectRaw("CASE WHEN c.status = 'accepted' THEN c.reason END AS correction_reason")
            ->selectRaw("CASE WHEN c.status = 'accepted' THEN c.reviewed_at END AS corrected_at")
            ->join('events AS e', 'e.id', '=', 'a.event_id')
            ->join('registrations AS r', 'r.event_id', '=', 'a.event_id')
            ->leftJoin('absence_corrections AS c', 'c.registration_id', '=', 'r.id')
            ->whereRaw('r.user_id = a.user_id')
            ->where('a.user_id', $userId)
            ->where('a.kind', AttendanceEventKind::NoShow->value);
    }

    /** @param array<string, mixed>|null $row */
    private static function account(?array $row): ?ReliabilityAccount
    {
        if ($row === null) {
            return null;
        }
        $until = $row['reliability_paused_until'];
        return new ReliabilityAccount(
            (int) $row['reliability_score'],
            $until === null ? null : new DateTimeImmutable((string) $until, new DateTimeZone('UTC')),
        );
    }
}
