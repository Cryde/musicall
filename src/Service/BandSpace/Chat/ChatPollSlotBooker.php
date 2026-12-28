<?php

declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\ApiResource\BandSpace\AgendaEntryCreate;
use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPollOption;
use App\Enum\BandSpace\AvailabilityAnswer;
use App\Procedure\BandSpace\AgendaEntryCreateProcedure;
use App\Repository\BandSpace\AgendaEntryAvailabilityRepository;
use App\Service\BandSpace\AgendaDateRules;
use DateTimeImmutable;

/** Puts a slot the band kept in its agenda, with the answers of the poll as its availabilities (#1646). */
readonly class ChatPollSlotBooker
{
    public function __construct(
        private AgendaEntryCreateProcedure $agendaEntryCreateProcedure,
        private AgendaEntryAvailabilityRepository $availabilityRepository,
        private AgendaDateRules $dateRules,
    ) {
    }

    /** In the caller's transaction. Whoever chose neither this slot nor « Aucune ne me va » is left to answer. */
    public function book(ChatPollOption $option, string $title, ?string $location, BandSpaceMembership $keptBy): AgendaEntry
    {
        $slot = $option->slot() ?? throw new \LogicException('Only a slot goes to the agenda.');
        $input = new AgendaEntryCreate();
        $input->title = $title;
        $input->location = $location;
        $input->eventDatetime = $slot->start;
        $input->endDatetime = $slot->end;
        $input->isAllDay = $slot->isAllDay;
        $entry = $this->agendaEntryCreateProcedure->create($input, $keptBy->bandSpace, $keptBy->user);
        $option->isKept = true;

        $this->recordAnswers($entry, $option, AvailabilityAnswer::Yes);
        foreach ($option->poll->options as $other) {
            if ($other->isNone) {
                $this->recordAnswers($entry, $other, AvailabilityAnswer::No);
            }
        }

        return $entry;
    }

    private function recordAnswers(AgendaEntry $entry, ChatPollOption $option, AvailabilityAnswer $answer): void
    {
        $occurrenceDate = new DateTimeImmutable($this->dateRules->occurrenceDateOf($entry->eventDatetime));
        foreach ($option->votes as $vote) {
            $this->availabilityRepository->upsert($entry, $occurrenceDate, $vote->membership, $answer);
        }
    }
}
