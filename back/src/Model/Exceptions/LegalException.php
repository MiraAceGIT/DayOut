<?php
declare(strict_types=1);

namespace App\Model\Exceptions;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use App\Model\Enums\LegalPageType;

final class LegalException extends BusinessException
{
    public static function notFound(LegalPageType $type): self
    {
        return new self(ErrorKind::NotFound, 'LEGAL_PAGE_NOT_FOUND', 'Legal page not found', ['type' => $type->value]);
    }

    public static function adminRequired(): self
    {
        return new self(ErrorKind::Forbidden, 'LEGAL_ADMIN_REQUIRED', 'Only administrators can edit legal pages');
    }
}
