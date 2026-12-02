<?php
declare(strict_types=1);

namespace App\Model\Dto\Event;

use App\Model\Dto\Category\CategoryDto;
use App\Model\Dto\Creator\CreatorDto;
use App\Model\Dto\MoneyDto;
use JsonSerializable;

final readonly class EventDto implements JsonSerializable
{
    /** @param list<CategoryDto> $categories */
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public string $description,
        public ?string $coverImageUrl,
        public string $startAt, // ISO 8601 UTC, comme tous les datetime du Caster
        public string $endAt,
        public ?string $venueName,
        public ?string $addressLine,
        public ?string $city,
        public ?string $postalCode,
        public ?float $latitude,
        public ?float $longitude,
        public ?int $capacity, // null = illimitee
        public int $registeredCount,
        public MoneyDto $price, // isPaid en est derive (montant > 0)
        public ?string $externalTicketUrl,
        public bool $schoolRestricted,
        public string $status,
        public array $categories,
        public CreatorDto $creator,
    ) {
    }

    public function isPaid(): bool
    {
        return $this->price->isPositive();
    }

    /** @return array<string, mixed> contrat JSON en camelCase (ADR 0002) */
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
            'status'            => $this->status,
            'categories'        => $this->categories,
            'creator'           => $this->creator,
        ];
    }
}
