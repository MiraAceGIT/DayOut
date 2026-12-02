<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;

final class LegalControllerTest extends HttpTestCase
{
    public function testSeededPagesAreReadableWithoutAuthentication(): void
    {
        foreach (['cgu', 'mentions'] as $type) {
            $response = $this->get('/legal/' . $type);
            $this->assertStatus(200, $response);
            $page = $response->json()['data'];
            $this->assertSame(['type', 'title', 'body_md', 'updated_at'], array_keys($page), $type);
            $this->assertSame($type, $page['type']);
            $this->assertTrue($page['title'] !== '' && $page['body_md'] !== '', $type);
            $this->assertSame(1, preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $page['updated_at']), $page['updated_at']);
        }
    }

    public function testUnknownTypesAreNotFound(): void
    {
        foreach (['privacy', 'mentions-legales', 'CGU', 'cgu.json'] as $type) {
            $this->assertError(404, 'NOT_FOUND', $this->get('/legal/' . $type));
        }
    }

    public function testEditWithoutAuthenticationIsRejectedAndChangesNothing(): void
    {
        $before = $this->get('/legal/mentions')->json()['data'];
        $this->assertError(401, 'UNAUTHORIZED', $this->request('PATCH', '/legal/mentions', ['body_md' => 'Pirate']));
        $this->assertSame($before, $this->get('/legal/mentions')->json()['data']);
    }
}
