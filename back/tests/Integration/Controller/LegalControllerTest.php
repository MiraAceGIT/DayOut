<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;

/**
 * SCRUM-80 / SCRUM-48 par HTTP, avec de vraies sessions (POST /v1/sessions) sur les comptes du seed.
 * Chaque test remet la page modifiee dans son etat d'origine.
 */
final class LegalControllerTest extends HttpTestCase
{
    private const ADMIN = 'admin@dayout.local';

    /** @return array<string, mixed> */
    private function read(string $slug): array
    {
        $response = $this->get('/v1/legal/' . $slug);
        $this->assertStatus(200, $response);
        return $response->json()['data'];
    }

    /** @param array<string, mixed> $page */
    private function restore(string $slug, array $page): void
    {
        $this->request('PATCH', '/v1/legal/' . $slug, ['title' => $page['title'], 'content' => $page['content']], $this->signInAs(self::ADMIN));
    }

    public function testAnAdminSessionEditsTheCguAndThePublicPageShowsTheNewTextAndDate(): void
    {
        $before = $this->read('cgu');
        try {
            $response = $this->request('PATCH', '/v1/legal/cgu', ['content' => "## Article 1\n\nNouvelles CGU"], $this->signInAs(self::ADMIN));
            $this->assertStatus(200, $response);

            $after = $this->read('cgu');
            $this->assertSame($after, $response->json()['data']);
            $this->assertSame("## Article 1\n\nNouvelles CGU", $after['content']);
            $this->assertSame($before['title'], $after['title'], 'only the sent field changes');
            $this->assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', $after['updatedAt']), $after['updatedAt']);
            $this->assertTrue($after['updatedAt'] >= $before['updatedAt'], "{$after['updatedAt']} after {$before['updatedAt']}");

            $audit = array_values(array_filter($this->readLog('audit'), static fn (array $e): bool => $e['message'] === 'legal.update'));
            $this->assertTrue($audit !== [], 'legal.update audited');
            $last = $audit[count($audit) - 1]['context'];
            $this->assertSame(['type' => 'legal_page', 'id' => 'cgu'], $last['resource']);
            $this->assertSame(['content'], $last['fields']);
        } finally {
            $this->restore('cgu', $before);
        }
        $this->assertSame($before['content'], $this->read('cgu')['content']);
    }

    public function testTheSameRouteEditsTheMentions(): void
    {
        $before = $this->read('mentions-legales');
        $cgu = $this->read('cgu');
        try {
            $response = $this->request('PATCH', '/v1/legal/mentions-legales', ['title' => 'Mentions légales DayOut', 'content' => 'Hébergeur : OVH'],
                $this->signInAs(self::ADMIN));
            $this->assertStatus(200, $response);
            $after = $this->read('mentions-legales');
            $this->assertSame(['Mentions légales DayOut', 'Hébergeur : OVH'], [$after['title'], $after['content']]);
            $this->assertSame($cgu, $this->read('cgu'), 'the CGU are untouched');
        } finally {
            $this->restore('mentions-legales', $before);
        }
    }

    public function testCreatorAndParticipantSessionsAreRefusedBeforeTheAction(): void
    {
        $before = $this->read('mentions-legales');
        foreach (['bde.isep@isep.fr', 'yovanne@isep.fr'] as $email) {
            $this->assertError(403, 'ROLE_REQUIRED', $this->request('PATCH', '/v1/legal/mentions-legales', ['content' => 'Pirate'], $this->signInAs($email)));
        }
        $this->assertSame($before, $this->read('mentions-legales'));
    }

    public function testWithoutSessionOrCsrfTokenNothingChanges(): void
    {
        $before = $this->read('cgu');
        $this->assertError(401, 'UNAUTHORIZED', $this->request('PATCH', '/v1/legal/cgu', ['content' => 'Pirate']));

        $login = $this->post('/v1/sessions', ['email' => self::ADMIN, 'password' => 'Password!2026']);
        preg_match('/^(dayout_session=[0-9a-f]{64});/', (string) $login->header('Set-Cookie'), $cookie);
        $this->assertError(403, 'CSRF_TOKEN_INVALID', $this->request('PATCH', '/v1/legal/cgu', ['content' => 'Pirate'], ['Cookie' => $cookie[1]]));
        $this->assertSame($before, $this->read('cgu'));
    }

    public function testAnAdminCannotEditAPageOutsideTheBackOffice(): void
    {
        $before = $this->read('privacy');
        $this->assertError(404, 'LEGAL_PAGE_NOT_FOUND',
            $this->request('PATCH', '/v1/legal/privacy', ['content' => 'Pirate'], $this->signInAs(self::ADMIN)));
        $this->assertSame($before, $this->read('privacy'));
    }

    public function testUnknownPageIs404AndInvalidBodiesAre422(): void
    {
        $admin = $this->signInAs(self::ADMIN);
        $this->assertError(404, 'LEGAL_PAGE_NOT_FOUND', $this->request('PATCH', '/v1/legal/inexistante', ['content' => 'x'], $admin));

        $before = $this->read('mentions-legales');
        foreach ([[], ['content' => ''], ['content' => null], ['content' => "\u{00A0}\u{00A0}"], ['title' => str_repeat('a', 161)],
            ['body_md' => 'nom de colonne']] as $body) {
            $problem = $this->assertError(422, 'VALIDATION_ERROR', $this->request('PATCH', '/v1/legal/mentions-legales', $body, $admin));
            $this->assertTrue(self::fieldErrors($problem) !== [], (string) json_encode($body));
        }
        $this->assertSame($before, $this->read('mentions-legales'));
    }
}
