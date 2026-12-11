<?php
declare(strict_types=1);

namespace App\Core\Mail;

interface Mailer
{
    public function send(MailMessage $message): void;
}
