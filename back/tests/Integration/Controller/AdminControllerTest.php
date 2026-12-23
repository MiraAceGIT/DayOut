<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\SeedIds;

/** Comptes du seed (infra/sql/seed.sql), mot de passe commun Password!2026. */
final class AdminControllerTest extends HttpTestCase
{
    public function testOnlyAdminsReachTheBackOffice(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/admin/users'));
        $participant = $this->signInAs('yovanne@isep.fr');
        foreach ([['GET', '/v1/admin/stats'], ['GET', '/v1/admin/users'], ['DELETE', '/v1/admin/users/' . SeedIds::BDE_ISEP]] as [$method, $path]) {
            $this->assertError(403, 'ROLE_REQUIRED', $this->request($method, $path, null, $participant));
        }
    }

    public function testAdminReadsStatsAndUsers(): void
    {
        $admin = $this->signInAs('admin@dayout.local');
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
        $admin = $this->signInAs('admin@dayout.local');
        $this->assertError(403, 'OWN_ACCOUNT', $this->request('PATCH', '/v1/admin/users/' . SeedIds::ADMIN, ['role' => 'participant'], $admin));
        $this->assertError(403, 'OWN_ACCOUNT', $this->request('DELETE', '/v1/admin/users/' . SeedIds::ADMIN, null, $admin));
        $this->assertError(409, 'CONFLICT', $this->request('DELETE', '/v1/admin/users/' . SeedIds::BDE_ISEP, null, $admin)); // createur avec evenements
        $this->assertError(404, 'USER_NOT_FOUND', $this->request('DELETE', '/v1/admin/users/' . SeedIds::user(999999), null, $admin));
    }

    public function testSuspendedUserIsSignedOutAndCannotSignIn(): void
    {
        $admin = $this->signInAs('admin@dayout.local');
        $leo = $this->signInAs('leo.martin@isep.fr');
        $id = $this->get('/v1/sessions/current', $leo)->json()['data']['user']['id'];
        try {
            $this->assertStatus(200, $this->request('PATCH', "/v1/admin/users/$id", ['suspended' => true], $admin));
            $this->assertSame(null, $this->get('/v1/sessions/current', $leo)->json()['data'], 'session closed');
            $this->assertError(403, 'ACCOUNT_SUSPENDED', $this->post('/v1/sessions', ['email' => 'leo.martin@isep.fr', 'password' => 'Password!2026']));
        } finally {
            $this->assertStatus(200, $this->request('PATCH', "/v1/admin/users/$id", ['suspended' => false], $admin));
        }
    }

    public function testAdminSeesReliabilityAndCorrectsAnAbsenceOnlyOnce(): void
    {
        $admin = $this->signInAs('admin@dayout.local');
        $leo = SeedIds::user(7); // seed : absent a la soiree Halloween, absence deja corrigee
        $users = $this->get('/v1/admin/users?q=leo.martin', $admin)->json()['data']['items'];
        $this->assertSame([$leo], array_column($users, 'id'));
        $this->assertTrue(is_int($users[0]['reliabilityScore']));
        $this->assertTrue(in_array($users[0]['reliabilityLevel'], ['exemplary', 'reliable', 'newcomer', 'irregular', 'paused'], true));

        $response = $this->get("/v1/admin/users/$leo/absences", $admin);
        $this->assertStatus(200, $response);
        $this->assertSame('no-store', $response->header('Cache-Control'));
        $sheet = $response->json()['data'];
        $this->assertSame(['score', 'level', 'pausedUntil', 'absences'], array_keys($sheet));
        $halloween = array_values(array_filter($sheet['absences'], static fn (array $a): bool => $a['eventId'] === SeedIds::event(8)));
        $this->assertTrue($halloween[0]['corrected']);

        $correction = "/v1/admin/users/$leo/absences/{$halloween[0]['registrationId']}/correction";
        $this->assertError(409, 'ABSENCE_ALREADY_CORRECTED', $this->post($correction, ['reason' => 'Encore'], $admin));
        $this->assertError(422, 'VALIDATION_ERROR', $this->post($correction, ['reason' => ''], $admin));
        $this->assertError(404, 'ABSENCE_NOT_FOUND',
            $this->post("/v1/admin/users/$leo/absences/" . SeedIds::user(999999) . '/correction', ['reason' => 'Malade'], $admin));
        $this->assertError(403, 'OWN_ACCOUNT',
            $this->post('/v1/admin/users/' . SeedIds::ADMIN . "/absences/{$halloween[0]['registrationId']}/correction", ['reason' => 'Moi'], $admin));
        $this->assertError(404, 'USER_NOT_FOUND', $this->get('/v1/admin/users/' . SeedIds::user(999999) . '/absences', $admin));
        $this->assertError(403, 'ROLE_REQUIRED', $this->get("/v1/admin/users/$leo/absences", $this->signInAs('yovanne@isep.fr')));
    }
}
