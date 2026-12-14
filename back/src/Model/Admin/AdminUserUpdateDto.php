<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;

/** Changement de role et/ou suspension ; seuls les champs fournis changent. */
final readonly class AdminUserUpdateDto
{
    public const RULES = [
        'role'      => 'in:participant,creator,admin',
        'suspended' => 'bool',
    ];

    public function __construct(
        public ?string $role = null,
        public ?bool $suspended = null,
    ) {
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);
        if ($clean === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys(self::RULES)) . ')');
        }

        return new self(role: $clean['role'] ?? null, suspended: $clean['suspended'] ?? null);
    }
}
