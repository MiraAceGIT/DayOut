<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Contact;

use App\Core\Validation\ValidationException;
use App\Model\Contact\ContactMessageCreateDto;
use App\Model\Contact\ContactMessageFindQuery;
use App\Model\Contact\ContactMessageUpdateDto;
use App\Model\Contact\ContactSubject;
use Tests\TestCase;

final class ContactMessageDtoTest extends TestCase
{
    private const VALID = ['name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'technical', 'message' => 'Le planning ne charge pas.'];

    public function testNormalizesTheInput(): void
    {
        $dto = ContactMessageCreateDto::fromArray(['name' => ' Lina ', 'email' => ' Lina@ISEP.fr ', 'message' => "  Bonjour l'équipe !  "] + self::VALID);

        $this->assertSame(['Lina', 'lina@isep.fr', ContactSubject::Technical, "Bonjour l'équipe !", false],
            [$dto->name, $dto->email, $dto->subject, $dto->message, $dto->botTrapFilled]);
        $this->assertTrue(ContactMessageCreateDto::fromArray(['website' => 'x'] + self::VALID)->botTrapFilled);
        $this->assertFalse(ContactMessageCreateDto::fromArray(['website' => '  '] + self::VALID)->botTrapFilled);
    }

    public function testRejectsInvalidFields(): void
    {
        foreach ([
            ['name' => ' '], ['name' => str_repeat('n', 101)], ['name' => null],
            ['email' => 'pas-une-adresse'], ['email' => str_repeat('a', 183) . '@isep.fr'],
            ['subject' => 'spam'], ['subject' => ''],
            ['message' => 'Bref'], ['message' => '   un peu   '], ['message' => str_repeat('m', 5001)], ['message' => 42],
            ['website' => str_repeat('w', 501)],
        ] as $input) {
            $error = $this->assertThrows(ValidationException::class, fn () => ContactMessageCreateDto::fromArray($input + self::VALID));
            $this->assertSame(array_keys($input), array_keys($error->errors), json_encode($input) ?: '');
        }
        $this->assertSame(['name', 'email', 'subject', 'message'],
            array_keys($this->assertThrows(ValidationException::class, fn () => ContactMessageCreateDto::fromArray([]))->errors));
    }

    public function testTheSubjectRuleListsEveryCase(): void
    {
        $this->assertSame('in:' . implode(',', array_column(ContactSubject::cases(), 'value')), ContactSubject::RULE);
    }

    public function testOnlyHandledTrueIsAccepted(): void
    {
        ContactMessageUpdateDto::fromArray(['handled' => true]);
        foreach ([[], ['handled' => false], ['handled' => 'yes'], ['handled' => null]] as $input) {
            $error = $this->assertThrows(ValidationException::class, fn () => ContactMessageUpdateDto::fromArray($input));
            $this->assertSame(['handled'], array_keys($error->errors));
        }
    }

    public function testTheListAcceptsOnlyItsWindow(): void
    {
        $query = ContactMessageFindQuery::fromQuery(['limit' => '5', 'offset' => '10']);
        $this->assertSame(['createdAt', 'desc', 5, 10], [$query->page->sortBy, $query->page->sortDir, $query->page->limit, $query->page->offset]);
        $this->assertSame(['limit', 'offset'], array_keys(ContactMessageFindQuery::rules()));
        $this->assertThrows(ValidationException::class, fn () => ContactMessageFindQuery::fromQuery(['limit' => '101']));
    }
}
