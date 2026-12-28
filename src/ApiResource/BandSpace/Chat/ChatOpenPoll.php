<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\BandSpace\Chat\ChatOpenPollCollectionProvider;

/**
 * A poll of the chat that still takes votes (#1647), for the bar that lists them above the conversation. The
 * answers and the votes stay on the message, where people vote. Those the reader has not answered come first.
 */
#[GetCollection(
    uriTemplate: '/band_spaces/{bandSpaceId}/chat/open_polls',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: ChatMessageResource::class, identifiers: ['bandSpaceId']),
    ],
    openapi: new Operation(tags: ['Band Space Chat']),
    paginationEnabled: false,
    security: "is_granted('ROLE_USER')",
    name: 'api_band_space_chat_open_polls_get_collection',
    provider: ChatOpenPollCollectionProvider::class,
)]
class ChatOpenPoll
{
    /** The message to jump to. */
    #[ApiProperty(identifier: true)]
    public string $messageId;

    /** Plain text on one line, mentions as names. */
    public string $question;

    public string $kind;

    public string $authorDisplayName;

    public int $answeredCount;

    /** How many members the poll asks, those who answered included. */
    public int $memberCount;

    /** Whether the reader has answered. */
    public bool $hasAnswered;
}
