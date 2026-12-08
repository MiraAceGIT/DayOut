<?php
declare(strict_types=1);

namespace App\Model\Legal;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class LegalException extends BusinessException
{
    public static function notFound(string $slug): self
    {
        return new self(
            ErrorKind::NotFound,
            'LEGAL_PAGE_NOT_FOUND',
            'Legal page not found',
            ['slug' => $slug],
        );
    }
}
