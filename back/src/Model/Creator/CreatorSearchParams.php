<?php
declare(strict_types=1);

namespace App\Model\Creator;

use App\Core\Validation\Invariant;
use App\Model\Common\PageRequest;
use App\Model\Common\SearchInvariants;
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
        Invariant::check($this, ['text' => 'nullable|filled|string|max:100', 'schoolId' => 'nullable|uuid']);
        SearchInvariants::ids($this, 'ids', $ids);
        SearchInvariants::sort($this, $page, CreatorDao::SORT_MAP);
    }
}
