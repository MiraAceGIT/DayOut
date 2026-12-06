<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\SeedIds;

/** Comptes du seed (infra/sql/seed.sql), mot de passe commun Password!2026. */
final class AdminControllerTest extends HttpTestCase
{
    /** @return array<string, string> en-tete Bearer (pas de CSRF hors cookie) */
    private function signIn(string $email): array
    {
        $response = $this->post('/v1/sessions', ['email' => $email, 'password' => 'Password!2026']);
        $this->assertStatus(201, $response);
        preg_match('/session=([0-9a-f]{64});/', (string) $response->header('Set-Cookie'), $match);
        return ['Authorization' => 'Bearer ' . $match[1]];
    }

    public function testOnlyAdminsReachTheBackOffice(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/admin/users'));
        $participant = $this->signIn('yovanne@isep.fr');
        foreach ([['GET', '/v1/admin/stats'], ['GET', '/v1/admin/users'], ['DELETE', '/v1/admin/users/' . SeedIds::BDE_ISEP]] as [$method, $path]) {
            $this->assertError(403, 'ROLE_REQUIRED', $this->request($method, $path, null, $participant));
        }
    }

    public function testAdminReadsStatsAndUsers(): void
    {
        $admin = $this->signIn('admin@dayout.local');
        $stats = $this->get('/v1/admin/stats', $admin);
        $this->assertStatus(200, $stats);
        $this->assertSame(['usersByRole', 'events', 'pendingReports'], array_keys($stats->json()['data']));
        $this->assertTrue($stats->json()['data']['usersByRole']['admin'] >= 1);

        $users = $this->get('/v1/admin/users?q=bde.isep&role=creator', $admin);
        $this->assertStatus(200, $users);
        $this->assertSame([SeedIds::BDE_ISEP], array_column($users->json()['data']['items'], 'id'));
        $this->assertError(422, 'VALIDATION_ERROR', $this->get('/v1/admin/users?role=root', $admin));
    }

    public function testOwnAccountAndReferencedAccountsAreProtected(): void
    {
        $admin = $this->signIn('admin@dayout.local');
        $this->assertError(403, 'OWN_ACCOUNT', $this->request('PATCH', '/v1/admin/users/' . SeedIds::ADMIN, ['role' => 'participant'], $admin));
        $this->assertError(403, 'OWN_ACCOUNT', $this->request('DELETE', '/v1/admin/users/' . SeedIds::ADMIN, null, $admin));
        $this->assertError(409, 'CONFLICT', $this->request('DELETE', '/v1/admin/users/' . SeedIds::BDE_ISEP, null, $admin)); // createur avec evenements
        $this->assertError(404, 'USER_NOT_FOUND', $this->request('DELETE', '/v1/admin/users/' . SeedIds::user(999999), null, $admin));
    }

    public function testSuspendedUserIsSignedOutAndCannotSignIn(): void
    {
        $admin = $this->signIn('admin@dayout.local');
        $leo = $this->signIn('leo.martin@isep.fr');
        $id = $this->get('/v1/sessions/current', $leo)->json()['data']['user']['id'];
        try {
            $this->assertStatus(200, $this->request('PATCH', "/v1/admin/users/$id", ['suspended' => true], $admin));
            $this->assertSame(null, $this->get('/v1/sessions/current', $leo)->json()['data'], 'session closed');
            $this->assertError(403, 'ACCOUNT_SUSPENDED', $this->post('/v1/sessions', ['email' => 'leo.martin@isep.fr', 'password' => 'Password!2026']));
        } finally {
            $this->assertStatus(200, $this->request('PATCH', "/v1/admin/users/$id", ['suspended' => false], $admin));
        }
    }
}
