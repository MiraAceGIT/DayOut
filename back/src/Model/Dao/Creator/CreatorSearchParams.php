<?php
declare(strict_types=1);

namespace App\Model\Dao\Creator;

use App\Model\Dao\PageRequest;
use DateTimeImmutable;

final readonly class CreatorSearchParams
{
    /** @param list<string>|null $ids identifiants publics (UUID v7, users.public_id) */
    public function __construct(
        public ?string $text = null,
        public ?int $schoolId = null,
        public ?array $ids = null,
        public ?DateTimeImmutable $withEventsEndingAfter = null,
        public PageRequest $page = new PageRequest(),
    ) {
    }
}
