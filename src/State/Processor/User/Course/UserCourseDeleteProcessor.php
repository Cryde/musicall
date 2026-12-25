<?php declare(strict_types=1);

namespace App\State\Processor\User\Course;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Course\UserCourse;
use App\Procedure\Publication\PublicationDeleteProcedure;
use App\Repository\PublicationRepository;

/**
 * @implements ProcessorInterface<UserCourse, void>
 */
class UserCourseDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly PublicationRepository $publicationRepository,
        private readonly PublicationDeleteProcedure $publicationDeleteProcedure,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        /** @var UserCourse $data */
        $publication = $this->publicationRepository->find($data->id);

        if ($publication instanceof \App\Entity\Publication) {
            $this->publicationDeleteProcedure->delete($publication);
        }
    }
}
