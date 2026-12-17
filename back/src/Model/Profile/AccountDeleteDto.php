<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\Validator;
use App\Model\User\Registration\UserCreateDto;

final readonly class AccountDeleteDto
{
    public function __construct(public string $password)
    {
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, ['password' => 'required|string|max:' . UserCreateDto::PASSWORD_MAX_BYTES]);
        return new self($clean['password']);
    }
}
