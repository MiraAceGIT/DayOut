<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class ContactException extends BusinessException
{
    public static function notFound(string $id): self
    {
        return new self(ErrorKind::NotFound, 'CONTACT_MESSAGE_NOT_FOUND', 'Contact message not found', ['id' => $id]);
    }

    public static function adminRequired(): self
    {
        return new self(ErrorKind::Forbidden, 'CONTACT_ADMIN_REQUIRED', 'Only administrators can read contact messages');
    }
}
