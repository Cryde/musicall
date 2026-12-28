<?php

declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\ApiResource\BandSpace\Chat\ChatOpenPoll;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Repository\Message\ChatPollRepository;
use App\Repository\Message\MessageMentionRepository;
use App\Service\BandSpace\BandSpaceMemberNames;
use App\Translation\DisplayNameTranslator;

/**
 * The bar of the chat's open polls (#1647). Its figures are read off the polls' cards, so the two never disagree.
 *
 * @phpstan-import-type OpenPollRow from ChatPollRepository
 * @phpstan-import-type Poll from ChatPollBuilder
 */
readonly class ChatOpenPollBuilder
{
    public function __construct(
        private ChatPollBuilder $chatPolls,
        private MessageMentionRepository $messageMentionRepository,
        private BandSpaceMemberNames $memberNames,
        private DisplayNameTranslator $displayNames,
    ) {
    }

    /**
     * @param list<OpenPollRow> $rows
     *
     * @return list<ChatOpenPoll> the ones the viewer has not answered first, otherwise in the order of the rows
     */
    public function buildFromProjection(array $rows, BandSpaceMembership $viewer): array
    {
        if ($rows === []) {
            return [];
        }

        $cards = $this->chatPolls->buildForMessages(
            array_map(static fn (array $row): array => [
                'id' => $row['messageId'],
                'content' => $row['content'],
                'authorId' => $row['authorId'],
                'closedPoll' => null,
            ], $rows),
            (string) $viewer->bandSpace->id,
            $viewer,
            $this->messageMentionRepository->findUsernamesByMessageIds(array_column($rows, 'messageId'), $this->displayNames->deletedUser()),
        )['polls'];

        $openPolls = [];
        foreach ($rows as $row) {
            // Absent when the poll was deleted between the two reads.
            $card = $cards[$row['messageId']] ?? null;
            if ($card !== null && !$this->hasNoSlotLeft($card)) {
                $openPolls[] = $this->build($row, $card, (string) $viewer->bandSpace->id);
            }
        }
        usort($openPolls, static fn (ChatOpenPoll $a, ChatOpenPoll $b): int => $a->hasAnswered <=> $b->hasAnswered);

        return $openPolls;
    }

    /**
     * A date poll whose last slot has gone by (#1646): still open, but with nothing left to vote for.
     *
     * @param Poll $card
     */
    private function hasNoSlotLeft(array $card): bool
    {
        $slots = array_filter(array_column($card['options'], 'slot'));

        return $slots !== [] && !in_array(false, array_column($slots, 'is_past'), true);
    }

    /**
     * @param OpenPollRow $row
     * @param Poll        $card
     */
    private function build(array $row, array $card, string $bandSpaceId): ChatOpenPoll
    {
        $openPoll = new ChatOpenPoll();
        $openPoll->messageId = $row['messageId'];
        $openPoll->question = $card['question'];
        $openPoll->kind = $card['kind'];
        $openPoll->authorDisplayName = $this->memberNames->nameById($bandSpaceId, $row['authorId'], $row['authorUsername'], $row['authorIsDeleted']);
        $openPoll->answeredCount = count($card['answered']);
        $openPoll->memberCount = count($card['answered']) + count($card['not_answered']);
        $openPoll->hasAnswered = in_array(true, array_column($card['options'], 'is_my_vote'), true);

        return $openPoll;
    }
}
