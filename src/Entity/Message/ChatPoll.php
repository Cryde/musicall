<?php

declare(strict_types=1);

namespace App\Entity\Message;

use App\Date\AgendaSlot;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\Message\ChatPollKind;
use App\Repository\Message\ChatPollRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;

/**
 * A poll of the band chat (#1644). Its question is the content of its message, which is what push, the
 * inbox, a quote and the app builds that know no poll all read.
 *
 * The message has no property for it: the inverse side of a one to one is never lazy, so every message
 * hydrated would load one.
 */
#[ORM\Entity(repositoryClass: ChatPollRepository::class)]
#[ORM\Table(name: 'chat_poll')]
class ChatPoll
{
    public const int MAX_QUESTION_LENGTH = 255;
    public const int MIN_OPTIONS = 2;
    /** « Aucune ne me va » not counted, the server being the one that adds it. */
    public const int MAX_OPTIONS = 20;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\OneToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(nullable: false)]
    public Message $message;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: ChatPollKind::class)]
    public ChatPollKind $kind;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $allowsMultiple = false;

    /** Whether any member can add an answer, not only its creator while writing it. */
    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $allowsMemberOptions = false;

    /** Whether the results stay hidden, from everybody, until everybody has answered. */
    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $hidesResults = false;

    /** Never set back to null: results once shown stay shown, whoever joins or takes an answer back. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $resultsShownDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $closedDatetime = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?User $closedBy = null;

    /**
     * Who made up the band as it closed, null until then. Written down because a membership forgets it: a member
     * who comes back is the same row, with no trace of the time away.
     *
     * @var list<string>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    public ?array $askedMembershipIds = null;

    /** @var Collection<int, ChatPollOption> */
    #[ORM\OneToMany(targetEntity: ChatPollOption::class, mappedBy: 'poll', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['position' => SortDirection::Ascending])]
    public Collection $options;

    public function __construct(Message $message, ChatPollKind $kind)
    {
        $this->message = $message;
        $this->kind = $kind;
        $this->options = new ArrayCollection();
    }

    public function isClosed(): bool
    {
        return $this->closedDatetime instanceof DateTimeImmutable;
    }

    /**
     * For good: nothing opens a poll again.
     *
     * @param list<string> $askedMembershipIds
     */
    public function close(User $closedBy, array $askedMembershipIds, DateTimeImmutable $now): void
    {
        $this->closedBy = $closedBy;
        $this->askedMembershipIds = $askedMembershipIds;
        $this->closedDatetime = $now;
    }

    public function areResultsHidden(): bool
    {
        return $this->hidesResults && !$this->resultsShownDatetime instanceof DateTimeImmutable && !$this->isClosed();
    }

    /** @param BandSpaceMembership|null $addedBy null for an answer of the poll's creator */
    public function addOption(string $label, ?BandSpaceMembership $addedBy = null): ChatPollOption
    {
        $option = new ChatPollOption($this, $this->options->count(), $label, $addedBy);
        $this->options->add($option);

        return $option;
    }

    /** @param BandSpaceMembership|null $addedBy null for a slot of the poll's creator */
    public function addSlot(AgendaSlot $slot, string $label, ?BandSpaceMembership $addedBy = null): void
    {
        $option = $this->addOption($label, $addedBy);
        $option->startDatetime = $slot->start;
        $option->endDatetime = $slot->end;
        $option->isAllDay = $slot->isAllDay;
    }

    public function addNoneOption(string $label): void
    {
        $this->addOption($label)->isNone = true;
    }

    /** Null unless it is a date poll. */
    public function noneOptionId(): ?string
    {
        $none = $this->options->findFirst(static fn (int $key, ChatPollOption $option): bool => $option->isNone);

        return $none instanceof ChatPollOption ? (string) $none->id : null;
    }

    /** @return list<ChatPollOption> in the order they are read: slots by date, and « Aucune ne me va » last */
    public function orderedOptions(): array
    {
        $options = $this->options->getValues();
        usort($options, static fn (ChatPollOption $a, ChatPollOption $b): int => [$a->isNone, $a->startDatetime, $a->position] <=> [$b->isNone, $b->startDatetime, $b->position]);

        return $options;
    }

    /** @return list<AgendaSlot> none unless it is a date poll */
    public function slots(): array
    {
        return self::slotsOf($this->orderedOptions());
    }

    /** @return list<AgendaSlot> none unless it is a date poll */
    public function winningSlots(): array
    {
        return self::slotsOf($this->winningOptions());
    }

    /** @return list<AgendaSlot> the ones that went to the agenda, by date */
    public function keptSlots(): array
    {
        return self::slotsOf(array_values(array_filter($this->orderedOptions(), static fn (ChatPollOption $option): bool => $option->isKept)));
    }

    /**
     * @param list<ChatPollOption> $options
     *
     * @return list<AgendaSlot>
     */
    private static function slotsOf(array $options): array
    {
        return array_values(array_filter(array_map(static fn (ChatPollOption $option): ?AgendaSlot => $option->slot(), $options)));
    }

    /** @return list<string> */
    public function optionIds(): array
    {
        return $this->options->map(static fn (ChatPollOption $option): string => (string) $option->id)->getValues();
    }

    /** @return list<string> */
    public function optionLabels(): array
    {
        return $this->options->map(static fn (ChatPollOption $option): string => $option->label)->getValues();
    }

    /** @return list<ChatPollOption> the most chosen first, the poll's own order between two that are level */
    public function optionsByVotes(): array
    {
        $options = $this->orderedOptions();
        usort($options, static fn (ChatPollOption $a, ChatPollOption $b): int => [$a->isNone, $b->votes->count()] <=> [$b->isNone, $a->votes->count()]);

        return $options;
    }

    /** @return list<string> */
    public function winningLabels(): array
    {
        return array_map(static fn (ChatPollOption $option): string => $option->label, $this->winningOptions());
    }

    /** @return list<ChatPollOption> every answer at the top, none when nobody voted */
    public function winningOptions(): array
    {
        $options = array_filter($this->optionsByVotes(), static fn (ChatPollOption $option): bool => !$option->isNone);
        $most = max(1, ...array_map(static fn (ChatPollOption $option): int => $option->votes->count(), $options));

        return array_values(array_filter($options, static fn (ChatPollOption $option): bool => $option->votes->count() === $most));
    }

    /**
     * Replaces the member's whole answer.
     *
     * @param mixed[] $optionIds ids of this poll's options, none to take the answer back
     *
     * @return bool whether anything changed
     */
    public function answer(BandSpaceMembership $membership, array $optionIds): bool
    {
        $hasChanged = false;
        foreach ($this->options as $option) {
            $vote = $option->voteOf($membership);
            $isChosen = in_array((string) $option->id, $optionIds, true);
            if ($isChosen === ($vote instanceof ChatPollVote)) {
                continue;
            }

            $hasChanged = true;
            if ($vote instanceof ChatPollVote) {
                $option->votes->removeElement($vote);
            } else {
                $option->votes->add(new ChatPollVote($option, $membership));
            }
        }

        return $hasChanged;
    }

    /**
     * Shows hidden results for good once each of these members has answered.
     *
     * @param list<string> $membershipIds
     *
     * @return bool whether this is what showed them
     */
    public function showResultsOnceAnsweredBy(array $membershipIds, DateTimeImmutable $now): bool
    {
        return array_diff($membershipIds, $this->answeredMembershipIds()) === [] && $this->showResults($now);
    }

    /** @return bool whether this is what showed them */
    public function showResults(DateTimeImmutable $now): bool
    {
        if (!$this->areResultsHidden()) {
            return false;
        }
        $this->resultsShownDatetime = $now;

        return true;
    }

    /** @return list<string> */
    public function answeredMembershipIds(): array
    {
        $membershipIds = [];
        foreach ($this->options as $option) {
            array_push($membershipIds, ...$option->voterMembershipIds());
        }

        return array_values(array_unique($membershipIds));
    }
}
