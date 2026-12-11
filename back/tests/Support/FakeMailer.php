<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Mail\MailMessage;
use App\Core\Mail\Mailer;
use RuntimeException;

final class FakeMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, body: string, message: MailMessage}> */
    public array $sent = [];

    public bool $fail = false;

    public const TOKEN_PATTERN = '/[#?&]token=([0-9a-f]{64})/';

    public function send(MailMessage $message): void
    {
        if ($this->fail) {
            throw new RuntimeException('Mail server unavailable');
        }
        $this->sent[] = ['to' => $message->to, 'subject' => $message->subject, 'body' => $message->text, 'message' => $message];
    }

    public function lastToken(): string
    {
        $last = end($this->sent) ?: throw new RuntimeException('No mail sent');
        preg_match(self::TOKEN_PATTERN, $last['body'], $match) === 1 ?: throw new RuntimeException('No token in mail');
        return $match[1];
    }
}
