<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Core\Orm\Connection;
use App\Model\Session\SessionService;
use App\Model\User\Registration\CreatorDisplayName;
use App\Shared\Password;
use PDOException;
use Throwable;

final class ProfileService
{
    private const ROW_STILL_REFERENCED = 1451;

    public function __construct(
        private readonly ProfileDao $profiles,
        private readonly ProfileInterestDao $interests,
        private readonly ProfileCreatorDao $creators,
        private readonly EmailChangeDao $emailChanges,
        private readonly ProfilePolicy $policy,
        private readonly ProfileAvatar $avatar,
        private readonly SessionService $sessions,
        private readonly Connection $connection,
        private readonly Clock $clock,
    ) {
    }

    public function find(string $userId): ProfileDto
    {
        return ProfileMapper::toDto(
            $this->profile($userId),
            $this->interests->slugsOf($userId),
            $this->emailChanges->pendingEmailOf($userId, $this->clock->now()),
        );
    }

    public function update(string $userId, ProfileUpdateDto $dto): ProfileDto
    {
        $this->profile($userId);
        $categoryIds = $dto->interests === null ? null : $this->policy->categoryIds($dto->interests);
        $this->connection->transaction(function () use ($userId, $dto, $categoryIds): void {
            if ($dto->userFields() !== []) {
                $this->profiles->updateFields($userId, $dto->userFields());
            }
            if ($categoryIds !== null) {
                $this->interests->replaceAll($userId, $categoryIds);
            }
        });

        Log::audit('profile.update', 'user', $userId);
        return $this->find($userId);
    }

    public function setAvatar(string $userId, string $bytes): ProfileDto
    {
        $previous = $this->avatarOf($userId);
        $url = $this->avatar->store($bytes);
        try {
            $this->profiles->updateAvatar($userId, $url);
        } catch (Throwable $e) {
            $this->avatar->delete($url);
            throw $e;
        }
        $this->avatar->delete($previous);

        Log::audit('profile.avatar', 'user', $userId);
        return $this->find($userId);
    }

    public function removeAvatar(string $userId): ProfileDto
    {
        $previous = $this->avatarOf($userId);
        $this->profiles->updateAvatar($userId, null);
        $this->avatar->delete($previous);

        Log::audit('profile.avatar_removed', 'user', $userId);
        return $this->find($userId);
    }

    public function changePassword(string $userId, PasswordChangeDto $dto): void
    {
        $this->policy->assertPassword($userId, $dto->currentPassword, 'currentPassword');
        $hash = Password::hash($dto->newPassword);
        $this->connection->transaction(function () use ($userId, $hash): void {
            $this->profiles->updatePassword($userId, $hash);
            $this->sessions->closeAllOf($userId, 'password_changed');
        });

        Log::audit('profile.password_change', 'user', $userId);
    }

    public function requestCreatorStatus(string $userId, CreatorRequestCreateDto $dto): ProfileDto
    {
        $profile = $this->profile($userId);
        $this->policy->assertCanRequestCreator($profile);
        $displayName = CreatorDisplayName::of((string) $profile['first_name'], (string) $profile['last_name'], $dto->organizationName);
        $this->connection->transaction(function () use ($userId, $displayName): void {
            $this->profiles->markCreatorPending($userId);
            $this->creators->saveRequest($userId, $displayName, $this->clock->now());
        });

        Log::audit('profile.creator_request', 'user', $userId);
        return $this->find($userId);
    }

    public function delete(string $userId, AccountDeleteDto $dto): void
    {
        $profile = $this->profile($userId);
        $this->policy->assertCanDelete($profile);
        $this->policy->assertPassword($userId, $dto->password, 'password');
        try {
            $this->profiles->deleteAccount($userId);
        } catch (PDOException $e) {
            throw ($e->errorInfo[1] ?? null) === self::ROW_STILL_REFERENCED ? ProfileException::accountHasEvents() : $e;
        }
        $this->avatar->delete(isset($profile['avatar_url']) ? (string) $profile['avatar_url'] : null);

        Log::audit('profile.delete', 'user', $userId);
    }

    private function avatarOf(string $userId): ?string
    {
        $url = $this->profile($userId)['avatar_url'] ?? null;
        return $url === null ? null : (string) $url;
    }

    /** @return array<string, mixed> */
    private function profile(string $userId): array
    {
        return $this->profiles->findFor($userId) ?? throw ProfileException::notFound();
    }
}
