<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class AdminException extends BusinessException
{
    public static function userNotFound(string $id): self
    {
        return new self(ErrorKind::NotFound, 'USER_NOT_FOUND', 'User not found', ['id' => $id]);
    }

    public static function adminRequired(): self
    {
        return new self(ErrorKind::Forbidden, 'ADMIN_REQUIRED', 'Only administrators can manage users');
    }

    /** Un admin ne se supprime pas, ne se suspend pas et ne se retire pas son role. */
    public static function ownAccount(): self
    {
        return new self(ErrorKind::Forbidden, 'OWN_ACCOUNT', 'Administrators cannot change or delete their own account here');
    }

    public static function lastAdmin(): self
    {
        return new self(ErrorKind::Conflict, 'LAST_ADMIN', 'At least one active administrator must remain');
    }
}
