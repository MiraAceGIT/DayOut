<?php
declare(strict_types=1);

namespace App\Model\User\Registration;

use App\Model\Common\Dao;

final class CreatorProfileDao extends Dao
{
    protected const TABLE = 'creator_profiles';

    protected const PRIMARY_KEY = 'user_id';

    protected const FILLABLE = ['display_name'];

    public function createFor(string $userId, string $displayName): void
    {
        $this->create(['display_name' => $displayName], ['user_id' => $userId]);
    }
}
