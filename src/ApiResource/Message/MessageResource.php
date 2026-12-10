<?php

declare(strict_types=1);

namespace App\ApiResource\Message;

use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Serializer\Encoder\MultipartDecoder;
use App\State\Processor\Message\MessagePostProcessor;
use App\State\Provider\Message\MessageCollectionProvider;
use DateTimeInterface;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'Message',
    operations: [
        new GetCollection(
            uriTemplate: '/messages/{threadId}',
            uriVariables: [
                'threadId' => new Link(toProperty: 'thread', fromClass: MessageThread::class),
            ],
            openapi: new Operation(tags: ['Message']),
            paginationEnabled: true,
            paginationItemsPerPage: 50,
            paginationClientItemsPerPage: true,
            // The client may choose a page size, so it needs a ceiling: without one a thread can be
            // asked for in a single unbounded page. Same cap as BandSpaceActivityResource.
            paginationMaximumItemsPerPage: 200,
            normalizationContext: ['groups' => [MessageResource::LIST]],
            name: 'api_message_get_collection',
            provider: MessageCollectionProvider::class,
            stateOptions: new Options(entityClass: Message::class),
            parameters: [
                'order[creation_datetime]' => new QueryParameter(filter: new SortFilter(), property: 'creationDatetime', castToArray: false),
                'order[id]' => new QueryParameter(filter: new SortFilter(), property: 'id', castToArray: false),
            ],
        ),
        new Post(
            uriTemplate: '/messages',
            // Multipart for a message carrying an image or a voice note (#1247), JSON otherwise, as the
            // band chat's one send operation does.
            inputFormats: [
                'jsonld' => ['application/ld+json'],
                'json' => ['application/json'],
                'multipart' => ['multipart/form-data'],
            ],
            openapi: new Operation(tags: ['Message']),
            denormalizationContext: [MultipartDecoder::RAW_FIELDS => ['content']],
            normalizationContext: ['groups' => [MessageResource::ITEM]],
            input: MessageCreation::class,
            name: 'api_message_post',
            processor: MessagePostProcessor::class,
        ),
    ],
)]
/**
 * `id` is in the sort for a tiebreak, not for order: rows before #1178 are uuid4.
 *
 * `creation_datetime` is second granular and same second pairs are ordinary rather than rare, and SQL
 * promises nothing about the order of tied rows. Two page requests that happened to be planned
 * differently could then put a tied row on both sides of a page boundary, or on neither, and the
 * second of those loses a message. Naming `id` makes the total order explicit instead of borrowing it
 * from whichever index the planner picked, which is what the composite index from #955 happens to
 * give today. The client has to ask for it: SortFilter only orders by what the request names, and
 * the two parameters are applied in the order they are declared.
 */
class MessageResource
{
    public const string LIST = 'message:list';
    public const string ITEM = 'message:item';

    #[ApiProperty(identifier: true)]
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public string $id;

    #[Groups([MessageResource::LIST, MessageResource::ITEM, MessageThreadMetaResource::LIST])]
    public DateTimeInterface $creationDatetime;

    #[Groups([MessageResource::LIST, MessageResource::ITEM, MessageThreadMetaResource::LIST])]
    public User $author;

    #[Groups([MessageResource::ITEM])]
    public MessageThreadResource $thread;

    #[Groups([MessageResource::LIST, MessageResource::ITEM, MessageThreadMetaResource::LIST])]
    public string $content; // HTML, render with v-html

    #[Groups([MessageResource::ITEM, MessageThreadMetaResource::LIST])]
    public string $contentPreview; // plain text, never v-html

    /**
     * The announce, teacher profile or service this message was sent from, shown as a card above it (#998).
     *
     * @var array{type: string, musician_announce_id: string|null, teacher_profile_id: string|null, announce_type: int|null, instruments: list<string>, styles: list<string>, location_name: string|null, lesson_request: string|null, service_id: string|null, service_kind: string|null, quote: array<string, int|string>|null}|null
     */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public ?array $contactOrigin = null;

    /** The caller wrote it and the other person has seen it: « Vu » (#1243). Always false otherwise. */
    #[Groups([MessageResource::LIST])]
    public bool $isSeen = false;

    /** Null until the author edits it, which is what the « modifié » marker reads (#1245). */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public ?DateTimeInterface $updateDatetime = null;

    /** A tombstone: `content` comes back empty and the client says « Message supprimé » (#1245). */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public bool $isDeleted = false;

    /**
     * Same shape as the band chat's, see MessageReactionsBuilder (#1245), with each person named by
     * their public name (#1476).
     *
     * @var list<array{key: string, emoji: string, count: int, has_reacted: bool, users: list<array{id: string, display_name: string}>}>
     */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public array $reactions = [];

    /**
     * The message as stored, for its author only and never on a tombstone: `content` above is
     * sanitized HTML, which an edit box cannot be seeded from. Its presence is what says the PATCH will
     * be accepted (#1245).
     */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public ?string $editableContent = null;

    /**
     * The image this message carries (#1247), in the band chat's shape: the client builds the URL
     * from `file_id`, and `is_available` false (the sender deleted their account) reads « Image
     * supprimée ».
     *
     * @var array{file_id: string, is_available: bool}|null
     */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public ?array $image = null;

    /**
     * The voice note this message carries (#1247), with the server's duration and 48 peaks (0 to 255)
     * so the player draws its waveform before loading any audio.
     *
     * @var array{file_id: string, duration_seconds: int, peaks: list<int>, is_available: bool}|null
     */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public ?array $voiceNote = null;

    /**
     * The message this one answers (#1380), in the band chat's shape (#1377); absent when it answers
     * nothing.
     *
     * @var array{id: string, author_id: string, author_display_name: string, excerpt: string, has_image: bool, has_voice_note: bool, is_deleted: bool}|null
     */
    #[Groups([MessageResource::LIST, MessageResource::ITEM])]
    public ?array $replyTo = null;
}
