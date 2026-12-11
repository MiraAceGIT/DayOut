<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Common\Dao;
use App\Model\Event\EventStatus;
use DateTimeImmutable;

final class EventRegistrationDao extends Dao
{
    protected const TABLE = 'registrations';

    protected const COLUMNS = ['id', 'event_id', 'user_id', 'status', 'check_in_token', 'registered_at', 'cancelled_at', 'checked_in_at'];

    protected const FILLABLE = ['event_id', 'user_id', 'status', 'check_in_token', 'registered_at'];

    protected const CASTS = [
        'id'             => 'string',
        'event_id'       => 'string',
        'user_id'        => 'string',
        'check_in_token' => 'string',
        'registered_at'  => 'datetime',
        'cancelled_at'   => 'datetime',
        'checked_in_at'  => 'datetime',
    ];

    public function findByEventAndUser(string $eventId, string $userId): ?EventRegistrationRecord
    {
        $row = $this->query()->where('event_id', $eventId)->where('user_id', $userId)->first();

        return $row === null ? null : EventRegistrationRecord::fromRow($row);
    }

    /** Le code ne vaut que pour son evenement : celui d'un autre evenement n'est pas trouve. */
    public function findByEventAndCheckInToken(string $eventId, string $token): ?EventRegistrationRecord
    {
        $row = $this->query()->where('event_id', $eventId)->where('check_in_token', $token)->first();

        return $row === null ? null : EventRegistrationRecord::fromRow($row);
    }

    public function findActiveByUser(string $userId): array
    {
        $rows = $this->query()
            ->where('user_id', $userId)
            ->where('status', '<>', EventRegistrationStatus::Cancelled->value)
            ->get();

        return array_map(EventRegistrationRecord::fromRow(...), array_values($rows));
    }

    public function register(string $eventId, string $userId, string $checkInToken, DateTimeImmutable $at): string
    {
        return $this->create([
            'event_id'       => $eventId,
            'user_id'        => $userId,
            'status'         => EventRegistrationStatus::Registered->value,
            'check_in_token' => $checkInToken,
            'registered_at'  => $at,
        ]);
    }

    public function reactivate(string $id, string $checkInToken, DateTimeImmutable $at): int
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', EventRegistrationStatus::Cancelled->value)
            ->update([
                'status'         => EventRegistrationStatus::Registered->value,
                'check_in_token' => $checkInToken,
                'registered_at'  => $at,
                'cancelled_at'   => null,
            ]);
    }

    public function cancel(string $id, DateTimeImmutable $at): int
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', EventRegistrationStatus::Registered->value)
            ->update(['status' => EventRegistrationStatus::Cancelled->value, 'cancelled_at' => $at]);
    }

    /** 0 si un autre scan l'a validee juste avant : une entree ne se valide qu'une fois. */
    public function checkIn(string $id, DateTimeImmutable $at): int
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', EventRegistrationStatus::Registered->value)
            ->update(['status' => EventRegistrationStatus::Attended->value, 'checked_in_at' => $at]);
    }

    /**
     * Inscrits jamais scannes des evenements termines -> absents. Les desinscrits (cancelled) ne sont pas touches,
     * ni les evenements annules par leur createur. Idempotent : peut tourner aussi souvent que voulu.
     *
     * @return int nombre d'inscriptions passees absentes
     */
    public function markNoShowsOfEndedEvents(DateTimeImmutable $now): int
    {
        return $this->table()
            ->where('status', EventRegistrationStatus::Registered->value)
            ->whereRaw('event_id IN (SELECT id FROM events WHERE status IN (?, ?) AND end_at <= ?)',
                [EventStatus::Published->value, EventStatus::Archived->value, $now])
            ->update(['status' => EventRegistrationStatus::NoShow->value]);
    }
}
