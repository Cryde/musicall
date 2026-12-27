<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command\Message;

use App\Entity\Message\MessageFile;
use App\Entity\Message\MessageThread;
use App\Tests\Double\RecordedLogs;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageFileFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class PurgeMessageFilesCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private UnreliableStorageAdapter $storage;

    private MessageThread $thread;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $this->thread = MessageThreadFactory::createOne();
    }

    public function test_deletes_the_files_no_message_carries(): void
    {
        MessageFactory::createOne(['thread' => $this->thread, 'imageFileId' => $this->storeFile('sent.webp', '-1 year')->id]);
        MessageFactory::createOne(['thread' => $this->thread, 'voiceNoteFileId' => $this->storeFile('sent.webm', '-1 year')->id]);
        $this->storeFile('left-behind.webp', '-25 hours');
        // Stored before its message is sent, which may be happening now.
        $this->storeFile('being-sent.webp', '-1 minute');

        $command = $this->purge([]);

        $command->assertCommandIsSuccessful();
        $this->assertSame("Deleted 1 file(s)\n", $command->getDisplay());
        $this->assertSame(['being-sent.webp', 'sent.webm', 'sent.webp'], $this->filesInDatabase());
        $this->assertSame(['being-sent.webp', 'sent.webm', 'sent.webp'], $this->filesInStorage());
    }

    public function test_a_file_stored_exactly_a_day_ago_is_kept_and_one_a_second_earlier_is_deleted(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $this->storeFile('past-the-limit.webp', '2026-06-14 09:59:59');
        $this->storeFile('at-the-limit.webp', '2026-06-14 10:00:00');
        $this->storeFile('within-the-day.webp', '2026-06-14 10:00:01');

        $command = $this->purge([]);

        $command->assertCommandIsSuccessful();
        $this->assertSame("Deleted 1 file(s)\n", $command->getDisplay());
        $this->assertSame(['at-the-limit.webp', 'within-the-day.webp'], $this->filesInDatabase());
        $this->assertSame(['at-the-limit.webp', 'within-the-day.webp'], $this->filesInStorage());
    }

    public function test_a_dry_run_deletes_nothing(): void
    {
        $fileId = $this->storeFile('left-behind.webp', '-25 hours')->id;

        $command = $this->purge(['--dry-run' => true]);

        $command->assertCommandIsSuccessful();
        $this->assertSame("  would delete file $fileId\nWould delete 1 file(s)\n", $command->getDisplay());
        $this->assertSame(['left-behind.webp'], $this->filesInDatabase());
        $this->assertSame(['left-behind.webp'], $this->filesInStorage());
    }

    public function test_a_file_the_storage_refuses_to_delete_waits_for_the_next_run(): void
    {
        $refused = $this->storeFile('refused.webp', '-3 days');
        $this->storeFile('other.webp', '-2 days');
        $this->storage->undeletablePath = 'message_files/' . $this->thread->id . '/refused.webp';
        $records = RecordedLogs::installIn(self::getContainer());

        $command = $this->purge([]);

        $this->assertSame(1, $command->getStatusCode());
        $this->assertStringContainsString('Failed to purge file ' . $refused->id, $command->getDisplay());
        $this->assertStringEndsWith("Deleted 1 file(s)\n", $command->getDisplay());
        $this->assertSame(
            [['Failed to purge a direct message file', $refused->id]],
            array_map(static fn ($record): array => [$record->message, $record->context['file_id'] ?? null], $records->getRecords()),
        );
        $this->assertSame(['refused.webp'], $this->filesInDatabase());
        $this->assertSame(['refused.webp'], $this->filesInStorage());

        $this->storage->undeletablePath = null;

        $this->purge([])->assertCommandIsSuccessful();
        $this->assertSame([], $this->filesInDatabase());
        $this->assertSame([], $this->filesInStorage());
    }

    private function storeFile(string $name, string $storedAt): MessageFile
    {
        self::getContainer()->get('oneup_flysystem.musicall_filesystem')->write('/message_files/' . $this->thread->id . '/' . $name, 'stored');

        return MessageFileFactory::createOne([
            'thread' => $this->thread,
            'storagePath' => $name,
            'creationDatetime' => new \DateTimeImmutable($storedAt),
        ]);
    }

    /** @param array<string, mixed> $input */
    private function purge(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:message:purge-files'));
        $tester->execute($input);

        return $tester;
    }

    /** @return list<string> */
    private function filesInDatabase(): array
    {
        $names = array_map(static fn (MessageFile $file): string => (string) $file->storagePath, MessageFileFactory::all());
        sort($names);

        return $names;
    }

    /** @return list<string> */
    private function filesInStorage(): array
    {
        $names = [];
        foreach ($this->storage->listContents('message_files', true) as $item) {
            if ($item->isFile()) {
                $names[] = basename($item->path());
            }
        }
        sort($names);

        return $names;
    }
}
