<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\ReadsConfirmationMail;
use Tests\Unit\Model\Event\EventCoverTest;

final class ProfileControllerTest extends HttpTestCase
{
    use ReadsConfirmationMail;

    private const SEED_PASSWORD = 'Password!2026';

    /** @return array{email: string, password: string, auth: array<string, string>} */
    private function newAccount(): array
    {
        $body = UserControllerTest::body();
        $this->assertStatus(201, $this->post('/v1/users', $body));
        $this->assertStatus(200, $this->post('/v1/email-verifications', ['token' => $this->confirmationTokenFor($body['email'])]));
        return ['email' => $body['email'], 'password' => $body['password'], 'auth' => $this->signIn($body['email'], $body['password'])];
    }

    /** @return array<string, string> */
    private function signIn(string $email, string $password): array
    {
        $response = $this->post('/v1/sessions', ['email' => $email, 'password' => $password]);
        $this->assertStatus(201, $response);
        preg_match('/session=([0-9a-f]{64});/', (string) $response->header('Set-Cookie'), $match);
        return ['Authorization' => 'Bearer ' . $match[1]];
    }

    public function testMyProfileIsShownAndUpdated(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/users/me'));
        $account = $this->newAccount();

        $shown = $this->get('/v1/users/me', $account['auth']);
        $this->assertStatus(200, $shown);
        $this->assertSame('no-store', $shown->header('Cache-Control'));
        $data = $shown->json()['data'];
        $this->assertSame([$account['email'], 'Lina', ['soiree', 'tech'], 'participant', null],
            [$data['email'], $data['firstName'], $data['interests'], $data['role'], $data['avatarUrl']]);

        $updated = $this->request('PATCH', '/v1/users/me', ['firstName' => ' Line ', 'interests' => ['tech'], 'searchRadiusKm' => 12], $account['auth']);
        $this->assertStatus(200, $updated);
        $data = $updated->json()['data'];
        $this->assertSame(['Line', ['tech'], 12], [$data['firstName'], $data['interests'], $data['searchRadiusKm']]);
        $this->assertSame('Line', $this->get('/v1/users/me', $account['auth'])->json()['data']['firstName'], 'saved');

        $this->assertArrayHasKey('body', self::fieldErrors(
            $this->assertError(422, 'VALIDATION_ERROR', $this->request('PATCH', '/v1/users/me', ['email' => 'x@isep.fr'], $account['auth']))));
        $this->assertArrayHasKey('interests', self::fieldErrors(
            $this->assertError(422, 'VALIDATION_ERROR', $this->request('PATCH', '/v1/users/me', ['interests' => ['inconnue']], $account['auth']))));
    }

    public function testAPhotoIsSentShownAndRemoved(): void
    {
        $auth = $this->signInAs('yovanne@isep.fr');
        $png = (string) base64_decode(EventCoverTest::PNG);

        $this->assertError(401, 'UNAUTHORIZED', $this->request('PUT', '/v1/users/me/avatar', null, ['Content-Type' => 'image/png'], $png));
        $this->assertError(415, 'UNSUPPORTED_MEDIA_TYPE',
            $this->request('PUT', '/v1/users/me/avatar', null, $auth + ['Content-Type' => 'text/plain'], $png));
        $invalid = $this->assertError(422, 'VALIDATION_ERROR',
            $this->request('PUT', '/v1/users/me/avatar', null, $auth + ['Content-Type' => 'image/png'], '<?php echo 1; ?>'));
        $this->assertArrayHasKey('avatar', self::fieldErrors($invalid));

        $sent = $this->request('PUT', '/v1/users/me/avatar', null, $auth + ['Content-Type' => 'image/png'], $png);
        $this->assertStatus(200, $sent);
        $url = (string) $sent->json()['data']['avatarUrl'];
        $this->assertSame(1, preg_match('#^/uploads/avatars/[0-9a-f]{32}\.webp$#', $url), $url);
        $this->assertSame($url, $this->get('/v1/users/me', $auth)->json()['data']['avatarUrl'], 'shown again');

        $removed = $this->request('DELETE', '/v1/users/me/avatar', null, $auth);
        $this->assertStatus(200, $removed);
        $this->assertSame(null, $removed->json()['data']['avatarUrl']);
        $this->assertSame(null, $this->get('/v1/users/me', $auth)->json()['data']['avatarUrl']);
    }

    public function testPhotoUploadsAreLimitedPerHour(): void
    {
        $auth = $this->signInAs('yovanne@isep.fr');
        for ($i = 0; $i < 20; $i++) {
            $this->assertStatus(422, $this->request('PUT', '/v1/users/me/avatar', null, $auth + ['Content-Type' => 'image/png'], 'x'));
        }
        $limited = $this->assertError(429, 'TOO_MANY_REQUESTS',
            $this->request('PUT', '/v1/users/me/avatar', null, $auth + ['Content-Type' => 'image/png'], 'x'));
        $this->assertTrue(($limited['retryAfter'] ?? 0) > 0, 'retryAfter');
    }

    public function testTheEmailChangesOnlyWithThePasswordAndTheLinkSentToTheNewAddress(): void
    {
        $account = $this->newAccount();
        $newEmail = 'lina.' . bin2hex(random_bytes(4)) . '@epita.fr';

        $this->assertError(401, 'UNAUTHORIZED', $this->post('/v1/users/me/email-changes', ['email' => $newEmail, 'currentPassword' => $account['password']]));
        $this->assertArrayHasKey('currentPassword', self::fieldErrors($this->assertError(422, 'VALIDATION_ERROR',
            $this->post('/v1/users/me/email-changes', ['email' => $newEmail], $account['auth']))));
        $this->assertArrayHasKey('currentPassword', self::fieldErrors($this->assertError(422, 'VALIDATION_ERROR',
            $this->post('/v1/users/me/email-changes', ['email' => $newEmail, 'currentPassword' => 'Mauvais!2026'], $account['auth']))));
        $this->assertArrayHasKey('email', self::fieldErrors($this->assertError(422, 'VALIDATION_ERROR',
            $this->post('/v1/users/me/email-changes', ['email' => 'lina@gmail.com', 'currentPassword' => $account['password']], $account['auth']))));

        $requested = $this->post('/v1/users/me/email-changes', ['email' => $newEmail, 'currentPassword' => $account['password']], $account['auth']);
        $this->assertStatus(202, $requested);
        $this->assertSame($newEmail, $requested->json()['data']['pendingEmail']);
        $this->assertSame($account['email'], $this->get('/v1/users/me', $account['auth'])->json()['data']['email'], 'unchanged until confirmed');

        $token = $this->confirmationTokenFor($newEmail);
        $this->assertStatus(204, $this->post('/v1/email-change-confirmations', ['token' => $token]));
        $profile = $this->get('/v1/users/me', $account['auth'])->json()['data'];
        $this->assertSame([$newEmail, null, 'EPITA'], [$profile['email'], $profile['pendingEmail'], $profile['school']['shortName']]);
        $notices = array_filter($this->readLog('mail'), static fn (array $mail): bool => $mail['to'] === $account['email']
            && str_contains((string) $mail['body'], $newEmail));
        $this->assertTrue($notices !== [], 'the previous address is told about the change');

        $this->assertError(422, 'EMAIL_CHANGE_TOKEN_INVALID', $this->post('/v1/email-change-confirmations', ['token' => $token]));
        $this->assertError(422, 'EMAIL_CHANGE_TOKEN_INVALID', $this->post('/v1/email-change-confirmations', ['token' => 'abc']));
        $this->assertError(422, 'VALIDATION_ERROR', $this->post('/v1/email-change-confirmations', []));
    }

    public function testThePasswordChangesWithTheCurrentOneAndClosesTheSessions(): void
    {
        $account = $this->newAccount();
        $this->assertArrayHasKey('currentPassword', self::fieldErrors($this->assertError(422, 'VALIDATION_ERROR',
            $this->request('PUT', '/v1/users/me/password', ['currentPassword' => 'Mauvais!2026', 'newPassword' => 'NouveauMotDePasse1'], $account['auth']))));

        $changed = $this->request('PUT', '/v1/users/me/password', ['currentPassword' => $account['password'], 'newPassword' => 'NouveauMotDePasse1'], $account['auth']);
        $this->assertStatus(204, $changed);
        $this->assertTrue(str_contains((string) $changed->header('Set-Cookie'), 'Max-Age=0'));
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/users/me', $account['auth']));
        $this->signIn($account['email'], 'NouveauMotDePasse1');
    }

    public function testAParticipantAsksForCreatorStatusOnce(): void
    {
        $account = $this->newAccount();
        $this->assertArrayHasKey('organizationName', self::fieldErrors(
            $this->assertError(422, 'VALIDATION_ERROR', $this->post('/v1/users/me/creator-request', [], $account['auth']))));

        $asked = $this->post('/v1/users/me/creator-request', ['organizationName' => 'Club photo'], $account['auth']);
        $this->assertStatus(202, $asked);
        $this->assertSame('pending', $asked->json()['data']['creatorStatus']);
        $this->assertError(409, 'CREATOR_REQUEST_NOT_ALLOWED', $this->post('/v1/users/me/creator-request', ['individual' => true], $account['auth']));
    }

    public function testAnAccountIsDeletedWithItsPassword(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->post('/v1/users/me/deletion', ['password' => self::SEED_PASSWORD]));
        $this->assertError(403, 'ADMIN_ACCOUNT',
            $this->post('/v1/users/me/deletion', ['password' => self::SEED_PASSWORD], $this->signInAs('admin@dayout.local')));
        $this->assertError(409, 'ACCOUNT_HAS_EVENTS',
            $this->post('/v1/users/me/deletion', ['password' => self::SEED_PASSWORD], $this->signInAs('bde.isep@isep.fr')));

        $account = $this->newAccount();
        $this->assertArrayHasKey('password', self::fieldErrors($this->assertError(422, 'VALIDATION_ERROR',
            $this->post('/v1/users/me/deletion', ['password' => 'Mauvais!2026'], $account['auth']))));

        $deleted = $this->post('/v1/users/me/deletion', ['password' => $account['password']], $account['auth']);
        $this->assertStatus(204, $deleted);
        $this->assertTrue(str_contains((string) $deleted->header('Set-Cookie'), 'Max-Age=0'));
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/users/me', $account['auth']));
        $this->assertError(401, 'INVALID_CREDENTIALS', $this->post('/v1/sessions', ['email' => $account['email'], 'password' => $account['password']]));
    }

    public function testWrongPasswordsAreLimitedAcrossProfileActions(): void
    {
        $account = $this->newAccount();
        for ($i = 0; $i < 5; $i++) {
            $this->assertStatus(422, $this->post('/v1/users/me/deletion', ['password' => 'Mauvais!2026'], $account['auth']));
        }
        $this->assertError(429, 'TOO_MANY_REQUESTS',
            $this->post('/v1/users/me/email-changes', ['email' => 'lina@epita.fr', 'currentPassword' => 'Mauvais!2026'], $account['auth']));
    }
}
