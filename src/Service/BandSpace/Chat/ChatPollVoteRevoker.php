<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Enum\Message\MessageChange;
use App\Event\BandSpaceChatMessageChangedEvent;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\Message\ChatPollRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Takes a former member's votes out of the open polls of the band chat (#1644), closed ones keeping theirs.
 * Their departure can be what completes a poll whose results were hidden.
 */
readonly class ChatPollVoteRevoker
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ChatPollRepository $chatPollRepository,
        private BandSpaceMembershipRepository $membershipRepository,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Once the departure is committed, never inside its transaction: a vote sent at the same moment is then
     * either there to be taken back, or refused by ChatPollProcedure as a former member's.
     */
    public function revokeForMember(BandSpaceMembership $membership): void
    {
        try {
            $changedPolls = $this->revoke($membership);
        } catch (\Throwable $exception) {
            // The departure has happened, and must not be reported as failed.
            $this->logger->error('Could not take the votes of a former member back', [
                'membership_id' => $membership->id,
                'exception' => $exception,
            ]);

            return;
        }

        foreach ($changedPolls as $poll) {
            $this->eventDispatcher->dispatch(new BandSpaceChatMessageChangedEvent($poll->message, MessageChange::Poll));
        }
    }

    /** @return list<ChatPoll> the polls it changed */
    private function revoke(BandSpaceMembership $membership): array
    {
        $messageIds = $this->chatPollRepository->findOpenMessageIdsByBandSpace($membership->bandSpace);
        if ($messageIds === []) {
            return [];
        }

        return $this->entityManager->wrapInTransaction(function () use ($membership, $messageIds): array {
            $polls = $this->chatPollRepository->findByMessageIdsForUpdate($messageIds);
            $remainingIds = $this->membershipRepository->findActiveIdsByBandSpace($membership->bandSpace);

            $changedPolls = [];
            foreach ($polls as $poll) {
                // Closed while its lock was awaited.
                if ($poll->isClosed()) {
                    continue;
                }
                $hasLostVotes = $poll->answer($membership, []);
                $hasShownResults = $poll->showResultsOnceAnsweredBy($remainingIds, $this->clock->now());
                if ($hasLostVotes || $hasShownResults) {
                    $changedPolls[] = $poll;
                }
            }

            return $changedPolls;
        });
    }
}
