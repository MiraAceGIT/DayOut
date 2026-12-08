<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;
use App\Model\Common\PageRequest;
use DateTimeImmutable;

final class EventDao extends Dao
{
    protected const TABLE = 'events';

    protected const COLUMNS = [
        'id', 'creator_id', 'title', 'slug', 'description', 'cover_image_url',
        'start_at', 'end_at', 'venue_name', 'address_line', 'city', 'postal_code',
        'latitude', 'longitude', 'capacity', 'registered_count', 'price_cents', 'currency', 'is_paid',
        'external_ticket_url', 'school_restricted', 'restricted_school_id', 'is_outdoor',
        'status', 'published_at', 'created_at',
    ];

    protected const FILLABLE = [
        'title', 'slug', 'description', 'cover_image_url',
        'start_at', 'end_at', 'venue_name', 'address_line', 'city', 'postal_code',
        'latitude', 'longitude', 'capacity', 'price_cents', 'currency', 'is_paid',
        'external_ticket_url', 'school_restricted', 'restricted_school_id', 'is_outdoor',
    ];

    protected const CASTS = [
        'id'                   => 'string',
        'creator_id'           => 'string',
        'restricted_school_id' => 'string',
        'capacity'             => 'int',
        'registered_count'     => 'int',
        'price_cents'          => 'int',
        'latitude'             => 'float',
        'longitude'            => 'float',
        'is_paid'              => 'bool',
        'school_restricted'    => 'bool',
        'is_outdoor'           => 'bool',
        'start_at'             => 'datetime',
        'end_at'               => 'datetime',
        'published_at'         => 'datetime',
        'created_at'           => 'datetime',
    ];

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

        $this->applyDateFilters($query, $param);
        $this->applyTextFilter($query, $param);
        $this->applySelectionFilters($query, $param);
        $this->applyAvailabilityFilters($query, $param);
        $this->applyGeoFilter($query, $param);

        return $this->paginate($query, $param->page, self::SORT_MAP);
    }

    private function applyDateFilters(QueryBuilder $query, EventSearchParams $param): void
    {
        if ($param->endingAfter !== null) {
            $query->where('end_at', '>', $param->endingAfter);
        }
        if ($param->startFrom !== null) {
            $query->where('start_at', '>=', $param->startFrom);
        }
        if ($param->startTo !== null) {
            $query->where('start_at', '<', $param->startTo);
        }
    }

    private function applyTextFilter(QueryBuilder $query, EventSearchParams $param): void
    {
        if ($param->text === null) {
            return;
        }
        $like = self::containsPattern($param->text);
        // Casse et accents ignores par la collation utf8mb4_unicode_ci des colonnes.
        $query->whereRaw(
            "title LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR venue_name LIKE ? ESCAPE '!' OR city LIKE ? ESCAPE '!'"
            . ' OR EXISTS (SELECT 1 FROM event_categories AS kc JOIN categories AS kcat ON kcat.id = kc.category_id'
            . " WHERE kc.event_id = events.id AND kcat.active = 1 AND kcat.label LIKE ? ESCAPE '!')",
            [$like, $like, $like, $like, $like],
        );
    }

    private function applySelectionFilters(QueryBuilder $query, EventSearchParams $param): void
    {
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
            $query->where('creator_id', $param->creatorId);
        }
    }

    private function applyAvailabilityFilters(QueryBuilder $query, EventSearchParams $param): void
    {
        if ($param->isFree !== null) {
            $query->where('is_paid', !$param->isFree);
        }
        if ($param->onlyAvailable) {
            $query->whereRaw('capacity IS NULL OR registered_count < capacity');
        }
    }

    private function applyGeoFilter(QueryBuilder $query, EventSearchParams $param): void
    {
        if ($param->latitude === null || $param->longitude === null || $param->radiusKm === null) {
            return;
        }
        $box = BoundingBox::around($param->latitude, $param->longitude, $param->radiusKm);
        $query->whereBetween('latitude', $box->minLat, $box->maxLat);
        if (!$box->allLongitudes) {
            $query->whereBetween('longitude', $box->minLng, $box->maxLng);
        }
        $query->whereRaw(self::HAVERSINE_KM_SQL, [
            $param->latitude, $param->latitude, $param->longitude, $param->radiusKm,
        ]);
    }

    public function findPublishedById(string $id): ?array
    {
        return $this->published()->where('id', $id)->first();
    }

    public function findUnfinishedPublishedByIds(array $ids, DateTimeImmutable $now): array
    {
        if ($ids === []) {
            return [];
        }
        return array_values($this->published()
            ->whereIn('id', $ids)
            ->where('end_at', '>', $now)
            ->orderBy('start_at')
            ->orderBy('id')
            ->get());
    }

    /**
     * Annules et archives compris : un planning garde la trace d'une sortie annulee ou passee.
     * @param list<string> $ids
     * @return array<int, array<string, mixed>>
     */
    public function findManyListedByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        return $this->withoutBannedCreator($this->query()->whereIn('id', $ids)->where('status', '<>', EventStatus::Draft->value))->get();
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function findManyByCreator(string $creatorId, PageRequest $page): array
    {
        return $this->paginate($this->query()->where('creator_id', $creatorId), $page, self::SORT_MAP);
    }

    /** Slugs deja pris : `$base` et ses variantes `$base-N` (le slug ne contient ni `%` ni `_`). @return list<string> */
    public function slugsLike(string $base): array
    {
        return array_map('strval', $this->table()->whereRaw('slug = ? OR slug LIKE ?', [$base, "$base-%"])->pluck('slug'));
    }

    public function findForWriteById(string $id): ?array
    {
        return $this->query()->where('id', $id)->first();
    }

    /** Faux si l'event a change depuis sa lecture ; l'UPDATE s'evalue sous le verrou de ligne que prend aussi une inscription. */
    public function updateIfUnchanged(EventRecord $event, array $input, bool $noRegistration, ?int $capacity): bool
    {
        if ($this->updateWhere($this->unchanged($event, $noRegistration, $capacity), $input) > 0) {
            return true;
        }
        // MariaDB compte les lignes modifiees, pas trouvees : valeurs identiques = 0 ligne, mais rien n'a change.
        return $this->unchanged($event, $noRegistration, $capacity)->exists();
    }

    public function changeStatus(string $id, EventStatus $from, EventStatus $to, array $server = []): int
    {
        return $this->table()->where('id', $id)->where('status', $from->value)->update(['status' => $to->value] + $server);
    }

    public function deleteDraft(string $id): int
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
        return $this->withoutBannedCreator($this->query()->where('status', EventStatus::Published->value));
    }

    private function withoutBannedCreator(QueryBuilder $query): QueryBuilder
    {
        return $query->whereRaw('NOT EXISTS (SELECT 1 FROM users AS banned_creator WHERE banned_creator.id = events.creator_id AND banned_creator.banned = 1)');
    }
}
