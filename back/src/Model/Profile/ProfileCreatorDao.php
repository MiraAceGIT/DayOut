<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Model\Common\Dao;
use DateTimeImmutable;

final class ProfileCreatorDao extends Dao
{
    protected const TABLE = 'creator_profiles';

    protected const PRIMARY_KEY = 'user_id';

    public function saveRequest(string $userId, string $displayName, DateTimeImmutable $at): void
    {
        $request = ['display_name' => $displayName, 'submitted_at' => $at, 'reviewed_at' => null, 'reviewed_by' => null, 'review_notes' => null];
        if ($this->table()->where('user_id', $userId)->exists()) {
            $this->table()->where('user_id', $userId)->update($request);
            return;
        }
        $this->table()->insert(['user_id' => $userId] + $request);
    }
}
