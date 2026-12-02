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

/** Qui peut s'inscrire avec quoi : ecole et domaine de l'adresse, compte existant, centres d'interet. */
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

    /** Domaine autorise (ecole active) ET egal a celui de l'ecole choisie ; erreurs sous le champ concerne. */
    public function assertSchoolMatchesEmail(UserCreateDto $dto): void
    {
        $school = $this->schools->findActiveById($dto->schoolId)
            ?? throw ValidationException::field('school_id', 'Unknown or inactive school');
        $domain = self::domainOf($dto->email);
        if (!$this->schools->activeDomainExists($domain)) {
            throw ValidationException::field('email', 'This email domain does not belong to an allowed school');
        }
        if ($school['email_domain'] !== $domain) {
            throw ValidationException::field('email', 'This email does not match the selected school');
        }
    }

    /**
     * Compte qui porte deja cette adresse, null s'il n'y en a pas. `keeps_email` : compte confirme, ou non confirme
     * avec un lien encore valable (24 h) ; l'adresse reste a lui. Sinon (lien expire), le compte sera remplace, sans
     * quoi une adresse prise par erreur (faute de frappe, inscription au nom d'un autre) le resterait pour toujours.
     * Le service repond pareil dans tous les cas : ni l'existence du compte ni son etat ne fuient.
     *
     * @return array{id: int, keeps_email: bool}|null
     */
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
     * Slugs -> identifiants des categories actives ; un slug inconnu ou desactive est refuse (422 sur `interests`).
     *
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

    /** $email deja en minuscules (UserCreateDto). */
    public static function domainOf(string $email): string
    {
        return substr($email, (int) strrpos($email, '@') + 1);
    }
}
