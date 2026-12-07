<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Orm\Connection;
use App\Model\Faq\FaqCreateDto;
use App\Model\Faq\FaqException;
use App\Model\Faq\FaqSearchParams;
use App\Model\Faq\FaqService;
use App\Model\Faq\FaqUpdateDto;
use PDO;
use Tests\Support\SeedIds;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

final class FaqWriteServiceTest extends TestCase
{
    private PDO $pdo;
    private FaqService $service;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $connection = new Connection($this->pdo);
        $this->service = TestContainer::create($connection)->get(FaqService::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    public function testAdminLifecycleAgainstMariaDb(): void
    {
        $entry = $this->service->create(FaqCreateDto::fromArray([
            'question' => 'FAQ integration 100%_!', 'answer' => str_repeat('😀', 16000), 'sortOrder' => '4294967295',
        ]), SeedIds::ADMIN);
        $this->assertSame(16000, mb_strlen($entry->answer));
        $this->assertSame(4294967295, $entry->sortOrder);
        $this->assertSame($entry->id, $this->service->findOne($entry->id)->id);
        $this->assertSame([$entry->id], array_column($this->service->findMany(new FaqSearchParams(text: '100%_!'))->items, 'id'));

        $hidden = $this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => false, 'sortOrder' => 0]), SeedIds::ADMIN);
        $this->assertFalse($hidden->active);
        $this->assertSame(0, $hidden->sortOrder);
        $this->assertThrows(FaqException::class, fn () => $this->service->findOne($entry->id));
        $this->assertSame(0, $this->service->findMany(new FaqSearchParams(ids: [$entry->id]))->total);
        $this->assertTrue($this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => true]), SeedIds::ADMIN)->active);
        $this->assertTrue($this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => true]), SeedIds::ADMIN)->active);

        $this->service->delete($entry->id, SeedIds::ADMIN);
        $error = $this->assertThrows(FaqException::class, fn () => $this->service->delete($entry->id, SeedIds::ADMIN));
        $this->assertSame('FAQ_NOT_FOUND', $error->errorCode);
    }

    public function testCreatorCannotManageFaq(): void
    {
        $error = $this->assertThrows(FaqException::class,
            fn () => $this->service->create(FaqCreateDto::fromArray(['question' => 'Q', 'answer' => 'R']), SeedIds::BDE_ISEP));
        $this->assertSame('FAQ_ADMIN_REQUIRED', $error->errorCode);
    }
}
