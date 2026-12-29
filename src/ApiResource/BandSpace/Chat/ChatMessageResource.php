<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BandSpace\Chat\ChatMessageDeleteProcessor;
use App\State\Provider\BandSpace\Chat\ChatMessageCollectionProvider;
use App\State\Provider\BandSpace\Chat\ChatPinnedMessageCollectionProvider;
use DateTimeInterface;

/**
 * The band's chat, read.
 *
 * Offset paginated rather than cursor paginated, which is what #960 originally called for: #955
 * settled that question the other way for the same table, because `Message.id` carries no order (rows
 * before #1178 are uuid4), so a correct cursor would have to be a `(creation_datetime, id)` composite that API
 * Platform's paginationViaCursor cannot express. The client merges pages by `@id` instead, and
 * assets/js/utils/messagePagination.js already does it for the direct message thread.
 */
#[ApiResource(
    shortName: 'ChatMessage',
    operations: [
        new GetCollection(
            uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages',
            uriVariables: [
                'bandSpaceId' => new Link(fromClass: self::class, identifiers: ['bandSpaceId']),
            ],
            openapi: new Operation(tags: ['Band Space Chat']),
            paginationEnabled: true,
            paginationItemsPerPage: 50,
            paginationMaximumItemsPerPage: 200,
            security: "is_granted('ROLE_USER')",
            name: 'api_band_space_chat_messages_get_collection',
            provider: ChatMessageCollectionProvider::class,
        ),
        // read: false because there is no item provider to read with, and writing one would repeat the
        // membership check and the lookup the processor has to do anyway.
        new Delete(
            uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages/{id}',
            uriVariables: [
                'bandSpaceId' => new Link(fromClass: self::class, identifiers: ['bandSpaceId']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            openapi: new Operation(tags: ['Band Space Chat']),
            security: "is_granted('ROLE_USER')",
            read: false,
            name: 'api_band_space_chat_messages_delete',
            processor: ChatMessageDeleteProcessor::class,
        ),
        // Its own collection rather than a filter on the list above: a pinned message is nearly
        // always far up the history, so the pane has not loaded it (#969). Capped at ten by
        // ChatMessagePinProcessor, so there is nothing to paginate.
        new GetCollection(
            uriTemplate: '/band_spaces/{bandSpaceId}/chat/pinned_messages',
            uriVariables: [
                'bandSpaceId' => new Link(fromClass: self::class, identifiers: ['bandSpaceId']),
            ],
            openapi: new Operation(tags: ['Band Space Chat']),
            paginationEnabled: false,
            security: "is_granted('ROLE_USER')",
            name: 'api_band_space_chat_pinned_messages_get_collection',
            provider: ChatPinnedMessageCollectionProvider::class,
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
class ChatMessageResource
{
    #[ApiProperty(identifier: true)]
    public string $id;

    #[ApiProperty(identifier: true)]
    public string $bandSpaceId;

    public string $authorId;

    /** The closed account label, in the reader's locale, once the account is gone, so nobody prints `deleted_<uuid>`. */
    public string $authorUsername;

    /** The author's name in this band (#1115), next to the username mentions keep using. */
    public string $authorDisplayName;

    /** A closed account, so a client never has to recognise one by its name. */
    public bool $authorIsDeleted = false;

    public ?string $authorProfilePictureUrl = null;

    /** Sanitized to text plus `<br>`, like the direct message thread. Rendered with v-html. */
    public string $content;

    public DateTimeInterface $creationDatetime;

    /**
     * One entry per emoji somebody used, in the order each first appeared on the message (#1477), an
     * emoji nobody used being absent rather than present with a zero (#968). `key` is the slug of a
     * quick pick or the code points of any other emoji, see ReactionEmoji.
     *
     * `users` says who is behind `count` (#1476), the viewer first and then in the order they reacted,
     * a closed account as « Utilisateur supprimé »; `count` is the size of that list.
     *
     * Snake_case inside the array on purpose: the name converter renames properties, not the keys of
     * an array a property holds, so these are written the way they go out.
     *
     * @var list<array{key: string, emoji: string, count: int, has_reacted: bool, users: list<array{id: string, display_name: string}>}>
     */
    public array $reactions = [];

    /**
     * The Band Space objects this message points at, resolved into cards (#970), one entry per
     * attachment row, ordered by kind then target id:
     * `{"type": "task", "target_id": "<uuid>", "label": "Réparer l'ampli", "is_available": true}`.
     *
     * `label` is the target's current title when this reader can see the target (#1048), and the
     * snapshot taken when it was attached otherwise: once the target is deleted, and for a target
     * hidden from this reader, such as another member's personal finance entry, whose renames must not
     * reach them. `is_available` false means the target has been deleted, whoever reads it, and the
     * client then renders the label with a « (supprimé) » suffix and no link. The deep link is built
     * client side from `type` and `target_id`, by the same mapping the command palette uses, because
     * those paths belong to the Vue router.
     *
     * An agenda card the reader can see carries `agenda` when it names a date (#1547), the key left out
     * otherwise. `occurrence_date` is the UTC day key the availability endpoints take; `status` is
     * `upcoming`, `past` or `cancelled`; `can_answer` says whether to offer « Dispo » / « Pas dispo ».
     *
     * A file card the reader can see carries `file`, its current version (#1549), the key left out for a
     * file in the bin: `{"mime_type": "audio/mpeg", "size": 4823112, "version_number": 3}`. An `audio/*`
     * file plays from `/band_spaces/{bandSpaceId}/files/{id}/versions/{version_number}/download`,
     * which serves byte ranges.
     *
     * A task card the reader can see carries `task` (#1550). `due_date` is a date only `Y-m-d`;
     * `can_change_status` is false for an archived task and in a space pending deletion. The status
     * changes through `POST /band_spaces/{bandSpaceId}/tasks/move` with empty `positions`.
     *
     * @var list<array{type: string, target_id: string, label: string, is_available: bool, agenda?: array{occurrence_date: string, starts_at: string, ends_at: string|null, is_all_day: bool, location: string|null, status: string, asks_availability: bool, can_answer: bool, my_answer: string|null, totals: array{yes: int, no: int, absent: int, pending: int}|null}, file?: array{mime_type: string, size: int|null, version_number: int}, task?: array{status: string, due_date: string|null, assignees: list<array{user_id: string, display_name: string, profile_picture_url: string|null}>, is_archived: bool, can_change_status: bool}}>
     */
    public array $attachments = [];

    /**
     * The image this message carries (#973), null when it carries none:
     * `{"file_id": "<uuid>", "is_available": true}`. The client builds the inline URL from `file_id`.
     * `is_available` false means the file was deleted from Files, and the bubble says « Image
     * supprimée ».
     *
     * @var array{file_id: string, is_available: bool}|null
     */
    public ?array $image = null;

    /**
     * The voice note this message carries (#974), null when it carries none:
     * `{"file_id": "<uuid>", "duration_seconds": 42, "peaks": [12, 180, ...], "is_available": true}`.
     * Duration and peaks are the server's measurements, so the player can show the length and draw
     * the waveform before a byte of audio has loaded. `peaks` holds 48 values from 0 to 255.
     *
     * @var array{file_id: string, duration_seconds: int, peaks: list<int>, is_available: bool}|null
     */
    public ?array $voiceNote = null;

    /**
     * The message this one answers (#1377), null when it answers nothing. `excerpt` is one plain line,
     * empty for a message without text; once the answered message is deleted, `is_deleted` is true and
     * the excerpt and both media flags are emptied.
     *
     * @var array{id: string, author_id: string, author_display_name: string, excerpt: string, has_image: bool, has_voice_note: bool, is_deleted: bool}|null
     */
    public ?array $replyTo = null;

    /**
     * The poll this message asks (#1644), null when it asks none. Every member in it is
     * `{id, display_name, profile_picture_url}`, `id` being the user's, in the order they joined.
     *
     * While `are_results_hidden` is true, `vote_count` and `voters` are null for everybody, the creator
     * included; `is_my_vote`, `answered` and `not_answered` stay. Once shown, the results stay shown.
     * `added_by` is null for the creator's own answers. A poll with a `closed_datetime` takes no vote, and
     * `not_answered` then stays the members of that day. `can_close` says whether to offer « Clôturer »
     * (#1645).
     *
     * `kind` is `question` or `dates` (#1646). On a date poll alone, each answer has two more keys: `is_none`,
     * true on « Aucune ne me va », which goes with no other answer, and `slot`, null on that one. The slots
     * come by date and `label` says each in words. `slot.is_past` says it can no longer be kept, `is_kept` that
     * closing the poll put it in the agenda, `absent` who declared an absence then. An all day slot is a date
     * at midnight UTC, as in the agenda.
     *
     * @var array{kind: string, question: string, allows_multiple: bool, allows_member_options: bool, hides_results: bool, are_results_hidden: bool, options: list<array{id: string, label: string, added_by: array{id: string, display_name: string, profile_picture_url: string|null}|null, is_my_vote: bool, vote_count: int|null, voters: list<array{id: string, display_name: string, profile_picture_url: string|null}>|null, is_none?: bool, slot?: array{start_datetime: string, end_datetime: string|null, is_all_day: bool, is_past: bool, is_kept: bool, absent: list<array{id: string, display_name: string, profile_picture_url: string|null}>}|null}>, answered: list<array{id: string, display_name: string, profile_picture_url: string|null}>, not_answered: list<array{id: string, display_name: string, profile_picture_url: string|null}>, closed_datetime: string|null, can_close: bool}|null
     */
    public ?array $poll = null;

    /**
     * The result of the poll this message ended (#1645), null on every other message and once that poll is
     * deleted. `content` says it in words, for whoever does not draw this.
     *
     * `message_id` is the poll's own message. The answers come most chosen first; `is_winner` is true for
     * each one at the top, so for several after a tie and for none when nobody voted. The members are written
     * as in `poll`, and `answered` and `not_answered` are those of the day it was closed. A date poll has one
     * only when it closed without a date; its answers then carry `is_none` and `slot` as in `poll`.
     *
     * @var array{message_id: string, question: string, options: list<array{id: string, label: string, vote_count: int, voters: list<array{id: string, display_name: string, profile_picture_url: string|null}>, is_winner: bool, is_none?: bool, slot?: array{start_datetime: string, end_datetime: string|null, is_all_day: bool, is_past: bool, is_kept: bool, absent: list<array{id: string, display_name: string, profile_picture_url: string|null}>}|null}>, answered: list<array{id: string, display_name: string, profile_picture_url: string|null}>, not_answered: list<array{id: string, display_name: string, profile_picture_url: string|null}>}|null
     */
    public ?array $pollResult = null;

    /** Null until the author edits it, which is what the « modifié » marker reads (#966). */
    public ?DateTimeInterface $updateDatetime = null;

    /**
     * The message as it is **stored**, with its `@[uuid]` tokens intact, and only for the member who
     * wrote it (#966).
     *
     * `content` above is rendered: sanitized, and with its mentions already turned into spans by
     * ChatMentionRenderer. MentionEditor round trips the stored format, so an edit box seeded from
     * `content` would offer somebody their own message with the markup in it. Nothing is leaked by
     * shipping it, since it is the viewer's own text, and gating it on authorship keeps the payload
     * honest about who the PATCH will accept.
     */
    public ?string $editableContent = null;

    /**
     * Deleted, which the client paints as « Message supprimé » (#967). The author, the avatar and the
     * time stay, because that is what keeps the thread readable; `content` comes back empty.
     */
    public bool $isDeleted = false;

    public bool $isPinned = false;

    public ?DateTimeInterface $pinnedDatetime = null;

    /** The closed account label once the account is gone, exactly like the author field above. */
    public ?string $pinnedByUsername = null;

    public ?string $pinnedByDisplayName = null;

    /**
     * Who has read this message: every active member whose read position has reached it, by username
     * and never the author, since writing something is not reading it (#977).
     *
     * A member who has never opened the channel has no read-state row at all, membership being
     * derived from the band space, so they are simply absent, which is unread and not missing. A
     * former member is absent too, although their row survives. A tombstone reports nobody.
     *
     * @var list<string>
     */
    public array $readByUsernames = [];

    /**
     * The same readers by their name in the band, index for index with the list above.
     *
     * @var list<string>
     */
    public array $readByDisplayNames = [];

    /** How many the list above holds, so the client can say « et 3 autres » without counting. */
    public int $readCount = 0;
}
