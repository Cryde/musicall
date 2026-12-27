<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Repository\BandSpace\BandSpaceRepository;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class BandSpaceRepositoryTest extends KernelTestCase
{
    public function test_a_space_can_be_purged_from_the_exact_second_its_grace_period_ends(): void
    {
        BandSpaceFactory::new()->create(['name' => 'Not scheduled']);
        foreach (['A second ago' => '2026-07-15 09:59:59', 'Right now' => '2026-07-15 10:00:00', 'In a second' => '2026-07-15 10:00:01'] as $name => $scheduledFor) {
            BandSpaceFactory::new()->create(['name' => $name, 'deletionScheduledDatetime' => new DateTimeImmutable($scheduledFor)]);
        }

        $bandSpaces = self::getContainer()->get(BandSpaceRepository::class)->findScheduledForDeletion(new DateTimeImmutable('2026-07-15 10:00:00'));

        $this->assertSame(['A second ago', 'Right now'], array_map(static fn (BandSpace $bandSpace): string => $bandSpace->name, $bandSpaces));
    }
}
