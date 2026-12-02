<?php
declare(strict_types=1);

namespace App\Model\Dao\Event;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Dao\Dao;
use App\Model\Enums\EventStatus;

final class Event extends Dao
{
    protected const TABLE = 'events';

    protected const COLUMNS = [
        'id', 'creator_id', 'title', 'slug', 'description', 'cover_image_url',
        'start_at', 'end_at', 'venue_name', 'address_line', 'city', 'postal_code',
        'latitude', 'longitude', 'capacity', 'registered_count', 'price_cents', 'currency', 'is_paid',
        'external_ticket_url', 'school_restricted', 'restricted_school_id',
        'status', 'published_at', 'created_at',
    ];

    protected const FILLABLE = [
        'title', 'slug', 'description', 'cover_image_url',
        'start_at', 'end_at', 'venue_name', 'address_line', 'city', 'postal_code',
        'latitude', 'longitude', 'capacity', 'price_cents', 'currency', 'is_paid',
        'external_ticket_url', 'school_restricted', 'restricted_school_id',
    ];

    protected const CASTS = [
        'id'                   => 'int',
        'creator_id'           => 'int',
        'restricted_school_id' => 'int',
        'capacity'             => 'int',
        'registered_count'     => 'int',
        'price_cents'          => 'int',
        'latitude'             => 'float',
        'longitude'            => 'float',
        'is_paid'              => 'bool',
        'school_restricted'    => 'bool',
        'start_at'             => 'datetime',
        'end_at'               => 'datetime',
        'published_at'         => 'datetime',
        'created_at'           => 'datetime',
    ];

    /** Valeur publique de `sortBy` (camelCase) => colonne ; la premiere est le tri par defaut. `price` : par montant. */
    public const SORT_MAP = [
        'startAt'   => 'start_at',
        'createdAt' => 'created_at',
        'title'     => 'title',
        'price'     => 'price_cents',
    ];

    private const HAVERSINE_KM_SQL =
        'latitude IS NOT NULL AND longitude IS NOT NULL'
        . ' AND (6371 * 2 * ASIN(LEAST(1, SQRT('
        . 'POW(SIN(RADIANS(latitude - ?) / 2), 2)'
        . ' + COS(RADIANS(?)) * COS(RADIANS(latitude)) * POW(SIN(RADIANS(longitude - ?) / 2), 2)'
        . ')))) <= ?';

    /** @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function findManyPublished(?EventSearchParams $params = null): array
    {
        $param = $params ?? new EventSearchParams();
        $query = $this->published();

        if ($param->endingAfter !== null) {
            $query->where('end_at', '>', $param->endingAfter);
        }
        if ($param->startFrom !== null) {
            $query->where('start_at', '>=', $param->startFrom);
        }
        if ($param->startTo !== null) {
            $query->where('start_at', '<', $param->startTo);
        }
        if ($param->text !== null) {
            $like = self::containsPattern($param->text);
            // Casse et accents : collation utf8mb4_unicode_ci des colonnes. Le motif reste un parametre lie.
            $query->whereRaw(
                "title LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR venue_name LIKE ? ESCAPE '!' OR city LIKE ? ESCAPE '!'"
                . ' OR EXISTS (SELECT 1 FROM event_categories AS kc JOIN categories AS kcat ON kcat.id = kc.category_id'
                . " WHERE kc.event_id = events.id AND kcat.active = 1 AND kcat.label LIKE ? ESCAPE '!')",
                [$like, $like, $like, $like, $like],
            );
        }
        if ($param->city !== null) {
            $query->where('city', $param->city);
        }
        if ($param->ids) {
            $query->whereIn('id', $param->ids);
        }
        if ($param->categories) {
            $placeholders = implode(', ', array_fill(0, count($param->categories), '?'));
            $query->whereRaw(
                'EXISTS (SELECT 1 FROM event_categories AS ec JOIN categories AS c ON c.id = ec.category_id'
                . " WHERE ec.event_id = events.id AND c.active = 1 AND c.slug IN ($placeholders))",
                $param->categories,
            );
        }
        if ($param->creatorId !== null) {
            // Identifiant public du createur (UUID) : l'id interne n'est jamais recu du client.
            $query->whereRaw('creator_id = (SELECT creator_filter.id FROM users AS creator_filter WHERE creator_filter.public_id = ?)', [$param->creatorId]);
        }
        if ($param->isFree !== null) {
            $query->where('is_paid', !$param->isFree);
        }
        if ($param->onlyAvailable) {
            $query->whereRaw('capacity IS NULL OR registered_count < capacity');
        }
        if ($param->latitude !== null && $param->longitude !== null && $param->radiusKm !== null) {
            // Boite englobante d'abord (index idx_events_lat_lng), Haversine ensuite sur les seules lignes restantes.
            $box = BoundingBox::around($param->latitude, $param->longitude, $param->radiusKm);
            $query->whereBetween('latitude', $box->minLat, $box->maxLat);
            if (!$box->allLongitudes) {
                $query->whereBetween('longitude', $box->minLng, $box->maxLng);
            }
            $query->whereRaw(self::HAVERSINE_KM_SQL, [
                $param->latitude, $param->latitude, $param->longitude, $param->radiusKm,
            ]);
        }

        return $this->paginate($query, $param->page, self::SORT_MAP);
    }

    public function findPublishedById(int $id): ?array
    {
        return $this->published()->where('id', $id)->first();
    }

    public function findForWriteById(int $id): ?array
    {
        return $this->query()->where('id', $id)->first();
    }

    /**
     * Ecriture conditionnelle : faux si l'event a change depuis sa lecture ($event) d'une facon qui invaliderait les
     * regles deja verifiees (statut, nouvelles inscriptions). Les conditions sont evaluees par l'UPDATE sous le verrou
     * de la ligne, celui que prend aussi une inscription (sp_lock_event_seat) : pas de course entre les deux.
     *
     * @param bool $noRegistration champs figes par des inscriptions envoyes : il ne doit toujours y en avoir aucune
     * @param int|null $capacity nouvelle capacite : elle doit rester >= registered_count
     */
    public function updateIfUnchanged(EventRecord $event, array $input, bool $noRegistration, ?int $capacity): bool
    {
        if ($this->updateWhere($this->unchanged($event, $noRegistration, $capacity), $input) > 0) {
            return true;
        }
        // MariaDB compte les lignes modifiees, pas trouvees : valeurs identiques = 0 ligne, mais rien n'a change.
        return $this->unchanged($event, $noRegistration, $capacity)->exists();
    }

    /** Changement de statut atomique : 0 si l'event n'est plus dans le statut `$from`. */
    public function changeStatus(int $id, EventStatus $from, EventStatus $to, array $server = []): int
    {
        return $this->table()->where('id', $id)->where('status', $from->value)->update(['status' => $to->value] + $server);
    }

    public function deleteDraft(int $id): int
    {
        return $this->table()->where('id', $id)->where('status', EventStatus::Draft->value)->delete();
    }

    private function unchanged(EventRecord $event, bool $noRegistration, ?int $capacity): QueryBuilder
    {
        $query = $this->table()->where('id', $event->id)->where('status', $event->status->value);
        if ($noRegistration) {
            $query->where('registered_count', 0);
        }
        if ($capacity !== null) {
            $query->where('registered_count', '<=', $capacity);
        }
        return $query;
    }

    private function published(): QueryBuilder
    {
        return $this->query()
            ->where('status', EventStatus::Published->value)
            ->whereRaw('NOT EXISTS (SELECT 1 FROM users AS banned_creator WHERE banned_creator.id = events.creator_id AND banned_creator.banned = 1)');
    }
}
