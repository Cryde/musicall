<?php declare(strict_types=1);

namespace App\State\Processor\User\Publication;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Publication\UserPublication;
use App\Procedure\Publication\PublicationDeleteProcedure;
use App\Repository\PublicationRepository;

/**
 * @implements ProcessorInterface<UserPublication, void>
 */
class UserPublicationDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly PublicationRepository $publicationRepository,
        private readonly PublicationDeleteProcedure $publicationDeleteProcedure,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        /** @var UserPublication $data */
        $publication = $this->publicationRepository->find($data->id);

        if ($publication instanceof \App\Entity\Publication) {
            $this->publicationDeleteProcedure->delete($publication);
        }
    }
}
