<?php
declare(strict_types=1);

namespace App\Core\Mail;

use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Envoi reel (MAIL_DSN, ex. smtp://user:pass@smtp.exemple.fr:587) : MIME multipart, images integrees au HTML. */
final class SmtpMailer implements Mailer
{
    public function __construct(private readonly TransportInterface $transport, private readonly Address $from)
    {
    }

    public static function fromDsn(string $dsn, string $from): self
    {
        return new self(Transport::fromDsn($dsn), Address::create($from));
    }

    public function send(MailMessage $message): void
    {
        $this->transport->send(self::toEmail($message, $this->from));
    }

    public static function toEmail(MailMessage $message, Address $from): Email
    {
        $email = (new Email())
            ->from($from)
            ->to($message->to)
            ->subject($message->subject)
            ->text($message->text);
        if ($message->html !== null) {
            $email->html($message->html);
        }
        foreach ($message->images as $image) {
            $email->embed($image->bytes, $image->name, $image->contentType);
        }
        return $email;
    }
}
