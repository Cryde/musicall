<?php

declare(strict_types=1);

namespace App\Procedure\BandSpace;

use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Entity\Message\Message;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\Message\ChatPollRepository;
use App\Security\BandSpace\ChatPollCloseChecker;
use App\Service\BandSpace\Chat\ChatPollResultText;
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

    public function addOption(Message $message, BandSpaceMembership $membership, string $label): void
    {
        $this->entityManager->wrapInTransaction(function () use ($message, $membership, $label): void {
            $poll = $this->lockOpenPoll($message, $membership);
            if (!$poll->allowsMemberOptions) {
                throw new AccessDeniedHttpException('band_space.chat.poll_option_forbidden');
            }
            $this->refuseUnless([...$poll->optionLabels(), $label], 'label', [
                new Assert\Count(max: ChatPoll::MAX_OPTIONS, maxMessage: 'band_space.chat.poll_options_too_many'),
                new Assert\Unique(message: 'band_space.chat.poll_option_duplicate', normalizer: ChatPollOption::comparableLabel(...)),
            ]);

            $isCreator = (string) $message->author->id === (string) $membership->user->id;
            $poll->addOption($label, $isCreator ? null : $membership);
        });
    }

    /**
     * Closes the poll for good and sends its result as a message that answers it (#1645), in the transaction
     * of that message: no vote can land after the result was counted.
     */
    public function close(Message $message, BandSpaceMembership $membership): void
    {
        $this->messageSenderProcedure->processByThread(
            $message->thread,
            $membership->user,
            function () use ($message, $membership): string {
                $poll = $this->lockOpenPoll($message, $membership);
                $this->closeChecker->checkCanClose((string) $message->author->id, $membership);
                $askedMembershipIds = $this->membershipRepository->findActiveIdsByBandSpace($membership->bandSpace);
                $poll->close($membership->user, $askedMembershipIds, $this->clock->now());

                return $this->resultText->of($poll, count($askedMembershipIds));
            },
            static function (Message $result) use ($message): void {
                $result->replyTo = $message;
                $result->isPollResult = true;
            },
        );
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
     * @param mixed[]          $value
     * @param list<Constraint> $constraints
     */
    private function refuseUnless(array $value, string $propertyPath, array $constraints): void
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
