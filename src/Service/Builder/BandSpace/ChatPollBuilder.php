<?php

declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Enum\Message\ChatPollKind;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\Message\ChatPollRepository;
use App\Security\BandSpace\ChatPollCloseChecker;
use App\Service\BandSpace\BandSpaceMemberNames;
use App\Service\Builder\User\UserProfilePictureUrlBuilder;
use App\Service\Message\MessagePreviewText;

/**
 * The `poll` of a chat message (#1644), and the `poll_result` of the one that ended it (#1645). The answers of a
 * date poll alone carry `is_none` and `slot` (#1646).
 *
 * @phpstan-import-type PollSlot from ChatPollSlotBuilder
 * @phpstan-import-type AbsentDays from ChatPollSlotBuilder
 * @phpstan-type PollMember array{id: string, display_name: string, profile_picture_url: string|null}
 * @phpstan-type PollOption array{id: string, label: string, added_by: PollMember|null, is_my_vote: bool, vote_count: int|null, voters: list<PollMember>|null, is_none?: bool, slot?: PollSlot|null}
 * @phpstan-type Poll array{kind: string, question: string, allows_multiple: bool, allows_member_options: bool, hides_results: bool, are_results_hidden: bool, options: list<PollOption>, answered: list<PollMember>, not_answered: list<PollMember>, closed_datetime: string|null, can_close: bool}
 * @phpstan-type PollResultOption array{id: string, label: string, vote_count: int, voters: list<PollMember>, is_winner: bool, is_none?: bool, slot?: PollSlot|null}
 * @phpstan-type PollResult array{message_id: string, question: string, options: list<PollResultOption>, answered: list<PollMember>, not_answered: list<PollMember>}
 * @phpstan-type PollMessage array{id: string, content: string, authorId: string, closedPoll: array{id: string, content: string}|null}
 * @phpstan-type Roster array<string, array{isActive: bool, member: PollMember, absences: list<AbsentDays>}>
 */
readonly class ChatPollBuilder
{
    public function __construct(
        private ChatPollRepository $chatPollRepository,
        private BandSpaceMembershipRepository $membershipRepository,
        private BandSpaceMemberNames $memberNames,
        private UserProfilePictureUrlBuilder $profilePictureUrlBuilder,
        private MessagePreviewText $previewText,
        private ChatPollCloseChecker $closeChecker,
        private ChatPollSlotBuilder $slotBuilder,
    ) {
    }

    /**
     * What a page shows of polls: one query for them all, one for the band's members when there is any, and one
     * for their absences when there is a date poll.
     *
     * @param list<PollMessage>                    $messages          `closedPoll` is the poll's message, on the one that gives its result
     * @param array<string, array<string, string>> $mentionsByMessage message id => the names its mentions resolve to
     *
     * @return array{polls: array<string, Poll>, results: array<string, PollResult>} both by message id
     */
    public function buildForMessages(array $messages, string $bandSpaceId, BandSpaceMembership $viewer, array $mentionsByMessage): array
    {
        $built = ['polls' => [], 'results' => []];
        $closedPolls = array_filter(array_column($messages, 'closedPoll'));
        $polls = $this->chatPollRepository->findByMessageIds([...array_column($messages, 'id'), ...array_column($closedPolls, 'id')]);
        if ($polls === []) {
            return $built;
        }

        $roster = $this->rosterOf($bandSpaceId, $polls);
        $question = fn (string $messageId, string $content): string => $this->previewText->oneLine($content, $mentionsByMessage[$messageId] ?? [], isChannel: true);
        foreach ($messages as $message) {
            $poll = $polls[$message['id']] ?? null;
            if ($poll instanceof ChatPoll) {
                $canClose = !$poll->isClosed()
                    && !$viewer->bandSpace->isPendingDeletion()
                    && $this->closeChecker->canClose($message['authorId'], $viewer);
                $built['polls'][$message['id']] = $this->buildPoll($poll, $question($message['id'], $message['content']), (string) $viewer->id, $roster, $canClose);
            }

            $closedPoll = $message['closedPoll'];
            if ($closedPoll !== null && isset($polls[$closedPoll['id']])) {
                $built['results'][$message['id']] = $this->buildResult($polls[$closedPoll['id']], $closedPoll['id'], $question($closedPoll['id'], $closedPoll['content']), $roster);
            }
        }

        return $built;
    }

    /**
     * @param array<string, ChatPoll> $polls whose slots tell which absences to read
     *
     * @return Roster by membership id
     */
    private function rosterOf(string $bandSpaceId, array $polls): array
    {
        $absences = $this->slotBuilder->absencesDuring($polls, $bandSpaceId);
        $roster = [];
        foreach ($this->membershipRepository->findChatPollRoster($bandSpaceId) as $row) {
            $roster[$row['membershipId']] = [
                'isActive' => $row['isActive'],
                'member' => [
                    'id' => $row['userId'],
                    'display_name' => $this->memberNames->nameById($bandSpaceId, $row['userId'], $row['username'], $row['isDeleted']),
                    'profile_picture_url' => $this->profilePictureUrlBuilder->buildFromImageName($row['profilePictureName']),
                ],
                'absences' => $absences[$row['membershipId']] ?? [],
            ];
        }

        return $roster;
    }

    /**
     * @param Roster $roster
     *
     * @return Poll
     */
    private function buildPoll(ChatPoll $poll, string $question, string $viewerMembershipId, array $roster, bool $canClose): array
    {
        $areResultsHidden = $poll->areResultsHidden();

        return [
            'kind' => $poll->kind->value,
            'question' => $question,
            'allows_multiple' => $poll->allowsMultiple,
            'allows_member_options' => $poll->allowsMemberOptions,
            'hides_results' => $poll->hidesResults,
            'are_results_hidden' => $areResultsHidden,
            'options' => array_map(function (ChatPollOption $option) use ($roster, $viewerMembershipId, $areResultsHidden): array {
                $voters = self::votersOf($option, $roster);

                return [
                    'id' => (string) $option->id,
                    'label' => $option->label,
                    'added_by' => $option->addedBy instanceof BandSpaceMembership ? $roster[(string) $option->addedBy->id]['member'] ?? null : null,
                    'is_my_vote' => in_array($viewerMembershipId, $option->voterMembershipIds(), true),
                    'vote_count' => $areResultsHidden ? null : count($voters),
                    'voters' => $areResultsHidden ? null : $voters,
                    ...$this->dateOf($option, $roster),
                ];
            }, $poll->orderedOptions()),
            ...$this->answersOf($poll, $roster),
            'closed_datetime' => $poll->closedDatetime?->format(\DateTimeInterface::ATOM),
            'can_close' => $canClose,
        ];
    }

    /**
     * @param Roster $roster
     *
     * @return PollResult
     */
    private function buildResult(ChatPoll $poll, string $pollMessageId, string $question, array $roster): array
    {
        $winners = $poll->winningOptions();

        return [
            'message_id' => $pollMessageId,
            'question' => $question,
            'options' => array_map(function (ChatPollOption $option) use ($roster, $winners): array {
                $voters = self::votersOf($option, $roster);

                return [
                    'id' => (string) $option->id,
                    'label' => $option->label,
                    'vote_count' => count($voters),
                    'voters' => $voters,
                    'is_winner' => in_array($option, $winners, true),
                    ...$this->dateOf($option, $roster),
                ];
            }, $poll->optionsByVotes()),
            ...$this->answersOf($poll, $roster),
        ];
    }

    /**
     * @param Roster $roster
     *
     * @return array{is_none?: bool, slot?: PollSlot|null}
     */
    private function dateOf(ChatPollOption $option, array $roster): array
    {
        return $option->poll->kind === ChatPollKind::Dates
            ? ['is_none' => $option->isNone, 'slot' => $this->slotBuilder->build($option, $roster)]
            : [];
    }

    /**
     * Who answered and who did not. A closed poll is no longer waiting for anybody: it keeps the band it was
     * closed with, whoever joins or leaves later.
     *
     * @param Roster $roster
     *
     * @return array{answered: list<PollMember>, not_answered: list<PollMember>}
     */
    private function answersOf(ChatPoll $poll, array $roster): array
    {
        $answeredIds = $poll->answeredMembershipIds();
        $askedIds = $poll->askedMembershipIds;

        $answers = ['answered' => [], 'not_answered' => []];
        foreach ($roster as $membershipId => $row) {
            if (in_array($membershipId, $answeredIds, true)) {
                $answers['answered'][] = $row['member'];
            } elseif ($askedIds === null ? $row['isActive'] : in_array($membershipId, $askedIds, true)) {
                $answers['not_answered'][] = $row['member'];
            }
        }

        return $answers;
    }

    /**
     * In the roster's order, so the members are listed the same way everywhere.
     *
     * @param Roster $roster
     *
     * @return list<PollMember>
     */
    private static function votersOf(ChatPollOption $option, array $roster): array
    {
        return array_column(array_intersect_key($roster, array_flip($option->voterMembershipIds())), 'member');
    }
}
