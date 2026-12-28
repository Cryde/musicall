<?php

declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\ApiResource\BandSpace\AgendaEntryCreate;
use App\Date\AgendaSlot;
use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\BandSpace;
use App\Entity\User;
use App\Enum\BandSpace\AgendaRecurrenceFrequency;
use App\Enum\BandSpace\AgendaRecurrenceMonthlyMode;
use App\Enum\BandSpace\BandSpaceAgendaActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Event\BandSpaceAgendaEntryCreatedEvent;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The one way an agenda entry comes into existence, from the agenda or from a slot kept in a chat poll
 * (#1646). Callers do the authorization, this does the writing.
 */
readonly class AgendaEntryCreateProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceActivityRecorder $activityRecorder,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /** Flushed, so that rows can point at the entry. The caller announces it once it is committed. */
    public function create(AgendaEntryCreate $input, BandSpace $bandSpace, User $creator): AgendaEntry
    {
        $slot = new AgendaSlot($input->eventDatetime, $input->endDatetime, $input->isAllDay);

        $entry = new AgendaEntry();
        $entry->bandSpace = $bandSpace;
        $entry->creator = $creator;
        $entry->title = $input->title;
        $entry->description = $input->description;
        $entry->location = $input->location;
        $entry->eventDatetime = $slot->start;
        $entry->endDatetime = $slot->end;
        $entry->isAllDay = $slot->isAllDay;
        $entry->askAvailability = $input->askAvailability;

        if ($input->recurrenceFrequency !== null && $input->recurrenceFrequency !== '') {
            // ValidRecurrence has already accepted the inputs here; tryFrom + parse can't fail.
            $entry->recurrenceFrequency = AgendaRecurrenceFrequency::from($input->recurrenceFrequency);
            $entry->recurrenceUntilDate = new DateTimeImmutable((string) $input->recurrenceUntilDate);
            if ($entry->recurrenceFrequency === AgendaRecurrenceFrequency::Monthly) {
                $entry->recurrenceMonthlyMode = AgendaRecurrenceMonthlyMode::from((string) $input->recurrenceMonthlyMode);
            }
        }

        // Its id is given here, so the activity can name it before the flush.
        $this->entityManager->persist($entry);
        $this->activityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Agenda,
            type: BandSpaceAgendaActivityType::EntryCreated,
            resourceId: $entry->id,
            actor: $creator,
            payload: ['title' => $entry->title],
        );
        $this->entityManager->flush();

        return $entry;
    }

    /** Best-effort notification, dispatched after the commit (epic #689 contract). */
    public function announce(AgendaEntry $entry, User $creator): void
    {
        $this->eventDispatcher->dispatch(new BandSpaceAgendaEntryCreatedEvent($entry, $creator));
    }
}
