<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Common;

use App\Core\Orm\Connection;
use App\Core\ValidationException;
use App\Model\Common\Dao;
use App\Shared\Uuid7;
use PDO;
use Tests\TestCase;

final class Note extends Dao
{
    protected const TABLE    = 'notes';
    protected const COLUMNS  = ['id', 'title', 'pinned', 'author_id'];
    protected const FILLABLE = ['title', 'pinned'];
    protected const CASTS    = ['pinned' => 'bool', 'author_id' => 'int'];

    public function byId(string $id): ?array
    {
        return $this->find($id);
    }
}

final class DaoTest extends TestCase
{
    private Note $notes;

    public function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE notes (id TEXT PRIMARY KEY, title TEXT, pinned INTEGER DEFAULT 0, author_id INTEGER)');
        $this->notes = new Note(new Connection($pdo));
    }

    public function testCreateKeepsOnlyFillableInputPlusServerFields(): void
    {
        $forged = Uuid7::generate();
        $id = $this->notes->create(['title' => 'Hello', 'pinned' => 1, 'author_id' => 666, 'id' => $forged], ['author_id' => 7]);

        $this->assertSame(['id' => $id, 'title' => 'Hello', 'pinned' => true, 'author_id' => 7], $this->notes->byId($id));
        $this->assertNotSame($forged, $id);
        $this->assertTrue(Uuid7::isValid($id), $id);
    }

    public function testServerFieldsAloneAreEnough(): void
    {
        $id = $this->notes->create([], ['title' => 'From server']);
        $this->assertSame('From server', $this->notes->byId($id)['title'] ?? null);
    }

    public function testNothingWritableIsAClientError(): void
    {
        $id = $this->notes->create(['title' => 'x']);

        foreach ([[], ['unknown' => 1], ['author_id' => 3]] as $input) {
            $e = $this->assertThrows(ValidationException::class, fn () => $this->notes->updateById($id, $input), (string) json_encode($input));
            $this->assertSame(['body' => 'No writable field (allowed: title, pinned)'], $e->errors);
        }
    }

    public function testUpdateAndDeleteById(): void
    {
        $id = $this->notes->create(['title' => 'Old']);

        $this->assertSame(1, $this->notes->updateById($id, ['title' => 'New']));
        $this->assertSame('New', $this->notes->byId($id)['title'] ?? null);
        $this->assertSame(1, $this->notes->deleteById($id));
        $this->assertSame(null, $this->notes->byId($id));
    }

    public function testGenericFindersAreNotPublic(): void
    {
        foreach (['find', 'findMany', 'all'] as $method) {
            $this->assertFalse((new \ReflectionMethod(Dao::class, $method))->isPublic(), $method);
        }
    }
}
