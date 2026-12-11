<?php
declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\LogWriter;

/** Sans MAIL_DSN : le mail est ecrit dans storage/logs/mail-AAAA-MM-JJ.log au lieu d'etre envoye. */
final class LogMailer implements Mailer
{
    public const CHANNEL = 'mail';

    public const BODY_OMITTED = '[contenu non journalise en production]';

    private readonly LogWriter $writer;

    public function __construct(private readonly Config $config, private readonly Clock $clock)
    {
        $this->writer = new LogWriter($config->logPath, [self::CHANNEL => $config->logRetentionDays]);
    }

    public function send(MailMessage $message): void
    {
        $hidden = $this->config->isProduction();
        $entry = [
            'timestamp' => $this->clock->now()->format('Y-m-d\TH:i:s.v\Z'),
            'to'        => $message->to,
            'subject'   => $message->subject,
            'body'      => $hidden ? self::BODY_OMITTED : $message->text,
        ];
        if ($message->html !== null) {
            $entry['html'] = $hidden ? self::BODY_OMITTED : $message->html;
        }
        if ($message->images !== []) {
            $entry['images'] = array_map(static fn (InlineImage $image): array => [
                'name' => $image->name, 'contentType' => $image->contentType, 'bytes' => strlen($image->bytes),
            ], $message->images);
        }
        $this->writer->append(self::CHANNEL, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
