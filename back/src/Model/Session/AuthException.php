<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class AuthException extends BusinessException
{
    /** Adresse inconnue ou mot de passe faux : meme reponse, on ne revele pas quelles adresses ont un compte. */
    public static function invalidCredentials(): self
    {
        return new self(ErrorKind::Unauthorized, 'INVALID_CREDENTIALS', 'Incorrect email or password');
    }

    /** Seulement apres un mot de passe correct, comme emailNotVerified. */
    public static function suspended(): self
    {
        return new self(ErrorKind::Forbidden, 'ACCOUNT_SUSPENDED', 'This account is suspended');
    }

    public static function emailNotVerified(): self
    {
        return new self(ErrorKind::Forbidden, 'EMAIL_NOT_VERIFIED', 'Confirm your email address before signing in');
    }

    public static function alreadyVerified(): self
    {
        return new self(ErrorKind::Conflict, 'EMAIL_ALREADY_VERIFIED', 'This email address is already confirmed');
    }
}
