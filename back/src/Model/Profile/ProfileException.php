<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class ProfileException extends BusinessException
{
    public static function notFound(): self
    {
        return new self(ErrorKind::NotFound, 'PROFILE_NOT_FOUND', 'Profile not found');
    }

    public static function emailTaken(): self
    {
        return new self(ErrorKind::Conflict, 'EMAIL_TAKEN', 'This email address is already used by another account');
    }

    public static function creatorRequestNotAllowed(): self
    {
        return new self(ErrorKind::Conflict, 'CREATOR_REQUEST_NOT_ALLOWED', 'Only a participant without a pending or approved request can ask for creator status');
    }

    public static function adminAccount(): self
    {
        return new self(ErrorKind::Forbidden, 'ADMIN_ACCOUNT', 'An administrator account is deleted by another administrator');
    }

    public static function accountHasEvents(): self
    {
        return new self(ErrorKind::Conflict, 'ACCOUNT_HAS_EVENTS', 'Delete or hand over your events before deleting your account');
    }

    public static function emailChangeTokenInvalid(): self
    {
        return new self(ErrorKind::Invalid, 'EMAIL_CHANGE_TOKEN_INVALID', 'This confirmation link is invalid');
    }

    public static function emailChangeTokenExpired(): self
    {
        return new self(ErrorKind::Gone, 'EMAIL_CHANGE_TOKEN_EXPIRED', 'This confirmation link has expired');
    }
}
