<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\Log;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Model\User\EmailConfirmation\ConfirmationTokenIssuer;

final class EmailChangeService
{
    public function __construct(
        private readonly ProfileDao $profiles,
        private readonly EmailChangeDao $emailChanges,
        private readonly ProfilePolicy $policy,
        private readonly ConfirmationTokenIssuer $tokens,
        private readonly Mailer $mailer,
        private readonly Connection $connection,
        private readonly Clock $clock,
        private readonly Config $config,
    ) {
    }

    public function request(string $userId, EmailChangeCreateDto $dto): EmailChangeDto
    {
        $profile = $this->profiles->findFor($userId) ?? throw ProfileException::notFound();
        $this->policy->assertEmailChangeAllowed($dto, (string) $profile['email']);

        $token = $this->tokens->issue();
        $this->connection->transaction(fn () => $this->emailChanges->replaceFor($userId, $dto->email, $token->hash, $token->expiresAt));
        if ($this->profiles->emailExists($dto->email)) {
            Log::audit('profile.email_change_requested', 'user', $userId, 'denied', ['reason' => 'email_taken']);
            return new EmailChangeDto($dto->email, null);
        }
        $link = $this->config->frontUrl . '/confirm-email-change#token=' . $token->value;
        $this->mailer->send($dto->email, EmailChangeMail::SUBJECT, EmailChangeMail::body((string) $profile['first_name'], $link));

        Log::audit('profile.email_change_requested', 'user', $userId);
        return new EmailChangeDto($dto->email, $this->config->mailDemo ? $link : null);
    }

    public function confirm(string $token): void
    {
        if (!ConfirmationTokenIssuer::isWellFormed($token)) {
            throw ProfileException::emailChangeTokenInvalid();
        }
        $change = $this->emailChanges->findByTokenHash(ConfirmationTokenIssuer::hash($token))
            ?? throw ProfileException::emailChangeTokenInvalid();
        if ($this->tokens->isExpired($change['expires_at'])) {
            $this->emailChanges->deleteFor($change['user_id']);
            throw ProfileException::emailChangeTokenExpired();
        }

        $this->connection->transaction(function () use ($change): void {
            if ($this->profiles->emailExists($change['new_email'])) {
                throw ProfileException::emailTaken();
            }
            $this->profiles->changeEmail($change['user_id'], $change['new_email'], $this->clock->now());
            $this->emailChanges->deleteFor($change['user_id']);
        });

        Log::audit('profile.email_change_confirmed', 'user', $change['user_id']);
    }
}
