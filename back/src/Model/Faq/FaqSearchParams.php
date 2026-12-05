<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Model\Common\PageRequest;

final readonly class FaqSearchParams
{
    /** @param list<string>|null $ids */
    public function __construct(
        public ?string $text = null,
        public ?array $ids = null,
        public PageRequest $page = new PageRequest(),
    ) {
    }
}
