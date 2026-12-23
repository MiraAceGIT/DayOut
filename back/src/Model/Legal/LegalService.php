<?php
declare(strict_types=1);

namespace App\Model\Legal;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\User\UserService;

/** Pages legales : toutes se lisent, seules les CGU et les mentions legales se modifient, de la meme facon. */
final class LegalService
{
    /** Pages modifiables depuis le back-office (EDITABLE_LEGAL_PAGES cote front). */
    private const EDITABLE_SLUGS = ['cgu', 'mentions-legales'];

    public function __construct(
        private readonly LegalDao $legal,
        private readonly UserService $users,
        private readonly Clock $clock,
    ) {
    }

    public function findBySlug(string $slug): LegalDto
    {
        $row = $this->legal->findBySlug($slug);

        return LegalMapper::toDto($row ?? throw LegalException::notFound($slug));
    }

    /**
     * Une page hors back-office est introuvable en ecriture, meme si elle se lit.
     * updated_at pose ici : ON UPDATE CURRENT_TIMESTAMP ne bouge pas si le texte envoye est identique.
     */
    public function update(string $slug, LegalUpdateDto $dto, string $userId): LegalDto
    {
        if (!$this->users->isAdmin($userId)) {
            throw LegalException::adminRequired();
        }
        if (!in_array($slug, self::EDITABLE_SLUGS, true)) {
            throw LegalException::notFound($slug);
        }
        $this->findBySlug($slug);
        $this->legal->updateById($slug, LegalMapper::toUpdateRow($dto), ['updated_at' => $this->clock->now()]);
        Log::audit('legal.update', 'legal_page', $slug, 'success', ['user_id' => $userId, 'fields' => $dto->provided]);

        return $this->findBySlug($slug);
    }
}
