<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Clock;
use App\Core\Orm\Connection;
use App\Model\Dto\Legal\LegalPageUpdateDto;
use App\Model\Enums\LegalPageType;
use App\Model\Exceptions\LegalException;
use App\Model\Services\LegalService;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

final class LegalWriteServiceTest extends TestCase
{
    private PDO $pdo;
    private LegalService $service;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, static fn (): Clock => new FixedClock('2026-12-01 14:30:00'));
        $this->service = $container->get(LegalService::class);
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    public function testSeededPagesAreReadableAndEditableByTheAdmin(): void
    {
        $cgu = $this->service->findOne(LegalPageType::Cgu);
        $this->assertSame('cgu', $cgu->type->value);

        $body = str_repeat('😀', 1000) . "\n\n## Hebergeur";
        $page = $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => $body]), 1);
        $this->assertSame($body, $page->bodyMd);
        $this->assertSame('2026-12-01T14:30:00+00:00', $page->updatedAt);
        $this->assertSame($body, $this->service->findOne(LegalPageType::Mentions)->bodyMd);
        $this->assertSame($cgu->jsonSerialize(), $this->service->findOne(LegalPageType::Cgu)->jsonSerialize());
    }

    public function testCreatorCannotEdit(): void
    {
        $error = $this->assertThrows(LegalException::class,
            fn () => $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => 'x']), 2));
        $this->assertSame('LEGAL_ADMIN_REQUIRED', $error->errorCode);
    }
}
