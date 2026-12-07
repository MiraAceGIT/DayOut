<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\Common\MoneyDto;

final readonly class EventUpdateDto
{
    /** @return array<string, string> */
    public static function rules(): array
    {
        return Validator::forUpdate(EventCreateDto::RULES) + ['status' => 'in:published,cancelled'];
    }

    /** @param list<string> $provided */
    public function __construct(
        public array $provided = [],
        public ?string $title = null,
        public ?string $slug = null,
        public ?string $description = null,
        public ?string $startAt = null,
        public ?string $endAt = null,
        public ?string $coverImageUrl = null,
        public ?string $venueName = null,
        public ?string $addressLine = null,
        public ?string $city = null,
        public ?string $postalCode = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?int $capacity = null,
        public ?MoneyDto $price = null,
        public ?string $externalTicketUrl = null,
        public ?string $restrictedSchoolId = null,
        public ?bool $isOutdoor = null,
        /** @var list<string>|null slugs */
        public ?array $categories = null,
        public ?string $status = null,
    ) {
        $rules = array_diff_key(self::rules(), ['price' => 1]);
        Invariant::that($this, $provided !== [] && array_diff($provided, array_keys(self::rules())) === [], 'provided',
            'Must list at least one writable field');
        Invariant::that($this, !in_array('status', $provided, true) || $provided === ['status'], 'status', 'Must be sent alone');
        Invariant::check($this, array_intersect_key($rules, array_flip($provided)));
        Invariant::that($this, in_array('price', $provided, true) === ($price !== null), 'price', 'Must match provided');
    }

    public static function fromArray(array $json): self
    {
        EventCreateDto::rejectDerivedFields($json);
        $rules = self::rules();
        $v = Validator::check($json, $rules);
        if ($v === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys($rules)) . ')');
        }
        if (isset($v['status']) && count($v) > 1) {
            throw ValidationException::field('status', 'Must be sent alone');
        }
        $price = array_key_exists('price', $v) ? MoneyDto::fromInput($v['price']) : null;
        if (isset($v['startAt'], $v['endAt'])) {
            EventDomainService::checkDates($v['startAt'], $v['endAt']);
        }
        if ($price !== null && array_key_exists('externalTicketUrl', $v)) {
            EventDomainService::checkTicketUrl($price->isPositive(), $v['externalTicketUrl'], false);
        }

        return new self(
            provided: array_keys($v),
            title: $v['title'] ?? null,
            slug: $v['slug'] ?? null,
            description: $v['description'] ?? null,
            startAt: $v['startAt'] ?? null,
            endAt: $v['endAt'] ?? null,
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
            isOutdoor: $v['isOutdoor'] ?? null,
            categories: isset($v['categories']) ? EventCreateDto::categorySlugs($v['categories']) : null,
            status: $v['status'] ?? null,
        );
    }

    public function has(string $field): bool
    {
        return in_array($field, $this->provided, true);
    }

    public function isPaid(): ?bool
    {
        return $this->price?->isPositive();
    }
}
