<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\Common\PageRequest;
use App\Model\Common\ParsesQueryString;
use App\Model\Common\SearchInvariants;
use App\Shared\Geo;
use DateTimeImmutable;

final readonly class EventFindQuery
{
    use ParsesQueryString;

    public const MIN_RADIUS_KM = 1;
    public const MAX_RADIUS_KM = 20;

    private const FILTERS = [
        'from'      => 'datetime',
        'startFrom' => 'datetime',
        'startTo'   => 'datetime',
        'q'         => 'string|max:100',
        'city'      => 'string|max:80',
        'isFree'    => 'bool',
        'available' => 'bool',
        'lat'       => Geo::LATITUDE_RULE,
        'lng'       => Geo::LONGITUDE_RULE,
        'radius'    => 'number|min:' . self::MIN_RADIUS_KM . '|max:' . self::MAX_RADIUS_KM,
    ];

    /**
     * @param list<string>|null $ids
     * @param list<string>|null $categories
     */
    public function __construct(
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $startFrom = null,
        public ?DateTimeImmutable $startTo = null,
        public ?string $q = null,
        public ?string $city = null,
        public ?array $ids = null,
        public ?array $categories = null,
        public ?string $creatorId = null,
        public ?bool $isFree = null,
        public bool $available = false,
        public ?float $lat = null,
        public ?float $lng = null,
        public ?float $radius = null,
        public PageRequest $page = new PageRequest(),
    ) {
        Invariant::check($this, self::filterInvariants(array_diff_key(self::FILTERS, ['from' => 1, 'startFrom' => 1, 'startTo' => 1])));
        SearchInvariants::ids($this, 'ids', $ids);
        SearchInvariants::slugs($this, 'categories', $categories);
        Invariant::check($this, ['creatorId' => 'nullable|uuid']);
        SearchInvariants::period($this, $startFrom, $startTo, 'startTo');
        SearchInvariants::area($this, $lat, $lng, $radius, 'radius');
        SearchInvariants::sort($this, $page, EventDao::SORT_MAP);
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return self::FILTERS + self::pageRules(EventDao::SORT_MAP);
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check(array_diff_key($query, ['ids' => 1, 'categories' => 1, 'creatorId' => 1]), self::rules());
        $creatorId = self::uuid('creatorId', $query['creatorId'] ?? null);

        if (isset($clean['startFrom'], $clean['startTo'])
            && new DateTimeImmutable($clean['startTo']) <= new DateTimeImmutable($clean['startFrom'])) {
            throw ValidationException::field('startTo', 'Must be after startFrom');
        }

        $geoKeys  = ['lat', 'lng', 'radius'];
        $geoGiven = array_values(array_filter($geoKeys, static fn (string $k): bool => array_key_exists($k, $clean)));
        if ($geoGiven !== [] && count($geoGiven) !== count($geoKeys)) {
            $missing = array_values(array_diff($geoKeys, $geoGiven));
            throw ValidationException::field($missing[0], 'Requires lat, lng and radius together');
        }

        return new self(
            from:       self::date($clean['from'] ?? null),
            startFrom:  self::date($clean['startFrom'] ?? null),
            startTo:    self::date($clean['startTo'] ?? null),
            q:          self::text($clean['q'] ?? null),
            city:       self::text($clean['city'] ?? null),
            ids:        self::parseUuids('ids', $query['ids'] ?? null),
            categories: self::parseSlugs('categories', $query['categories'] ?? null),
            creatorId:  $creatorId,
            isFree:     $clean['isFree'] ?? null,
            available:  $clean['available'] ?? false,
            lat:        $clean['lat'] ?? null,
            lng:        $clean['lng'] ?? null,
            radius:     $clean['radius'] ?? null,
            page:       self::page($clean, EventDao::SORT_MAP),
        );
    }

    public function toParams(?DateTimeImmutable $now = null): EventSearchParams
    {
        return new EventSearchParams(
            endingAfter:   $this->from ?? $now ?? new DateTimeImmutable(),
            startFrom:     $this->startFrom,
            startTo:       $this->startTo,
            text:          $this->q,
            city:          $this->city,
            ids:           $this->ids,
            categories:    $this->categories,
            creatorId:     $this->creatorId,
            isFree:        $this->isFree,
            onlyAvailable: $this->available,
            latitude:      $this->lat,
            longitude:     $this->lng,
            radiusKm:      $this->radius,
            page:          $this->page,
        );
    }
}
