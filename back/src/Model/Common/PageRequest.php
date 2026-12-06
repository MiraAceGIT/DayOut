<?php
declare(strict_types=1);

namespace App\Model\Common;

use App\Core\Validation\Invariant;

final readonly class PageRequest
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 100;
    public const MAX_OFFSET = 10000;

    public function __construct(
        public ?string $sortBy = null,
        public string $sortDir = 'asc',
        public int $limit = self::DEFAULT_LIMIT,
        public int $offset = 0,
    ) {
        Invariant::check($this, [
            'sortBy'  => 'nullable|filled|string',
            'sortDir' => 'in:asc,desc',
            'limit'   => 'int|min:1|max:' . self::MAX_LIMIT,
            'offset'  => 'int|min:0|max:' . self::MAX_OFFSET,
        ]);
    }
}
