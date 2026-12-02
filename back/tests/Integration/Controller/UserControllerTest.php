<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\ReadsConfirmationMail;
use Tests\Support\TestDatabase;
use Tests\TestResponse;

final class UserControllerTest extends HttpTestCase
{
    use ReadsConfirmationMail;

    /** Corps valide ; l'e-mail est unique a chaque appel (la base de test n'est remise a zero qu'une fois par campagne). */
    public static function body(array $override = []): array
    {
        return $override + [
            'profile' => 'participant', 'first_name' => 'Lina', 'last_name' => 'Martin',
            'email' => 'lina.' . bin2hex(random_bytes(4)) . '@isep.fr', 'school_id' => 1, 'password' => 'Soiree2026',
            'terms_accepted' => true, 'interests' => ['soiree', 'tech'], 'search_radius_km' => 5,
        ];
    }

    private static function scalar(string $sql): int
    {
        return (int) (TestDatabase::pdo()->query($sql) ?: throw new \LogicException($sql))->fetchColumn();
    }

    private function register(array $override = []): TestResponse
    {
        return $this->post('/users', self::body($override));
    }

    public function testParticipantIsCreatedUnverifiedAndReceivesALink(): void
    {
        $body = self::body(['email' => '  Lina.Test@ISEP.fr ']);
        $response = $this->post('/users', $body);
        $this->assertStatus(201, $response);
        $user = $response->json()['data'];
        $this->assertSame(['email', 'first_name', 'role', 'creator_status', 'email_verified', 'demo_confirmation_url'], array_keys($user), 'no sequential id');
        $this->assertSame('lina.test@isep.fr', $user['email']);
        $this->assertSame(['participant', 'none', false, null], [$user['role'], $user['creator_status'], $user['email_verified'], $user['demo_confirmation_url']]);
        $this->assertSame(64, strlen($this->confirmationTokenFor('lina.test@isep.fr')));

        $audit = array_values(array_filter($this->readLog('audit'), static fn (array $e): bool => $e['message'] === 'user.register'));
        $this->assertTrue($audit !== [], 'user.register audited');
        $last = $audit[count($audit) - 1]['context'];
        $id = self::scalar("SELECT id FROM users WHERE email = 'lina.test@isep.fr'");
        $this->assertSame($id, $last['resource']['id']);
        $this->assertSame('127.0.0.0/24', $last['ip'], 'audit keeps a truncated address (/24), never the raw IP');
        $raw = implode("\n", array_map('json_encode', array_merge($this->readLog('audit'), $this->readLog('info'))));
        $this->assertStringNotContains('Soiree2026', $raw, 'password never logged');
        $this->assertStringNotContains($this->confirmationTokenFor('lina.test@isep.fr'), $raw, 'token only in the mail log');
    }

    public function testCreatorRequestIsPending(): void
    {
        $response = $this->register(['profile' => 'creator', 'organization_name' => 'BDE ISEP']);
        $this->assertStatus(201, $response);
        $this->assertSame(['participant', 'pending'], [$response->json()['data']['role'], $response->json()['data']['creator_status']]);
    }

    public function testRefusesOtherDomainsAndAMismatchedSchool(): void
    {
        foreach ([['email' => 'lina@gmail.com'], ['email' => 'lina.' . bin2hex(random_bytes(4)) . '@epita.fr']] as $input) {
            $error = $this->assertError(422, 'VALIDATION_ERROR', $this->register($input));
            $this->assertSame(['email'], array_keys($error['details']));
        }
        $error = $this->assertError(422, 'VALIDATION_ERROR', $this->register(['interests' => ['afterwork']]));
        $this->assertSame(['interests'], array_keys($error['details']), 'inactive category');
    }

    /** Anti-enumeration : meme statut et meme corps qu'une vraie inscription ; seul le proprietaire recoit un mail. */
    public function testAnEmailAlreadyUsedGetsTheSameAnswerAsANewAccount(): void
    {
        $users = self::scalar('SELECT COUNT(*) FROM users');
        $taken = $this->register(['email' => 'PENDING@efrei.net', 'school_id' => 13]);
        $new = $this->register(['email' => 'nouveau.' . bin2hex(random_bytes(4)) . '@efrei.net', 'school_id' => 13]);

        $this->assertStatus(201, $taken);
        $this->assertSame(array_keys($new->json()['data']), array_keys($taken->json()['data']));
        $this->assertSame(['pending@efrei.net', 'participant', 'none', false, null], array_values(array_intersect_key(
            $taken->json()['data'], array_flip(['email', 'role', 'creator_status', 'email_verified', 'demo_confirmation_url']))));
        $this->assertSame($users + 1, self::scalar('SELECT COUNT(*) FROM users'), 'only the new account');

        $mails = array_values(array_filter($this->readLog('mail'), static fn (array $m): bool => $m['to'] === 'pending@efrei.net'));
        $this->assertSame('Tu as déjà un compte DayOut', $mails[count($mails) - 1]['subject'] ?? null);
    }

    public function testAnUnconfirmedEmailIsFreedOnceItsLinkHasExpired(): void
    {
        $body = self::body();
        $this->assertStatus(201, $this->post('/users', $body));
        $first = self::scalar("SELECT id FROM users WHERE email = '{$body['email']}'");
        $this->assertStatus(201, $this->post('/users', $body)); // lien encore valable : meme reponse, compte garde
        $this->assertSame($first, self::scalar("SELECT id FROM users WHERE email = '{$body['email']}'"));

        TestDatabase::pdo()->prepare('UPDATE email_verifications SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE user_id = ?')
            ->execute([$first]);
        $this->assertStatus(201, $this->post('/users', $body));
        $this->assertNotSame($first, self::scalar("SELECT id FROM users WHERE email = '{$body['email']}'"), 'replaced');
    }

    /** Le serveur de test fait confiance a 127.0.0.1 (TRUSTED_PROXIES) : X-Forwarded-For joue des clients differents. */
    public function testFiveRegistrationsPerClientAndPerHour(): void
    {
        $from = static fn (string $ip): array => ['X-Forwarded-For' => $ip];
        for ($i = 0; $i < 5; $i++) {
            $this->assertStatus(201, $this->post('/users', self::body(), $from('203.0.113.7')));
        }
        $error = $this->post('/users', self::body(), $from('203.0.113.7'));
        $this->assertError(429, 'TOO_MANY_REQUESTS', $error);
        $wait = (int) $error->header('Retry-After');
        $this->assertTrue($wait > 3500 && $wait <= 3600, "Retry-After = time until a place frees up ($wait s)");
        $this->assertStatus(201, $this->post('/users', self::body(), $from('198.51.100.4'))); // autre etudiant, meme proxy
    }

    /** Piege a robots rempli : meme reponse qu'une inscription, sans compte ni mail. */
    public function testABotLooksAcceptedButNothingIsCreated(): void
    {
        $body = self::body(['website' => 'https://spam.example']);
        $response = $this->post('/users', $body);
        $this->assertStatus(201, $response);
        $this->assertSame(['email', 'first_name', 'role', 'creator_status', 'email_verified', 'demo_confirmation_url'], array_keys($response->json()['data']));
        $this->assertSame($body['email'], $response->json()['data']['email']);
        $this->assertSame([], array_filter($this->readLog('mail'), static fn (array $m): bool => $m['to'] === $body['email']), 'no mail');
    }

    public function testInvalidFormIsRefusedByTheServerToo(): void
    {
        $error = $this->assertError(422, 'VALIDATION_ERROR', $this->register(['password' => 'motdepasse', 'terms_accepted' => false]));
        $this->assertSame(['password', 'terms_accepted'], array_keys($error['details']));
        $this->assertError(422, 'VALIDATION_ERROR', $this->post('/users', []));
        $this->assertError(415, 'UNSUPPORTED_MEDIA_TYPE', $this->request('POST', '/users', null, ['Content-Type' => 'text/plain'], 'profile=participant'));
    }
}
