<?php
declare(strict_types=1);

namespace App\Model\Category;

final class CategoryService
{
    public function __construct(private readonly CategoryDao $categories)
    {
    }

    /** @return list<CategoryDto> */
    public function findActive(): array
    {
        return CategoryMapper::toDtos($this->categories->listActive());
    }

    /**
     * @param array<int, string> $eventIds
     * @return array<string, list<CategoryDto>> par evenement ; un evenement sans categorie active est absent
     */
    public function findActiveByEvent(array $eventIds): array
    {
        return array_map(CategoryMapper::toDtos(...), $this->categories->listActiveByEvent($eventIds));
    }

    /**
     * @param list<string> $slugs
     * @return array<string, string> id par slug, categories actives seulement
     */
    public function idsByActiveSlugs(array $slugs): array
    {
        return $this->categories->idsByActiveSlugs($slugs);
    }
}
