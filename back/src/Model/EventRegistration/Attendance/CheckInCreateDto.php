<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;

/** Corps de POST /v1/events/{id}/check-ins : le code lu dans le QR code ou tape a la main. */
final readonly class CheckInCreateDto
{
    public const RULES = [
        'token' => 'required|string|max:64',
    ];

    public function __construct(public string $token)
    {
        Invariant::that($this, CheckInToken::isWellFormed($token), 'token', 'Must be a 32-character check-in code');
    }

    public static function fromArray(array $json): self
    {
        $token = CheckInToken::normalize(Validator::check($json, self::RULES)['token']);
        if (!CheckInToken::isWellFormed($token)) {
            throw ValidationException::field('token', 'Must be a 32-character check-in code');
        }
        return new self($token);
    }
}
