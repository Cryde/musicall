<?php

declare(strict_types=1);

namespace App\State\Provider\BandSpace\Chat;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\BandSpace\Chat\ChatOpenPoll;
use App\Entity\User;
use App\Repository\Message\ChatPollRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\Builder\BandSpace\ChatOpenPollBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<ChatOpenPoll>
 */
readonly class ChatOpenPollCollectionProvider implements ProviderInterface
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private ChatPollRepository $chatPollRepository,
        private ChatOpenPollBuilder $openPollBuilder,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<ChatOpenPoll>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace, $membership] = $this->memberChecker->checkMember((string) $uriVariables['bandSpaceId'], $user);

        // A whole day is over a day after it starts, at the latest: the builder settles the exact limit.
        $polls = $this->chatPollRepository->findOpenByBandSpace($bandSpace, $this->clock->now()->modify('-1 day'));

        return $this->openPollBuilder->buildFromProjection($polls, $membership);
    }
}
