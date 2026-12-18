<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\Validator;
use App\Model\User\Registration\UserCreateDto;

final readonly class EmailChangeCreateDto
{
    public function __construct(public string $email, public string $currentPassword)
    {
    }

    public static function fromArray(array $json): self
    {
        if (isset($json['email']) && is_string($json['email'])) {
            $json['email'] = mb_strtolower(trim($json['email']));
        }
        $clean = Validator::check($json, [
            'email'           => UserCreateDto::RULES['email'],
            'currentPassword' => PasswordChangeDto::RULES['currentPassword'],
        ]);
        return new self($clean['email'], $clean['currentPassword']);
    }

    public function domain(): string
    {
        return substr($this->email, (int) strrpos($this->email, '@') + 1);
    }
}
