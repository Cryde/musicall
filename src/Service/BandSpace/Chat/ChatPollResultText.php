<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\Entity\Message\ChatPoll;
use App\Enum\Message\ChatPollKind;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The result of a poll in words (#1645): what push, the inbox and the app builds that know no result card
 * read. In the language of the request, so of the member who closes the poll, and stored as it is.
 */
readonly class ChatPollResultText
{
    public function __construct(
        private TranslatorInterface $translator,
        private ChatPollSlotLabel $slotLabel,
    ) {
    }

    /** @param int $memberCount how many members the poll asked, those who did not answer included */
    public function of(ChatPoll $poll, int $memberCount): string
    {
        $keptSlots = $poll->keptSlots();
        if ($keptSlots !== []) {
            return $this->translator->trans('band_space.chat.poll_result_kept', ['slots' => $this->slotLabel->listOf($keptSlots)]);
        }

        $winners = $poll->winningOptions();
        if ($winners === []) {
            // On a date poll, answering without choosing a slot is « Aucune ne me va ».
            return $this->translator->trans($poll->answeredMembershipIds() === [] ? 'band_space.chat.poll_result_none' : 'band_space.chat.poll_result_no_slot');
        }

        return $this->translator->trans(
            count($winners) === 1 ? 'band_space.chat.poll_result_winner' : 'band_space.chat.poll_result_tie',
            [
                'answers' => $this->winningAnswersOf($poll),
                'votes' => $winners[0]->votes->count(),
                'members' => $memberCount,
            ],
        );
    }

    /** Slots are worded again: their labels are in the language of whoever proposed them. */
    private function winningAnswersOf(ChatPoll $poll): string
    {
        return $poll->kind === ChatPollKind::Dates
            ? $this->slotLabel->listOf($poll->winningSlots())
            : implode(', ', $poll->winningLabels());
    }
}
