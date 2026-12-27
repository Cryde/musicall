<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command\Search;

use App\Entity\Search\MusicianSearchLog;
use App\Enum\Search\MusicianSearchKind;
use App\Repository\Search\MusicianSearchLogRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class PruneSearchLogCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    // 183 days before it is 2026-06-27 04:00:00, the default cutoff.
    private const string NOW = '2026-12-27 04:00:00';

    private CommandTester $commandTester;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();

        $this->commandTester = new CommandTester((new Application(self::$kernel))->find('app:search-log:prune'));
    }

    public function test_it_deletes_the_searches_older_than_six_months_by_default(): void
    {
        self::mockTime(self::NOW);
        $this->seed('2026-06-10 04:00:00', MusicianSearchKind::Ai);
        $this->seed('2026-06-20 04:00:00', MusicianSearchKind::Filters);
        $this->seed('2026-12-17 04:00:00', MusicianSearchKind::Filters);

        $this->commandTester->execute([]);

        $this->commandTester->assertCommandIsSuccessful();
        $this->assertSame("Deleted 2 search(es) made before 2026-06-27 04:00:00\n", $this->commandTester->getDisplay());
        $this->assertSame(['2026-12-17 04:00:00'], $this->remainingSearches());
    }

    public function test_a_search_made_exactly_183_days_ago_is_kept_and_one_a_second_earlier_is_deleted(): void
    {
        self::mockTime(self::NOW);
        $this->seed('2026-06-27 03:59:59', MusicianSearchKind::Filters);
        $this->seed('2026-06-27 04:00:00', MusicianSearchKind::Filters);
        $this->seed('2026-06-27 04:00:01', MusicianSearchKind::Filters);

        $this->commandTester->execute([]);

        $this->commandTester->assertCommandIsSuccessful();
        $this->assertSame("Deleted 1 search(es) made before 2026-06-27 04:00:00\n", $this->commandTester->getDisplay());
        $this->assertSame(['2026-06-27 04:00:00', '2026-06-27 04:00:01'], $this->remainingSearches());
    }

    public function test_it_takes_another_number_of_days(): void
    {
        self::mockTime(self::NOW);
        $this->seed('2026-12-17 04:00:00', MusicianSearchKind::Filters);

        $this->commandTester->execute(['--days' => '7']);

        $this->commandTester->assertCommandIsSuccessful();
        $this->assertSame("Deleted 1 search(es) made before 2026-12-20 04:00:00\n", $this->commandTester->getDisplay());
        $this->assertSame([], $this->remainingSearches());
    }

    public function test_it_rejects_non_positive_days(): void
    {
        $this->commandTester->execute(['--days' => '0']);

        $this->assertSame(1, $this->commandTester->getStatusCode());
        $this->assertStringContainsString('must be a positive number', $this->commandTester->getDisplay());
    }

    private function seed(string $when, MusicianSearchKind $kind): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new MusicianSearchLog($kind, hash('sha256', 'visitor'), new DateTimeImmutable($when)));
        $entityManager->flush();
    }

    /** @return list<string> */
    private function remainingSearches(): array
    {
        $dates = array_map(
            static fn (MusicianSearchLog $log): string => $log->searchDatetime->format('Y-m-d H:i:s'),
            self::getContainer()->get(MusicianSearchLogRepository::class)->findAll(),
        );
        sort($dates);

        return $dates;
    }
}
