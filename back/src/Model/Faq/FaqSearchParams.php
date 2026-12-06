<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Validation\Invariant;
use App\Model\Common\PageRequest;
use App\Model\Common\SearchInvariants;

final readonly class FaqSearchParams
{
    /** @param list<string>|null $ids */
    public function __construct(
        public ?string $text = null,
        public ?array $ids = null,
        public PageRequest $page = new PageRequest(),
    ) {
        Invariant::check($this, ['text' => 'nullable|filled|string|max:100']);
        SearchInvariants::ids($this, 'ids', $ids);
        SearchInvariants::sort($this, $page, FaqDao::SORT_MAP);
    }
}
