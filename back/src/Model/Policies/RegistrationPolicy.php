<?php
declare(strict_types=1);

namespace App\Model\Policies;

use App\Core\Clock;
use App\Core\ValidationException;
use App\Model\Dao\Category\Category;
use App\Model\Dao\EmailVerification\EmailVerification;
use App\Model\Dao\School\School;
use App\Model\Dao\User\User;
use App\Model\Dto\User\UserCreateDto;

final class RegistrationPolicy
{
    public function __construct(
        private readonly School $schools,
        private readonly Category $categories,
        private readonly User $users,
        private readonly EmailVerification $verifications,
        private readonly Clock $clock,
    ) {
    }

    public function assertSchoolMatchesEmail(UserCreateDto $dto): void
    {
        $school = $this->schools->findActiveById($dto->schoolId)
            ?? throw ValidationException::field('schoolId', 'Unknown or inactive school');
        $domain = self::domainOf($dto->email);
        if (!$this->schools->activeDomainExists($domain)) {
            throw ValidationException::field('email', 'This email domain does not belong to an allowed school');
        }
        if ($school['email_domain'] !== $domain) {
            throw ValidationException::field('email', 'This email does not match the selected school');
        }
    }

    /** @return array{id: int, keeps_email: bool}|null */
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
     * @return list<int>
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
