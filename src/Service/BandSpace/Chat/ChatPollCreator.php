<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\ApiResource\BandSpace\Chat\ChatPollCreate;
use App\Date\AgendaSlot;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\Message;
use App\Enum\Message\ChatPollKind;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Puts a poll on a chat message being written (#1644). */
readonly class ChatPollCreator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ChatPollSlotLabel $slotLabel,
        private TranslatorInterface $translator,
    ) {
    }

    /** Without flushing: the poll is part of the message, so it is saved by the same transaction. */
    public function addTo(Message $message, ChatPollCreate $input): void
    {
        $poll = new ChatPoll($message, ChatPollKind::from($input->kind));
        $poll->allowsMultiple = $input->allowsMultiple || $input->asksForDates();
        $poll->allowsMemberOptions = $input->allowsMemberOptions;
        $poll->hidesResults = $input->hidesResults;
        if ($input->asksForDates()) {
            $this->addSlots($poll, $input);
        } else {
            foreach ($input->options as $label) {
                $poll->addOption($label);
            }
        }

        $this->entityManager->persist($poll);
    }

    private function addSlots(ChatPoll $poll, ChatPollCreate $input): void
    {
        foreach ($input->slots as $slotInput) {
            $slot = $slotInput->toSlot();
            if ($slot instanceof AgendaSlot) {
                $poll->addSlot($slot, $this->slotLabel->of($slot));
            }
        }
        $poll->addNoneOption($this->translator->trans('band_space.chat.poll_slot_none'));
    }
}
