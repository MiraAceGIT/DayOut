<?php
declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\LogWriter;

final class LogMailer implements Mailer
{
    public const CHANNEL = 'mail';

    public const BODY_OMITTED = '[contenu non journalise en production]';

    private readonly LogWriter $writer;

    public function __construct(private readonly Config $config, private readonly Clock $clock)
    {
        $this->writer = new LogWriter($config->logPath, [self::CHANNEL => $config->logRetentionDays]);
    }

    public function send(string $to, string $subject, string $body): void
    {
        $this->writer->append(self::CHANNEL, json_encode([
            'timestamp' => $this->clock->now()->format('Y-m-d\TH:i:s.v\Z'),
            'to'        => $to,
            'subject'   => $subject,
            'body'      => $this->config->isProduction() ? self::BODY_OMITTED : $body,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
