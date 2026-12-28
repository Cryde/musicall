<?php

declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\Date\AgendaSlot;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Repository\BandSpace\MemberAbsenceRepository;
use App\Service\BandSpace\AgendaDateRules;

/**
 * The `slot` of a date poll's answers (#1646).
 *
 * @phpstan-import-type PollMember from ChatPollBuilder
 * @phpstan-import-type Roster from ChatPollBuilder
 * @phpstan-type PollSlot array{start_datetime: string, end_datetime: string|null, is_all_day: bool, is_past: bool, is_kept: bool, absent: list<PollMember>}
 * @phpstan-type AbsentDays array{startDate: string, endDate: string}
 */
readonly class ChatPollSlotBuilder
{
    public function __construct(
        private AgendaDateRules $dateRules,
        private MemberAbsenceRepository $absenceRepository,
    ) {
    }

    /**
     * One query for every slot of a page, and none when it holds no date poll.
     *
     * @param array<string, ChatPoll> $polls
     *
     * @return array<string, list<AbsentDays>> by membership id
     */
    public function absencesDuring(array $polls, string $bandSpaceId): array
    {
        $days = [];
        foreach ($polls as $poll) {
            foreach ($poll->slots() as $slot) {
                array_push($days, $this->firstDayOf($slot), $this->lastDayOf($slot));
            }
        }

        if ($days === []) {
            return [];
        }

        $absences = [];
        foreach ($this->absenceRepository->findRangesByBandSpace($bandSpaceId, min($days), max($days)) as $absence) {
            $absences[$absence['membershipId']][] = ['startDate' => $absence['startDate'], 'endDate' => $absence['endDate']];
        }

        return $absences;
    }

    /**
     * @param Roster $roster
     *
     * @return PollSlot|null null for « Aucune ne me va »
     */
    public function build(ChatPollOption $option, array $roster): ?array
    {
        $slot = $option->slot();
        if (!$slot instanceof AgendaSlot) {
            return null;
        }

        return [
            'start_datetime' => $slot->start->format(\DateTimeInterface::ATOM),
            'end_datetime' => $slot->end?->format(\DateTimeInterface::ATOM),
            'is_all_day' => $slot->isAllDay,
            'is_past' => $this->dateRules->hasPassed($slot),
            'is_kept' => $option->isKept,
            'absent' => $this->absentOn($slot, $roster),
        ];
    }

    /**
     * In the roster's order, and without those who left the band.
     *
     * @param Roster $roster
     *
     * @return list<PollMember>
     */
    private function absentOn(AgendaSlot $slot, array $roster): array
    {
        $firstDay = $this->firstDayOf($slot);
        $lastDay = $this->lastDayOf($slot);
        $absent = array_filter($roster, static fn (array $row): bool => $row['isActive'] && array_any(
            $row['absences'],
            static fn (array $absence): bool => $absence['startDate'] <= $lastDay && $absence['endDate'] >= $firstDay,
        ));

        return array_column($absent, 'member');
    }

    private function firstDayOf(AgendaSlot $slot): string
    {
        return $this->dateRules->dayOf($slot->start, $slot->isAllDay);
    }

    /** An evening that ends past midnight belongs to the day it starts on. */
    private function lastDayOf(AgendaSlot $slot): string
    {
        return $slot->isAllDay ? $this->dateRules->dayOf($slot->end ?? $slot->start, true) : $this->firstDayOf($slot);
    }
}
