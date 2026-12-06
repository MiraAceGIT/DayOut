<?php
declare(strict_types=1);

namespace App\Model\User\EmailConfirmation;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class EmailConfirmationException extends BusinessException
{
    public static function tokenInvalid(): self
    {
        return new self(ErrorKind::Invalid, 'VERIFICATION_TOKEN_INVALID', 'Invalid confirmation link');
    }

    public static function tokenExpired(): self
    {
        return new self(ErrorKind::Gone, 'VERIFICATION_TOKEN_EXPIRED', 'This confirmation link has expired');
    }

    public static function tokenUsed(): self
    {
        return new self(ErrorKind::Gone, 'VERIFICATION_TOKEN_USED', 'This confirmation link has already been used');
    }
}
