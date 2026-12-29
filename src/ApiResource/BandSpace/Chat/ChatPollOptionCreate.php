<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\Entity\Message\ChatPollOption;
use App\State\Processor\BandSpace\Chat\ChatPollOptionPostProcessor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One more answer on a poll whose creator lets the members add some (#1644): a `label`, or a `slot` on a date
 * poll (#1646). Adding it is not voting for it.
 */
#[Post(
    uriTemplate: '/band_spaces/{bandSpaceId}/chat/messages/{id}/poll/options',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: ChatMessageResource::class, identifiers: ['bandSpaceId']),
        'id' => new Link(fromClass: ChatMessageResource::class, identifiers: ['id']),
    ],
    openapi: new Operation(tags: ['Band Space Chat']),
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
    output: ChatMessageResource::class,
    name: 'api_band_space_chat_message_poll_options_post',
    processor: ChatPollOptionPostProcessor::class,
)]
class ChatPollOptionCreate
{
    #[Assert\When(expression: 'this.slot === null', constraints: [
        new Assert\Sequentially([
            new Assert\NotBlank(message: 'band_space.chat.poll_option_required', normalizer: 'mb_trim'),
            new Assert\Length(max: ChatPollOption::MAX_LABEL_LENGTH, maxMessage: 'band_space.chat.poll_option_too_long', normalizer: 'mb_trim'),
        ]),
    ])]
    public string $label = '';

    #[Assert\Valid]
    public ?ChatPollSlotCreate $slot = null;
}
