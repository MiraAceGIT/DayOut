<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Model\User\UserDao;
use App\Shared\Password;

/** Qui peut se connecter : identifiants (connexion, renvoi du lien), puis compte ni suspendu ni non confirme. */
final class LoginPolicy
{
    /**
     * Hash bcrypt (cout 12) d'un mot de passe jete : verifie pour une adresse inconnue, pour que la reponse prenne
     * le meme temps qu'avec un vrai compte (sinon la duree revelerait quelles adresses existent).
     */
    private const UNKNOWN_ACCOUNT_HASH = '$2y$12$tUotmzoESeVwm7QjK.x/6uaW3e/WSI7nNoZuaxjoP6rb4CvvWF1CW';

    public function __construct(private readonly UserDao $users)
    {
    }

    /**
     * @return array{id: int, password_hash: string, public_id: string, first_name: string, role: string,
     *               creator_status: string, banned: bool, email_verified: bool,
     *               school_id: ?int, school_short_name: ?string, school_latitude: ?float, school_longitude: ?float}
     */
    public function accountFor(LoginDto $dto): array
    {
        $account = $this->users->findForLogin($dto->email);
        $valid = Password::verify($dto->password, $account['password_hash'] ?? self::UNKNOWN_ACCOUNT_HASH);
        if ($account === null || !$valid) {
            throw AuthException::invalidCredentials();
        }
        return $account;
    }

    /**
     * Createur en attente : connexion autorisee, la publication reste bloquee par UserDao::canPublish.
     *
     * @param array{banned: bool, email_verified: bool} $account
     */
    public function assertCanSignIn(array $account): void
    {
        if ($account['banned']) {
            throw AuthException::suspended();
        }
        if (!$account['email_verified']) {
            throw AuthException::emailNotVerified();
        }
    }
}
