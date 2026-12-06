<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Validation;

use App\Core\Validation\Invariant;
use LogicException;
use stdClass;
use Tests\TestCase;

final class InvariantTest extends TestCase
{
    public function testAViolationIsABugThatNamesTheFieldButNeverTheValue(): void
    {
        $dto = new stdClass();
        $dto->email = 'secret@isep.fr';
        $dto->password = 'Hunter2!Hunter2';

        $e = $this->assertThrows(LogicException::class, fn () => Invariant::check($dto, ['email' => 'email', 'password' => 'int']));
        $this->assertSame('Invalid stdClass (password: Must be an integer)', $e->getMessage());
        $this->assertFalse(str_contains($e->getMessage(), 'Hunter2'));

        Invariant::check($dto, ['email' => 'email']);
    }

    public function testListsAndPathsAreCheckedItemByItem(): void
    {
        $dto = new stdClass();
        Invariant::listOf($dto, 'items', [new stdClass()], stdClass::class);
        Invariant::path($dto, 'path', [[48.85, 2.35], [-90.0, 180.0]]);

        foreach ([
            fn () => Invariant::listOf($dto, 'items', ['a' => new stdClass()], stdClass::class),
            fn () => Invariant::listOf($dto, 'items', [new stdClass(), 'x'], stdClass::class),
            fn () => Invariant::path($dto, 'path', [[48.85]]),
            fn () => Invariant::path($dto, 'path', [[91.0, 2.0]]),
            fn () => Invariant::path($dto, 'path', [['48.85', '2.35']]),
        ] as $i => $call) {
            $this->assertThrows(LogicException::class, $call, "case $i");
        }
    }
}
