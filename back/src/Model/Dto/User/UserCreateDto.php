<?php
declare(strict_types=1);

namespace App\Model\Dto\User;

use App\Core\Validator;
use App\Core\ValidationException;
use App\Model\Enums\Role;

/** Corps de POST /v1/users (inscription), en camelCase (ADR 0002). La confirmation du mot de passe reste cote navigateur. */
final readonly class UserCreateDto
{
    public const PASSWORD_MIN = 8;

    /** bcrypt ignore ce qui depasse 72 octets : refuse plutot que tronque en silence. */
    public const PASSWORD_MAX_BYTES = 72;

    public const RADIUS_MIN = 1;

    public const RADIUS_MAX = 20;

    public const RADIUS_DEFAULT = 3;

    public const RULES = [
        // Profil demande : un createur reste `participant` tant qu'un admin n'a pas valide sa demande.
        'profile'          => 'required|string|in:' . Role::Participant->value . ',' . Role::Creator->value,
        'firstName'        => 'required|string|max:80',
        'lastName'         => 'required|string|max:80',
        'email'            => 'required|string|max:190|email',
        'schoolId'         => 'required|int|min:1|max:' . Validator::INT_UNSIGNED_MAX,
        'password'         => 'required|string|min:' . self::PASSWORD_MIN . '|max:' . self::PASSWORD_MAX_BYTES,
        'termsAccepted'    => 'required|bool',
        'interests'        => 'required|array|max:50',
        'searchRadiusKm'   => 'int|min:' . self::RADIUS_MIN . '|max:' . self::RADIUS_MAX,
        'organizationName' => 'nullable|string|max:120',
        'individual'       => 'bool',
        // Piege a robots : champ cache du formulaire, qu'un humain ne remplit jamais (voir botTrapFilled).
        'website'          => 'nullable|string|max:500',
    ];

    /** @param list<string> $interests slugs de categories, sans doublon */
    public function __construct(
        public Role $profile,
        public string $firstName,
        public string $lastName,
        public string $email,
        public int $schoolId,
        public string $password,
        public array $interests,
        public int $searchRadiusKm = self::RADIUS_DEFAULT,
        public ?string $organizationName = null,
        public bool $individual = false,
        // Champ piege rempli : un robot. Le service fait semblant d'accepter (rien n'est cree) pour ne pas lui
        // apprendre quel champ l'a trahi.
        public bool $botTrapFilled = false,
    ) {
    }

    public static function fromArray(array $json): self
    {
        // E-mail et noms compares sans espaces autour ; l'adresse est stockee en minuscules.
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

    /**
     * Regles sur plusieurs champs ou sur le contenu d'un tableau, apres les regles simples.
     *
     * @param array<string, mixed> $clean
     * @return array<string, string> champ => message
     */
    private static function crossFieldErrors(array $clean): array
    {
        $errors = [];
        $password = $clean['password'];
        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            $errors['password'] = 'Must be at most ' . self::PASSWORD_MAX_BYTES . ' bytes';
        } elseif (preg_match('/\p{Lu}/u', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
            $errors['password'] = 'Must contain an uppercase letter and a digit';
        }
        if ($clean['termsAccepted'] !== true) {
            $errors['termsAccepted'] = 'The terms of use must be accepted';
        }

        $interests = $clean['interests'];
        if (!array_is_list($interests) || $interests === []
            || array_filter($interests, static fn (mixed $slug): bool => !is_string($slug) || $slug === '') !== []) {
            $errors['interests'] = 'Must be a non-empty list of category slugs';
        }

        $individual = $clean['individual'] ?? false;
        $organization = $clean['organizationName'] ?? null;
        if ($clean['profile'] === Role::Creator->value && !$individual && ($organization === null || $organization === '')) {
            $errors['organizationName'] = 'This field is required for a creator account (or set individual to true)';
        }
        return $errors;
    }
}
