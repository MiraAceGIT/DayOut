<?php
declare(strict_types=1);

namespace App\Model\Services;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\Dao\Legal\LegalPage;
use App\Model\Dao\User\User;
use App\Model\Dto\Legal\LegalPageDto;
use App\Model\Dto\Legal\LegalPageUpdateDto;
use App\Model\Enums\LegalPageType;
use App\Model\Exceptions\LegalException;
use App\Model\Mappers\LegalPageMapper;

/** CGU et mentions legales : meme lecture, meme edition, seul le type change. */
final class LegalService
{
    public function __construct(
        private readonly LegalPage $pages,
        private readonly User $users,
        private readonly Clock $clock,
    ) {
    }

    public function findOne(LegalPageType $type): LegalPageDto
    {
        $row = $this->pages->findBySlug($type->slug()) ?? throw LegalException::notFound($type);

        return LegalPageMapper::toDto($row, $type);
    }

    /** updated_at pose ici : ON UPDATE CURRENT_TIMESTAMP ne bouge pas si le texte envoye est identique. */
    public function update(LegalPageType $type, LegalPageUpdateDto $dto, int $userId): LegalPageDto
    {
        if (!$this->users->isAdmin($userId)) {
            throw LegalException::adminRequired();
        }
        $this->findOne($type);
        $this->pages->updateById($type->slug(), LegalPageMapper::toUpdateRow($dto), ['updated_at' => $this->clock->now()]);
        Log::audit('legal.update', 'legal_page', $type->slug(), 'success', ['user_id' => $userId, 'fields' => $dto->provided]);

        return $this->findOne($type);
    }
}
