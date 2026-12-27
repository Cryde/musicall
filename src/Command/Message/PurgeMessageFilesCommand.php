<?php

declare(strict_types=1);

namespace App\Command\Message;

use App\Repository\Message\MessageFileRepository;
use App\Service\Message\DirectMessageMediaStore;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * An image or a voice note is deleted along with its message (#1576). When the storage refuses, its row is kept, as the
 * only pointer left to the stored file, and this command tries again. The files of a Band Space have app:band-space:purge.
 */
#[AsCommand(
    name: 'app:message:purge-files',
    description: 'Delete the images and voice notes of direct conversations that no message carries any more, from the database and from object storage',
)]
class PurgeMessageFilesCommand extends Command
{
    /** A file is stored before its message is sent, so a recent one may belong to a message on its way. */
    private const string LEFT_ALONE_SINCE = '-1 day';

    public function __construct(
        private readonly MessageFileRepository $messageFileRepository,
        private readonly DirectMessageMediaStore $mediaStore,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would be deleted without deleting anything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $isDryRun = (bool) $input->getOption('dry-run');
        $files = $this->messageFileRepository->findCarriedByNoMessage($this->clock->now()->modify(self::LEFT_ALONE_SINCE));
        $failures = 0;

        foreach ($files as $file) {
            $fileId = (string) $file->id;
            if ($isDryRun) {
                $output->writeln(sprintf('  would delete file %s', $fileId));

                continue;
            }

            try {
                $this->mediaStore->discard($file);
            } catch (\Throwable $e) {
                ++$failures;
                $this->logger->error('Failed to purge a direct message file', ['file_id' => $fileId, 'exception' => $e]);
                $output->writeln(sprintf('<error>Failed to purge file %s: %s</error>', $fileId, $e->getMessage()));
            }
        }

        $output->writeln(sprintf('<info>%s %d file(s)</info>', $isDryRun ? 'Would delete' : 'Deleted', count($files) - $failures));

        return $failures === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
