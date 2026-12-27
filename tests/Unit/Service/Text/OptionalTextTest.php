<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Text;

use App\Service\Text\OptionalText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OptionalTextTest extends TestCase
{
    /** @return iterable<string, array{?string, ?string}> */
    public static function texts(): iterable
    {
        yield 'nothing sent' => [null, null];
        yield 'an emptied field' => ['', null];
        yield 'only spaces' => [" \t\n ", null];
        yield 'spaces around' => ['  SM58 ', 'SM58'];
        yield 'spaces inside are the writer\'s' => ['Shure  SM58', 'Shure  SM58'];
        yield 'a zero is an answer' => ['0', '0'];
    }

    #[DataProvider('texts')]
    public function test_blank_is_stored_as_nothing_said(?string $sent, ?string $stored): void
    {
        $this->assertSame($stored, new OptionalText()->trimToNull($sent));
    }
}
