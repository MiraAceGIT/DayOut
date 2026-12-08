<?php
declare(strict_types=1);

namespace App\Model\User\Registration;

use App\Core\Clock;
use App\Core\Validation\ValidationException;
use App\Model\Category\CategoryService;
use App\Model\School\SchoolService;
use App\Model\User\EmailConfirmation\EmailVerificationDao;
use App\Model\User\UserDao;

final class RegistrationPolicy
{
    public function __construct(
        private readonly SchoolService $schools,
        private readonly CategoryService $categories,
        private readonly UserDao $users,
        private readonly EmailVerificationDao $verifications,
        private readonly Clock $clock,
    ) {
    }

    public function assertSchoolMatchesEmail(UserCreateDto $dto): void
    {
        $schoolDomain = $this->schools->emailDomainOfActive($dto->schoolId)
            ?? throw ValidationException::field('schoolId', 'Unknown or inactive school');
        $domain = self::domainOf($dto->email);
        if (!$this->schools->isAllowedEmailDomain($domain)) {
            throw ValidationException::field('email', 'This email domain does not belong to an allowed school');
        }
        if ($schoolDomain !== $domain) {
            throw ValidationException::field('email', 'This email does not match the selected school');
        }
    }

    /** @return array{id: string, keeps_email: bool}|null */
    public function existingAccount(string $email): ?array
    {
        $existing = $this->users->findByEmail($email);
        if ($existing === null) {
            return null;
        }
        $keepsEmail = $existing['email_verified'] || $this->verifications->hasUsableFor($existing['id'], $this->clock->now());
        return ['id' => $existing['id'], 'keeps_email' => $keepsEmail];
    }

    /**
     * @param list<string> $slugs
     * @return list<string>
     */
    public function categoryIds(array $slugs): array
    {
        $ids = $this->categories->idsByActiveSlugs($slugs);
        $unknown = array_diff($slugs, array_keys($ids));
        if ($unknown !== []) {
            throw ValidationException::field('interests', 'Unknown category: ' . implode(', ', $unknown));
        }
        return array_values($ids);
    }

    public static function domainOf(string $email): string
    {
        return substr($email, (int) strrpos($email, '@') + 1);
    }
}
