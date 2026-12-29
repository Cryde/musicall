<?php

declare(strict_types=1);

namespace App\Procedure\BandSpace;

use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\BandSpace\Chat\ChatPollClose;
use App\ApiResource\BandSpace\Chat\ChatPollOptionCreate;
use App\Date\AgendaSlot;
use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Entity\Message\Message;
use App\Entity\Message\MessageAttachment;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Enum\Message\ChatPollKind;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\Message\ChatPollRepository;
use App\Security\BandSpace\ChatPollCloseChecker;
use App\Service\BandSpace\AgendaDateRules;
use App\Service\BandSpace\Chat\ChatPollResultText;
use App\Service\BandSpace\Chat\ChatPollSlotBooker;
use App\Service\BandSpace\Chat\ChatPollSlotLabel;
use App\Service\Procedure\Message\MessageSenderProcedure;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * What the members do to a poll of the band chat (#1644). Each write holds the poll's row, so two last
 * answers at once cannot each miss the other and leave the results hidden.
 */
readonly class ChatPollProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ChatPollRepository $chatPollRepository,
        private BandSpaceMembershipRepository $membershipRepository,
        private MessageSenderProcedure $messageSenderProcedure,
        private ChatPollCloseChecker $closeChecker,
        private ChatPollResultText $resultText,
        private ChatPollSlotLabel $slotLabel,
        private ChatPollSlotBooker $slotBooker,
        private AgendaEntryCreateProcedure $agendaEntryCreateProcedure,
        private AgendaDateRules $dateRules,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param mixed[] $optionIds the member's whole answer, none to take it back
     *
     * @return bool whether it changed anything
     */
    public function vote(Message $message, BandSpaceMembership $membership, array $optionIds): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($message, $membership, $optionIds): bool {
            $poll = $this->lockOpenPoll($message, $membership);
            $constraints = [
                new Assert\All([new Assert\Choice(choices: $poll->optionIds(), message: 'band_space.chat.poll_option_unknown')]),
            ];
            if (!$poll->allowsMultiple) {
                $constraints[] = new Assert\Count(max: 1, maxMessage: 'band_space.chat.poll_single_answer');
            } elseif (in_array($poll->noneOptionId(), $optionIds, true)) {
                $constraints[] = new Assert\Count(max: 1, maxMessage: 'band_space.chat.poll_none_is_alone');
            }
            $this->refuseUnless($optionIds, 'optionIds', $constraints);

            $hasChanged = $poll->answer($membership, $optionIds);
            if ($hasChanged && $poll->areResultsHidden()) {
                $poll->showResultsOnceAnsweredBy(
                    $this->membershipRepository->findActiveIdsByBandSpace($membership->bandSpace),
                    $this->clock->now(),
                );
            }

            return $hasChanged;
        });
    }

    public function addOption(Message $message, BandSpaceMembership $membership, ChatPollOptionCreate $input): void
    {
        $this->entityManager->wrapInTransaction(function () use ($message, $membership, $input): void {
            $poll = $this->lockOpenPoll($message, $membership);
            if (!$poll->allowsMemberOptions) {
                throw new AccessDeniedHttpException('band_space.chat.poll_option_forbidden');
            }

            $isCreator = (string) $message->author->id === (string) $membership->user->id;
            $addedBy = $isCreator ? null : $membership;
            $slot = $input->slot?->toSlot();
            if ($poll->kind === ChatPollKind::Dates) {
                $this->addSlot($poll, $slot, $addedBy);
            } else {
                $this->refuseUnless($slot, 'slot', [new Assert\IsNull(message: 'band_space.chat.poll_slot_unexpected')]);
                $this->addLabel($poll, $input->label, $addedBy);
            }
        });
    }

    private function addLabel(ChatPoll $poll, string $label, ?BandSpaceMembership $addedBy): void
    {
        $this->refuseUnless([...$poll->optionLabels(), $label], 'label', [
            new Assert\Count(max: ChatPoll::MAX_OPTIONS, maxMessage: 'band_space.chat.poll_options_too_many'),
            new Assert\Unique(message: 'band_space.chat.poll_option_duplicate', normalizer: ChatPollOption::comparableLabel(...)),
        ]);
        $poll->addOption($label, $addedBy);
    }

    private function addSlot(ChatPoll $poll, ?AgendaSlot $slot, ?BandSpaceMembership $addedBy): void
    {
        $this->refuseUnless($slot, 'slot', [new Assert\NotNull(message: 'band_space.chat.poll_slot_required')]);
        assert($slot instanceof AgendaSlot);
        $this->refuseUnless([...$poll->slots(), $slot], 'slot', [
            new Assert\Count(max: ChatPoll::MAX_OPTIONS, maxMessage: 'band_space.chat.poll_slots_too_many'),
            new Assert\Unique(message: 'band_space.chat.poll_slot_duplicate', normalizer: static fn (AgendaSlot $proposed): string => $proposed->key()),
        ]);
        $poll->addSlot($slot, $this->slotLabel->of($slot), $addedBy);
    }

    /** @return bool whether they were hidden */
    public function showResults(Message $message, BandSpaceMembership $membership): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($message, $membership): bool {
            $poll = $this->lockOpenPoll($message, $membership);
            $this->closeChecker->checkCanClose((string) $message->author->id, $membership);

            return $poll->showResults($this->clock->now());
        });
    }

    /**
     * Closes the poll for good and sends its result as a message that answers it (#1645), in the transaction
     * of that message: no vote can land after the result was counted, and no slot is in the agenda without it.
     */
    public function close(Message $message, BandSpaceMembership $membership, ChatPollClose $input): void
    {
        /** @var list<AgendaEntry> $entries */
        $entries = [];
        $this->messageSenderProcedure->processByThread(
            $message->thread,
            $membership->user,
            function () use ($message, $membership, $input, &$entries): string {
                $poll = $this->lockOpenPoll($message, $membership);
                $this->closeChecker->checkCanClose((string) $message->author->id, $membership);
                $keptSlots = $this->slotsToKeep($poll, $input->optionIds);
                $askedMembershipIds = $this->membershipRepository->findActiveIdsByBandSpace($membership->bandSpace);
                $poll->close($membership->user, $askedMembershipIds, $this->clock->now());

                foreach ($keptSlots as $option) {
                    $entries[] = $this->slotBooker->book($option, $input->title, $input->location, $membership);
                }

                return $this->resultText->of($poll, count($askedMembershipIds));
            },
            function (Message $result) use ($message, &$entries): void {
                $result->replyTo = $message;
                // With a date the cards say it all: the ranking is for a poll that ends without one.
                $result->isPollResult = $entries === [];
                foreach ($entries as $entry) {
                    $this->entityManager->persist(new MessageAttachment($result, BandSpaceSearchResultType::Agenda, (string) $entry->id, $entry->title));
                }
            },
            // Each entry has a push of its own, which is the members' notice.
            pushesRecipients: $input->optionIds === [],
        );

        foreach ($entries as $entry) {
            $this->agendaEntryCreateProcedure->announce($entry, $membership->user);
        }
    }

    /**
     * @param mixed[] $optionIds
     *
     * @return list<ChatPollOption> by date
     */
    private function slotsToKeep(ChatPoll $poll, array $optionIds): array
    {
        $slotIds = [];
        $upcomingSlotIds = [];
        $slotsToKeep = [];
        foreach ($poll->orderedOptions() as $option) {
            $slot = $option->slot();
            if (!$slot instanceof AgendaSlot) {
                continue;
            }
            $slotIds[] = (string) $option->id;
            if (!$this->dateRules->hasPassed($slot)) {
                $upcomingSlotIds[] = (string) $option->id;
            }
            if (in_array((string) $option->id, $optionIds, true)) {
                $slotsToKeep[] = $option;
            }
        }
        $this->refuseUnless($optionIds, 'optionIds', [
            new Assert\All([new Assert\Choice(choices: $slotIds, message: 'band_space.chat.poll_slot_unknown')]),
            new Assert\All([new Assert\Choice(choices: $upcomingSlotIds, message: 'band_space.chat.poll_slot_past')]),
        ]);

        return $slotsToKeep;
    }

    private function lockOpenPoll(Message $message, BandSpaceMembership $membership): ChatPoll
    {
        $poll = $this->chatPollRepository->findOneByMessageForUpdate($message);
        if (!$poll instanceof ChatPoll) {
            throw new NotFoundHttpException('band_space.chat.poll_not_found');
        }
        // Again, under the lock: a member who left while it was awaited has had their votes taken back
        // already, see ChatPollVoteRevoker.
        if (!in_array((string) $membership->id, $this->membershipRepository->findActiveIdsByBandSpace($membership->bandSpace), true)) {
            throw new AccessDeniedHttpException('band_space.not_member');
        }
        if ($poll->isClosed()) {
            throw new ConflictHttpException('band_space.chat.poll_closed');
        }

        return $poll;
    }

    /**
     * What a body alone cannot be checked against, refused as the validator refuses any other field.
     *
     * @param list<Constraint> $constraints
     */
    private function refuseUnless(mixed $value, string $propertyPath, array $constraints): void
    {
        $violations = $this->validator->startContext()
            ->atPath($propertyPath)
            ->validate($value, new Assert\Sequentially($constraints))
            ->getViolations();
        if (count($violations) > 0) {
            throw new ValidationException($violations);
        }
    }
}
