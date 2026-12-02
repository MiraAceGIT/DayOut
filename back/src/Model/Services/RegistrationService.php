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

/**
 * Inscription (participant ou createur) : regles d'acces (RegistrationPolicy), ecriture du compte, puis lien de
 * confirmation (EmailConfirmationService). La confirmation elle-meme est dans EmailConfirmationService.
 *
 * Anti-enumeration : la reponse (201, meme corps construit depuis la saisie) est la meme pour une vraie inscription,
 * une adresse qui a deja un compte et un robot. Seul le proprietaire de la boite apprend que le compte existe
 * (AccountExistsMail).
 */
final class RegistrationService
{
    /** SQLSTATE d'une contrainte violee (cle unique comprise), le meme sous MariaDB et SQLite. */
    private const SQLSTATE_INTEGRITY = '23000';

    /** Au plus un mail « compte existant » par adresse et par heure : pas d'inondation d'une boite via le formulaire. */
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
            // Meme reponse qu'une vraie inscription, rien cree ni envoye : le robot ne sait pas qu'il est repere
            // (ni si l'adresse a deja un compte). La limite par client compte cette « inscription ».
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
            // Deux inscriptions simultanees avec la meme adresse : la cle unique refuse la seconde, qui recoit la
            // meme reponse que si la premiere etait arrivee avant.
            $winner = $e->getCode() === self::SQLSTATE_INTEGRITY ? $this->users->findByEmail($dto->email) : null;
            if ($winner !== null) {
                return $this->answerExistingAccount($dto, $creatorStatus, $winner['id']);
            }
            throw $e;
        }
        $this->confirmations->purgeExpired();

        Log::audit('user.register', 'user', $id, 'success',
            ['creator_status' => $creatorStatus->value, 'replaced_unverified_user_id' => $replacedId]);

        // Lien dans la reponse seulement en demo (MAIL_DEMO, refuse au demarrage si APP_ENV=prod).
        return UserMapper::toRegisteredDto($dto, $creatorStatus, $this->config->mailDemo ? $link : null);
    }

    /**
     * Adresse deja prise (compte confirme, ou en attente avec un lien valable) : rien n'est cree ni remplace, le
     * proprietaire est prevenu par mail, et l'appelant recoit la reponse d'une inscription reussie.
     */
    private function answerExistingAccount(UserCreateDto $dto, CreatorStatus $creatorStatus, int $existingId): RegisteredUserDto
    {
        // Meme cout qu'une vraie inscription (bcrypt) : le temps de reponse ne trahit pas l'adresse.
        Password::hash($dto->password);

        $hitId = $this->limiter->hit(self::ACCOUNT_EXISTS_BUCKET, $dto->email, self::ACCOUNT_EXISTS_WINDOW);
        if ($this->limiter->count(self::ACCOUNT_EXISTS_BUCKET, $dto->email, self::ACCOUNT_EXISTS_WINDOW) > 1) {
            $this->limiter->cancel($hitId); // deja prevenu dans l'heure
        } else {
            $this->mailer->send($dto->email, AccountExistsMail::SUBJECT, AccountExistsMail::body($this->config->frontUrl));
        }
        Log::audit('user.register', 'user', $existingId, 'denied', ['reason' => 'email_taken']);

        return UserMapper::toRegisteredDto($dto, $creatorStatus, null);
    }

    /**
     * Tout ou rien. Le mail part en dernier, avant le COMMIT : s'il echoue, aucun compte n'est cree et l'etudiant peut
     * recommencer (sinon son adresse serait prise sans lien pour la confirmer).
     *
     * @param list<int> $categoryIds
     * @return array{0: int, 1: string} id du compte, lien de confirmation
     */
    private function create(UserCreateDto $dto, ?int $replacedId, array $categoryIds, CreatorStatus $creatorStatus): array
    {
        return $this->connection->transaction(function () use ($dto, $replacedId, $categoryIds, $creatorStatus): array {
            if ($replacedId !== null) {
                // ON DELETE CASCADE : interets, demande createur et anciens jetons partent avec lui.
                $this->users->deleteById($replacedId);
            }
            $id = $this->users->create(UserMapper::toRow($dto), [
                // Identifiant public (ADR 0002) : le seul expose par l'API, l'id reste interne.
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
