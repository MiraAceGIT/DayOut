<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Model\Common\Dao;

final class ProfileInterestDao extends Dao
{
    protected const TABLE = 'user_interests';

    /** @return list<string> */
    public function slugsOf(string $userId): array
    {
        $rows = $this->table()
            ->select('c.slug')
            ->join('categories AS c', 'c.id', '=', 'user_interests.category_id')
            ->where('user_interests.user_id', $userId)
            ->orderBy('c.slug')
            ->get();
        return array_values(array_map(static fn (array $row): string => (string) $row['slug'], $rows));
    }

    /** @param list<string> $categoryIds */
    public function replaceAll(string $userId, array $categoryIds): void
    {
        $this->table()->where('user_id', $userId)->delete();
        foreach (array_values(array_unique($categoryIds)) as $categoryId) {
            $this->table()->insert(['user_id' => $userId, 'category_id' => $categoryId]);
        }
    }
}
