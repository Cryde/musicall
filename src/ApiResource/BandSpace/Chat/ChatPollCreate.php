<?php

declare(strict_types=1);

namespace App\ApiResource\BandSpace\Chat;

use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Enum\Message\ChatPollKind;
use Symfony\Component\Validator\Constraints as Assert;

/** The poll a new chat message asks (#1644), its question being the message's `content`. */
class ChatPollCreate
{
    #[Assert\Choice(callback: [ChatPollKind::class, 'values'], message: 'band_space.chat.poll_kind_invalid')]
    public string $kind = ChatPollKind::Question->value;

    /**
     * The labels of the answers, in the order they are offered. Not read on a date poll.
     *
     * @var mixed[]
     */
    #[Assert\When(expression: 'not this.asksForDates()', constraints: [
        new Assert\Sequentially([
            new Assert\Type('list', message: 'band_space.chat.poll_options_invalid'),
            new Assert\Count(
                min: ChatPoll::MIN_OPTIONS,
                max: ChatPoll::MAX_OPTIONS,
                minMessage: 'band_space.chat.poll_options_too_few',
                maxMessage: 'band_space.chat.poll_options_too_many',
            ),
            new Assert\All([
                new Assert\Sequentially([
                    new Assert\Type('string', message: 'band_space.chat.poll_options_invalid'),
                    new Assert\NotBlank(message: 'band_space.chat.poll_option_required', normalizer: 'mb_trim'),
                    new Assert\Length(max: ChatPollOption::MAX_LABEL_LENGTH, maxMessage: 'band_space.chat.poll_option_too_long', normalizer: 'mb_trim'),
                ]),
            ]),
            new Assert\Unique(message: 'band_space.chat.poll_option_duplicate', normalizer: [ChatPollOption::class, 'comparableLabel']),
        ]),
    ])]
    public array $options = [];

    /**
     * What a date poll offers instead (#1646), in any order: they are read by date. The server adds « Aucune ne
     * me va » after them.
     *
     * @var ChatPollSlotCreate[]
     */
    #[Assert\When(expression: 'this.asksForDates()', constraints: [
        new Assert\Sequentially([
            new Assert\Type('list', message: 'band_space.chat.poll_slots_invalid'),
            new Assert\Count(
                min: ChatPoll::MIN_OPTIONS,
                max: ChatPoll::MAX_OPTIONS,
                minMessage: 'band_space.chat.poll_slots_too_few',
                maxMessage: 'band_space.chat.poll_slots_too_many',
            ),
            new Assert\All([new Assert\Type(ChatPollSlotCreate::class, message: 'band_space.chat.poll_slots_invalid')]),
            new Assert\Unique(message: 'band_space.chat.poll_slot_duplicate', normalizer: [ChatPollSlotCreate::class, 'comparableSlot']),
        ]),
    ])]
    #[Assert\Valid]
    public array $slots = [];

    /** Always the case of a date poll, whatever is sent. */
    public bool $allowsMultiple = false;

    public bool $allowsMemberOptions = false;

    public bool $hidesResults = false;

    public function asksForDates(): bool
    {
        return $this->kind === ChatPollKind::Dates->value;
    }
}
