<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\Orm\Caster;
use App\Model\Common\Dao;
use DateTimeImmutable;

final class EventRegistrationDao extends Dao
{
    protected const TABLE = 'registrations';

    protected const COLUMNS = ['id', 'event_id', 'user_id', 'status', 'registered_at', 'cancelled_at'];

    protected const FILLABLE = ['event_id', 'user_id', 'status', 'qr_code_hash', 'registered_at'];

    protected const CASTS = [
        'id'            => 'string',
        'event_id'      => 'string',
        'user_id'       => 'string',
        'registered_at' => 'datetime',
        'cancelled_at'  => 'datetime',
    ];

    public function findByEventAndUser(string $eventId, string $userId): ?EventRegistrationRecord
    {
        $row = $this->query()->where('event_id', $eventId)->where('user_id', $userId)->first();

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

    /**
     * Inscriptions actives d'un evenement avec le nom et l'ecole de l'inscrit, de la plus ancienne a la plus recente.
     * @return list<array<string, mixed>>
     */
    public function findActiveRegistrantsByEvent(string $eventId): array
    {
        $rows = $this->table()
            ->select('registrations.id', 'registrations.user_id', 'registrations.status', 'registrations.registered_at', 'u.first_name', 'u.last_name')
            ->selectRaw('COALESCE(s.short_name, s.name) AS school_name')
            ->join('users AS u', 'u.id', '=', 'registrations.user_id')
            ->leftJoin('schools AS s', 's.id', '=', 'u.school_id')
            ->where('registrations.event_id', $eventId)
            ->where('registrations.status', '<>', EventRegistrationStatus::Cancelled->value)
            ->orderBy('registrations.registered_at')
            ->orderBy('registrations.id')
            ->hydrateWith(static fn (array $row): array => Caster::apply($row, self::CASTS, self::class))
            ->get();

        return array_values($rows);
    }

    public function register(string $eventId, string $userId, string $qrCodeHash, DateTimeImmutable $at): string
    {
        return $this->create([
            'event_id'      => $eventId,
            'user_id'       => $userId,
            'status'        => EventRegistrationStatus::Registered->value,
            'qr_code_hash'  => $qrCodeHash,
            'registered_at' => $at,
        ]);
    }

    public function reactivate(string $id, string $qrCodeHash, DateTimeImmutable $at): int
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', EventRegistrationStatus::Cancelled->value)
            ->update([
                'status'        => EventRegistrationStatus::Registered->value,
                'qr_code_hash'  => $qrCodeHash,
                'registered_at' => $at,
                'cancelled_at'  => null,
            ]);
    }

    public function cancel(string $id, DateTimeImmutable $at): int
    {
        return $this->table()
            ->where('id', $id)
            ->where('status', EventRegistrationStatus::Registered->value)
            ->update(['status' => EventRegistrationStatus::Cancelled->value, 'cancelled_at' => $at]);
    }
}
