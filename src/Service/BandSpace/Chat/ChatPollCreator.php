<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\ApiResource\BandSpace\Chat\ChatPollCreate;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\Message;
use App\Enum\Message\ChatPollKind;
use Doctrine\ORM\EntityManagerInterface;

/** Puts a poll on a chat message being written (#1644). */
readonly class ChatPollCreator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** Without flushing: the poll is part of the message, so it is saved by the same transaction. */
    public function addTo(Message $message, ChatPollCreate $input): void
    {
        $poll = new ChatPoll($message, ChatPollKind::from($input->kind));
        $poll->allowsMultiple = $input->allowsMultiple;
        $poll->allowsMemberOptions = $input->allowsMemberOptions;
        $poll->hidesResults = $input->hidesResults;
        foreach ($input->options as $label) {
            $poll->addOption($label);
        }

        $this->entityManager->persist($poll);
    }
}
