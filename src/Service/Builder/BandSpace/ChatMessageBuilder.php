<?php declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\ApiResource\BandSpace\Chat\ChatMessageResource;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Repository\BandSpace\BandSpaceFileRepository;
use App\Repository\Message\MessageMentionRepository;
use App\Repository\Message\MessageReactionRepository;
use App\Repository\Message\MessageRepository;
use App\Repository\Message\MessageThreadMetaRepository;
use App\Service\BandSpace\BandSpaceMemberNames;
use App\Service\BandSpace\ChatMentionRenderer;
use App\Service\Builder\Message\MessageReactionsBuilder;
use App\Service\Builder\Message\ReplyQuoteBuilder;
use App\Service\Builder\User\UserProfilePictureUrlBuilder;
use App\Service\Message\MessageAttachmentResolver;
use App\Translation\DisplayNameTranslator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * @phpstan-import-type AnsweredMessage from ReplyQuoteBuilder
 * @phpstan-import-type ReplyQuote from ReplyQuoteBuilder
 * @phpstan-import-type ChatMessageRow from MessageRepository
 * @phpstan-import-type Reactor from MessageReactionRepository
 * @phpstan-import-type AgendaCard from ChatAgendaCardBuilder
 * @phpstan-import-type Poll from ChatPollBuilder
 * @phpstan-import-type PollResult from ChatPollBuilder
 */
readonly class ChatMessageBuilder
{
    public function __construct(
        #[Target('app.onlybr_sanitizer')]
        private HtmlSanitizerInterface $sanitizer,
        private UserProfilePictureUrlBuilder $profilePictureUrlBuilder,
        private MessageMentionRepository $messageMentionRepository,
        private ChatMentionRenderer $chatMentionRenderer,
        private MessageReactionRepository $messageReactionRepository,
        private MessageThreadMetaRepository $messageThreadMetaRepository,
        private MessageAttachmentResolver $messageAttachmentResolver,
        private BandSpaceFileRepository $bandSpaceFileRepository,
        private BandSpaceMemberNames $memberNames,
        private DisplayNameTranslator $displayNames,
        private MessageReactionsBuilder $reactionsBuilder,
        private ReplyQuoteBuilder $replyQuotes,
        private ChatPollBuilder $chatPolls,
    ) {
    }

    /**
     * The list, from scalars rather than entities.
     *
     * MessageRepository::findForThread() projects instead of hydrating, so no `User` is loaded and the
     * three profile tables it drags along (#730) stay out of a fifty-message page. That is the whole
     * reason this builder does not simply take Message entities.
     *
     * @param array<int, ChatMessageRow> $rows
     * @param BandSpaceMembership $viewer who is reading: it decides the reactions marked as theirs,
     *                                   the attachment titles they may see (#1048), and which rows
     *                                   carry their editable content.
     * @param MessageThread $channel the thread these rows come from, which is what the read positions
     *                               behind « Vu par » are asked for.
     *
     * @return ChatMessageResource[]
     */
    public function buildFromProjection(array $rows, string $bandSpaceId, BandSpaceMembership $viewer, MessageThread $channel): array
    {
        $viewerId = (string) $viewer->user->id;
        $messageIds = array_map(static fn (array $row): string => (string) $row['id'], $rows);
        $answeredByMessage = [];
        foreach ($rows as $row) {
            $answeredByMessage[(string) $row['id']] = $this->answeredFromRow($row);
        }

        // One query for the whole page, never one per message. The lookup lives here rather than in
        // the caller so that no entry point can forget it and quietly render every name as
        // `@inconnu` (#964). The answered messages ride along, for the names in their quotes (#1377).
        $mentionsByMessage = $this->messageMentionRepository->findUsernamesByMessageIds(
            $this->withAnsweredIds($messageIds, $answeredByMessage),
            $this->displayNames->deletedUser(),
        );
        // Same rule, same reason (#968): one query for the page, here rather than in the caller so no
        // entry point can forget it and silently drop every reaction.
        $reactorsByMessage = $this->messageReactionRepository->findReactorsByMessageIds($messageIds);
        // Same rule, and the same reason it lives here: one query for the page's rows plus one per
        // kind of target present, never one per message (#970).
        $attachmentsByMessage = $this->messageAttachmentResolver->resolveForMessages($messageIds, $bandSpaceId, $viewer);
        // And again, for the same reason (#977). One query for the page whatever it holds: a read
        // position is per member, so the rows are compared against each message here rather than
        // asked for again.
        $readPositions = $this->readPositionsForPage($channel, array_column($rows, 'creationDatetime'));
        // And for the media (#973, #974): one query for whichever files the page's messages carry.
        $mediaFileIds = [];
        foreach ($rows as $row) {
            foreach ([$row['imageFileId'], $row['voiceNoteFileId']] as $fileId) {
                if ($fileId !== null) {
                    $mediaFileIds[] = (string) $fileId;
                }
            }
        }
        $liveMediaFileIds = $this->bandSpaceFileRepository->findLiveIdsAmong($mediaFileIds, $bandSpaceId);
        // And for the polls (#1644).
        $polls = $this->chatPolls->buildForMessages(
            array_values(array_map(static fn (array $row): array => [
                'id' => (string) $row['id'],
                'content' => (string) $row['content'],
                'authorId' => (string) $row['authorId'],
                'closedPoll' => $row['isPollResult'] ? $answeredByMessage[(string) $row['id']] : null,
            ], $rows)),
            $bandSpaceId,
            $viewer,
            $mentionsByMessage,
        );

        return array_map(
            fn (array $row): ChatMessageResource => $this->build(
                (string) $row['id'],
                $bandSpaceId,
                (string) $row['authorId'],
                (string) $row['authorUsername'],
                $row['authorDeletionDatetime'] !== null,
                $this->profilePictureUrlBuilder->buildFromImageName($row['authorProfilePictureName']),
                (string) $row['content'],
                $row['creationDatetime'],
                $mentionsByMessage[(string) $row['id']] ?? [],
                $reactorsByMessage[(string) $row['id']] ?? [],
                $viewerId,
                $attachmentsByMessage[(string) $row['id']] ?? [],
                $row['updateDatetime'],
                $row['deletionDatetime'] !== null,
                $row['pinnedDatetime'],
                $row['pinnedById'] !== null ? (string) $row['pinnedById'] : null,
                $row['pinnedByUsername'],
                $row['pinnedByDeletionDatetime'] !== null,
                $this->readersOf($readPositions, $row['creationDatetime'], (string) $row['authorId'], $row['deletionDatetime'] !== null),
                $this->imageOf($row['imageFileId'] !== null ? (string) $row['imageFileId'] : null, $liveMediaFileIds),
                $this->voiceNoteOf(
                    $row['voiceNoteFileId'] !== null ? (string) $row['voiceNoteFileId'] : null,
                    $row['voiceNoteDurationSeconds'],
                    $row['voiceNotePeaks'],
                    $liveMediaFileIds,
                ),
                $this->replyQuoteOf($answeredByMessage[(string) $row['id']], $bandSpaceId, $mentionsByMessage),
                $polls['polls'][(string) $row['id']] ?? null,
                $row['isPollResult'],
                $polls['results'][(string) $row['id']] ?? null,
            ),
            $rows,
        );
    }

    /**
     * The single message a POST returns. Hydrating one author is not the trap the list is.
     */
    public function buildItem(Message $entity, string $bandSpaceId, BandSpaceMembership $viewer): ChatMessageResource
    {
        $messageId = (string) $entity->id;
        $viewerId = (string) $viewer->user->id;
        $imageFileId = $entity->imageFileId !== null ? (string) $entity->imageFileId : null;
        $voiceNoteFileId = $entity->voiceNoteFileId !== null ? (string) $entity->voiceNoteFileId : null;
        $liveMediaFileIds = $this->bandSpaceFileRepository->findLiveIdsAmong(
            array_values(array_filter([$imageFileId, $voiceNoteFileId], static fn (?string $id): bool => $id !== null)),
            $bandSpaceId,
        );
        $answered = $entity->replyTo instanceof Message ? $this->replyQuotes->answeredOf($entity->replyTo) : null;
        $mentionsByMessage = $this->messageMentionRepository->findUsernamesByMessageIds(
            $this->withAnsweredIds([$messageId], [$answered]),
            $this->displayNames->deletedUser(),
        );
        $polls = $this->chatPolls->buildForMessages([[
            'id' => $messageId,
            'content' => $entity->content,
            'authorId' => (string) $entity->author->id,
            'closedPoll' => $entity->isPollResult ? $answered : null,
        ]], $bandSpaceId, $viewer, $mentionsByMessage);

        return $this->build(
            $messageId,
            $bandSpaceId,
            (string) $entity->author->id,
            $entity->author->username,
            $entity->author->isDeleted(),
            $this->profilePictureUrlBuilder->build($entity->author),
            $entity->content,
            $entity->creationDatetime,
            $mentionsByMessage[$messageId] ?? [],
            $this->messageReactionRepository->findReactorsByMessageIds([$messageId])[$messageId] ?? [],
            $viewerId,
            $this->messageAttachmentResolver->resolveForMessages([$messageId], $bandSpaceId, $viewer)[$messageId] ?? [],
            $entity->updateDatetime,
            $entity->isDeleted(),
            $entity->pinnedDatetime,
            $entity->pinnedBy?->id,
            $entity->pinnedBy?->username,
            $entity->pinnedBy?->isDeleted() ?? false,
            $this->readersOf(
                $this->messageThreadMetaRepository->findReadPositionsForChannel($entity->thread, $entity->creationDatetime),
                $entity->creationDatetime,
                (string) $entity->author->id,
                $entity->isDeleted(),
            ),
            $this->imageOf($imageFileId, $liveMediaFileIds),
            $this->voiceNoteOf($voiceNoteFileId, $entity->voiceNoteDurationSeconds, $entity->voiceNotePeaks, $liveMediaFileIds),
            $this->replyQuoteOf($answered, $bandSpaceId, $mentionsByMessage),
            $polls['polls'][$messageId] ?? null,
            $entity->isPollResult,
            $polls['results'][$messageId] ?? null,
        );
    }

    /**
     * @param array{replyToId: ?string, replyToContent: ?string, replyToDeletionDatetime: ?\DateTimeImmutable, replyToImageFileId: ?string, replyToVoiceNoteFileId: ?string, replyToAuthorId: ?string, replyToAuthorUsername: ?string, replyToAuthorDeletionDatetime: ?\DateTimeImmutable} $row
     *
     * @return AnsweredMessage|null
     */
    private function answeredFromRow(array $row): ?array
    {
        if ($row['replyToId'] === null || $row['replyToAuthorId'] === null) {
            return null;
        }

        return [
            'id' => (string) $row['replyToId'],
            'content' => (string) $row['replyToContent'],
            'isDeleted' => $row['replyToDeletionDatetime'] !== null,
            'hasImage' => $row['replyToImageFileId'] !== null,
            'hasVoiceNote' => $row['replyToVoiceNoteFileId'] !== null,
            'authorId' => (string) $row['replyToAuthorId'],
            'authorUsername' => (string) $row['replyToAuthorUsername'],
            'authorIsDeleted' => $row['replyToAuthorDeletionDatetime'] !== null,
        ];
    }

    /**
     * @param array<string>               $messageIds
     * @param array<AnsweredMessage|null> $answered
     *
     * @return list<string>
     */
    private function withAnsweredIds(array $messageIds, array $answered): array
    {
        foreach ($answered as $message) {
            if ($message !== null) {
                $messageIds[] = $message['id'];
            }
        }

        return array_values(array_unique($messageIds));
    }

    /**
     * @param AnsweredMessage|null                 $answered
     * @param array<string, array<string, string>> $mentionsByMessage message id => the names its mentions resolve to
     *
     * @return ReplyQuote|null
     */
    private function replyQuoteOf(?array $answered, string $bandSpaceId, array $mentionsByMessage): ?array
    {
        if ($answered === null) {
            return null;
        }

        return $this->replyQuotes->build(
            $answered,
            $this->memberNames->nameById($bandSpaceId, $answered['authorId'], $answered['authorUsername'], $answered['authorIsDeleted']),
            $mentionsByMessage[$answered['id']] ?? [],
            true,
        );
    }

    /**
     * @param list<string> $availableFileIds the files still live, out of those the page asked about
     *
     * @return array{file_id: string, is_available: bool}|null
     */
    private function imageOf(?string $fileId, array $availableFileIds): ?array
    {
        return $fileId === null ? null : [
            'file_id' => $fileId,
            'is_available' => in_array($fileId, $availableFileIds, true),
        ];
    }

    /**
     * @param list<int>|null $peaks
     * @param list<string> $availableFileIds the files still live, out of those the page asked about
     *
     * @return array{file_id: string, duration_seconds: int, peaks: list<int>, is_available: bool}|null
     */
    private function voiceNoteOf(?string $fileId, ?int $durationSeconds, ?array $peaks, array $availableFileIds): ?array
    {
        return $fileId === null ? null : [
            'file_id' => $fileId,
            'duration_seconds' => $durationSeconds ?? 0,
            'peaks' => $peaks ?? [],
            'is_available' => in_array($fileId, $availableFileIds, true),
        ];
    }

    /**
     * The channel's read positions, bounded to the oldest message on the page: an older position has
     * read nothing on it, and an empty page asks nothing at all.
     *
     * @param list<\DateTimeInterface> $creationDatetimes every message on the page
     *
     * @return list<array{userId: string, username: string, lastReadDatetime: \DateTimeImmutable}>
     */
    private function readPositionsForPage(MessageThread $channel, array $creationDatetimes): array
    {
        return $creationDatetimes === []
            ? []
            : $this->messageThreadMetaRepository->findReadPositionsForChannel($channel, min($creationDatetimes));
    }

    /**
     * Who, of those positions, has read this one message.
     *
     * At or after, not after, because that is the exact complement of the unread rule the counters
     * use (`creationDatetime > lastReadDatetime` is unread), and both columns are second granular:
     * anything else would have a message count as unread and as read at the same time.
     *
     * The author is never a reader of their own message, and a tombstone reports nobody: « Vu par »
     * under « Message supprimé » would be about content that no longer exists (#967).
     *
     * @param list<array{userId: string, username: string, lastReadDatetime: \DateTimeImmutable}> $positions
     *
     * @return list<array{userId: string, username: string}>
     */
    private function readersOf(array $positions, \DateTimeInterface $creationDatetime, string $authorId, bool $isDeleted): array
    {
        if ($isDeleted) {
            return [];
        }

        $readers = [];
        foreach ($positions as $position) {
            if ($position['userId'] !== $authorId && $position['lastReadDatetime'] >= $creationDatetime) {
                $readers[] = ['userId' => $position['userId'], 'username' => $position['username']];
            }
        }

        return $readers;
    }

    /**
     * @param array<string, string> $usernamesById user id => username, for the mentions this message carries
     * @param array<array-key, non-empty-list<Reactor>> $reactorsByEmoji emoji key => who left it
     * @param list<array{type: string, target_id: string, label: string, is_available: bool, agenda?: AgendaCard}> $attachments
     * @param list<array{userId: string, username: string}> $readers
     * @param array{file_id: string, is_available: bool}|null $image
     * @param array{file_id: string, duration_seconds: int, peaks: list<int>, is_available: bool}|null $voiceNote
     * @param ReplyQuote|null $replyTo
     * @param Poll|null $poll
     * @param PollResult|null $pollResult
     */
    private function build(
        string $id,
        string $bandSpaceId,
        string $authorId,
        string $authorUsername,
        bool $authorIsDeleted,
        ?string $authorProfilePictureUrl,
        string $content,
        \DateTimeInterface $creationDatetime,
        array $usernamesById,
        array $reactorsByEmoji,
        string $viewerId,
        array $attachments = [],
        ?\DateTimeInterface $updateDatetime = null,
        bool $isDeleted = false,
        ?\DateTimeInterface $pinnedDatetime = null,
        ?string $pinnedById = null,
        ?string $pinnedByUsername = null,
        bool $pinnedByIsDeleted = false,
        array $readers = [],
        ?array $image = null,
        ?array $voiceNote = null,
        ?array $replyTo = null,
        ?array $poll = null,
        bool $isPollResult = false,
        ?array $pollResult = null,
    ): ChatMessageResource {
        $dto = new ChatMessageResource();
        $dto->id = $id;
        $dto->bandSpaceId = $bandSpaceId;
        $dto->authorId = $authorId;
        $dto->authorUsername = $authorIsDeleted ? $this->displayNames->deletedUser() : $authorUsername;
        $dto->authorIsDeleted = $authorIsDeleted;
        $dto->authorDisplayName = $this->memberNames->nameById($bandSpaceId, $authorId, $authorUsername, $authorIsDeleted);
        $dto->authorProfilePictureUrl = $authorProfilePictureUrl;
        // Sanitized at read time, exactly like the direct message thread: what the sender typed stays
        // stored, so changing how a message renders stays possible (#956 was closed on that point).
        // Mentions go in after the sanitizer, never before: by then everything the sender typed is
        // escaped, so the span the renderer adds is the only markup in there and the username inside
        // it is the only thing that still needs escaping. See ChatMentionRenderer.
        $dto->content = $this->chatMentionRenderer->render(
            $this->sanitizer->sanitize(nl2br($content)),
            $usernamesById,
        );
        $dto->creationDatetime = $creationDatetime;
        // Named like the author and the readers, by what the band calls them (#1115). A former member
        // keeps their band name, since their membership row survives.
        $dto->reactions = $this->reactionsBuilder->build(
            $reactorsByEmoji,
            $viewerId,
            fn (array $reactor): string => $this->memberNames->nameById($bandSpaceId, $reactor['userId'], $reactor['username'], $reactor['isDeleted']),
        );
        $dto->attachments = $attachments;
        $dto->updateDatetime = $updateDatetime;
        // The stored text, but only back to the member who wrote it: it is what the edit box is seeded
        // with, and only its author may PATCH it (#966). Raw on purpose, where `content` above is
        // rendered: MentionEditor round trips the stored `@[uuid]` format. A tombstone, a voice note,
        // a poll and its result take no edit at all.
        $isEditable = $authorId === $viewerId && !$isDeleted && $voiceNote === null && $poll === null && !$isPollResult;
        $dto->editableContent = $isEditable ? $content : null;
        $dto->isDeleted = $isDeleted;
        // The timestamp is the single source of truth for both: a pin can only be described by the
        // row that carries it, so the flag cannot disagree with the date.
        $dto->isPinned = $pinnedDatetime !== null;
        $dto->pinnedDatetime = $pinnedDatetime;
        $dto->pinnedByUsername = $pinnedByUsername === null
            ? null
            : ($pinnedByIsDeleted ? $this->displayNames->deletedUser() : $pinnedByUsername);
        $dto->pinnedByDisplayName = $pinnedById === null || $pinnedByUsername === null
            ? null
            : $this->memberNames->nameById($bandSpaceId, $pinnedById, $pinnedByUsername, $pinnedByIsDeleted);
        $dto->readByUsernames = array_column($readers, 'username');
        // Same order as the usernames, so the client can pair them by index.
        $dto->readByDisplayNames = array_map(
            fn (array $reader): string => $this->memberNames->nameById($bandSpaceId, $reader['userId'], $reader['username'], false),
            $readers,
        );
        // Counted from the list rather than queried, so the two cannot disagree.
        $dto->readCount = count($readers);
        $dto->image = $image;
        $dto->voiceNote = $voiceNote;
        $dto->replyTo = $replyTo;
        $dto->poll = $poll;
        $dto->pollResult = $pollResult;

        return $dto;
    }
}
