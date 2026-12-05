<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;

/** SCRUM-79 : la liste du back-office montre aussi les questions masquees ; la page publique suit ordre et masquage. */
final class FaqAdminControllerTest extends HttpTestCase
{
    /** @return array<string, string> */
    private function signIn(string $email): array
    {
        $response = $this->post('/v1/sessions', ['email' => $email, 'password' => 'Password!2026']);
        $this->assertStatus(201, $response);
        preg_match('/session=([0-9a-f]{64});/', (string) $response->header('Set-Cookie'), $match);
        return ['Authorization' => 'Bearer ' . $match[1]];
    }

    public function testOnlyAdminsListEveryQuestion(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/faq/all'));
        $this->assertError(403, 'ROLE_REQUIRED', $this->get('/v1/faq/all', $this->signIn('yovanne@isep.fr')));
    }

    public function testHiddenAndReorderedQuestionsFollowTheBackOffice(): void
    {
        $admin = $this->signIn('admin@dayout.local');
        $created = $this->request('POST', '/v1/faq', ['question' => 'Masquee SCRUM-79 ?', 'answer' => 'R', 'active' => false, 'sortOrder' => 999], $admin);
        $this->assertStatus(201, $created);
        $id = $created->json()['data']['id'];
        try {
            $all = $this->get('/v1/faq/all', $admin)->json()['data'];
            $this->assertSame($id, end($all)['id'], 'hidden question listed, last by sortOrder');
            $this->assertSame([], array_filter($this->get('/v1/faq?limit=100')->json()['data']['items'], static fn (array $e): bool => $e['id'] === $id));

            $this->assertStatus(200, $this->request('PATCH', "/v1/faq/$id", ['active' => true, 'sortOrder' => 0], $admin));
            $this->assertSame($id, $this->get('/v1/faq?limit=1')->json()['data']['items'][0]['id'], 'shown first on the public page');
        } finally {
            $this->request('DELETE', "/v1/faq/$id", null, $admin);
        }
    }
}
