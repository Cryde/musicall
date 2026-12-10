<?php

declare(strict_types=1);

namespace App\Service\Builder\Message;

use App\ApiResource\Message\MessageResource;
use App\ApiResource\Message\MessageThreadResource;
use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\Message;
use App\Entity\Message\MessageContactOrigin;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Repository\Message\MessageContactOriginRepository;
use App\Repository\Message\MessageFileRepository;
use App\Repository\Message\MessageReactionRepository;
use App\Service\BandSpace\ChatMentionRenderer;
use App\Service\Message\MessagePreviewText;
use App\Service\Message\ThreadSeenPosition;
use App\Translation\DisplayNameTranslator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @phpstan-import-type Reactor from MessageReactionRepository
 */
readonly class MessageBuilder
{
    public function __construct(
        #[Target('app.onlybr_sanitizer')]
        private HtmlSanitizerInterface $contentSanitizer,
        private MessagePreviewText $previewText,
        private ChatMentionRenderer $chatMentionRenderer,
        private ContactOriginBuilder $contactOriginBuilder,
        private MessageContactOriginRepository $messageContactOriginRepository,
        private MessageReactionRepository $messageReactionRepository,
        private MessageReactionsBuilder $reactionsBuilder,
        private ThreadSeenPosition $threadSeenPosition,
        private MessageFileRepository $messageFileRepository,
        private TranslatorInterface $translator,
        private ReplyQuoteBuilder $replyQuotes,
        private DisplayNameTranslator $displayNames,
    ) {
    }

    /**
     * Messages of a direct conversation as the viewer reads them: the list, and the answer to an edit
     * or a reaction, which has to keep its « Vu » (#1245). Origin cards and reactions are one query
     * each for the whole page, never one per message.
     *
     * @param Message[] $messages
     *
     * @return MessageResource[]
     */
    public function buildForViewer(array $messages, MessageThread $thread, User $viewer): array
    {
        $messageIds = array_map(static fn (Message $message): string => (string) $message->id, $messages);
        $origins = $this->messageContactOriginRepository->findByMessageIds($messageIds);
        $reactors = $this->messageReactionRepository->findReactorsByMessageIds($messageIds);
        $seenUntil = $this->threadSeenPosition->of($thread, $viewer);
        $liveMediaIds = $this->messageFileRepository->findLiveIdsAmong(self::mediaIdsOf($messages));

        return array_map(
            fn (Message $message): MessageResource => $this->buildItem(
                $message,
                contactOrigin: $origins[(string) $message->id] ?? null,
                isSeen: $seenUntil instanceof \DateTimeImmutable
                    && $message->author->id === $viewer->id
                    && !$message->isDeleted()
                    && $message->creationDatetime <= $seenUntil,
                viewer: $viewer,
                reactorsByEmoji: $reactors[(string) $message->id] ?? [],
                liveMediaIds: $liveMediaIds,
            ),
            $messages,
        );
    }

    /**
     * @param Message[] $messages
     *
     * @return list<string>
     */
    private static function mediaIdsOf(array $messages): array
    {
        $ids = [];
        foreach ($messages as $message) {
            foreach ([$message->imageFileId, $message->voiceNoteFileId] as $id) {
                if ($id !== null) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * @param Message[] $entities
     *
     * @return MessageResource[]
     */
    public function buildList(array $entities): array
    {
        return array_map(
            fn (Message $entity): MessageResource => $this->buildItem($entity),
            $entities,
        );
    }

    /**
     * @param array<string, string> $mentionUsernamesById the names this message's mention rows resolve
     *                                                    to, from MessageMentionRepository. Only a
     *                                                    channel has any; a direct message cannot be
     *                                                    written with a mention at all.
     * @param User|null $viewer who reads it, which decides whether it comes with its editable content
     * @param array<array-key, non-empty-list<Reactor>> $reactorsByEmoji emoji key => who left it; marked as the
     *                                                     viewer's only when there is a viewer
     * @param list<string>|null $liveMediaIds the media files that still exist; null when the message
     *                                        was just sent, and so are its files
     * @param bool $withReplyQuote false for an inbox preview, which shows no quote and would otherwise
     *                             load the answered message and its author for nothing
     */
    public function buildItem(
        Message $entity,
        array $mentionUsernamesById = [],
        ?MessageContactOrigin $contactOrigin = null,
        bool $isSeen = false,
        ?User $viewer = null,
        array $reactorsByEmoji = [],
        ?array $liveMediaIds = null,
        bool $withReplyQuote = true,
    ): MessageResource
    {
        $dto = new MessageResource();
        $dto->id = (string) $entity->id;
        $dto->creationDatetime = $entity->creationDatetime;
        $dto->author = $entity->author;
        $dto->thread = $this->buildShallowThread($entity->thread->id);
        // Asked of the tombstone too, not only of the emptied column: an edit racing the delete could
        // write text back, and a deleted message must not serve it.
        $dto->content = $entity->isDeleted() ? '' : $this->renderMentions(
            $entity,
            $this->contentSanitizer->sanitize(nl2br($entity->content)),
            $mentionUsernamesById,
        );
        $dto->contentPreview = $this->toPreview($entity, $mentionUsernamesById);
        // A tombstone keeps nothing of what was sent, the card it was sent from included.
        $dto->contactOrigin = $contactOrigin instanceof MessageContactOrigin && !$entity->isDeleted()
            ? $this->contactOriginBuilder->build($contactOrigin)
            : null;
        $dto->isSeen = $isSeen;
        $dto->updateDatetime = $entity->updateDatetime;
        $dto->isDeleted = $entity->isDeleted();
        // The public name, as the author's is: a conversation is outside any band.
        $deletedName = $this->displayNames->deletedUser();
        $dto->reactions = $this->reactionsBuilder->build(
            $reactorsByEmoji,
            (string) $viewer?->id,
            static fn (array $reactor): string => User::publicNameFor(
                $reactor['username'],
                $reactor['isDeleted'],
                $reactor['profileName'],
                $reactor['profileIsPublic'],
                $deletedName,
            ),
        );
        $dto->editableContent = $viewer instanceof User && $entity->author->id === $viewer->id && !$entity->isDeleted() && !$entity->isVoiceNote()
            ? $entity->content
            : null;
        $isLive = static fn (string $id): bool => $liveMediaIds === null || in_array($id, $liveMediaIds, true);
        if ($entity->imageFileId !== null) {
            $dto->image = ['file_id' => $entity->imageFileId, 'is_available' => $isLive($entity->imageFileId)];
        }
        if ($entity->voiceNoteFileId !== null) {
            $dto->voiceNote = [
                'file_id' => $entity->voiceNoteFileId,
                'duration_seconds' => (int) $entity->voiceNoteDurationSeconds,
                'peaks' => $entity->voiceNotePeaks ?? [],
                'is_available' => $isLive($entity->voiceNoteFileId),
            ];
        }
        $dto->replyTo = $withReplyQuote ? $this->replyQuoteOf($entity->replyTo) : null;

        return $dto;
    }

    /**
     * No mentions to render: a conversation has none, and a channel's messages are built by
     * ChatMessageBuilder, never by this one.
     *
     * @return array{id: string, author_id: string, author_display_name: string, excerpt: string, has_image: bool, has_voice_note: bool, is_deleted: bool}|null
     */
    private function replyQuoteOf(?Message $answered): ?array
    {
        if (!$answered instanceof Message) {
            return null;
        }

        return $this->replyQuotes->build(
            $this->replyQuotes->answeredOf($answered),
            $this->displayNames->publicName($answered->author),
            [],
            false,
        );
    }

    /**
     * Mentions go in after the sanitizer, never before, exactly as ChatMessageBuilder does it: by then
     * everything the sender typed is escaped, so the span is the only markup in the result.
     *
     * Only for a channel, and asked of the thread rather than of the map being empty: a member typing
     * a literal `@[...]` into a direct message means those characters, and answering them with a name
     * or with « inconnu » would be inventing content they did not write.
     *
     * @param array<string, string> $mentionUsernamesById
     */
    private function renderMentions(Message $entity, string $content, array $mentionUsernamesById): string
    {
        if (!$entity->thread->bandSpace instanceof BandSpace) {
            return $content;
        }

        return $this->chatMentionRenderer->render($content, $mentionUsernamesById);
    }

    /**
     * @param array<string, string> $mentionUsernamesById
     */
    private function toPreview(Message $entity, array $mentionUsernamesById): string
    {
        // A deleted message is still the thread's last one, so the inbox row keeps showing it (#967).
        // Its content is empty, and an empty preview makes ThreadList.vue fall back to « Aucun
        // message », which is a lie about a conversation that has one.
        if ($entity->isDeleted()) {
            return $this->translator->trans('message.preview.deleted');
        }

        $isChannel = $entity->thread->bandSpace instanceof BandSpace;

        // Empty content no longer means deleted (#971): a live message with no text is one that was sent
        // for its attachments, image or voice note alone (#1247), so the preview says so.
        if ($entity->content === '') {
            return $this->translator->trans('message.preview.attachment_only');
        }

        return $this->previewText->oneLine($entity->content, $mentionUsernamesById, $isChannel);
    }

    private function buildShallowThread(?string $threadId): MessageThreadResource
    {
        $dto = new MessageThreadResource();
        $dto->id = (string) $threadId;

        return $dto;
    }
}
