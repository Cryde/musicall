<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BandSpace\Chat\ChatPollShowResultsProcessor;

/**
 * Shows the hidden results of a poll to the whole band before everybody has answered (#1646), for whoever may
 * close it: a slot is chosen on its votes. The poll stays open, and its results stay shown.
 */
#[Post(
    uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages/{id}/poll/show_results',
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
    name: 'api_band_space_chat_message_poll_show_results_post',
    processor: ChatPollShowResultsProcessor::class,
)]
class ChatPollShowResults
{
}
