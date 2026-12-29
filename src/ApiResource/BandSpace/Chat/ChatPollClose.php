<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\RequestBody;
use App\State\Processor\BandSpace\Chat\ChatPollCloseProcessor;
use App\State\Provider\BandSpace\Chat\ChatPollCloseProvider;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Closes a poll of the chat for good (#1645), for whoever reads `can_close` as true on it. Answers with the
 * poll's message; the result is a message of its own, which reaches the band as any new one does.
 *
 * A date poll can name the slots to keep (#1646): each becomes an agenda entry, with those who voted for it
 * already available, and the result carries their cards. With none, or with no body at all, the poll closes on
 * its ranking alone.
 */
#[Post(
    uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages/{id}/poll/close',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: ChatMessageResource::class, identifiers: ['bandSpaceId']),
        'id' => new Link(fromClass: ChatMessageResource::class, identifiers: ['id']),
    ],
    status: 200,
    openapi: new Operation(
        tags: ['Band Space Chat'],
        requestBody: new RequestBody(required: false),
    ),
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
    read: true,
    output: ChatMessageResource::class,
    name: 'api_band_space_chat_message_poll_close_post',
    provider: ChatPollCloseProvider::class,
    processor: ChatPollCloseProcessor::class,
)]
class ChatPollClose
{
    /**
     * The slots to keep. No more than a message holds cards, since they share the result's.
     *
     * @var mixed[]
     */
    #[Assert\Sequentially([
        new Assert\Type('list', message: 'band_space.chat.poll_slot_unknown'),
        new Assert\Count(max: ChatMessageCreate::MAX_ATTACHMENTS, maxMessage: 'band_space.chat.poll_kept_slots_too_many'),
        new Assert\All([new Assert\NotNull(message: 'band_space.chat.poll_slot_unknown')]),
        new Assert\Unique(message: 'band_space.chat.poll_slot_duplicate'),
    ])]
    public array $optionIds = [];

    /** The name of the agenda entries, needed as soon as a slot is kept. */
    #[Assert\When(
        expression: 'this.optionIds != []',
        constraints: [new Assert\NotBlank(message: 'common.title.required', normalizer: 'mb_trim')],
    )]
    #[Assert\Length(max: 255, maxMessage: 'common.title.too_long')]
    public string $title = '';

    #[Assert\Length(max: 255, maxMessage: 'band_space.agenda.location_too_long')]
    public ?string $location = null;
}
