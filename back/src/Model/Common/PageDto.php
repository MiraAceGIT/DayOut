<?php
declare(strict_types=1);

namespace App\Model\Common;

use App\Core\Validation\Invariant;
use JsonSerializable;

/** @template T of JsonSerializable */
final readonly class PageDto implements JsonSerializable
{
    /** @param list<T> $items */
    public function __construct(
        public array $items,
        public int $limit,
        public int $offset,
        public bool $hasMore,
        public int $total,
    ) {
        Invariant::check($this, ['limit' => 'int|min:1', 'offset' => 'int|min:0', 'total' => 'int|min:0']);
        Invariant::listOf($this, 'items', $items, JsonSerializable::class);
        Invariant::that($this, count($items) <= $limit, 'items', 'Must not exceed limit');
    }

    /**
     * @template U of JsonSerializable
     * @param array<int, U> $items
     * @return self<U>
     */
    public static function of(array $items, PageRequest $page, int $total): self
    {
        $items = array_values($items);
        return new self($items, $page->limit, $page->offset, $page->offset + count($items) < $total, $total);
    }

    /** @return array{items: list<T>, limit: int, offset: int, hasMore: bool, total: int} */
    public function jsonSerialize(): array
    {
        return [
            'items' => $this->items,
            'limit' => $this->limit,
            'offset' => $this->offset,
            'hasMore' => $this->hasMore,
            'total' => $this->total,
        ];
    }
}
