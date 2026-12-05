<?php
declare(strict_types=1);

namespace App\Model\Common;

use App\Core\Orm\Caster;
use App\Core\Orm\Connection;
use App\Core\Orm\Query\QueryBuilder;
use App\Core\Orm\Rows;
use App\Core\ValidationException;
use App\Shared\Uuid7;
use LogicException;

abstract class Dao
{
    protected const TABLE = '';

    protected const PRIMARY_KEY = 'id';

    protected const COLUMNS = ['*'];

    protected const FILLABLE = [];

    protected const CASTS = [];

    private Connection $connection;

    public function __construct(Connection $connection)
    {
        if (static::TABLE === '') {
            throw new LogicException(static::class . ' must define TABLE');
        }
        $this->connection = $connection;
    }

    // find / findMany / all ignorent la visibilite (ex. `published`) : exposer des methodes nommees.
    protected function find(int|string $id): ?array
    {
        return $this->query()->where(static::PRIMARY_KEY, $id)->first();
    }

    /** @return array<int|string, array<string, mixed>> */
    protected function findMany(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }
        return Rows::keyBy($this->query()->whereIn(static::PRIMARY_KEY, $ids)->get(), static::PRIMARY_KEY);
    }

    protected function all(): array
    {
        return $this->query()->get();
    }

    public function create(array $input, array $server = []): string
    {
        $row = $this->row($input, $server);
        if (!isset($row[static::PRIMARY_KEY])) {
            $row[static::PRIMARY_KEY] = Uuid7::generate();
        }
        $this->table()->insert($row);
        return (string) $row[static::PRIMARY_KEY];
    }

    public function updateById(int|string $id, array $input, array $server = []): int
    {
        return $this->table()
            ->where(static::PRIMARY_KEY, $id)
            ->update($this->row($input, $server));
    }

    protected function updateWhere(QueryBuilder $query, array $input, array $server = []): int
    {
        return $query->update($this->row($input, $server));
    }

    public function deleteById(int|string $id): int
    {
        return $this->table()->where(static::PRIMARY_KEY, $id)->delete();
    }

    /**
     * @param array<string, string> $sortMap
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    protected function paginate(QueryBuilder $query, PageRequest $page, array $sortMap): array
    {
        $total = $query->count();

        $column    = $sortMap[$page->sortBy ?? ''] ?? (reset($sortMap) ?: throw new LogicException('Empty sort map'));
        $direction = $page->sortDir === 'desc' ? 'DESC' : 'ASC';

        $items = $query
            ->orderBy($column, $direction)
            ->orderBy(static::TABLE . '.' . static::PRIMARY_KEY, $direction)
            ->limit($page->limit)
            ->offset($page->offset)
            ->get();

        return [$items, $total];
    }

    protected static function containsPattern(string $text): string
    {
        return '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    protected function query(): QueryBuilder
    {
        return $this->table()
            ->select(...static::COLUMNS)
            ->hydrateWith(static fn (array $row): array => Caster::apply($row, static::CASTS, static::class));
    }

    protected function table(): QueryBuilder
    {
        return $this->connection->table(static::TABLE);
    }

    private function row(array $input, array $server): array
    {
        if (static::FILLABLE === [] && $input !== []) {
            throw new LogicException(static::class . ' has no FILLABLE columns');
        }
        $row = array_merge(array_intersect_key($input, array_flip(static::FILLABLE)), $server);
        if ($row === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', static::FILLABLE) . ')');
        }
        return $row;
    }
}
