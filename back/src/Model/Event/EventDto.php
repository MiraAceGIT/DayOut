<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Category\CategoryDto;
use App\Model\Common\MoneyDto;
use App\Model\Creator\CreatorDto;
use JsonSerializable;

final readonly class EventDto implements JsonSerializable
{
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
        public bool $schoolRestricted,
        public ?EventSchoolDto $restrictedSchool,
        public string $status,
        public array $categories,
        public CreatorDto $creator,
    ) {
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
            'restrictedSchool'  => $this->restrictedSchool,
            'status'            => $this->status,
            'categories'        => $this->categories,
            'creator'           => $this->creator,
        ];
    }
}
