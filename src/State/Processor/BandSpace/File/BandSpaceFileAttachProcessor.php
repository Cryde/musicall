<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\File;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\File\BandSpaceFileAttachInput;
use App\ApiResource\BandSpace\File\BandSpaceFileResource;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceFileAttachment;
use App\Entity\BandSpace\Song;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFileActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\FinanceEntryScope;
use App\Repository\BandSpace\BandSpaceFileAttachmentRepository;
use App\Repository\BandSpace\BandSpaceFileRepository;
use App\Repository\BandSpace\BandSpaceNoteRepository;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Repository\BandSpace\SetlistRepository;
use App\Repository\BandSpace\SongRepository;
use App\Repository\BandSpace\TaskRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Security\BandSpace\SetlistWriteGuard;
use App\Security\BandSpace\SongWriteGuard;
use App\Security\BandSpace\TaskWriteGuard;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\File\SongFileFolderResolver;
use App\Service\Builder\BandSpace\File\BandSpaceFileBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<BandSpaceFileAttachInput, BandSpaceFileResource>
 */
readonly class BandSpaceFileAttachProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private SetlistWriteGuard $setlistWriteGuard,
        private SongWriteGuard $songWriteGuard,
        private TaskWriteGuard $taskWriteGuard,
        private BandSpaceFileRepository $fileRepository,
        private BandSpaceFileAttachmentRepository $attachmentRepository,
        private TaskRepository $taskRepository,
        private FinanceEntryRepository $financeEntryRepository,
        private BandSpaceNoteRepository $noteRepository,
        private SongRepository $songRepository,
        private SetlistRepository $setlistRepository,
        private SongFileFolderResolver $songFolderResolver,
        private BandSpaceActivityRecorder $activityRecorder,
        private BandSpaceFileBuilder $fileBuilder,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BandSpaceFileResource
    {
        /** @var BandSpaceFileAttachInput $data */
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $file = $this->fileRepository->findOneByIdAndBandSpace((string) $uriVariables['fileId'], $bandSpace);
        if (!$file instanceof \App\Entity\BandSpace\BandSpaceFile || $file->archiveDatetime instanceof \DateTimeImmutable) {
            throw new NotFoundHttpException('band_space.file.not_found');
        }

        if ($data->sourceId === null) {
            throw new UnprocessableEntityHttpException('band_space.file.source_id_required');
        }
        // Stored lower case, as every generated id is: the file card matches it with ===.
        $sourceId = mb_strtolower($data->sourceId);

        $song = $data->sourceType === 'song' ? $this->resolveSong($sourceId, $bandSpace) : null;

        $sourceLabel = match ($data->sourceType) {
            'task' => $this->resolveTask($sourceId, $bandSpace),
            'finance' => $this->resolveFinanceEntry($sourceId, $bandSpace, $user),
            'note' => $this->resolveNote($sourceId, $bandSpace),
            'song' => $song?->title,
            'setlist' => $this->resolveSetlist($sourceId, $bandSpace),
            default => throw new UnprocessableEntityHttpException('band_space.file.source_type_invalid'),
        };

        $existing = $this->attachmentRepository->findOneByFileAndSource(
            $file,
            (string) $data->sourceType,
            $sourceId,
        );
        if ($existing instanceof \App\Entity\BandSpace\BandSpaceFileAttachment) {
            throw new UnprocessableEntityHttpException('band_space.file.already_attached');
        }

        $attachment = new BandSpaceFileAttachment();
        $attachment->bandSpaceFile = $file;
        $attachment->sourceType = (string) $data->sourceType;
        $attachment->sourceId = $sourceId;
        $attachment->songFolder = $song instanceof Song ? $this->songFolderResolver->resolve($data->songFolderId, $song) : null;
        $attachment->attachedBy = $user;
        $this->entityManager->persist($attachment);

        $file->updateDatetime = $this->clock->now();

        $this->activityRecorder->record(
            $bandSpace,
            BandSpaceModule::File,
            BandSpaceFileActivityType::Attached,
            resourceId: (string) $file->id,
            actor: $user,
            payload: [
                'source_type' => $data->sourceType,
                'source_id' => $sourceId,
                'source_label' => $sourceLabel,
            ],
        );

        $this->entityManager->flush();

        return $this->fileBuilder->buildItem($file);
    }

    private function resolveTask(string $taskId, BandSpace $bandSpace): string
    {
        $task = $this->taskRepository->findOneByIdAndBandSpace($taskId, $bandSpace);
        if (!$task instanceof \App\Entity\BandSpace\Task) {
            throw new NotFoundHttpException('band_space.task.not_found');
        }

        $this->taskWriteGuard->assertWritable($task);

        return $task->title;
    }

    private function resolveFinanceEntry(string $entryId, BandSpace $bandSpace, User $user): ?string
    {
        $entry = $this->financeEntryRepository->findOneByIdAndBandSpace($entryId, $bandSpace);
        if (!$entry instanceof \App\Entity\BandSpace\FinanceEntry) {
            throw new NotFoundHttpException('band_space.finance.entry.not_found');
        }

        if ($entry->scope === FinanceEntryScope::Personal && $entry->member?->user->id !== $user->id) {
            throw new AccessDeniedHttpException('band_space.finance.entry.update_not_owner');
        }

        return $entry->labelVisibleToBand();
    }

    private function resolveNote(string $noteId, BandSpace $bandSpace): string
    {
        $note = $this->noteRepository->findOneByIdAndBandSpace($noteId, $bandSpace);
        if (!$note instanceof \App\Entity\BandSpace\BandSpaceNote) {
            throw new NotFoundHttpException('band_space.file.note_not_found');
        }

        return $note->title;
    }

    private function resolveSong(string $songId, BandSpace $bandSpace): Song
    {
        $song = $this->songRepository->findOneByIdAndBandSpace($songId, $bandSpace);
        if (!$song instanceof Song) {
            throw new NotFoundHttpException('band_space.song.not_found');
        }

        $this->songWriteGuard->assertWritable($song);

        return $song;
    }

    private function resolveSetlist(string $setlistId, BandSpace $bandSpace): string
    {
        $setlist = $this->setlistRepository->findOneByIdAndBandSpace($setlistId, $bandSpace);
        if (!$setlist instanceof \App\Entity\BandSpace\Setlist) {
            throw new NotFoundHttpException('band_space.setlist.not_found');
        }

        $this->setlistWriteGuard->assertWritable($setlist);

        return $setlist->name;
    }
}
