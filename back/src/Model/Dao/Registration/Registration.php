<?php
declare(strict_types=1);

namespace App\Model\Dao\Registration;

use App\Core\Orm\Caster;
use App\Model\Dao\Dao;
use App\Model\Enums\RegistrationStatus;

/** Inscriptions aux evenements (table `registrations`), lues pour le suivi des inscrits par le createur. */
final class Registration extends Dao
{
    protected const TABLE = 'registrations';

    protected const CASTS = ['registered_at' => 'datetime'];

    /**
     * Inscriptions actives d'un event (toutes sauf `cancelled`, comme `events.registered_count`) avec le nom, le prenom
     * et l'ecole de l'inscrit, jamais son e-mail ; triees par nom, prenom puis ordre d'inscription.
     *
     * @return array<int, array<string, mixed>> last_name, first_name, school (null sans ecole), registered_at (ISO 8601), status
     */
    public function findActiveForEvent(int $eventId): array
    {
        return $this->table()
            ->selectRaw('u.last_name, u.first_name, s.name AS school, registrations.registered_at, registrations.status')
            ->join('users AS u', 'u.id', '=', 'registrations.user_id')
            ->leftJoin('schools AS s', 's.id', '=', 'u.school_id')
            ->where('registrations.event_id', $eventId)
            ->where('registrations.status', '<>', RegistrationStatus::Cancelled->value)
            ->orderBy('u.last_name')
            ->orderBy('u.first_name')
            ->orderBy('registrations.id')
            ->hydrateWith(static fn (array $row): array => Caster::apply($row, self::CASTS, self::class))
            ->get();
    }
}
