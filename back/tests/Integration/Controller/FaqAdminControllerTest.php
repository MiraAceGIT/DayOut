<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;

/** SCRUM-79 : la liste du back-office montre aussi les questions masquees ; la page publique suit ordre et masquage. */
final class FaqAdminControllerTest extends HttpTestCase
{
    public function testOnlyAdminsListEveryQuestion(): void
    {
        $this->assertError(401, 'UNAUTHORIZED', $this->get('/v1/admin/faq'));
        $this->assertError(403, 'ROLE_REQUIRED', $this->get('/v1/admin/faq', $this->signInAs('yovanne@isep.fr')));
    }

    public function testHiddenAndReorderedQuestionsFollowTheBackOffice(): void
    {
        $admin = $this->signInAs('admin@dayout.local');
        $created = $this->request('POST', '/v1/faq', ['question' => 'Masquee SCRUM-79 ?', 'answer' => 'R', 'active' => false, 'sortOrder' => 999], $admin);
        $this->assertStatus(201, $created);
        $id = $created->json()['data']['id'];
        try {
            $all = $this->get('/v1/admin/faq', $admin)->json()['data']['items'];
            $this->assertSame($id, end($all)['id'], 'hidden question listed, last by sortOrder');
            $this->assertSame([], array_filter($this->get('/v1/faq?limit=100')->json()['data']['items'], static fn (array $e): bool => $e['id'] === $id));

            $this->assertStatus(200, $this->request('PATCH', "/v1/faq/$id", ['active' => true, 'sortOrder' => 0], $admin));
            $this->assertSame($id, $this->get('/v1/faq?limit=1')->json()['data']['items'][0]['id'], 'shown first on the public page');
        } finally {
            $this->request('DELETE', "/v1/faq/$id", null, $admin);
        }
    }
}
