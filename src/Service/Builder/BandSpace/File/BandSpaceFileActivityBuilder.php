<?php declare(strict_types=1);

namespace App\Service\Builder\BandSpace\File;

use App\ApiResource\BandSpace\File\BandSpaceFileActivityResource;
use App\Entity\BandSpace\BandSpaceActivity;
use App\Entity\BandSpace\BandSpaceFile;
use App\Privacy\ActivityPayloadMask;
use App\Service\BandSpace\BandSpaceMemberNames;
use App\Service\Builder\User\UserProfilePictureUrlBuilder;

readonly class BandSpaceFileActivityBuilder
{
    public function __construct(
        private UserProfilePictureUrlBuilder $profilePictureUrlBuilder,
        private BandSpaceMemberNames $memberNames,
        private ActivityPayloadMask $payloadMask,
    ) {
    }

    /**
     * @param BandSpaceActivity[] $entities
     * @return BandSpaceFileActivityResource[]
     */
    public function buildFromList(BandSpaceFile $file, array $entities): array
    {
        $result = [];
        foreach ($entities as $entity) {
            if ($entity->actor === null) {
                continue;
            }
            $result[] = $this->buildItem($file, $entity);
        }

        return $result;
    }

    public function buildItem(BandSpaceFile $file, BandSpaceActivity $entity): BandSpaceFileActivityResource
    {
        if (!$entity->actor instanceof \App\Entity\User) {
            throw new \LogicException('Cannot build BandSpaceFileActivityResource without an actor.');
        }

        $dto = new BandSpaceFileActivityResource();
        $dto->id = (string) $entity->id;
        $dto->bandSpaceId = (string) $file->bandSpace->id;
        $dto->fileId = (string) $file->id;
        $dto->actorId = (string) $entity->actor->id;
        $dto->actorUsername = $entity->actor->username;
        $dto->actorDisplayName = $this->memberNames->nameOf($entity->actor, $dto->bandSpaceId);
        $dto->actorProfilePictureUrl = $this->profilePictureUrlBuilder->build($entity->actor);
        $dto->type = $entity->type;
        $dto->payload = $this->payloadMask->mask($entity->payload);
        $dto->creationDatetime = $entity->creationDatetime;

        return $dto;
    }
}
