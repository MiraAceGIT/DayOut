<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Legal;

use App\Controller\LegalController;
use App\Core\Clock;
use App\Core\ErrorKind;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Validation\ValidationException;
use App\Model\Legal\LegalException;
use App\Model\Legal\LegalService;
use App\Model\Legal\LegalUpdateDto;
use LogicException;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

/** SCRUM-80 (CGU) / SCRUM-48 (mentions legales) : une seule edition pour les deux pages, seul le slug change. */
final class LegalServiceTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private LegalService $service;

    public function setUp(): void
    {
        $this->pdo = Ids::sqlite();
        $this->pdo->exec('CREATE TABLE legal_pages (slug TEXT PRIMARY KEY, title TEXT, body_md TEXT, updated_at TEXT)');
        $this->pdo->exec("INSERT INTO legal_pages VALUES
            ('cgu', 'CGU', '# CGU', '2026-01-01 08:00:00'),
            ('mentions-legales', 'Mentions legales', '# Editeur', '2026-01-02 09:30:00'),
            ('privacy', 'Vie privee', '# Vie privee', '2026-01-03 10:00:00')");
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, role TEXT, banned INTEGER)');
        $this->pdo->exec("INSERT INTO users VALUES (uuid(1), 'admin', 0), (uuid(2), 'creator', 0), (uuid(3), 'participant', 0), (uuid(4), 'admin', 1)");
        $this->clock = new FixedClock('2026-12-01 14:30:00');
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $this->service = $container->get(LegalService::class);
    }

    private function scalar(string $sql): mixed
    {
        return ($this->pdo->query($sql) ?: throw new LogicException($sql))->fetchColumn();
    }

    /** @param array<string, mixed> $body */
    private static function edit(array $body): LegalUpdateDto
    {
        return LegalUpdateDto::fromArray($body);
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

    public function testAnAdminEditsTheCguAndTheDateIsRecorded(): void
    {
        $page = $this->service->update('cgu', self::edit(['content' => "## Article 1\n\nTexte"]), Ids::of(1));

        $this->assertSame(['slug' => 'cgu', 'title' => 'CGU', 'content' => "## Article 1\n\nTexte", 'updatedAt' => '2026-12-01T14:30:00+00:00'],
            $page->jsonSerialize(), 'only the sent field changes');
        $this->assertSame($page->jsonSerialize(), $this->service->findBySlug('cgu')->jsonSerialize());
        $this->assertSame('# Editeur', $this->service->findBySlug('mentions-legales')->content, 'the mentions are untouched');
        $this->assertSame('2026-01-03 10:00:00', $this->scalar("SELECT updated_at FROM legal_pages WHERE slug = 'privacy'"));
    }

    public function testTheSameCodeEditsTheMentions(): void
    {
        $page = $this->service->update('mentions-legales', self::edit(['title' => 'Mentions', 'content' => 'Hebergeur']), Ids::of(1));

        $this->assertSame(['Mentions', 'Hebergeur', '2026-12-01T14:30:00+00:00'], [$page->title, $page->content, $page->updatedAt]);
        $this->assertSame('Hebergeur', $this->scalar("SELECT body_md FROM legal_pages WHERE slug = 'mentions-legales'"));
        $this->assertSame('# CGU', $this->service->findBySlug('cgu')->content);
    }

    public function testSavingTheSameTextStillMovesTheDate(): void
    {
        $this->service->update('cgu', self::edit(['content' => 'Texte']), Ids::of(1));
        $this->clock->advance('PT2H');

        $this->assertSame('2026-12-01T16:30:00+00:00', $this->service->update('cgu', self::edit(['content' => 'Texte']), Ids::of(1))->updatedAt);
    }

    public function testANonAdminOrABannedAdminWithAnOpenSessionIsRefused(): void
    {
        $audits = count($this->legalAudits());
        foreach ([Ids::of(2), Ids::of(3), Ids::of(4), Ids::of(999)] as $userId) {
            $error = $this->assertThrows(LegalException::class, fn () => $this->service->update('cgu', self::edit(['content' => 'Pirate']), $userId));
            $this->assertSame(['LEGAL_ADMIN_REQUIRED', ErrorKind::Forbidden], [$error->errorCode, $error->kind], $userId);
        }
        $this->assertSame('# CGU', $this->service->findBySlug('cgu')->content);
        $this->assertSame($audits, count($this->legalAudits()), 'a refused edit is never audited');
    }

    public function testEachEditIsAuditedWithItsAuthorAndTheFieldsSent(): void
    {
        $before = count($this->legalAudits());
        $this->service->update('mentions-legales', self::edit(['content' => 'Texte']), Ids::of(1));
        $this->service->update('cgu', self::edit(['title' => 'CGU', 'content' => 'Texte']), Ids::of(1));

        $audits = array_slice($this->legalAudits(), $before);
        $this->assertCount(2, $audits);
        $this->assertSame(['type' => 'legal_page', 'id' => 'mentions-legales'], $audits[0]['context']['resource']);
        $this->assertSame([Ids::of(1), ['content'], 'success'],
            [$audits[0]['context']['user_id'], $audits[0]['context']['fields'], $audits[0]['context']['outcome']]);
        $this->assertSame(['type' => 'legal_page', 'id' => 'cgu'], $audits[1]['context']['resource']);
        $this->assertSame(['title', 'content'], $audits[1]['context']['fields']);
    }

    public function testRejectsEmptyBlankNullTooLongOrMissingFieldsAndIgnoresTheRest(): void
    {
        foreach ([['content' => ''], ['content' => '   '], ['content' => null], ['title' => str_repeat('a', 161)],
            ['content' => str_repeat('a', 100001)], ['content' => ['x']], [], ['slug' => 'privacy', 'updatedAt' => '2020-01-01'],
            ['content' => "\u{00A0}\u{00A0}"], ['title' => "\u{2003}\u{200B}\u{FEFF}"], ['body_md' => 'nom de colonne']] as $body) {
            $this->assertThrows(ValidationException::class, fn () => self::edit($body), (string) json_encode($body));
        }
        $atLimit = self::edit(['title' => str_repeat('é', 160), 'content' => str_repeat('😀', 100000)]);
        $this->assertSame(['title', 'content'], $atLimit->provided, 'limits counted in characters, not bytes');

        $dto = self::edit(['content' => "\u{00A0}Texte", 'slug' => 'privacy', 'updatedAt' => '2020-01-01T00:00:00+00:00']);
        $this->assertSame(['content'], $dto->provided, 'unknown fields are ignored, text around a non-breaking space is kept');
        $this->service->update('mentions-legales', $dto, Ids::of(1));
        $this->assertSame('# Vie privee', $this->scalar("SELECT body_md FROM legal_pages WHERE slug = 'privacy'"));
        $this->assertSame("\u{00A0}Texte", $this->service->findBySlug('mentions-legales')->content);
    }

    public function testTheDtoRefusesAnInconsistentConstruction(): void
    {
        $this->assertThrows(LogicException::class, fn () => new LegalUpdateDto());
        $this->assertThrows(LogicException::class, fn () => new LegalUpdateDto(['slug'], content: 'x'));
        $this->assertThrows(LogicException::class, fn () => new LegalUpdateDto(['content'], content: ''));
    }

    public function testScriptsAreStoredAndReturnedAsPlainText(): void
    {
        $text = '<script>alert(1)</script> [lien](javascript:alert(1)) <img src=x onerror=alert(1)>';
        $this->assertSame($text, $this->service->update('mentions-legales', self::edit(['content' => $text]), Ids::of(1))->content);
    }

    public function testOnlyTheCguAndTheMentionsAreEditableOtherPagesAreNotFoundAndNothingIsWrittenOrAudited(): void
    {
        $this->service->update('cgu', self::edit(['content' => 'CGU']), Ids::of(1));
        $this->service->update('mentions-legales', self::edit(['content' => 'Mentions']), Ids::of(1));
        $audits = count($this->legalAudits());

        $error = $this->assertThrows(LegalException::class,
            fn () => $this->service->update('privacy', self::edit(['content' => 'Pirate']), Ids::of(1)));
        $this->assertSame(['LEGAL_PAGE_NOT_FOUND', ErrorKind::NotFound, ['slug' => 'privacy']], [$error->errorCode, $error->kind, $error->details]);
        $this->assertSame(['# Vie privee', '2026-01-03 10:00:00'],
            [$this->service->findBySlug('privacy')->content, $this->scalar("SELECT updated_at FROM legal_pages WHERE slug = 'privacy'")]);
        $this->assertSame($audits, count($this->legalAudits()));
    }

    public function testAMissingRowIsNotFoundAndNothingIsCreatedOrAudited(): void
    {
        $this->pdo->exec("DELETE FROM legal_pages WHERE slug = 'mentions-legales'");
        $audits = count($this->legalAudits());
        $error = $this->assertThrows(LegalException::class,
            fn () => $this->service->update('mentions-legales', self::edit(['content' => 'x']), Ids::of(1)));
        $this->assertSame(['LEGAL_PAGE_NOT_FOUND', ErrorKind::NotFound, ['slug' => 'mentions-legales']], [$error->errorCode, $error->kind, $error->details]);
        $this->assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM legal_pages WHERE slug = 'mentions-legales'"));
        $this->assertSame($audits, count($this->legalAudits()));
    }

    public function testTheControllerEditsTheRouteSlugForTheSignedInUser(): void
    {
        $response = (new LegalController($this->service))->update(new Request('PATCH', '/v1/legal/mentions-legales',
            headers: ['content-type' => 'application/json'], rawBody: '{"content":"Nouveau"}',
            params: ['slug' => 'mentions-legales'], attributes: [RequireAuth::USER_ID => Ids::of(1)]));

        $this->assertSame([200, 'Nouveau'], [$response->status, self::payload($response)['data']->content]);
        $this->assertSame('# CGU', $this->service->findBySlug('cgu')->content);
    }
}
