<?php
declare(strict_types=1);

namespace App\Model\Services;

use App\Core\Config;
use App\Core\Http\RateLimiter;
use App\Core\Log\Log;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Model\Dao\CreatorProfile\CreatorProfile;
use App\Model\Dao\User\User;
use App\Model\Dao\UserInterest\UserInterest;
use App\Model\DomainServices\CreatorDisplayName;
use App\Model\Dto\User\RegisteredUserDto;
use App\Model\Dto\User\UserCreateDto;
use App\Model\Enums\CreatorStatus;
use App\Model\Enums\Role;
use App\Model\Mails\AccountExistsMail;
use App\Model\Mappers\UserMapper;
use App\Model\Policies\RegistrationPolicy;
use App\Shared\Password;
use App\Shared\Uuid7;
use PDOException;

final class RegistrationService
{
    private const SQLSTATE_INTEGRITY = '23000';

    private const ACCOUNT_EXISTS_BUCKET = 'account_exists_mail';
    private const ACCOUNT_EXISTS_WINDOW = 3600;

    public function __construct(
        private readonly User $users,
        private readonly UserInterest $interests,
        private readonly CreatorProfile $creatorProfiles,
        private readonly Connection $connection,
        private readonly RegistrationPolicy $policy,
        private readonly EmailConfirmationService $confirmations,
        private readonly Mailer $mailer,
        private readonly RateLimiter $limiter,
        private readonly Config $config,
    ) {
    }

    public function register(UserCreateDto $dto): RegisteredUserDto
    {
        $creatorStatus = $dto->isCreator() ? CreatorStatus::Pending : CreatorStatus::None;
        if ($dto->botTrapFilled) {
            // Robot : meme reponse qu'une vraie inscription, sans rien creer ni envoyer.
            Log::audit('user.register', 'user', null, 'blocked', ['reason' => 'bot_trap']);
            return UserMapper::toRegisteredDto($dto, $creatorStatus, null);
        }

        // Toute la saisie est validee AVANT de regarder si l'adresse a un compte : une 422 ne doit pas en dependre.
        $this->policy->assertSchoolMatchesEmail($dto);
        $categoryIds = $this->policy->categoryIds($dto->interests);
        $existing = $this->policy->existingAccount($dto->email);
        if ($existing !== null && $existing['keeps_email']) {
            return $this->answerExistingAccount($dto, $creatorStatus, $existing['id']);
        }
        $replacedId = $existing['id'] ?? null;

        try {
            [$id, $link] = $this->create($dto, $replacedId, $categoryIds, $creatorStatus);
        } catch (PDOException $e) {
            // Inscription simultanee avec la meme adresse : la cle unique refuse la seconde, qui recoit la meme reponse.
            $winner = $e->getCode() === self::SQLSTATE_INTEGRITY ? $this->users->findByEmail($dto->email) : null;
            if ($winner !== null) {
                return $this->answerExistingAccount($dto, $creatorStatus, $winner['id']);
            }
            throw $e;
        }
        $this->confirmations->purgeExpired();

        Log::audit('user.register', 'user', $id, 'success',
            ['creator_status' => $creatorStatus->value, 'replaced_unverified_user_id' => $replacedId]);

        return UserMapper::toRegisteredDto($dto, $creatorStatus, $this->config->mailDemo ? $link : null);
    }

    private function answerExistingAccount(UserCreateDto $dto, CreatorStatus $creatorStatus, int $existingId): RegisteredUserDto
    {
        // Meme cout qu'une vraie inscription (bcrypt) : le temps de reponse ne trahit pas l'adresse.
        Password::hash($dto->password);

        $hitId = $this->limiter->hit(self::ACCOUNT_EXISTS_BUCKET, $dto->email, self::ACCOUNT_EXISTS_WINDOW);
        if ($this->limiter->count(self::ACCOUNT_EXISTS_BUCKET, $dto->email, self::ACCOUNT_EXISTS_WINDOW) > 1) {
            $this->limiter->cancel($hitId);
        } else {
            $this->mailer->send($dto->email, AccountExistsMail::SUBJECT, AccountExistsMail::body($this->config->frontUrl));
        }
        Log::audit('user.register', 'user', $existingId, 'denied', ['reason' => 'email_taken']);

        return UserMapper::toRegisteredDto($dto, $creatorStatus, null);
    }

    /**
     * @param list<int> $categoryIds
     * @return array{0: int, 1: string}
     */
    private function create(UserCreateDto $dto, ?int $replacedId, array $categoryIds, CreatorStatus $creatorStatus): array
    {
        return $this->connection->transaction(function () use ($dto, $replacedId, $categoryIds, $creatorStatus): array {
            if ($replacedId !== null) {
                // ON DELETE CASCADE : interets, demande createur et anciens jetons partent avec lui.
                $this->users->deleteById($replacedId);
            }
            $id = $this->users->create(UserMapper::toRow($dto), [
                'public_id'      => Uuid7::generate(),
                'email_domain'   => RegistrationPolicy::domainOf($dto->email),
                'password_hash'  => Password::hash($dto->password),
                'role'           => Role::Participant->value,
                'creator_status' => $creatorStatus->value,
            ]);
            $this->interests->addAll($id, $categoryIds);
            if ($dto->isCreator()) {
                $this->creatorProfiles->createFor($id, CreatorDisplayName::of($dto->firstName, $dto->lastName, $dto->organizationName));
            }
            return [$id, $this->confirmations->sendLink($id, $dto->email, $dto->firstName, $dto->isCreator())];
        });
    }
}
