<?php
declare(strict_types=1);

namespace App\Model\Exceptions;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class RegistrationException extends BusinessException
{
    public static function tokenInvalid(): self
    {
        return new self(ErrorKind::Invalid, 'VERIFICATION_TOKEN_INVALID', 'Invalid confirmation link');
    }

    /** 410 Gone, comme un lien deja utilise : il a existe mais ne servira plus jamais (un lien inconnu = 422). */
    public static function tokenExpired(): self
    {
        return new self(ErrorKind::Gone, 'VERIFICATION_TOKEN_EXPIRED', 'This confirmation link has expired');
    }

    /** 410 Gone : le lien a existe mais ne servira plus jamais (consomme), a la difference d'un lien inconnu (422). */
    public static function tokenUsed(): self
    {
        return new self(ErrorKind::Gone, 'VERIFICATION_TOKEN_USED', 'This confirmation link has already been used');
    }
}
