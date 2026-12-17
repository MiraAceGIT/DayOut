<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\ValidationException;
use App\Model\Category\CategoryService;
use App\Model\School\SchoolService;
use App\Model\User\CreatorStatus;
use App\Model\User\Role;
use App\Shared\Password;

final class ProfilePolicy
{
    public function __construct(
        private readonly ProfileDao $profiles,
        private readonly SchoolService $schools,
        private readonly CategoryService $categories,
    ) {
    }

    public function assertPassword(string $userId, string $password, string $field): void
    {
        $hash = $this->profiles->passwordHashOf($userId) ?? throw ProfileException::notFound();
        if (!Password::verify($password, $hash)) {
            throw ValidationException::field($field, 'Incorrect password');
        }
    }

    public function assertEmailChangeAllowed(EmailChangeCreateDto $dto, string $currentEmail): void
    {
        if ($dto->email === $currentEmail) {
            throw ValidationException::field('email', 'This is already your email address');
        }
        if (!$this->schools->isAllowedEmailDomain($dto->domain())) {
            throw ValidationException::field('email', 'This email domain does not belong to an allowed school');
        }
    }

    /** @param array<string, mixed> $profile */
    public function assertCanRequestCreator(array $profile): void
    {
        $status = CreatorStatus::from((string) $profile['creator_status']);
        if ($profile['role'] !== Role::Participant->value || !in_array($status, [CreatorStatus::None, CreatorStatus::Rejected], true)) {
            throw ProfileException::creatorRequestNotAllowed();
        }
    }

    /** @param array<string, mixed> $profile */
    public function assertCanDelete(array $profile): void
    {
        if ($profile['role'] === Role::Admin->value) {
            throw ProfileException::adminAccount();
        }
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
}
