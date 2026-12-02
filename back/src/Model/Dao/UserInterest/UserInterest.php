<?php
declare(strict_types=1);

namespace App\Model\Dao\UserInterest;

use App\Model\Dao\Dao;

final class UserInterest extends Dao
{
    protected const TABLE = 'user_interests';

    /** @param list<int> $categoryIds */
    public function addAll(int $userId, array $categoryIds): void
    {
        foreach (array_values(array_unique($categoryIds)) as $categoryId) {
            $this->table()->insert(['user_id' => $userId, 'category_id' => $categoryId]);
        }
    }
}
