<?php
declare(strict_types=1);

namespace App\Model\Contact;

enum ContactSubject: string
{
    case Question = 'question';
    case Technical = 'technical';
    case Report = 'report';
    case Partnership = 'partnership';
    case Other = 'other';

    public const RULE = 'in:' . self::Question->value . ',' . self::Technical->value . ',' . self::Report->value . ','
        . self::Partnership->value . ',' . self::Other->value;
}
