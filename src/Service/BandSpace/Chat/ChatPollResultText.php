<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\Entity\Message\ChatPoll;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The result of a poll in words (#1645): what push, the inbox and the app builds that know no result card
 * read. In the language of the request, so of the member who closes the poll, and stored as it is.
 */
readonly class ChatPollResultText
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /** @param int $memberCount how many members the poll asked, those who did not answer included */
    public function of(ChatPoll $poll, int $memberCount): string
    {
        $winners = $poll->winningOptions();
        if ($winners === []) {
            return $this->translator->trans('band_space.chat.poll_result_none');
        }

        return $this->translator->trans(
            count($winners) === 1 ? 'band_space.chat.poll_result_winner' : 'band_space.chat.poll_result_tie',
            [
                'answers' => implode(', ', $poll->winningLabels()),
                'votes' => $winners[0]->votes->count(),
                'members' => $memberCount,
            ],
        );
    }
}
