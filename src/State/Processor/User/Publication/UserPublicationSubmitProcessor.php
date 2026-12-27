<?php declare(strict_types=1);

namespace App\State\Processor\User\Publication;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Publication\UserPublicationEdit;
use App\Entity\Publication;
use App\Repository\PublicationRepository;
use App\Service\Builder\User\Publication\UserPublicationEditBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProcessorInterface<UserPublicationEdit, UserPublicationEdit>
 */
class UserPublicationSubmitProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PublicationRepository $publicationRepository,
        private readonly UserPublicationEditBuilder $builder,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserPublicationEdit
    {
        /** @var Publication $publication */
        $publication = $this->publicationRepository->find($uriVariables['id']);

        // Validate required fields for submission
        if (empty($publication->title)) {
            throw new BadRequestHttpException('publication.user.submit.title_required');
        }
        if (empty($publication->shortDescription)) {
            throw new BadRequestHttpException('publication.user.submit.description_required');
        }
        if (empty($publication->content)) {
            throw new BadRequestHttpException('publication.user.submit.content_required');
        }
        if (!$publication->cover) {
            throw new BadRequestHttpException('publication.user.submit.cover_required');
        }

        $now = $this->clock->now();
        $publication->status = Publication::STATUS_PENDING;
        $publication->publicationDatetime = $now;
        $publication->editionDatetime = $now;

        $this->entityManager->flush();

        return $this->builder->buildFromEntity($publication);
    }
}
