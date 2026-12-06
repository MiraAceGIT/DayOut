<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\Validation\Invariant;
use App\Core\Validation\Validator;
use App\Model\User\Registration\UserCreateDto;

/**
 * Corps de POST /v1/sessions et POST /v1/verification-links. Pas de regle de complexite : elle vaut a l'inscription,
 * et un compte cree avant un changement de regle doit pouvoir se connecter.
 */
final readonly class LoginDto
{
    public const RULES = [
        'email'    => 'required|string|max:190|email',
        'password' => 'required|string|max:' . UserCreateDto::PASSWORD_MAX_BYTES,
    ];

    public function __construct(public string $email, public string $password)
    {
        Invariant::check($this, self::RULES);
    }

    public static function fromArray(array $json): self
    {
        if (isset($json['email']) && is_string($json['email'])) {
            $json['email'] = self::normalizeEmail($json['email']);
        }
        $clean = Validator::check($json, self::RULES);
        return new self($clean['email'], $clean['password']);
    }

    /** Adresse comme en base : sans espaces autour, en minuscules (partage avec LoginRateLimit). */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
