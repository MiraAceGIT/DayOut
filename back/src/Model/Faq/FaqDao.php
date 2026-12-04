<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;

final class FaqDao extends Dao
{
    protected const TABLE = 'faq_entries';
    protected const COLUMNS = ['id', 'question', 'answer', 'sort_order', 'active'];
    protected const FILLABLE = ['question', 'answer', 'sort_order', 'active'];
    protected const CASTS = ['id' => 'string', 'sort_order' => 'int', 'active' => 'bool'];

    public const SORT_MAP = [
        'sortOrder' => 'sort_order',
        'question'  => 'question',
        'createdAt' => 'created_at',
    ];

    /** @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function findManyVisible(?FaqSearchParams $params = null): array
    {
        $params ??= new FaqSearchParams();
        $query = $this->visible();

        if ($params->text !== null) {
            $like = self::containsPattern($params->text);
            $query->whereRaw("question LIKE ? ESCAPE '!' OR answer LIKE ? ESCAPE '!'", [$like, $like]);
        }
        if ($params->ids) {
            $query->whereIn('id', $params->ids);
        }

        return $this->paginate($query, $params->page, self::SORT_MAP);
    }

    public function findVisibleById(string $id): ?array
    {
        return $this->visible()->where('id', $id)->first();
    }

    public function findForWriteById(string $id): ?array
    {
        return $this->find($id);
    }

    private function visible(): QueryBuilder
    {
        return $this->query()->where('active', true);
    }
}
