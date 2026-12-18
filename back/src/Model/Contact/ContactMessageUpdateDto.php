<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;

/** Seul changement possible : marquer le message comme traite. */
final readonly class ContactMessageUpdateDto
{
    public const RULES = [
        'handled' => 'required|bool',
    ];

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);
        if ($clean['handled'] !== true) {
            throw ValidationException::field('handled', 'Must be true: a handled message cannot be reopened');
        }

        return new self();
    }
}
