<?php

declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\Message\ChatPollRepository;
use App\Service\BandSpace\BandSpaceMemberNames;
use App\Service\Builder\User\UserProfilePictureUrlBuilder;
use App\Service\Message\MessagePreviewText;

/**
 * The `poll` of a chat message (#1644).
 *
 * @phpstan-type PollMember array{id: string, display_name: string, profile_picture_url: string|null}
 * @phpstan-type PollOption array{id: string, label: string, added_by: PollMember|null, is_my_vote: bool, vote_count: int|null, voters: list<PollMember>|null}
 * @phpstan-type Poll array{kind: string, question: string, allows_multiple: bool, allows_member_options: bool, hides_results: bool, are_results_hidden: bool, options: list<PollOption>, answered: list<PollMember>, not_answered: list<PollMember>, closed_datetime: string|null}
 */
readonly class ChatPollBuilder
{
    public function __construct(
        private ChatPollRepository $chatPollRepository,
        private BandSpaceMembershipRepository $membershipRepository,
        private BandSpaceMemberNames $memberNames,
        private UserProfilePictureUrlBuilder $profilePictureUrlBuilder,
        private MessagePreviewText $previewText,
    ) {
    }

    /**
     * A page's polls: one query for them all, and one for the band's members when there is any.
     *
     * @param array<string, string>                $contents          message id => its content, a poll's question
     * @param array<string, array<string, string>> $mentionsByMessage message id => the names its mentions resolve to
     *
     * @return array<string, Poll> message id => its poll
     */
    public function buildForMessages(array $contents, string $bandSpaceId, BandSpaceMembership $viewer, array $mentionsByMessage): array
    {
        $polls = $this->chatPollRepository->findByMessageIds(array_keys($contents));
        if ($polls === []) {
            return [];
        }

        $members = [];
        $activeMembers = [];
        foreach ($this->membershipRepository->findChatPollRoster($bandSpaceId) as $row) {
            $member = [
                'id' => $row['userId'],
                'display_name' => $this->memberNames->nameById($bandSpaceId, $row['userId'], $row['username'], $row['isDeleted']),
                'profile_picture_url' => $this->profilePictureUrlBuilder->buildFromImageName($row['profilePictureName']),
            ];
            $members[$row['membershipId']] = $member;
            if ($row['isActive']) {
                $activeMembers[$row['membershipId']] = $member;
            }
        }

        $built = [];
        foreach ($polls as $messageId => $poll) {
            $question = $this->previewText->oneLine($contents[$messageId], $mentionsByMessage[$messageId] ?? [], isChannel: true);
            $built[$messageId] = $this->build($poll, $question, (string) $viewer->id, $members, $activeMembers);
        }

        return $built;
    }

    /**
     * @param array<string, PollMember> $members       membership id => member, former ones included
     * @param array<string, PollMember> $activeMembers membership id => member
     *
     * @return Poll
     */
    private function build(ChatPoll $poll, string $question, string $viewerMembershipId, array $members, array $activeMembers): array
    {
        $areResultsHidden = $poll->areResultsHidden();
        $answeredIds = array_flip($poll->answeredMembershipIds());

        return [
            'kind' => $poll->kind->value,
            'question' => $question,
            'allows_multiple' => $poll->allowsMultiple,
            'allows_member_options' => $poll->allowsMemberOptions,
            'hides_results' => $poll->hidesResults,
            'are_results_hidden' => $areResultsHidden,
            'options' => $poll->options->map(
                fn (ChatPollOption $option): array => $this->buildOption($option, $viewerMembershipId, $members, $areResultsHidden),
            )->getValues(),
            'answered' => array_values(array_intersect_key($members, $answeredIds)),
            'not_answered' => array_values(array_diff_key($activeMembers, $answeredIds)),
            'closed_datetime' => $poll->closedDatetime?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<string, PollMember> $members
     *
     * @return PollOption
     */
    private function buildOption(ChatPollOption $option, string $viewerMembershipId, array $members, bool $areResultsHidden): array
    {
        $voterIds = $option->voterMembershipIds();
        // Intersected from the roster's side, so voters are listed in its order.
        $voters = array_values(array_intersect_key($members, array_flip($voterIds)));

        return [
            'id' => (string) $option->id,
            'label' => $option->label,
            'added_by' => $option->addedBy instanceof BandSpaceMembership ? $members[(string) $option->addedBy->id] ?? null : null,
            'is_my_vote' => in_array($viewerMembershipId, $voterIds, true),
            'vote_count' => $areResultsHidden ? null : count($voters),
            'voters' => $areResultsHidden ? null : $voters,
        ];
    }
}
