<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\BandSpace;

use App\Entity\BandSpace\TechRiderPatchRow;
use PHPUnit\Framework\TestCase;

class TechRiderPatchRowChannelsTest extends TestCase
{
    public function test_a_mono_row_takes_its_own_channel(): void
    {
        $row = new TechRiderPatchRow();
        $row->channel = 7;

        $this->assertSame([7], $row->channels());
    }

    public function test_a_stereo_row_takes_its_channel_and_the_next(): void
    {
        $row = new TechRiderPatchRow();
        $row->channel = 7;
        $row->stereo = true;

        $this->assertSame([7, 8], $row->channels());
    }
}
