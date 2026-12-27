<?php

declare(strict_types=1);

namespace App\State\Processor\BandSpace\Chat;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Chat\ChatMessageResource;
use App\ApiResource\BandSpace\Chat\ChatPollVotes;
use App\Entity\Message\Message;
use App\Entity\User;
use App\Enum\Message\MessageChange;
use App\Event\BandSpaceChatMessageChangedEvent;
use App\Procedure\BandSpace\ChatPollProcedure;
use App\Repository\Message\MessageRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\Builder\BandSpace\ChatMessageBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Votes on a poll of the chat (#1644). No notification and no activity entry, for the reasons
 * ChatMessageReactionPostProcessor gives.
 *
 * @implements ProcessorInterface<ChatPollVotes, ChatMessageResource>
 */
readonly class ChatPollVotesProcessor implements ProcessorInterface
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private MessageRepository $messageRepository,
        private ChatPollProcedure $chatPollProcedure,
        private ChatMessageBuilder $chatMessageBuilder,
        private EventDispatcherInterface $eventDispatcher,
        private Security $security,
    ) {
    }

    /**
     * @param ChatPollVotes $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ChatMessageResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        $bandSpaceId = (string) $uriVariables['bandSpaceId'];
        [$bandSpace, $membership] = $this->memberChecker->checkMemberForWrite($bandSpaceId, $user);

        $message = $this->messageRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$message instanceof Message) {
            throw new NotFoundHttpException('band_space.chat.message_not_found');
        }

        $hasChanged = $this->chatPollProcedure->vote($message, $membership, $data->optionIds ?? []);
        $result = $this->chatMessageBuilder->buildItem($message, $bandSpaceId, $membership);

        if ($hasChanged) {
            $this->eventDispatcher->dispatch(new BandSpaceChatMessageChangedEvent($message, MessageChange::Poll));
        }

        return $result;
    }
}
