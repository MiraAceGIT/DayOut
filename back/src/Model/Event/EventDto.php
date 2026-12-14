<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\Invariant;
use App\Model\Category\CategoryDto;
use App\Model\Common\MoneyDto;
use App\Model\Creator\CreatorDto;
use App\Shared\Geo;
use JsonSerializable;

final readonly class EventDto implements JsonSerializable
{
    public const STATUSES = ['draft', 'published', 'cancelled', 'archived'];

    /** @param list<CategoryDto> $categories */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public string $description,
        public ?string $coverImageUrl,
        public string $startAt,
        public string $endAt,
        public ?string $venueName,
        public ?string $addressLine,
        public ?string $city,
        public ?string $postalCode,
        public ?float $latitude,
        public ?float $longitude,
        public ?int $capacity,
        public int $registeredCount,
        public MoneyDto $price,
        public ?string $externalTicketUrl,
        public ?EventSchoolDto $schoolRestricted,
        public bool $isOutdoor,
        public string $status,
        public array $categories,
        public CreatorDto $creator,
        public int $ticketClicksCount = 0,
        public float $participationsEstimees = 0.0,
    ) {
        Invariant::check($this, [
            'id'                => 'uuid',
            'title'             => 'required|string',
            'slug'              => 'slug',
            'description'       => 'string',
            'coverImageUrl'     => 'nullable|filled|string',
            'startAt'           => 'datetime',
            'endAt'             => 'datetime',
            'latitude'          => 'nullable|' . Geo::LATITUDE_RULE,
            'longitude'         => 'nullable|' . Geo::LONGITUDE_RULE,
            'capacity'          => 'nullable|int|min:1',
            'registeredCount'   => 'int|min:0',
            'externalTicketUrl' => 'nullable|filled|string',
            'status'            => 'in:' . implode(',', self::STATUSES),
        ]);
        Invariant::that($this, strtotime($endAt) > strtotime($startAt), 'endAt', 'Must be after startAt');
        Invariant::that($this, ($latitude === null) === ($longitude === null), 'longitude', 'Must be set together with latitude');
        Invariant::listOf($this, 'categories', $categories, CategoryDto::class);
    }

    public function isPaid(): bool
    {
        return $this->price->isPositive();
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id'                => $this->id,
            'title'             => $this->title,
            'slug'              => $this->slug,
            'description'       => $this->description,
            'coverImageUrl'     => $this->coverImageUrl,
            'startAt'           => $this->startAt,
            'endAt'             => $this->endAt,
            'venueName'         => $this->venueName,
            'addressLine'       => $this->addressLine,
            'city'              => $this->city,
            'postalCode'        => $this->postalCode,
            'latitude'          => $this->latitude,
            'longitude'         => $this->longitude,
            'capacity'          => $this->capacity,
            'registeredCount'   => $this->registeredCount,
            'isPaid'            => $this->isPaid(),
            'price'             => $this->price,
            'externalTicketUrl' => $this->externalTicketUrl,
            'schoolRestricted'  => $this->schoolRestricted,
            'isOutdoor'         => $this->isOutdoor,
            'status'            => $this->status,
            'categories'        => $this->categories,
            'creator'           => $this->creator,
            'ticketClicksCount'      => $this->ticketClicksCount,
            'participationsEstimees' => $this->participationsEstimees,
        ];
    }
}
