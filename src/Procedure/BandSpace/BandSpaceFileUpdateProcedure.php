<?php declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\ApiResource\BandSpace\File\BandSpaceFileResource;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\BandSpace\BandSpaceFolder;
use App\Entity\BandSpace\BandSpaceFileTag;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFileActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Exception\TranslatableHttpException;
use App\Repository\BandSpace\BandSpaceFileTagRepository;
use App\Repository\BandSpace\BandSpaceFolderRepository;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

readonly class BandSpaceFileUpdateProcedure
{
    private const int ORIGINAL_NAME_MAX_LENGTH = 255;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceFolderRepository $folderRepository,
        private BandSpaceFileTagRepository $tagRepository,
        private BandSpaceActivityRecorder $activityRecorder,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $payload  raw merge-patch payload used to detect explicitly-sent fields
     */
    public function update(
        BandSpaceFile $file,
        array $payload,
        BandSpaceFileResource $data,
        BandSpace $bandSpace,
        User $user,
    ): BandSpaceFile {
        $changed = false;

        if ((array_key_exists('original_name', $payload) || array_key_exists('originalName', $payload)) && $this->applyRename($file, $data->originalName, $user)) {
            $changed = true;
        }

        if ((array_key_exists('folder_id', $payload) || array_key_exists('folderId', $payload)) && $this->applyMove($file, $data->folderId, $bandSpace, $user)) {
            $changed = true;
        }

        if (array_key_exists('tag_ids', $payload) || array_key_exists('tagIds', $payload)) {
            $rawTagIds = $payload['tag_ids'] ?? $payload['tagIds'] ?? [];
            if ($this->applyTags($file, $rawTagIds, $bandSpace, $user)) {
                $changed = true;
            }
        }

        $this->guardForbiddenAttach($payload);

        if ($changed) {
            $file->updateDatetime = $this->clock->now();
        }

        $this->entityManager->flush();

        return $file;
    }

    private function applyRename(BandSpaceFile $file, ?string $newName, User $user): bool
    {
        if ($newName === null) {
            throw new UnprocessableEntityHttpException('band_space.file.name_blank');
        }

        $sanitised = $this->sanitiseFileName($newName);
        if ($sanitised === '') {
            throw new UnprocessableEntityHttpException('band_space.file.name_blank');
        }
        if (mb_strlen($sanitised) > self::ORIGINAL_NAME_MAX_LENGTH) {
            throw new TranslatableHttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'band_space.file.name_too_long',
                ['max' => (string) self::ORIGINAL_NAME_MAX_LENGTH],
            );
        }

        if ($sanitised === $file->originalName) {
            return false;
        }

        $oldName = $file->originalName;
        $file->originalName = $sanitised;

        $this->activityRecorder->record(
            bandSpace: $file->bandSpace,
            module: BandSpaceModule::File,
            type: BandSpaceFileActivityType::Renamed,
            resourceId: (string) $file->id,
            actor: $user,
            payload: ['from' => $oldName, 'to' => $sanitised],
        );

        return true;
    }

    /**
     * The destination a folder id names, or null for the root.
     *
     * Public because a bulk move resolves it once for the whole batch: the id is the same for every
     * file, so leaving the lookup inside the per file path would repeat one identical query per row.
     */
    public function resolveFolder(?string $folderId, BandSpace $bandSpace): ?BandSpaceFolder
    {
        if ($folderId === null || $folderId === '') {
            return null;
        }

        $folder = $this->folderRepository->findOneByIdAndBandSpace($folderId, $bandSpace);
        if (!$folder instanceof BandSpaceFolder) {
            throw new UnprocessableEntityHttpException('band_space.folder.not_found_in_space');
        }

        return $folder;
    }

    private function applyMove(BandSpaceFile $file, ?string $folderId, BandSpace $bandSpace, User $user): bool
    {
        return $this->moveToFolder($file, $this->resolveFolder($folderId, $bandSpace), $user);
    }

    /**
     * Moves one file to an already resolved folder, recording the activity, and answers whether it
     * actually moved. Public for the bulk path, which resolves the destination once and then flushes
     * once for the whole batch rather than once per file.
     */
    public function moveToFolder(BandSpaceFile $file, ?BandSpaceFolder $newFolder, User $user): bool
    {
        $oldFolderId = $file->folder instanceof BandSpaceFolder ? (string) $file->folder->id : null;
        $newFolderId = $newFolder instanceof BandSpaceFolder ? (string) $newFolder->id : null;
        if ($oldFolderId === $newFolderId) {
            return false;
        }

        $file->folder = $newFolder;

        $this->activityRecorder->record(
            bandSpace: $file->bandSpace,
            module: BandSpaceModule::File,
            type: BandSpaceFileActivityType::Moved,
            resourceId: (string) $file->id,
            actor: $user,
            payload: [
                'from_folder_id' => $oldFolderId,
                'to_folder_id' => $newFolderId,
                'to_folder_name' => $newFolder?->name,
            ],
        );

        return true;
    }

    /**
     * @param mixed $rawTagIds
     */
    private function applyTags(BandSpaceFile $file, $rawTagIds, BandSpace $bandSpace, User $user): bool
    {
        if (!is_array($rawTagIds)) {
            throw new BadRequestHttpException('band_space.file.tag_ids_not_array');
        }

        $tagIds = array_values(array_unique(array_map('strval', $rawTagIds)));

        $newTags = [];
        if (count($tagIds) > 0) {
            $found = $this->tagRepository->findBy(['id' => $tagIds, 'bandSpace' => $bandSpace]);
            if (count($found) !== count($tagIds)) {
                throw new UnprocessableEntityHttpException('band_space.tag.invalid_in_space');
            }
            $newTags = $found;
        }

        /** @var array<string, BandSpaceFileTag> $newById */
        $newById = [];
        foreach ($newTags as $tag) {
            $newById[(string) $tag->id] = $tag;
        }

        /** @var array<string, BandSpaceFileTag> $currentById */
        $currentById = [];
        foreach ($file->tags as $tag) {
            $currentById[(string) $tag->id] = $tag;
        }

        $added = array_diff_key($newById, $currentById);
        $removed = array_diff_key($currentById, $newById);

        if (count($added) === 0 && count($removed) === 0) {
            return false;
        }

        foreach ($removed as $tag) {
            $file->tags->removeElement($tag);
            $this->activityRecorder->record(
                bandSpace: $file->bandSpace,
                module: BandSpaceModule::File,
                type: BandSpaceFileActivityType::Untagged,
                resourceId: (string) $file->id,
                actor: $user,
                payload: ['tag_id' => (string) $tag->id, 'tag_name' => $tag->name],
            );
        }

        foreach ($added as $tag) {
            $file->tags->add($tag);
            $this->activityRecorder->record(
                bandSpace: $file->bandSpace,
                module: BandSpaceModule::File,
                type: BandSpaceFileActivityType::Tagged,
                resourceId: (string) $file->id,
                actor: $user,
                payload: ['tag_id' => (string) $tag->id, 'tag_name' => $tag->name],
            );
        }

        return true;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function guardForbiddenAttach(array $payload): void
    {
        $type = $payload['attached_source_type'] ?? $payload['attachedSourceType'] ?? null;
        $id = $payload['attached_source_id'] ?? $payload['attachedSourceId'] ?? null;

        if ($type !== null || $id !== null) {
            throw new UnprocessableEntityHttpException(
                'band_space.file.attach_via_dedicated_endpoint',
            );
        }
    }

    private function sanitiseFileName(string $name): string
    {
        $stripped = str_replace(['/', '\\'], '', $name);

        return trim($stripped);
    }
}
