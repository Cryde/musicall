<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\Chat;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Message\Message;
use App\Entity\Message\MessageReaction;
use App\Entity\User;
use App\Enum\Message\MessageChange;
use App\Event\BandSpaceChatMessageChangedEvent;
use App\Repository\Message\MessageReactionRepository;
use App\Repository\Message\MessageRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\Message\ReactionEmoji;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Takes back one reaction the member left (#968).
 *
 * The emoji arrives as a path segment, so there is nothing for the validator to hold: a key that
 * reads as no emoji names a reaction that cannot exist, which is the same 404 as one the member never
 * left. Both answers are identical on purpose, since neither tells the caller anything.
 *
 * @implements ProcessorInterface<mixed, void>
 */
readonly class ChatMessageReactionDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private MessageRepository $messageRepository,
        private MessageReactionRepository $messageReactionRepository,
        private EntityManagerInterface $entityManager,
        private RequestStack $requestStack,
        private EventDispatcherInterface $eventDispatcher,
        private Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $message = $this->messageRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$message instanceof Message) {
            throw new NotFoundHttpException('band_space.chat.message_not_found');
        }

        // Off the request rather than out of $uriVariables: the key is not one of the resource's
        // identifiers, and API Platform only hands over the variables a Link declares. Same shape as
        // AgendaEntryOccurrenceDeleteProcessor.
        $key = (string) ($this->requestStack->getCurrentRequest()?->attributes->get('emoji') ?? '');
        $emoji = ReactionEmoji::fromKey($key);
        $reaction = $emoji === null
            ? null
            : $this->messageReactionRepository->findOneBy(['message' => $message, 'user' => $user, 'emoji' => $emoji->key]);

        if (!$reaction instanceof MessageReaction) {
            throw new NotFoundHttpException('band_space.chat.reaction_not_found');
        }

        $this->entityManager->remove($reaction);
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new BandSpaceChatMessageChangedEvent($message, MessageChange::Reaction));
    }
}
