<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BandSpace\Chat\ChatPollCloseProcessor;

/**
 * Closes a poll of the chat for good (#1645), for whoever reads `can_close` as true on it. Answers with the
 * poll's message; the result is a message of its own, which reaches the band as any new one does.
 */
#[Post(
    uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages/{id}/poll/close',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: ChatMessageResource::class, identifiers: ['bandSpaceId']),
        'id' => new Link(fromClass: ChatMessageResource::class, identifiers: ['id']),
    ],
    status: 200,
    openapi: new Operation(tags: ['Band Space Chat']),
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
    input: false,
    // The processor finds the poll itself, under its lock.
    read: false,
    output: ChatMessageResource::class,
    name: 'api_band_space_chat_message_poll_close_post',
    processor: ChatPollCloseProcessor::class,
)]
class ChatPollClose
{
}
