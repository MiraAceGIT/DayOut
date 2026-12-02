<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Services;

use App\Controller\LegalController;
use App\Core\Clock;
use App\Core\ErrorKind;
use App\Core\Http\RequireAuth;
use App\Core\HttpException;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\ValidationException;
use App\Model\Dto\Legal\LegalPageUpdateDto;
use App\Model\Enums\LegalPageType;
use App\Model\Exceptions\LegalException;
use App\Model\Services\LegalService;
use LogicException;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class LegalServiceTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private LegalService $service;

    public function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE legal_pages (slug TEXT PRIMARY KEY, title TEXT, body_md TEXT, updated_at TEXT)');
        $this->pdo->exec("INSERT INTO legal_pages VALUES
            ('cgu', 'CGU', '# CGU', '2026-01-01 08:00:00'),
            ('mentions-legales', 'Mentions legales', '# Editeur', '2026-01-02 09:30:00'),
            ('privacy', 'Vie privee', '# Vie privee', '2026-01-03 10:00:00')");
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, banned INTEGER)');
        $this->pdo->exec("INSERT INTO users VALUES (1, 'admin', 0), (2, 'creator', 0), (3, 'participant', 0), (4, 'admin', 1)");
        $this->clock = new FixedClock('2026-12-01 14:30:00');
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $this->service = $container->get(LegalService::class);
    }

    private function scalar(string $sql): mixed
    {
        return ($this->pdo->query($sql) ?: throw new LogicException($sql))->fetchColumn();
    }

    /** @return list<array<string, mixed>> entrees `legal.update` du journal d'audit (dossier de logs du runner) */
    private function legalAudits(): array
    {
        $lines = [];
        foreach (glob(getenv('TEST_TMP_DIR') . '/logs/audit-*.log') ?: [] as $file) {
            $lines = [...$lines, ...(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])];
        }
        $entries = array_map(static fn (string $line): array => json_decode($line, true), $lines);
        return array_values(array_filter($entries, static fn (array $e): bool => $e['message'] === 'legal.update'));
    }

    public function testReadsEachTypeFromItsOwnRowWithItsDate(): void
    {
        $mentions = $this->service->findOne(LegalPageType::Mentions)->jsonSerialize();
        $this->assertSame(['type' => 'mentions', 'title' => 'Mentions legales', 'body_md' => '# Editeur',
            'updated_at' => '2026-01-02T09:30:00+00:00'], $mentions);
        $this->assertSame('# CGU', $this->service->findOne(LegalPageType::Cgu)->bodyMd);
    }

    public function testAdminEditsMentionsAndTheDateIsRecorded(): void
    {
        $page = $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => "## Hebergeur\n\nOVH"]), 1);

        $this->assertSame("## Hebergeur\n\nOVH", $page->bodyMd);
        $this->assertSame('Mentions legales', $page->title, 'only the sent fields change');
        $this->assertSame('2026-12-01T14:30:00+00:00', $page->updatedAt);
        $this->assertSame($page->jsonSerialize(), $this->service->findOne(LegalPageType::Mentions)->jsonSerialize());
        $this->assertSame('# CGU', $this->service->findOne(LegalPageType::Cgu)->bodyMd, 'the CGU row is untouched');
        $this->assertSame('2026-01-03 10:00:00', $this->scalar("SELECT updated_at FROM legal_pages WHERE slug = 'privacy'"));
    }

    public function testSameCodeEditsTheCgu(): void
    {
        $page = $this->service->update(LegalPageType::Cgu, LegalPageUpdateDto::fromArray(['title' => 'Conditions', 'body_md' => 'Texte']), 1);

        $this->assertSame(['type' => 'cgu', 'title' => 'Conditions', 'body_md' => 'Texte', 'updated_at' => '2026-12-01T14:30:00+00:00'], $page->jsonSerialize());
        $this->assertSame('# Editeur', $this->service->findOne(LegalPageType::Mentions)->bodyMd);
    }

    public function testSavingTheSameTextStillMovesTheDate(): void
    {
        $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => 'Texte']), 1);
        $this->clock->advance('PT2H');

        $this->assertSame('2026-12-01T16:30:00+00:00', $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => 'Texte']), 1)->updatedAt);
    }

    public function testOnlyAnActiveAdminCanEdit(): void
    {
        $audits = count($this->legalAudits());
        foreach ([2, 3, 4, 999] as $userId) {
            $error = $this->assertThrows(LegalException::class,
                fn () => $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => 'Pirate']), $userId));
            $this->assertSame('LEGAL_ADMIN_REQUIRED', $error->errorCode, "user $userId");
            $this->assertSame(ErrorKind::Forbidden, $error->kind, "user $userId");
        }
        $this->assertSame('# Editeur', $this->service->findOne(LegalPageType::Mentions)->bodyMd);
        $this->assertSame($audits, count($this->legalAudits()), 'a refused edit is never audited as a success');
    }

    public function testEachEditIsAuditedWithItsAuthorAndTheFieldsSent(): void
    {
        $before = count($this->legalAudits());
        $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => 'Texte']), 1);
        $this->service->update(LegalPageType::Cgu, LegalPageUpdateDto::fromArray(['title' => 'CGU', 'body_md' => 'Texte']), 1);

        $audits = array_slice($this->legalAudits(), $before);
        $this->assertSame(2, count($audits));
        $this->assertSame(['type' => 'legal_page', 'id' => 'mentions-legales'], $audits[0]['context']['resource']);
        $this->assertSame('success', $audits[0]['context']['outcome']);
        $this->assertSame(1, $audits[0]['context']['user_id']);
        $this->assertSame(['body_md'], $audits[0]['context']['fields']);
        $this->assertSame(['type' => 'legal_page', 'id' => 'cgu'], $audits[1]['context']['resource']);
        $this->assertSame(['title', 'body_md'], $audits[1]['context']['fields']);
    }

    public function testRejectsEmptyNullTooLongOrMissingFieldsAndIgnoresTheRest(): void
    {
        foreach ([['body_md' => ''], ['body_md' => '   '], ['body_md' => null], ['title' => str_repeat('a', 161)],
            ['body_md' => str_repeat('a', 100001)], ['body_md' => ['x']], [], ['slug' => 'privacy', 'updated_at' => '2020-01-01']] as $body) {
            $this->assertThrows(ValidationException::class, fn () => LegalPageUpdateDto::fromArray($body), (string) json_encode($body));
        }

        $dto = LegalPageUpdateDto::fromArray(['body_md' => 'Texte', 'slug' => 'privacy', 'updated_at' => '2020-01-01T00:00:00+00:00']);
        $this->assertSame(['body_md'], $dto->provided);
        $this->service->update(LegalPageType::Mentions, $dto, 1);
        $this->assertSame('# Vie privee', $this->scalar("SELECT body_md FROM legal_pages WHERE slug = 'privacy'"));
        $this->assertSame('2026-12-01T14:30:00+00:00', $this->service->findOne(LegalPageType::Mentions)->updatedAt);
    }

    public function testScriptsAreStoredAsTextForSafeRenderingByTheClient(): void
    {
        $text = '<script>alert(1)</script> [lien](javascript:alert(1)) <img src=x onerror=alert(1)>';
        $page = $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => $text]), 1);

        $this->assertSame($text, $page->bodyMd);
    }

    public function testMissingRowIsNotFoundForReadAndEdit(): void
    {
        $this->pdo->exec("DELETE FROM legal_pages WHERE slug = 'mentions-legales'");
        $audits = count($this->legalAudits());
        foreach ([
            fn () => $this->service->findOne(LegalPageType::Mentions),
            fn () => $this->service->update(LegalPageType::Mentions, LegalPageUpdateDto::fromArray(['body_md' => 'x']), 1),
        ] as $action) {
            $error = $this->assertThrows(LegalException::class, $action);
            $this->assertSame('LEGAL_PAGE_NOT_FOUND', $error->errorCode);
            $this->assertSame(ErrorKind::NotFound, $error->kind);
            $this->assertSame(['type' => 'mentions'], $error->details);
        }
        $this->assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM legal_pages WHERE slug = 'mentions-legales'"));
        $this->assertSame($audits, count($this->legalAudits()), 'nothing is audited for a page that does not exist');
    }

    public function testControllerRejectsATypeOutsideTheEnumEvenIfRouted(): void
    {
        $controller = new LegalController($this->service);
        foreach (['privacy', 'mentions-legales', 'CGU'] as $type) {
            $read = $this->assertThrows(HttpException::class, fn () => $controller->findOne(new Request('GET', '/legal/' . $type, params: ['type' => $type])));
            $this->assertSame(404, $read->status, $type);
            $edit = $this->assertThrows(HttpException::class, fn () => $controller->update(new Request('PATCH', '/legal/' . $type,
                headers: ['content-type' => 'application/json'], rawBody: '{"body_md":"x"}', params: ['type' => $type], attributes: [RequireAuth::USER_ID => 1])));
            $this->assertSame(404, $edit->status, $type);
        }
        $this->assertSame('# Vie privee', $this->scalar("SELECT body_md FROM legal_pages WHERE slug = 'privacy'"));
        $this->assertSame('# CGU', $this->service->findOne(LegalPageType::Cgu)->bodyMd);
    }

    public function testTheRouteAcceptsExactlyTheEnumTypes(): void
    {
        $this->assertSame(implode('|', array_map(static fn (LegalPageType $t): string => $t->value, LegalPageType::cases())), LegalPageType::ROUTE_PATTERN);
    }

    public function testControllerReadsAndEditsByRouteType(): void
    {
        $controller = new LegalController($this->service);
        $update = $controller->update(new Request('PATCH', '/legal/mentions', headers: ['content-type' => 'application/json'],
            rawBody: '{"body_md":"Nouveau"}', params: ['type' => 'mentions'], attributes: [RequireAuth::USER_ID => 1]));
        $this->assertSame(200, $update->status);
        $this->assertSame('Nouveau', self::payload($update)['data']->bodyMd);

        $read = $controller->findOne(new Request('GET', '/legal/mentions', params: ['type' => 'mentions']));
        $this->assertSame(200, $read->status);
        $this->assertSame('Nouveau', self::payload($read)['data']->bodyMd);
        $this->assertSame('2026-12-01T14:30:00+00:00', self::payload($read)['data']->updatedAt);
    }
}
