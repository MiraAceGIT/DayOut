<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\Invariant;
use App\Model\Common\PageRequest;
use App\Model\Common\SearchInvariants;
use App\Shared\Geo;
use DateTimeImmutable;

final readonly class EventSearchParams
{
    /**
     * @param list<string>|null $ids
     * @param list<string>|null $categories
     */
    public function __construct(
        public ?DateTimeImmutable $endingAfter = null,
        public ?DateTimeImmutable $startFrom = null,
        public ?DateTimeImmutable $startTo = null,
        public ?string $text = null,
        public ?string $city = null,
        public ?array $ids = null,
        public ?array $categories = null,
        public ?string $creatorId = null,
        public ?bool $isFree = null,
        public bool $onlyAvailable = false,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?float $radiusKm = null,
        public PageRequest $page = new PageRequest(),
    ) {
        Invariant::check($this, [
            'text'      => 'nullable|filled|string|max:100',
            'city'      => 'nullable|filled|string|max:80',
            'creatorId' => 'nullable|uuid',
            'latitude'  => 'nullable|' . Geo::LATITUDE_RULE,
            'longitude' => 'nullable|' . Geo::LONGITUDE_RULE,
            'radiusKm'  => 'nullable|number|min:' . EventFindQuery::MIN_RADIUS_KM . '|max:' . EventFindQuery::MAX_RADIUS_KM,
        ]);
        SearchInvariants::ids($this, 'ids', $ids);
        SearchInvariants::slugs($this, 'categories', $categories);
        SearchInvariants::period($this, $startFrom, $startTo, 'startTo');
        SearchInvariants::area($this, $latitude, $longitude, $radiusKm, 'radiusKm');
        SearchInvariants::sort($this, $page, EventDao::SORT_MAP);
    }
}
