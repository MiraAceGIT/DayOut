<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\User\Registration\UserCreateDto;

final readonly class ProfileUpdateDto
{
    private const FIELDS = ['firstName', 'lastName', 'interests', 'searchRadiusKm'];

    /** @return array<string, string> */
    public static function rules(): array
    {
        return Validator::forUpdate(array_intersect_key(UserCreateDto::RULES, array_flip(self::FIELDS)));
    }

    /** @param list<string>|null $interests */
    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?array $interests = null,
        public ?int $searchRadiusKm = null,
    ) {
    }

    public static function fromArray(array $json): self
    {
        foreach (['firstName', 'lastName'] as $field) {
            if (isset($json[$field]) && is_string($json[$field])) {
                $json[$field] = trim($json[$field]);
            }
        }
        $rules = self::rules();
        $clean = Validator::check($json, $rules);
        if ($clean === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys($rules)) . ')');
        }
        $interests = $clean['interests'] ?? null;
        $interestsError = $interests === null ? null : UserCreateDto::interestsError($interests);
        if ($interestsError !== null) {
            throw ValidationException::field('interests', $interestsError);
        }

        return new self(
            firstName: $clean['firstName'] ?? null,
            lastName: $clean['lastName'] ?? null,
            interests: $interests === null ? null : array_values(array_unique($interests)),
            searchRadiusKm: isset($clean['searchRadiusKm']) ? (int) $clean['searchRadiusKm'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function userFields(): array
    {
        return array_filter([
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'search_radius_km' => $this->searchRadiusKm,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
