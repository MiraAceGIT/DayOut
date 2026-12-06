<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\Config;
use App\Core\Log\Log;
use App\Core\Orm\Connection;
use App\Model\User\CreatorStatus;
use App\Model\User\EmailConfirmation\EmailConfirmationService;
use App\Model\User\EmailConfirmation\EmailVerificationDao;

/**
 * Nouveau lien de confirmation, propose quand la connexion repond EMAIL_NOT_VERIFIED. Parcours de connexion (memes
 * identifiants, memes limites) : il vit avec la session, et seule la session depend de User (pas l'inverse).
 * Mot de passe exige : sans lui, n'importe qui remplirait la boite d'un etudiant de liens qu'il n'a pas demandes.
 */
final class VerificationLinkService
{
    public function __construct(
        private readonly LoginPolicy $policy,
        private readonly EmailVerificationDao $verifications,
        private readonly EmailConfirmationService $confirmations,
        private readonly Connection $connection,
        private readonly Config $config,
    ) {
    }

    public function resend(LoginDto $dto): VerificationLinkDto
    {
        $account = $this->policy->accountFor($dto);
        if ($account['banned']) {
            throw AuthException::suspended();
        }
        if ($account['email_verified']) {
            throw AuthException::alreadyVerified();
        }

        $link = $this->connection->transaction(function () use ($account, $dto): string {
            $this->verifications->deleteUnusedFor($account['id']);
            $creator = $account['creator_status'] === CreatorStatus::Pending->value;
            return $this->confirmations->sendLink($account['id'], $dto->email, $account['first_name'], $creator);
        });

        Log::audit('user.verification_link_resent', 'user', $account['id']);
        return new VerificationLinkDto($this->config->mailDemo ? $link : null);
    }
}
