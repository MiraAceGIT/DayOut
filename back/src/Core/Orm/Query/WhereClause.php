<?php
declare(strict_types=1);

namespace App\Core\Orm\Query;

final class WhereClause
{
    /** @var array<int, array{bool: string, sql: string}> */
    private array $conditions = [];
    private array $bindings = [];

    public function add(string $sql, array $bindings = [], string $boolean = 'AND'): self
    {
        $boolean = strtoupper($boolean) === 'OR' ? 'OR' : 'AND';
        $this->conditions[] = ['bool' => $boolean, 'sql' => $sql];
        // array_values : des cles string seraient prises pour des arguments nommes.
        array_push($this->bindings, ...array_values($bindings));
        return $this;
    }

    public function addGroup(WhereClause $group, string $boolean = 'AND'): self
    {
        if ($group->isEmpty()) {
            return $this;
        }
        return $this->add('(' . $group->toSql() . ')', $group->bindings(), $boolean);
    }

    public function isEmpty(): bool
    {
        return $this->conditions === [];
    }

    public function toSql(): string
    {
        $sql = '';
        foreach ($this->conditions as $i => $condition) {
            $sql .= ($i === 0 ? '' : ' ' . $condition['bool'] . ' ') . $condition['sql'];
        }
        return $sql;
    }

    public function bindings(): array
    {
        return $this->bindings;
    }
}
