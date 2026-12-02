<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\ReadsConfirmationMail;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;
use Tests\TestResponse;

/** Comptes du seed (infra/sql/seed.sql), mot de passe commun Password!2026. */
final class SessionControllerTest extends HttpTestCase
{
    use ReadsConfirmationMail;

    private const PASSWORD = 'Password!2026';

    private function login(string $email, string $password = self::PASSWORD, array $headers = []): TestResponse
    {
        return $this->post('/v1/sessions', ['email' => $email, 'password' => $password], $headers);
    }

    /** @return array{cookie: string, csrf: string, user: array<string, mixed>} */
    private function signIn(string $email): array
    {
        $response = $this->login($email);
        $this->assertStatus(201, $response);
        $this->assertSame(1, preg_match('/^dayout_session=([0-9a-f]{64});/', (string) $response->header('Set-Cookie'), $match));
        $data = $response->json()['data'];
        return ['cookie' => 'dayout_session=' . $match[1], 'csrf' => $data['csrfToken'], 'user' => $data['user']];
    }

    /** @param array{cookie: string, csrf: string} $session @return array<string, string> */
    private static function headers(array $session, bool $csrf = true): array
    {
        return ['Cookie' => $session['cookie']] + ($csrf ? ['X-CSRF-Token' => $session['csrf']] : []);
    }

    public function testTheThreeRolesSignInAndOut(): void
    {
        foreach (['admin@dayout.local' => ['admin', SeedIds::ADMIN], 'bde.isep@isep.fr' => ['creator', SeedIds::BDE_ISEP],
            'yovanne@isep.fr' => ['participant', null]] as $email => [$role, $publicId]) {
            $response = $this->login($email);
            $this->assertStatus(201, $response);
            $cookie = (string) $response->header('Set-Cookie');
            $this->assertSame(1, preg_match('/^dayout_session=[0-9a-f]{64}; Max-Age=43200; Path=\/; HttpOnly; SameSite=Lax$/', $cookie), $cookie);
            $this->assertSame(['no-store', '/v1/sessions/current'], [$response->header('Cache-Control'), $response->header('Location')]);
            $user = $response->json()['data']['user'];
            $this->assertSame(['id', 'firstName', 'role', 'creatorStatus'], array_keys($user));
            $this->assertSame($role, $user['role']);
            if ($publicId !== null) {
                $this->assertSame($publicId, $user['id'], 'public UUID, never the internal id');
            }

            $session = $this->signIn($email);
            $current = $this->get('/v1/sessions/current', ['Cookie' => $session['cookie']]);
            $this->assertStatus(200, $current);
            $this->assertSame($session['user'], $current->json()['data']['user']);

            $this->assertError(403, 'CSRF_TOKEN_INVALID', $this->request('DELETE', '/v1/sessions/current', null, self::headers($session, false)));
            $logout = $this->request('DELETE', '/v1/sessions/current', null, self::headers($session));
            $this->assertStatus(204, $logout);
            $this->assertSame('dayout_session=; Max-Age=0; Path=/; HttpOnly; SameSite=Lax', $logout->header('Set-Cookie'));
            $this->assertSame(null, $this->get('/v1/sessions/current', ['Cookie' => $session['cookie']])->json()['data'], 'logged out');
        }
        $this->assertSame(null, $this->get('/v1/sessions/current')->json()['data'], 'a visitor: null, not 401');
    }

    public function testSigningInAgainClosesThePreviousSession(): void
    {
        $first = $this->signIn('orga.epita@epita.fr');
        $this->assertStatus(201, $this->login('orga.epita@epita.fr', self::PASSWORD, ['Cookie' => $first['cookie']]));
        $this->assertSame(null, $this->get('/v1/sessions/current', ['Cookie' => $first['cookie']])->json()['data']);
    }

    public function testRefusals(): void
    {
        $wrong = $this->login('yovanne@isep.fr', 'Mauvais!2026');
        $this->assertError(401, 'INVALID_CREDENTIALS', $wrong);
        $this->assertSame('Bearer', $wrong->header('WWW-Authenticate'));
        $this->assertError(401, 'INVALID_CREDENTIALS', $this->login('personne@isep.fr'));
        $this->assertError(403, 'EMAIL_NOT_VERIFIED', $this->login('unverified@devinci.fr'));
        $this->assertError(422, 'VALIDATION_ERROR', $this->post('/v1/sessions', ['email' => 'pas-un-email']));

        TestDatabase::pdo()->exec("UPDATE users SET banned = 1 WHERE email = 'leo.martin@isep.fr'");
        try {
            $this->assertError(403, 'ACCOUNT_SUSPENDED', $this->login('leo.martin@isep.fr'));
        } finally {
            TestDatabase::pdo()->exec("UPDATE users SET banned = 0 WHERE email = 'leo.martin@isep.fr'");
        }
    }

    public function testFiveFailuresPerAccountIn15Minutes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertError(401, 'INVALID_CREDENTIALS', $this->login('maya.dupont@isep.fr', "Mauvais$i!2026"));
        }
        $blocked = $this->login('maya.dupont@isep.fr');
        $problem = $this->assertError(429, 'TOO_MANY_REQUESTS', $blocked);
        $this->assertTrue((int) $blocked->header('Retry-After') > 800 && ($problem['retryAfter'] ?? 0) > 800, 'about 15 minutes');
        $this->assertStatus(201, $this->login('ines.rousseau@epita.fr')); // les autres comptes se connectent toujours
    }

    /** Les ecritures existantes marchent pour un compte connecte ; le decorateur de role filtre avant le controleur. */
    public function testWritesFollowTheSignedInRole(): void
    {
        $admin = $this->signIn('admin@dayout.local');
        $created = $this->request('POST', '/v1/faq', ['question' => 'Test SCRUM-42 ?', 'answer' => 'Oui.'], self::headers($admin));
        $this->assertStatus(201, $created);
        $this->assertError(403, 'CSRF_TOKEN_INVALID', $this->request('DELETE', '/v1/faq/' . $created->json()['data']['id'], null, self::headers($admin, false)));
        $this->assertStatus(204, $this->request('DELETE', '/v1/faq/' . $created->json()['data']['id'], null, self::headers($admin)));

        $participant = $this->signIn('yovanne@isep.fr');
        $refused = $this->assertError(403, 'ROLE_REQUIRED', $this->request('POST', '/v1/faq', ['question' => 'Q ?', 'answer' => 'R'], self::headers($participant)));
        $this->assertSame(['admin'], $refused['roles'] ?? null);

        $event = ['title' => 'Test SCRUM-42', 'slug' => 'test-scrum-42', 'description' => 'd',
            'startAt' => '2030-05-01T18:00:00Z', 'endAt' => '2030-05-01T23:00:00Z'];
        $creator = $this->signIn('bde.isep@isep.fr');
        $draft = $this->request('POST', '/v1/events', $event, self::headers($creator));
        $this->assertStatus(201, $draft);
        $this->assertStatus(204, $this->request('DELETE', '/v1/events/' . $draft->json()['data']['id'], null, self::headers($creator)));

        $pending = $this->signIn('pending@efrei.net');
        $this->assertSame('pending', $pending['user']['creatorStatus'], 'a pending creator signs in');
        $this->assertError(403, 'ROLE_REQUIRED', $this->request('POST', '/v1/events', $event, self::headers($pending)));
    }

    public function testAnUnconfirmedStudentAsksForANewLink(): void
    {
        try {
            $this->assertError(401, 'INVALID_CREDENTIALS', $this->post('/v1/verification-links', ['email' => 'unverified@devinci.fr', 'password' => 'Mauvais!2026']));
            $response = $this->post('/v1/verification-links', ['email' => 'unverified@devinci.fr', 'password' => self::PASSWORD]);
            $this->assertStatus(201, $response);
            $this->assertSame(['demoConfirmationUrl' => null], $response->json()['data']);

            $this->assertStatus(200, $this->post('/v1/email-verifications', ['token' => $this->confirmationTokenFor('unverified@devinci.fr')]));
            $this->assertStatus(201, $this->login('unverified@devinci.fr')); // confirmee, l'etudiante se connecte
            $this->assertError(409, 'EMAIL_ALREADY_VERIFIED', $this->post('/v1/verification-links', ['email' => 'unverified@devinci.fr', 'password' => self::PASSWORD]));
        } finally {
            // Compte du seed rendu tel quel : d'autres tests s'appuient sur une adresse non confirmee.
            TestDatabase::pdo()->exec("UPDATE users SET email_verified = 0, email_verified_at = NULL WHERE email = 'unverified@devinci.fr'");
            TestDatabase::pdo()->exec("DELETE FROM user_sessions WHERE user_id = (SELECT id FROM users WHERE email = 'unverified@devinci.fr')");
        }
    }
}
