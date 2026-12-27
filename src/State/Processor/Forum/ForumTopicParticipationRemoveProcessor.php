<?php

declare(strict_types=1);

namespace App\State\Processor\Forum;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Forum\ForumTopicParticipation;
use App\Entity\User;
use App\Repository\Forum\ForumTopicParticipationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, null>
 */
readonly class ForumTopicParticipationRemoveProcessor implements ProcessorInterface
{
    public function __construct(
        private ForumTopicParticipationRepository $repository,
        private EntityManagerInterface            $entityManager,
        private Security                          $security,
        private ClockInterface                    $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $participation = $this->repository->find($uriVariables['id']);
        if (!$participation instanceof ForumTopicParticipation) {
            throw new NotFoundHttpException('forum.participation.not_found');
        }

        /** @var User $user */
        $user = $this->security->getUser();
        if ($participation->user->id !== $user->id) {
            throw new AccessDeniedHttpException('forum.participation.update_forbidden');
        }

        if ($participation->removedDatetime === null) {
            $participation->removedDatetime = $this->clock->now();
            $this->entityManager->flush();
        }

        return null;
    }
}
