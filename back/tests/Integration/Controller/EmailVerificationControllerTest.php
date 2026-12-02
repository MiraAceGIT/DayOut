<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\ReadsConfirmationMail;

final class EmailVerificationControllerTest extends HttpTestCase
{
    use ReadsConfirmationMail;

    private function registeredToken(array $override = []): string
    {
        $body = UserControllerTest::body($override);
        $this->assertStatus(201, $this->post('/v1/users', $body));
        return $this->confirmationTokenFor($body['email']);
    }

    public function testLinkConfirmsOnceThenIsRefused(): void
    {
        $token = $this->registeredToken();
        $response = $this->post('/v1/email-verifications', ['token' => $token]);
        $this->assertStatus(200, $response);
        $this->assertSame(['emailVerified' => true, 'creatorStatus' => 'none'], $response->json()['data']);

        $this->assertError(410, 'VERIFICATION_TOKEN_USED', $this->post('/v1/email-verifications', ['token' => $token]));
    }

    public function testCreatorIsConfirmedWithItsRequestStillPending(): void
    {
        $token = $this->registeredToken(['profile' => 'creator', 'individual' => true]);
        $this->assertSame('pending', $this->post('/v1/email-verifications', ['token' => $token])->json()['data']['creatorStatus']);
    }

    public function testUnknownOrMalformedTokensAreRefused(): void
    {
        $this->assertError(422, 'VERIFICATION_TOKEN_INVALID', $this->post('/v1/email-verifications', ['token' => str_repeat('0', 64)]));
        $this->assertError(422, 'VERIFICATION_TOKEN_INVALID', $this->post('/v1/email-verifications', ['token' => 'abc']));
        $this->assertError(422, 'VALIDATION_ERROR', $this->post('/v1/email-verifications', []));
    }
}
