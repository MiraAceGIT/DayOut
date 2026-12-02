<?php
declare(strict_types=1);

namespace App\Model\Dao\Event;

use App\Model\Dao\PageRequest;
use DateTimeImmutable;

final readonly class EventSearchParams
{
    /**
     * @param list<int>|null    $ids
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
        public ?string $creatorId = null, // UUID v7 public du createur (users.public_id)
        public ?bool $isFree = null,
        public bool $onlyAvailable = false,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?float $radiusKm = null,
        public PageRequest $page = new PageRequest(),
    ) {
    }
}
