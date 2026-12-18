<?php
declare(strict_types=1);

namespace App\Model\User\Registration;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\User\Role;

final readonly class UserCreateDto
{
    public const PASSWORD_MIN = 12;

    /** bcrypt ignore ce qui depasse 72 octets : refuse plutot que tronque en silence. */
    public const PASSWORD_MAX_BYTES = 72;

    public const RADIUS_MIN = 1;

    public const RADIUS_MAX = 20;

    public const RADIUS_DEFAULT = 3;

    public const RULES = [
        'profile'          => 'required|string|in:' . Role::Participant->value . ',' . Role::Creator->value,
        'firstName'        => 'required|string|max:80',
        'lastName'         => 'required|string|max:80',
        'email'            => 'required|string|max:190|email',
        'schoolId'         => 'required|uuid',
        'password'         => 'required|string|min:' . self::PASSWORD_MIN . '|max:' . self::PASSWORD_MAX_BYTES,
        'termsAccepted'    => 'required|bool',
        'interests'        => 'required|array|max:50',
        'searchRadiusKm'   => 'int|min:' . self::RADIUS_MIN . '|max:' . self::RADIUS_MAX,
        'organizationName' => 'nullable|string|max:120',
        'individual'       => 'bool',
        'website'          => 'nullable|string|max:500',
    ];

    /** @param list<string> $interests */
    public function __construct(
        public Role $profile,
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $schoolId,
        public string $password,
        public array $interests,
        public int $searchRadiusKm = self::RADIUS_DEFAULT,
        public ?string $organizationName = null,
        public bool $individual = false,
        public bool $botTrapFilled = false,
    ) {
        Invariant::check($this, array_intersect_key(self::RULES, array_flip([
            'firstName', 'lastName', 'email', 'schoolId', 'password', 'interests', 'searchRadiusKm', 'organizationName', 'individual',
        ])));
        Invariant::that($this, !in_array('', $interests, true), 'interests', 'Must not contain an empty slug');
        Invariant::that($this, $profile === Role::Creator || (!$individual && $organizationName === null),
            'organizationName', 'Only a creator account has an organization');
        Invariant::that($this, $profile !== Role::Creator || $individual || ($organizationName ?? '') !== '',
            'organizationName', 'Required for a creator account that is not an individual');
    }

    public static function fromArray(array $json): self
    {
        foreach (['email', 'firstName', 'lastName', 'organizationName'] as $field) {
            if (isset($json[$field]) && is_string($json[$field])) {
                $json[$field] = trim($json[$field]);
            }
        }
        if (isset($json['email']) && is_string($json['email'])) {
            $json['email'] = mb_strtolower($json['email']);
        }

        $clean = Validator::check($json, self::RULES);
        $errors = self::crossFieldErrors($clean);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $creator = $clean['profile'] === Role::Creator->value;
        $individual = $creator && ($clean['individual'] ?? false);

        return new self(
            profile: Role::from($clean['profile']),
            firstName: $clean['firstName'],
            lastName: $clean['lastName'],
            email: $clean['email'],
            schoolId: $clean['schoolId'],
            password: $clean['password'],
            interests: array_values(array_unique($clean['interests'])),
            searchRadiusKm: $clean['searchRadiusKm'] ?? self::RADIUS_DEFAULT,
            organizationName: $creator && !$individual ? $clean['organizationName'] : null,
            individual: $individual,
            botTrapFilled: trim((string) ($clean['website'] ?? '')) !== '',
        );
    }

    public function isCreator(): bool
    {
        return $this->profile === Role::Creator;
    }

    public static function passwordError(string $password): ?string
    {
        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            return 'Must be at most ' . self::PASSWORD_MAX_BYTES . ' bytes';
        }
        if (preg_match('/\p{Lu}/u', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
            return 'Must contain an uppercase letter and a digit';
        }
        return null;
    }

    /** @param array<mixed> $interests */
    public static function interestsError(array $interests): ?string
    {
        if (!array_is_list($interests) || $interests === []
            || array_filter($interests, static fn (mixed $slug): bool => !is_string($slug) || $slug === '') !== []) {
            return 'Must be a non-empty list of category slugs';
        }
        return null;
    }

    /**
     * @param array<string, mixed> $clean
     * @return array<string, string>
     */
    private static function crossFieldErrors(array $clean): array
    {
        $errors = [];
        $passwordError = self::passwordError($clean['password']);
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        }
        if ($clean['termsAccepted'] !== true) {
            $errors['termsAccepted'] = 'The terms of use must be accepted';
        }

        $interestsError = self::interestsError($clean['interests']);
        if ($interestsError !== null) {
            $errors['interests'] = $interestsError;
        }

        $individual = $clean['individual'] ?? false;
        $organization = $clean['organizationName'] ?? null;
        if ($clean['profile'] === Role::Creator->value && !$individual && ($organization === null || $organization === '')) {
            $errors['organizationName'] = 'This field is required for a creator account (or set individual to true)';
        }
        return $errors;
    }
}
