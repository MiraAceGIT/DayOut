<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\Common\MoneyDto;
use App\Shared\Geo;

final readonly class EventCreateDto
{
    public const RULES = [
        'title'              => 'required|string|max:180',
        'slug'               => 'nullable|string|slug|max:200',
        'description'        => 'required|string|max:16000',
        'coverImageUrl'      => 'nullable|url|max:255',
        'startAt'            => 'required|datetime',
        'endAt'              => 'required|datetime',
        'venueName'          => 'nullable|string|max:160',
        'addressLine'        => 'nullable|string|max:200',
        'city'               => 'nullable|string|max:80',
        'postalCode'         => 'nullable|string|max:20',
        'latitude'           => 'nullable|' . Geo::LATITUDE_RULE,
        'longitude'          => 'nullable|' . Geo::LONGITUDE_RULE,
        'capacity'           => 'nullable|int|min:1|max:' . Validator::INT_UNSIGNED_MAX,
        'price'              => 'array',
        'externalTicketUrl'  => 'nullable|url|max:255',
        'restrictedSchoolId' => 'nullable|uuid',
        'isOutdoor'          => 'bool',
        'categories'         => 'array|max:' . self::MAX_CATEGORIES,
    ];

    public const MAX_CATEGORIES = 5;

    public const DERIVED_FIELDS = ['isPaid' => 'Derived from price.amount (paid when greater than 0): do not send it'];

    public function __construct(
        public string $title,
        public ?string $slug,
        public string $description,
        public string $startAt,
        public string $endAt,
        public ?string $coverImageUrl = null,
        public ?string $venueName = null,
        public ?string $addressLine = null,
        public ?string $city = null,
        public ?string $postalCode = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?int $capacity = null,
        public MoneyDto $price = new MoneyDto(0),
        public ?string $externalTicketUrl = null,
        public ?string $restrictedSchoolId = null,
        public bool $isOutdoor = false,
        /** @var list<string> slugs */
        public array $categories = [],
    ) {
        Invariant::check($this, array_diff_key(self::RULES, ['price' => 1]));
        Invariant::that($this, strtotime($endAt) > strtotime($startAt), 'endAt', 'Must be after startAt');
        Invariant::that($this, $price->isPositive() || $externalTicketUrl === null, 'externalTicketUrl', 'Must be empty for a free event');
    }

    public static function fromArray(array $json): self
    {
        self::rejectDerivedFields($json);
        $v = Validator::check($json, self::RULES);
        $price = array_key_exists('price', $v) ? MoneyDto::fromInput($v['price']) : new MoneyDto(0);
        EventDomainService::checkDates($v['startAt'], $v['endAt']);
        EventDomainService::checkTicketUrl($price->isPositive(), $v['externalTicketUrl'] ?? null, false);

        return new self(
            title: $v['title'],
            slug: $v['slug'] ?? null,
            description: $v['description'],
            startAt: $v['startAt'],
            endAt: $v['endAt'],
            coverImageUrl: $v['coverImageUrl'] ?? null,
            venueName: $v['venueName'] ?? null,
            addressLine: $v['addressLine'] ?? null,
            city: $v['city'] ?? null,
            postalCode: $v['postalCode'] ?? null,
            latitude: $v['latitude'] ?? null,
            longitude: $v['longitude'] ?? null,
            capacity: $v['capacity'] ?? null,
            price: $price,
            externalTicketUrl: $v['externalTicketUrl'] ?? null,
            restrictedSchoolId: $v['restrictedSchoolId'] ?? null,
            isOutdoor: $v['isOutdoor'] ?? false,
            categories: self::categorySlugs($v['categories'] ?? []),
        );
    }

    /** @return list<string> */
    public static function categorySlugs(array $values): array
    {
        foreach ($values as $slug) {
            if (!is_string($slug) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) !== 1) {
                throw ValidationException::field('categories', 'Must be a list of category slugs');
            }
        }
        return array_values(array_unique($values));
    }

    public function isPaid(): bool
    {
        return $this->price->isPositive();
    }

    /** @param array<mixed> $json */
    public static function rejectDerivedFields(array $json): void
    {
        $errors = array_intersect_key(self::DERIVED_FIELDS, $json);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
