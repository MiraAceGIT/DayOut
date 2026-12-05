<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\Log;
use App\Model\Creator\CreatorStatus;
use App\Model\User\Role;
use App\Model\User\UserDao;
use App\Shared\Password;
use App\Shared\SecureToken;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Chaque connexion ouvre une session neuve (equivalent de session_regenerate_id) et ferme celle que le navigateur
 * presentait deja.
 */
final class SessionService
{
    /** Activite enregistree au plus une fois par minute : pas une ecriture en base a chaque requete. */
    private const TOUCH_INTERVAL_SECONDS = 60;

    public function __construct(
        private readonly UserDao $users,
        private readonly SessionDao $sessions,
        private readonly LoginPolicy $policy,
        private readonly Clock $clock,
        private readonly Config $config,
    ) {
    }

    public function login(LoginDto $dto, ?string $previousToken = null): OpenedSession
    {
        try {
            $account = $this->policy->accountFor($dto);
        } catch (AuthException $e) {
            Log::audit('auth.login', 'user', null, 'failure', ['reason' => 'invalid_credentials']);
            throw $e;
        }
        try {
            $this->policy->assertCanSignIn($account);
        } catch (AuthException $e) {
            Log::audit('auth.login', 'user', $account['id'], 'denied', ['reason' => strtolower($e->errorCode)]);
            throw $e;
        }

        $now = $this->clock->now();
        $ttlSeconds = $this->config->sessionTtlHours * 3600;
        $expiresAt = $now->add(new DateInterval('PT' . $ttlSeconds . 'S'));
        $token = SecureToken::generate();
        $csrfToken = SecureToken::generate();
        if ($previousToken !== null) {
            $this->sessions->deleteByTokenHash(SecureToken::hash($previousToken));
        }
        $this->sessions->createFor($account['id'], SecureToken::hash($token), $csrfToken, $now, $expiresAt);
        // Hash du seed (cout 10) : remplace au cout actuel a la premiere connexion.
        $rehash = Password::needsRehash($account['password_hash']) ? Password::hash($dto->password) : null;
        $this->users->recordLogin($account['id'], $now, $rehash);
        $this->sessions->deleteEnded($now, $this->idleSince($now));

        Log::audit('auth.login', 'user', $account['id'], 'success', ['role' => $account['role']]);
        return new OpenedSession($token, self::dto($account, $csrfToken, $expiresAt), $ttlSeconds);
    }

    /** Session valable de ce jeton : ni expiree ni inactive, compte ni suspendu ni non confirme ; null sinon. */
    public function find(?string $token): ?AuthenticatedSession
    {
        if ($token === null) {
            return null;
        }
        $hash = SecureToken::hash($token);
        $now = $this->clock->now();
        $row = $this->sessions->findActive($hash, $now, $this->idleSince($now));
        if ($row === null) {
            return null;
        }
        if ($row['banned'] || !$row['email_verified']) {
            // Compte suspendu ou plus confirme : la session ne servira plus jamais, elle disparait tout de suite.
            $reason = $row['banned'] ? 'account_suspended' : 'email_unverified';
            Log::audit('auth.session_invalidated', 'user', $row['user_id'], 'revoked', ['reason' => $reason]);
            $this->sessions->deleteByTokenHash($hash);
            return null;
        }
        $lastSeenAt = new DateTimeImmutable($row['last_seen_at'], new DateTimeZone('UTC'));
        if ($now->getTimestamp() - $lastSeenAt->getTimestamp() >= self::TOUCH_INTERVAL_SECONDS) {
            $this->sessions->touch($hash, $now);
        }
        $expiresAt = new DateTimeImmutable($row['expires_at'], new DateTimeZone('UTC'));
        return new AuthenticatedSession($row['user_id'], self::dto($row, $row['csrf_token'], $expiresAt));
    }

    /** La session disparait de la base : le jeton du cookie ne vaut plus rien, meme copie. */
    public function logout(?string $token, ?string $userId): void
    {
        if ($token !== null) {
            $this->sessions->deleteByTokenHash(SecureToken::hash($token));
        }
        if ($userId !== null) {
            Log::audit('auth.logout', 'user', $userId);
        }
    }

    /** Ferme toutes les sessions du compte, sur tous les appareils (changement de mot de passe, suspension...). */
    public function closeAllOf(string $userId, string $reason): void
    {
        $closed = $this->sessions->deleteAllOf($userId);
        Log::audit('auth.sessions_closed', 'user', $userId, 'revoked', ['reason' => $reason, 'count' => $closed]);
    }

    private function idleSince(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->sub(new DateInterval('PT' . $this->config->sessionIdleMinutes . 'M'));
    }

    /**
     * @param array{id: string, first_name: string, role: string, creator_status: string,
     *              school_id?: ?string, school_short_name?: ?string, school_latitude?: ?float, school_longitude?: ?float} $account
     */
    private static function dto(array $account, string $csrfToken, DateTimeImmutable $expiresAt): SessionDto
    {
        $school = null;
        if (($account['school_id'] ?? null) !== null) {
            $school = new SessionSchoolDto(
                $account['school_id'],
                $account['school_short_name'] ?? '',
                $account['school_latitude'] ?? null,
                $account['school_longitude'] ?? null,
            );
        }
        return new SessionDto(
            new SessionUserDto(
                $account['id'],
                $account['first_name'],
                Role::from($account['role']),
                CreatorStatus::from($account['creator_status']),
                $school,
            ),
            $csrfToken,
            $expiresAt->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM),
        );
    }
}
