<?php
declare(strict_types=1);

namespace App\Model\Creator;

use App\Model\Common\PageRequest;
use DateTimeImmutable;

final readonly class CreatorSearchParams
{
    /** @param list<string>|null $ids */
    public function __construct(
        public ?string $text = null,
        public ?string $schoolId = null,
        public ?array $ids = null,
        public ?DateTimeImmutable $withEventsEndingAfter = null,
        public PageRequest $page = new PageRequest(),
    ) {
    }
}
