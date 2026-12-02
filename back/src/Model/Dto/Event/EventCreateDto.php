<?php
declare(strict_types=1);

namespace App\Model\Dto\Event;

use App\Core\ValidationException;
use App\Core\Validator;
use App\Model\DomainServices\EventDomainService;
use App\Model\Dto\MoneyDto;

/**
 * Corps de POST /v1/events, en camelCase (ADR 0002). `price` = `{ amount, currency }` (MoneyDto) ; `isPaid` n'est pas
 * accepte : il vaut `price.amount > 0`.
 */
final readonly class EventCreateDto
{
    public const RULES = [
        'title'              => 'required|string|max:180',
        'slug'               => 'required|string|slug|max:200',
        'description'        => 'required|string|max:16000',
        'coverImageUrl'      => 'nullable|url|max:255',
        'startAt'            => 'required|datetime',
        'endAt'              => 'required|datetime',
        'venueName'          => 'nullable|string|max:160',
        'addressLine'        => 'nullable|string|max:200',
        'city'               => 'nullable|string|max:80',
        'postalCode'         => 'nullable|string|max:20',
        'latitude'           => 'nullable|number|min:-90|max:90',
        'longitude'          => 'nullable|number|min:-180|max:180',
        'capacity'           => 'nullable|int|min:1|max:' . Validator::INT_UNSIGNED_MAX,
        // Objet { amount, currency } : detail verifie par MoneyDto::fromInput (erreurs sous price.amount / price.currency).
        'price'              => 'array',
        'externalTicketUrl'  => 'nullable|url|max:255',
        'restrictedSchoolId' => 'nullable|int|min:1|max:' . Validator::INT_UNSIGNED_MAX,
    ];

    /** Champ derive, refuse s'il est envoye : un client qui l'enverrait croirait fixer le caractere payant. */
    public const DERIVED_FIELDS = ['isPaid' => 'Derived from price.amount (paid when greater than 0): do not send it'];

    public function __construct(
        public string $title,
        public string $slug,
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
        public ?int $restrictedSchoolId = null,
    ) {
    }

    public static function fromArray(array $json): self
    {
        self::rejectDerivedFields($json);
        $v = Validator::check($json, self::RULES);
        $price = array_key_exists('price', $v) ? MoneyDto::fromInput($v['price']) : new MoneyDto(0);
        EventDomainService::checkDates($v['startAt'], $v['endAt']);
        // Cree en brouillon : la billetterie d'un event payant n'est exigee qu'a la publication.
        EventDomainService::checkTicketUrl($price->isPositive(), $v['externalTicketUrl'] ?? null, false);

        return new self(
            title: $v['title'],
            slug: $v['slug'],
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
        );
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
