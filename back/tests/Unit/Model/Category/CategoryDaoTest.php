<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Category;

use App\Core\Orm\Connection;
use App\Model\Category\CategoryDao;
use PDO;
use PDOStatement;
use Tests\Support\FixturePdo;
use Tests\Support\Ids;
use Tests\TestCase;

/** Compte les requetes preparees : verifie l'absence de N+1. */
final class CountingPdo extends FixturePdo
{
    public int $queries = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries++;
        return parent::prepare($query, $options);
    }
}

final class CategoryDaoTest extends TestCase
{
    private CountingPdo $pdo;
    private CategoryDao $categories;

    public function setUp(): void
    {
        $this->pdo = new CountingPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT, label TEXT, icon TEXT, active INTEGER DEFAULT 1)');
        $this->pdo->exec('CREATE TABLE event_categories (event_id TEXT, category_id TEXT, PRIMARY KEY (event_id, category_id))');
        $this->pdo->exec("INSERT INTO categories (id, slug, label, active) VALUES
            (uuid(1), 'soiree', 'Soiree', 1), (uuid(2), 'bde', 'BDE / Assoc', 1), (uuid(3), 'tech', 'Tech', 1), (uuid(4), 'old', 'Ancienne', 0)");
        $this->pdo->exec('INSERT INTO event_categories (event_id, category_id) VALUES
            (uuid(1), uuid(1)), (uuid(1), uuid(2)), (uuid(2), uuid(3)), (uuid(3), uuid(4)), (uuid(99), uuid(1))');
        $this->categories = new CategoryDao(new Connection($this->pdo));
    }

    public function testGroupsActiveCategoriesByEventInOneQuery(): void
    {
        $byEvent = $this->categories->listActiveByEvent([Ids::of(1), Ids::of(2), Ids::of(3), Ids::of(4), Ids::of(1)]);

        $this->assertSame(1, $this->pdo->queries);
        $this->assertSame([
            Ids::of(1) => [['slug' => 'bde', 'label' => 'BDE / Assoc'], ['slug' => 'soiree', 'label' => 'Soiree']],
            Ids::of(2) => [['slug' => 'tech', 'label' => 'Tech']],
        ], $byEvent);
    }

    public function testInactiveCategoriesAndUnrequestedEventsAreExcluded(): void
    {
        $byEvent = $this->categories->listActiveByEvent([Ids::of(3)]);

        $this->assertSame([], $byEvent);
    }

    public function testNoEventIdsRunsNoQuery(): void
    {
        $this->assertSame([], $this->categories->listActiveByEvent([]));
        $this->assertSame(0, $this->pdo->queries);
    }
}
