<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\Chat;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Chat\ChatMessageCreate;
use App\ApiResource\BandSpace\Chat\ChatMessageResource;
use App\ApiResource\BandSpace\Chat\ChatPollCreate;
use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\Message;
use App\Entity\Message\MessageAttachment;
use App\Entity\Message\MessageMention;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Event\BandSpaceChatMentionedEvent;
use App\Repository\Message\MessageThreadRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\Chat\ChatMediaStore;
use App\Service\BandSpace\Chat\ChatPollCreator;
use App\Service\Message\StoredVoiceNote;
use App\Service\BandSpace\ChatMentionResolver;
use App\Service\Builder\BandSpace\ChatMessageBuilder;
use App\Service\Message\MessageAttachmentResolver;
use App\Service\Message\ReplyTargetResolver;
use App\Service\Procedure\Message\MessageSenderProcedure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @implements ProcessorInterface<ChatMessageCreate, ChatMessageResource>
 */
readonly class ChatMessagePostProcessor implements ProcessorInterface
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private MessageThreadRepository $messageThreadRepository,
        private ReplyTargetResolver $replyTargetResolver,
        private MessageSenderProcedure $messageSenderProcedure,
        private ChatMessageBuilder $chatMessageBuilder,
        private ChatMentionResolver $chatMentionResolver,
        private MessageAttachmentResolver $messageAttachmentResolver,
        private ChatMediaStore $chatMediaStore,
        private ChatPollCreator $chatPollCreator,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
        private Security $security,
        // The same budget as a direct message, on purpose: one person has one sending allowance
        // whether they are writing to their band or to somebody in particular, and a conversation
        // that needs more than 20 messages a minute is not a band chat.
        #[Target('message_send')]
        private RateLimiterFactoryInterface $messageSendLimiter,
    ) {
    }

    /**
     * @param ChatMessageCreate $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ChatMessageResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        // Keyed the way both direct message processors key it, so the budget really is shared
        // rather than a second bucket of the same size.
        $this->messageSendLimiter->create($user->getUserIdentifier())->consume()->ensureAccepted();

        $bandSpaceId = (string) $uriVariables['bandSpaceId'];
        [$bandSpace, $membership] = $this->memberChecker->checkMemberForWrite($bandSpaceId, $user);

        $channel = $this->messageThreadRepository->findChannelForBandSpace($bandSpace);
        if (!$channel instanceof MessageThread) {
            throw new NotFoundHttpException('band_space.chat.no_conversation');
        }

        // Before any media is stored, so a refused reply leaves nothing behind in Files.
        $replyTo = $this->replyTargetResolver->resolve($data->replyTo, $channel);

        $content = $this->contentOf($data);
        $mentionedUsers = $this->chatMentionResolver->resolve($bandSpace, $content);
        $image = $data->image instanceof File ? $this->chatMediaStore->storeImage($data->image, $bandSpace, $user) : null;
        $voiceNote = $data->voiceNote instanceof File ? $this->chatMediaStore->storeVoiceNote($data->voiceNote, $bandSpace, $user) : null;
        $media = $image ?? $voiceNote?->file;
        $message = $this->sendMessage($channel, $user, $content, $media, $replyTo, $data->poll, function (Message $message) use ($image, $voiceNote, $media, $user, $mentionedUsers, $data, $bandSpaceId, $membership): void {
            // Set before attachMedia(), whose flush writes them along with the attachment row.
            if ($image instanceof BandSpaceFile) {
                $message->imageFileId = (string) $image->id;
            }
            if ($voiceNote instanceof StoredVoiceNote) {
                $message->voiceNoteFileId = (string) $voiceNote->file->id;
                $message->voiceNoteDurationSeconds = $voiceNote->durationSeconds;
                $message->voiceNotePeaks = $voiceNote->peaks;
            }
            if ($media instanceof BandSpaceFile) {
                $this->attachMedia($media, $message, $user);
            }

            $this->recordMentions($message, $mentionedUsers);
            $this->recordAttachments($message, $data->attachments, $bandSpaceId, $membership);
        });

        // Built before the dispatch, so a listener cannot change what the sender is answered with.
        $result = $this->chatMessageBuilder->buildItem($message, $bandSpaceId, $membership);

        if ($mentionedUsers !== []) {
            $this->eventDispatcher->dispatch(new BandSpaceChatMentionedEvent($message, $bandSpace, $mentionedUsers));
        }

        return $result;
    }

    /**
     * The media is already stored at this point, so a message that could not be sent takes it back
     * out: otherwise it would sit in the Files root, attached to nothing.
     *
     * @param \Closure(Message): void $recordWhatItCarries see MessageSenderProcedure::processByThread()
     */
    private function sendMessage(MessageThread $channel, User $user, string $content, ?BandSpaceFile $media, ?Message $replyTo, ?ChatPollCreate $poll, \Closure $recordWhatItCarries): Message
    {
        try {
            return $this->messageSenderProcedure->processByThread(
                $channel,
                $user,
                $content,
                // The poll in the message's own transaction, unlike what is recorded once it is committed: a
                // poll message without its answers would be a question nobody can answer.
                function (Message $message) use ($replyTo, $poll): void {
                    $message->replyTo = $replyTo;
                    if ($poll instanceof ChatPollCreate) {
                        $this->chatPollCreator->addTo($message, $poll);
                    }
                },
                afterCommit: $recordWhatItCarries,
            );
        } catch (\Throwable $e) {
            if ($media instanceof BandSpaceFile) {
                $this->discardQuietly($media);
            }
            throw $e;
        }
    }

    /**
     * Best-effort for the reason recordMentions() gives: the message is already committed, so a 500
     * here would invite a duplicate. The media then goes, rather than lingering unattached in Files.
     */
    private function attachMedia(BandSpaceFile $media, Message $message, User $user): void
    {
        try {
            $this->chatMediaStore->attachToMessage($media, $message, $user);
        } catch (\Throwable $e) {
            $this->logger->error('Could not attach the media of a chat message, it will render without it', [
                'message_id' => (string) $message->id,
                'file_id' => (string) $media->id,
                'exception' => $e,
            ]);
            $this->discardQuietly($media);
        }
    }

    private function discardQuietly(BandSpaceFile $media): void
    {
        try {
            $this->chatMediaStore->discardUnsent($media);
        } catch (\Throwable $e) {
            $this->logger->error('Could not discard unattached chat media', ['file_id' => (string) $media->id, 'exception' => $e]);
        }
    }

    /**
     * Whitespace beside an attachment or an image is stored as nothing, so an attachment-only message
     * has one shape. Without attachments the text is kept as sent: NotBlank does not trim, and it never did.
     */
    private function contentOf(ChatMessageCreate $data): string
    {
        if (($data->attachments !== [] || $data->image instanceof File) && trim($data->content) === '') {
            return '';
        }

        return $data->content;
    }

    /**
     * The Band Space objects this message points at (#970).
     *
     * Best-effort for the same reason the mentions above are, and it matters more here: the message
     * is already committed, so a failure would report a message everybody can see as having failed
     * and invite the sender to post it twice. A lost row costs a card; a duplicate message cannot be
     * taken back.
     *
     * Re-resolved rather than carried over from the validator, which is a handful of reads on a write
     * path, and which is what snapshots the label: the title stored here is what the message still
     * reads once the target is deleted.
     *
     * @param mixed[] $identifiers the synthetic `<type>-<uuid>` identifiers the client sent, `@<Y-m-d>` on an agenda date
     */
    private function recordAttachments(
        Message $message,
        array $identifiers,
        string $bandSpaceId,
        BandSpaceMembership $viewer,
    ): void {
        if ($identifiers === []) {
            return;
        }

        try {
            $targets = [];
            foreach ($this->messageAttachmentResolver->resolveIdentifiers($identifiers, $bandSpaceId, $viewer) as $target) {
                if ($target !== null) {
                    // Keyed, so a duplicate the validator somehow let through is dropped rather than
                    // hitting the unique index, which would close the entity manager mid-request.
                    $targets[$target['type']->value . '-' . $target['targetId']] = $target;
                }
            }

            foreach ($targets as $target) {
                $this->entityManager->persist(new MessageAttachment(
                    $message,
                    $target['type'],
                    $target['targetId'],
                    $target['label'],
                    $target['occurrenceDate'] !== null ? new DateTimeImmutable($target['occurrenceDate']) : null,
                ));
            }
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Could not record the attachments of a chat message, it will render without them', [
                'message_id' => (string) $message->id,
                'exception' => $e,
            ]);
        }
    }

    /**
     * The rows the renderer reads to name a member who has since left the band.
     *
     * Once the message is committed and before anybody is told, see MessageSenderProcedure::processByThread().
     *
     * Best-effort, like the notification, and for a reason that is easy to get wrong: by the time this
     * runs the message is **already committed** in its own transaction. Letting a failure here 500 the
     * request would not make the pair atomic, it would only report a message that has been sent and is
     * on everybody's screen as having failed, and the composer keeps the text on an error, so the
     * sender's natural next move is to post it a second time. Losing the rows costs `@inconnu` on one
     * message, which the renderer is built to survive; a duplicate message cannot be taken back.
     *
     * @param User[] $mentionedUsers
     */
    private function recordMentions(Message $message, array $mentionedUsers): void
    {
        if ($mentionedUsers === []) {
            return;
        }

        try {
            foreach ($mentionedUsers as $mentionedUser) {
                $this->entityManager->persist(new MessageMention($message, $mentionedUser));
            }
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Could not record the mentions of a chat message, it will render them as unknown', [
                'message_id' => (string) $message->id,
                'exception' => $e,
            ]);
        }
    }
}
