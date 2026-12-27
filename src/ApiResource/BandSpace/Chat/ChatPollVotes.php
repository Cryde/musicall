<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\Entity\Message\ChatPoll;
use App\State\Processor\BandSpace\Chat\ChatPollVotesProcessor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The caller's whole answer to a poll of the chat (#1644). A PUT rather than one call per choice, so a
 * double tap or a retry changes nothing.
 */
#[Put(
    uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages/{id}/poll/votes',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: ChatMessageResource::class, identifiers: ['bandSpaceId']),
        'id' => new Link(fromClass: ChatMessageResource::class, identifiers: ['id']),
    ],
    openapi: new Operation(tags: ['Band Space Chat']),
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
    // The processor finds the poll itself, under its lock.
    read: false,
    output: ChatMessageResource::class,
    name: 'api_band_space_chat_message_poll_votes_put',
    processor: ChatPollVotesProcessor::class,
)]
class ChatPollVotes
{
    /**
     * The ids of the answers chosen, an empty list to take the answer back. Null until sent, so a body
     * without the key is refused rather than read as a withdrawal.
     *
     * @var mixed[]|null
     */
    #[Assert\Sequentially([
        new Assert\NotNull(message: 'band_space.chat.poll_vote_required'),
        new Assert\Type('list', message: 'band_space.chat.poll_option_unknown'),
        new Assert\Count(max: ChatPoll::MAX_OPTIONS, maxMessage: 'band_space.chat.poll_options_too_many'),
        new Assert\All([new Assert\NotNull(message: 'band_space.chat.poll_option_unknown')]),
    ])]
    public ?array $optionIds = null;
}
