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
}
