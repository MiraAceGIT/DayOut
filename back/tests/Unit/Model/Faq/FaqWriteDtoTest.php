<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Faq;

use App\Core\Validation\ValidationException;
use App\Model\Faq\FaqCreateDto;
use App\Model\Faq\FaqUpdateDto;
use Tests\TestCase;

final class FaqWriteDtoTest extends TestCase
{
    public function testRejectsInvalidCreateAndUpdateFields(): void
    {
        foreach ([
            ['question' => ' '], ['question' => null], ['question' => str_repeat('q', 256)], ['question' => []],
            ['answer' => ''], ['answer' => null], ['answer' => str_repeat('r', 16001)],
            ['sortOrder' => -1], ['sortOrder' => '4294967296'], ['sortOrder' => null],
            ['active' => 'yes'], ['active' => null],
        ] as $input) {
            foreach ([FaqCreateDto::class, FaqUpdateDto::class] as $class) {
                $body = $class === FaqCreateDto::class ? $input + ['question' => 'Q', 'answer' => 'R'] : $input;
                $error = $this->assertThrows(ValidationException::class, fn () => $class::fromArray($body));
                $this->assertSame(array_keys($input), array_keys($error->errors));
            }
        }
    }

    public function testRequiresContentAndAtLeastOneWritableField(): void
    {
        $this->assertThrows(ValidationException::class, fn () => FaqCreateDto::fromArray([]));
        foreach ([[], ['id' => 1], ['createdAt' => '2030-01-01']] as $input) {
            $error = $this->assertThrows(ValidationException::class, fn () => FaqUpdateDto::fromArray($input));
            $this->assertSame(['body'], array_keys($error->errors));
        }
    }
}
