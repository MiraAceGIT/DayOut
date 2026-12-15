<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Model\Common\Dao;
use App\Model\Common\PageRequest;
use DateTimeImmutable;

final class ContactMessageDao extends Dao
{
    protected const TABLE = 'contact_messages';
    protected const COLUMNS = ['id', 'name', 'email', 'subject', 'body', 'handled', 'handled_at', 'created_at'];
    protected const FILLABLE = ['user_id', 'name', 'email', 'subject', 'body'];
    protected const CASTS = ['id' => 'string', 'handled' => 'bool', 'handled_at' => 'datetime', 'created_at' => 'datetime'];

    public const SORT_MAP = ['createdAt' => 'created_at'];

    /** Non traites d'abord, puis du plus recent au plus ancien. @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function findManyForAdmin(PageRequest $page): array
    {
        return $this->paginate($this->query()->orderBy('handled'), $page, self::SORT_MAP);
    }

    public function findForAdminById(string $id): ?array
    {
        return $this->find($id);
    }

    /** Ne touche pas un message deja traite (date et administrateur d'origine gardes). @return int lignes modifiees */
    public function markHandled(string $id, string $adminId, DateTimeImmutable $at): int
    {
        return $this->updateWhere(
            $this->table()->where('id', $id)->where('handled', false),
            [],
            ['handled' => true, 'handled_at' => $at, 'handled_by' => $adminId],
        );
    }
}
