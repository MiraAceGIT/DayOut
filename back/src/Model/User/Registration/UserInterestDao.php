<?php
declare(strict_types=1);

namespace App\Model\User\Registration;

use App\Model\Common\Dao;

final class UserInterestDao extends Dao
{
    protected const TABLE = 'user_interests';

    /** @param list<string> $categoryIds */
    public function addAll(string $userId, array $categoryIds): void
    {
        foreach (array_values(array_unique($categoryIds)) as $categoryId) {
            $this->table()->insert(['user_id' => $userId, 'category_id' => $categoryId]);
        }
    }
}
