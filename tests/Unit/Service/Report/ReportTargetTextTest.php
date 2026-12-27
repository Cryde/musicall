<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Report;

use App\Service\Report\ReportTargetText;
use PHPUnit\Framework\TestCase;

class ReportTargetTextTest extends TestCase
{
    public function test_the_parts_become_one_line_of_plain_text(): void
    {
        $this->assertSame(
            'Vends ampli très bon état',
            new ReportTargetText()->of('<h1>Vends ampli</h1>', '', "<p>très\n\n  <b>bon</b> état</p>"),
        );
    }

    public function test_a_content_without_words_is_an_empty_text(): void
    {
        $this->assertSame('', new ReportTargetText()->of('', '<p> </p>'));
    }

    public function test_a_very_long_content_is_capped_in_characters_not_bytes(): void
    {
        $this->assertSame(str_repeat('é', 5000), new ReportTargetText()->of(str_repeat('é', 5001)));
    }
}
