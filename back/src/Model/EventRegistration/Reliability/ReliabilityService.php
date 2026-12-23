<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\Log;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Model\User\UserService;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Score de fiabilite (D14). Pas de tache planifiee : le score est recalcule a la demande (inscription, affichage du
 * niveau, fiche admin). Le recalcul est rejouable : une presence ou une absence n'est jamais comptee deux fois.
 */
final class ReliabilityService
{
    public function __construct(
        private readonly ReliabilityDao $reliability,
        private readonly Connection $connection,
        private readonly Clock $clock,
        private readonly UserService $users,
        private readonly Mailer $mailer,
        private readonly Config $config,
    ) {
    }

    /**
     * Compte les nouvelles presences et absences, termine ou commence une pause, puis donne le niveau du membre.
     * G4B-74 : une fois le QR code merge, appeler d'abord AttendanceClosureService::closeEndedEvents() ici.
     */
    public function refresh(string $userId): MyReliabilityDto
    {
        $now = $this->clock->now();
        $pause = $this->connection->transaction(fn (): ?StartedPause => $this->settle($userId, $now));
        $this->notifyPause($userId, $pause);

        return $this->myReliability($userId, $now);
    }

    /**
     * Derniere verification avant d'inscrire le membre a un evenement gratuit, dans la transaction de l'inscription :
     * un membre suspendu (score sous 30) ne s'inscrit pas. Pas de limite d'inscriptions par niveau.
     */
    public function assertCanRegister(string $userId): void
    {
        $now = $this->clock->now();
        $account = $this->reliability->lockAccount($userId) ?? throw ReliabilityException::userNotFound($userId);
        if ($account->isPausedAt($now)) {
            throw ReliabilityException::paused($account->pausedUntil);
        }
        $level = ReliabilityDomainService::level($account->score, $this->reliability->countPastEvents($userId));
        if ($level === ReliabilityLevel::Paused) {
            throw ReliabilityException::paused(null);
        }
    }

    /** Desinscription d'un evenement gratuit moins de 24 h avant son debut : -5 (le joker ne couvre que les absences). */
    public function recordLateCancellation(string $userId, string $eventId): void
    {
        $now = $this->clock->now();
        $pause = $this->connection->transaction(function () use ($userId, $eventId, $now): ?StartedPause {
            $account = $this->reliability->lockAccount($userId) ?? throw ReliabilityException::userNotFound($userId);
            $score = $this->record($userId, $eventId, AttendanceEventKind::CancelledLate, $account->score,
                ReliabilityDomainService::delta(AttendanceEventKind::CancelledLate), $now, null);

            return $this->save($userId, $account, $score, $account->pausedUntil, $now);
        });
        $this->notifyPause($userId, $pause);
    }

    /** Fiche du back-office, apres recalcul. */
    public function adminView(string $userId): AdminReliabilityDto
    {
        $now = $this->clock->now();
        $pause = $this->connection->transaction(fn (): ?StartedPause => $this->settle($userId, $now));
        $this->notifyPause($userId, $pause);

        return $this->adminReliability($userId, $now);
    }

    /**
     * Un admin corrige une absence (justifiee aupres de lui, rien n'est stocke) : l'inscription passe en presence et
     * le membre recupere les points perdus plus ceux d'une presence. S'il repasse a 30 ou plus, sa pause est levee.
     * Si l'absence avait pris le joker, il le recupere pour une autre absence de la meme annee scolaire.
     */
    public function correctAbsence(string $userId, string $registrationId, string $reason, string $adminId): AdminReliabilityDto
    {
        $this->adminView($userId); // absences du membre a jour avant de corriger
        $now = $this->clock->now();
        $points = $this->connection->transaction(function () use ($userId, $registrationId, $reason, $adminId, $now): int {
            $account = $this->reliability->lockAccount($userId) ?? throw ReliabilityException::userNotFound($userId);
            $absence = $this->reliability->findAbsence($userId, $registrationId) ?? throw ReliabilityException::absenceNotFound($registrationId);
            if ($absence['correction_id'] !== null || !$this->reliability->addCorrection($registrationId, $reason, $adminId, $now)) {
                throw ReliabilityException::alreadyCorrected($registrationId);
            }
            $score = $this->record($userId, (string) $absence['event_id'], AttendanceEventKind::Corrected, $account->score,
                ReliabilityDomainService::correctionDelta((int) $absence['score_delta']), $now, 'Absence corrigee par un admin');
            $this->reliability->returnJoker($userId, (string) $absence['event_id']);
            // Repasse a 30 ou plus : la pause est levee (les inscriptions liberees ne reviennent pas).
            $this->save($userId, $account, $score, ReliabilityDomainService::isPauseScore($score) ? $account->pausedUntil : null, $now);

            return $score - $account->score;
        });
        Log::audit('reliability.correction', 'registration', $registrationId, 'success',
            ['admin_id' => $adminId, 'user_id' => $userId, 'points' => $points]);

        return $this->adminReliability($userId, $now);
    }

    /**
     * Niveau et score de plusieurs membres d'apres leur score enregistre, sans recalcul (suivi des inscrits, D5) :
     * le recalcul se fait quand le membre s'inscrit ou ouvre son profil.
     *
     * @param list<string> $userIds
     * @return array<string, array{level: ReliabilityLevel, score: int}>
     */
    public function levelsAndScoresOf(array $userIds): array
    {
        return array_map(
            static fn (array $row): array => [
                'level' => ReliabilityDomainService::level($row['score'], $row['pastEvents']),
                'score' => $row['score'],
            ],
            $this->reliability->findScores($userIds),
        );
    }

    /** Dans une transaction : fin de pause, nouvelles presences et absences, debut de pause. */
    private function settle(string $userId, DateTimeImmutable $now): ?StartedPause
    {
        $account = $this->reliability->lockAccount($userId) ?? throw ReliabilityException::userNotFound($userId);
        $score = $account->score;
        $pausedUntil = $account->pausedUntil;
        if ($pausedUntil !== null && $pausedUntil <= $now) {
            $this->reliability->add($userId, null, AttendanceEventKind::PauseEnded,
                ReliabilityRules::SCORE_AFTER_PAUSE - $score, 'Fin de pause', $now);
            $score = ReliabilityRules::SCORE_AFTER_PAUSE;
            $pausedUntil = null;
        }

        foreach ($this->reliability->findUncountedAttendances($userId) as $attendance) {
            $kind = AttendanceEventKind::from($attendance['status']);
            $joker = $kind === AttendanceEventKind::NoShow && $this->jokerAvailable($userId, $attendance['end_at']);
            $score = $this->record($userId, $attendance['event_id'], $kind, $score,
                ReliabilityDomainService::delta($kind, $joker), $now, $joker ? 'Joker de l\'annee scolaire' : null, $joker);
        }

        return $this->save($userId, $account, $score, $pausedUntil, $now);
    }

    /** Joker : pas encore utilise sur une absence de la meme annee scolaire que cet evenement (fini le $endAt, UTC). */
    private function jokerAvailable(string $userId, string $endAt): bool
    {
        [$from, $to] = ReliabilityDomainService::schoolYear(new DateTimeImmutable($endAt, new DateTimeZone('UTC')));

        return !$this->reliability->hasJokerBetween($userId, $from, $to);
    }

    /** Ajoute une ligne au journal (points reellement gagnes ou perdus) et renvoie le nouveau score. */
    private function record(string $userId, string $eventId, AttendanceEventKind $kind, int $score, int $delta,
        DateTimeImmutable $now, ?string $note, bool $joker = false): int
    {
        $next = ReliabilityDomainService::apply($score, $delta);

        return $this->reliability->add($userId, $eventId, $kind, $next - $score, $note, $now, $joker) ? $next : $score;
    }

    /** Enregistre le score ; sous 30 sans pause en cours, la pause commence et libere les inscriptions gratuites a venir. */
    private function save(string $userId, ReliabilityAccount $before, int $score, ?DateTimeImmutable $pausedUntil,
        DateTimeImmutable $now): ?StartedPause
    {
        $started = null;
        if ($pausedUntil === null && ReliabilityDomainService::isPauseScore($score)) {
            $pausedUntil = ReliabilityDomainService::pausedUntil($now);
            $started = new StartedPause($pausedUntil, $this->reliability->releaseUpcomingFree($userId, $now));
        }
        if ($score !== $before->score || $pausedUntil != $before->pausedUntil) {
            $this->reliability->saveAccount($userId, $score, $pausedUntil);
        }
        if ($started !== null) {
            Log::audit('reliability.pause', 'user', $userId, 'success',
                ['until' => $started->until->format(DateTimeInterface::ATOM), 'released' => count($started->releasedEvents)]);
        }

        return $started;
    }

    private function myReliability(string $userId, DateTimeImmutable $now): MyReliabilityDto
    {
        $account = $this->reliability->findAccount($userId) ?? throw ReliabilityException::userNotFound($userId);
        $level = ReliabilityDomainService::level($account->score, $this->reliability->countPastEvents($userId));

        return new MyReliabilityDto($level, $account->score,
            $account->isPausedAt($now) ? $account->pausedUntil?->format(DateTimeInterface::ATOM) : null);
    }

    private function adminReliability(string $userId, DateTimeImmutable $now): AdminReliabilityDto
    {
        $account = $this->reliability->findAccount($userId) ?? throw ReliabilityException::userNotFound($userId);

        return new AdminReliabilityDto(
            $account->score,
            ReliabilityDomainService::level($account->score, $this->reliability->countPastEvents($userId)),
            $account->isPausedAt($now) ? $account->pausedUntil?->format(DateTimeInterface::ATOM) : null,
            array_map(AbsenceDto::fromRow(...), $this->reliability->findAbsences($userId)),
        );
    }

    /** Le mail ne doit jamais faire echouer le recalcul : l'erreur est journalisee. */
    private function notifyPause(string $userId, ?StartedPause $pause): void
    {
        if ($pause === null) {
            return;
        }
        try {
            $user = $this->users->findContact($userId);
            if ($user !== null) {
                $this->mailer->send($user['email'], ReliabilityMail::pauseSubject(),
                    ReliabilityMail::pauseBody($user['first_name'], $pause, $this->config->frontUrl));
            }
        } catch (Throwable $e) {
            Log::error('Reliability pause mail failed', ['exception' => $e, 'user_id' => $userId]);
        }
    }
}
