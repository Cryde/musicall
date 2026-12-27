<?php declare(strict_types=1);

namespace App\State\Processor\User\Publication;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Publication\UserPublicationEdit;
use App\Entity\Publication;
use App\Repository\PublicationRepository;
use App\Repository\PublicationSubCategoryRepository;
use App\Service\Builder\User\Publication\UserPublicationEditBuilder;
use App\Service\Publication\TagService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProcessorInterface<UserPublicationEdit, UserPublicationEdit>
 */
class UserPublicationEditProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PublicationRepository $publicationRepository,
        private readonly PublicationSubCategoryRepository $subCategoryRepository,
        private readonly UserPublicationEditBuilder $builder,
        private readonly TagService $tagService,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserPublicationEdit
    {
        /** @var UserPublicationEdit $data */
        /** @var Publication $publication */
        $publication = $this->publicationRepository->find($uriVariables['id']);

        if (isset($data->title)) {
            $publication->title = $data->title;
        }
        if ($data->shortDescription !== null) {
            $publication->shortDescription = $data->shortDescription;
        }
        if ($data->content !== null) {
            $publication->content = $data->content;
        }
        $publication->language = $data->language;
        if ($data->categoryId !== null) {
            $category = $this->subCategoryRepository->find($data->categoryId);
            if (!$category instanceof \App\Entity\PublicationSubCategory) {
                throw new BadRequestHttpException('publication.user.category_not_found');
            }
            $publication->subCategory = $category;
        }

        if ($data->tags !== null) {
            $tags = $this->tagService->upsertByLabels($data->tags);
            $publication->tags->clear();
            foreach ($tags as $tag) {
                $publication->tags->add($tag);
            }
        }

        $publication->editionDatetime = $this->clock->now();

        $this->entityManager->flush();

        return $this->builder->buildFromEntity($publication);
    }
}
