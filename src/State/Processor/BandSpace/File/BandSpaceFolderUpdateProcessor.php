<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\File;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\File\BandSpaceFolderResource;
use App\Entity\BandSpace\BandSpaceFolder;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFolderActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\Role;
use App\Exception\TranslatableHttpException;
use App\Repository\BandSpace\BandSpaceFileRepository;
use App\Repository\BandSpace\BandSpaceFolderRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\Builder\BandSpace\File\BandSpaceFolderBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<BandSpaceFolderResource, BandSpaceFolderResource>
 */
readonly class BandSpaceFolderUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private BandSpaceFolderRepository $folderRepository,
        private BandSpaceFileRepository $fileRepository,
        private BandSpaceFolderBuilder $folderBuilder,
        private BandSpaceActivityRecorder $activityRecorder,
        private Security $security,
        private RequestStack $requestStack,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BandSpaceFolderResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace, $membership] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $folder = $this->folderRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$folder instanceof \App\Entity\BandSpace\BandSpaceFolder) {
            throw new NotFoundHttpException('band_space.folder.not_found');
        }

        $isOwner = $folder->createdBy->id === $user->id;
        if (!$isOwner && $membership->role !== Role::Admin) {
            throw new AccessDeniedHttpException('band_space.folder.update_forbidden');
        }

        $payload = $this->requestStack->getCurrentRequest()?->toArray() ?? [];

        $oldName = $folder->name;
        $oldParentId = $folder->parent instanceof \App\Entity\BandSpace\BandSpaceFolder ? (string) $folder->parent->id : null;
        $renamed = false;
        $moved = false;

        if (array_key_exists('name', $payload)) {
            $newName = trim((string) $payload['name']);
            if ($newName === '') {
                throw new BadRequestHttpException('band_space.folder.name_blank');
            }
            if ($newName !== $folder->name
                && $this->folderRepository->siblingNameExists($bandSpace, $folder->parent, $newName, $folder)
            ) {
                throw new UnprocessableEntityHttpException('band_space.folder.already_exists');
            }
            if ($newName !== $folder->name) {
                $renamed = true;
            }
            $folder->name = $newName;
        }

        if (array_key_exists('parent_id', $payload) || array_key_exists('parentId', $payload)) {
            $rawParentId = $payload['parent_id'] ?? $payload['parentId'] ?? null;
            $newParent = null;
            if ($rawParentId !== null && $rawParentId !== '') {
                $newParent = $this->folderRepository->findOneByIdAndBandSpace((string) $rawParentId, $bandSpace);
                if (!$newParent instanceof \App\Entity\BandSpace\BandSpaceFolder) {
                    throw new BadRequestHttpException('band_space.folder.parent_not_found_in_space');
                }
                if ((string) $newParent->id === (string) $folder->id) {
                    throw new UnprocessableEntityHttpException('band_space.folder.own_parent');
                }
                $descendantIds = $this->folderRepository->findDescendantIds($folder);
                if (in_array((string) $newParent->id, $descendantIds, true)) {
                    throw new UnprocessableEntityHttpException('band_space.folder.move_into_descendant');
                }
            }

            if ($newParent !== $folder->parent) {
                $newParentDepth = $newParent instanceof \App\Entity\BandSpace\BandSpaceFolder ? $this->folderRepository->computeDepth($newParent) : -1;
                if ($newParentDepth + 1 >= BandSpaceFolderCreateProcessor::MAX_DEPTH) {
                    throw new TranslatableHttpException(
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                        'band_space.folder.max_depth_exceeded',
                        ['max' => (string) BandSpaceFolderCreateProcessor::MAX_DEPTH],
                    );
                }
                if ($this->folderRepository->siblingNameExists($bandSpace, $newParent, $folder->name, $folder)) {
                    throw new UnprocessableEntityHttpException('band_space.folder.already_exists');
                }
                $folder->parent = $newParent;
                $moved = true;
            }
        }

        $folder->updateDatetime = $this->clock->now();

        if ($renamed) {
            $this->activityRecorder->record(
                $bandSpace,
                BandSpaceModule::File,
                BandSpaceFolderActivityType::FolderRenamed,
                resourceId: (string) $folder->id,
                actor: $user,
                payload: ['from' => $oldName, 'to' => $folder->name],
            );
        }

        if ($moved) {
            $this->activityRecorder->record(
                $bandSpace,
                BandSpaceModule::File,
                BandSpaceFolderActivityType::FolderMoved,
                resourceId: (string) $folder->id,
                actor: $user,
                payload: [
                    'from_parent_id' => $oldParentId,
                    'to_parent_id' => $folder->parent instanceof \App\Entity\BandSpace\BandSpaceFolder ? (string) $folder->parent->id : null,
                ],
            );
        }

        $this->entityManager->flush();

        $folderId = (string) $folder->id;

        return $this->folderBuilder->buildItem(
            $folder,
            $this->folderRepository->computeDepth($folder),
            $this->fileRepository->countActiveByFolderIds([$folderId])[$folderId] ?? 0,
        );
    }
}
