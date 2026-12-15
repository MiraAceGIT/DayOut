<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;

/** SCRUM-53 : un message envoye apparait dans le back-office, ou l'admin le marque comme traite. */
final class ContactMessageControllerTest extends HttpTestCase
{
    /** @return array<string, string> */
    private static function body(array $override = []): array
    {
        return $override + [
            'name' => 'Visiteur SCRUM-53',
            'email' => 'visiteur.scrum53@gmail.com',
            'subject' => 'partnership',
            'message' => 'Bonjour, nous aimerions proposer un partenariat.',
            'website' => '',
        ];
    }

    /** @param array<string, string> $admin @return list<array<string, mixed>> */
    private function findInBackOffice(string $email, array $admin): array
    {
        $items = $this->get('/v1/admin/contact-messages?limit=100', $admin)->json()['data']['items'];
        return array_values(array_filter($items, static fn (array $m): bool => $m['email'] === $email));
    }

    public function testASentMessageAppearsInTheBackOfficeAndIsHandled(): void
    {
        $sent = $this->post('/v1/contact-messages', self::body());
        $this->assertStatus(201, $sent);
        $this->assertSame(['name' => 'Visiteur SCRUM-53', 'email' => 'visiteur.scrum53@gmail.com', 'subject' => 'partnership'], $sent->json()['data']);

        $admin = $this->signInAs('admin@dayout.local');
        $page = $this->get('/v1/admin/contact-messages', $admin)->json()['data'];
        $this->assertFalse($page['items'][0]['handled'], 'unhandled messages first');
        $found = $this->findInBackOffice('visiteur.scrum53@gmail.com', $admin);
        $this->assertCount(1, $found);
        $message = $found[0];
        $this->assertSame(['Visiteur SCRUM-53', 'partnership', 'Bonjour, nous aimerions proposer un partenariat.', false, null],
            [$message['name'], $message['subject'], $message['message'], $message['handled'], $message['handledAt']]);

        $id = $message['id'];
        $this->assertSame($message, $this->get("/v1/admin/contact-messages/$id", $admin)->json()['data']);

        $handled = $this->request('PATCH', "/v1/admin/contact-messages/$id", ['handled' => true], $admin);
        $this->assertStatus(200, $handled);
        $this->assertTrue($handled->json()['data']['handled']);
        $this->assertTrue(is_string($handled->json()['data']['handledAt']));
        $this->assertSame($handled->json()['data'], $this->request('PATCH', "/v1/admin/contact-messages/$id", ['handled' => true], $admin)->json()['data'], 'idempotent');
        $this->assertArrayHasKey('handled', self::fieldErrors(
            $this->assertError(422, 'VALIDATION_ERROR', $this->request('PATCH', "/v1/admin/contact-messages/$id", ['handled' => false], $admin))));
    }

    public function testInvalidFieldsAreRefusedAndABotSavesNothing(): void
    {
        $errors = self::fieldErrors($this->assertError(422, 'VALIDATION_ERROR', $this->post('/v1/contact-messages',
            ['name' => '', 'email' => 'pas-une-adresse', 'subject' => 'spam', 'message' => 'Bref'])));
        $this->assertSame(['email', 'message', 'name', 'subject'], (static function (array $keys): array { sort($keys); return $keys; })(array_keys($errors)));

        $bot = $this->post('/v1/contact-messages', self::body(['email' => 'robot.scrum53@gmail.com', 'website' => 'https://spam.example']));
        $this->assertStatus(201, $bot);
        $this->assertSame([], $this->findInBackOffice('robot.scrum53@gmail.com', $this->signInAs('admin@dayout.local')));
    }

    public function testASignedInSenderNeedsTheCsrfTokenWithTheCookie(): void
    {
        $response = $this->post('/v1/sessions', ['email' => 'yovanne@isep.fr', 'password' => 'Password!2026']);
        preg_match('/(\w+session=[0-9a-f]{64});/', (string) $response->header('Set-Cookie'), $cookie);
        $headers = ['Cookie' => $cookie[1]];

        $this->assertError(403, 'CSRF_TOKEN_INVALID', $this->post('/v1/contact-messages', self::body(), $headers));
        $sent = $this->post('/v1/contact-messages', self::body(['email' => 'yovanne@isep.fr']),
            $headers + ['X-CSRF-Token' => $response->json()['data']['csrfToken']]);
        $this->assertStatus(201, $sent);
    }

    public function testOnlyAdminsReachTheBackOffice(): void
    {
        $participant = $this->signInAs('yovanne@isep.fr');
        foreach ([['GET', '/v1/admin/contact-messages'], ['GET', '/v1/admin/contact-messages/f9000000-0000-0000-0000-000000000001'],
            ['PATCH', '/v1/admin/contact-messages/f9000000-0000-0000-0000-000000000001']] as [$method, $path]) {
            $body = $method === 'PATCH' ? ['handled' => true] : null;
            $this->assertError(401, 'UNAUTHORIZED', $this->request($method, $path, $body));
            $this->assertError(403, 'ROLE_REQUIRED', $this->request($method, $path, $body, $participant));
        }
        $admin = $this->signInAs('admin@dayout.local');
        $this->assertError(404, 'CONTACT_MESSAGE_NOT_FOUND', $this->get('/v1/admin/contact-messages/f9000000-0000-0000-0000-0000000000ff', $admin));
        $this->assertError(404, 'NOT_FOUND', $this->get('/v1/admin/contact-messages/pas-un-uuid', $admin));
        $this->assertError(422, 'VALIDATION_ERROR', $this->get('/v1/admin/contact-messages?limit=0', $admin));
    }
}
