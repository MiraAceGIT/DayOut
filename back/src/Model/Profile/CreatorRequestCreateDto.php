<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\User\Registration\UserCreateDto;

final readonly class CreatorRequestCreateDto
{
    public function __construct(public ?string $organizationName)
    {
    }

    public static function fromArray(array $json): self
    {
        if (isset($json['organizationName']) && is_string($json['organizationName'])) {
            $json['organizationName'] = trim($json['organizationName']);
        }
        $clean = Validator::check($json, array_intersect_key(UserCreateDto::RULES, array_flip(['organizationName', 'individual'])));
        if ($clean['individual'] ?? false) {
            return new self(null);
        }
        $organization = $clean['organizationName'] ?? '';
        if ($organization === '') {
            throw ValidationException::field('organizationName', 'This field is required (or set individual to true)');
        }
        return new self($organization);
    }
}
