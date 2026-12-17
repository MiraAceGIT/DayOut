<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\User\Registration\UserCreateDto;

final readonly class PasswordChangeDto
{
    public const RULES = [
        'currentPassword' => 'required|string|max:' . UserCreateDto::PASSWORD_MAX_BYTES,
        'newPassword'     => 'required|string|min:' . UserCreateDto::PASSWORD_MIN . '|max:' . UserCreateDto::PASSWORD_MAX_BYTES,
    ];

    public function __construct(public string $currentPassword, public string $newPassword)
    {
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);
        $error = UserCreateDto::passwordError($clean['newPassword'])
            ?? ($clean['newPassword'] === $clean['currentPassword'] ? 'Must differ from the current password' : null);
        if ($error !== null) {
            throw ValidationException::field('newPassword', $error);
        }
        return new self($clean['currentPassword'], $clean['newPassword']);
    }
}
